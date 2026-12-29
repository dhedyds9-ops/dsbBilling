<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gabungkan dua record node ODC/ODP yang duplikat menjadi satu.
 *
 * Alur: alihkan SELURUH referensi (ODP/anak/splitter/closure/kabel pelanggan, dst.)
 * dari record "merge" ke record "keep", lalu hapus (soft delete) record "merge".
 *
 * Default: DRY-RUN (read-only) — hanya menampilkan rencana.
 * --apply : jalankan penggabungan di dalam transaksi.
 */
class MergeNetworkNodeCommand extends Command
{
    protected $signature = 'isp:merge-network-node
        {type : Jenis node: odc|odp}
        {keep : ID record yang dipertahankan}
        {merge : ID record yang digabungkan lalu dihapus}
        {--apply : Jalankan penggabungan (default dry-run/read-only)}';

    protected $description = 'Gabungkan dua record ODC/ODP duplikat: alihkan semua referensi ke record yang dipertahankan lalu hapus duplikatnya.';

    private const TABLES = [
        'odc' => 'odcs',
        'odp' => 'odps',
    ];

    /**
     * Referensi yang harus dialihkan ke record "keep".
     * Format: [tabel, kolom, excludeKeep] — excludeKeep=true untuk relasi induk (hindari self-parent).
     */
    private const REFERENCE_LINKS = [
        'odc' => [
            ['odcs', 'parent_odc_id', true],
            ['odps', 'odc_id', false],
            ['splitters', 'odc_id', false],
            ['joint_closures', 'odc_id', false],
            ['fiber_cables', 'start_odc_id', false],
            ['fiber_cables', 'end_odc_id', false],
            ['distribution_links', 'odc_id', false],
            ['inventory_usages', 'odc_id', false],
        ],
        'odp' => [
            ['odps', 'parent_odp_id', true],
            ['splitters', 'odp_id', false],
            ['distribution_boxes', 'odp_id', false],
            ['coverage_checks', 'odp_id', false],
            ['surveys', 'odp_id', false],
            ['acs_devices', 'odp_id', false],
            ['onus', 'odp_id', false],
            ['users', 'odp_id', false],
            ['pppoe_users', 'odp_id', false],
            ['hotspot_users', 'odp_id', false],
            ['installations', 'odp_id', false],
            ['inventory_usages', 'odp_id', false],
        ],
    ];

    public function handle(): int
    {
        $type = strtolower((string) $this->argument('type'));
        $keepId = (int) $this->argument('keep');
        $mergeId = (int) $this->argument('merge');
        $apply = (bool) $this->option('apply');

        if (!array_key_exists($type, self::TABLES)) {
            $this->error('Argumen {type} tidak valid. Gunakan: odc|odp.');
            return self::FAILURE;
        }

        $table = self::TABLES[$type];

        if ($keepId <= 0 || $mergeId <= 0) {
            $this->error('Argumen {keep} dan {merge} harus berupa ID numerik.');
            return self::FAILURE;
        }

        if ($keepId === $mergeId) {
            $this->error('ID {keep} dan {merge} tidak boleh sama.');
            return self::FAILURE;
        }

        $keep = DB::table($table)->where('id', $keepId)->first(['id', 'code', 'name']);
        $merge = DB::table($table)->where('id', $mergeId)->first(['id', 'code', 'name']);

        if (!$keep) {
            $this->error(sprintf('Record "keep" #%d tidak ditemukan pada tabel %s.', $keepId, $table));
            return self::FAILURE;
        }
        if (!$merge) {
            $this->error(sprintf('Record "merge" #%d tidak ditemukan pada tabel %s.', $mergeId, $table));
            return self::FAILURE;
        }

        $this->line(sprintf('<fg=green>Pertahankan</> : #%d %s — %s', $keep->id, $keep->code, $keep->name));
        $this->line(sprintf('<fg=yellow>Digabungkan </> : #%d %s — %s', $merge->id, $merge->code, $merge->name));
        $this->newLine();

        $plan = $this->buildPlan($type, $table, $keepId, $mergeId);
        $this->table(['Referensi', 'Jumlah baris dialihkan'], $plan);

        if (!$apply) {
            $this->warn('DRY-RUN — tidak ada perubahan. Jalankan ulang dengan --apply untuk menerapkan.');
            return self::SUCCESS;
        }

        DB::transaction(function () use ($type, $table, $keepId, $mergeId) {
            // Bila record "keep" justru berinduk ke "merge", warisi induk milik "merge" agar tidak menggantung.
            foreach (self::REFERENCE_LINKS[$type] as [$refTable, $column, $excludeKeep]) {
                if (!$excludeKeep || $refTable !== $table || !Schema::hasColumn($table, $column)) {
                    continue;
                }
                $mergeParent = DB::table($table)->where('id', $mergeId)->value($column);
                $keepParent = DB::table($table)->where('id', $keepId)->value($column);
                if ((int) $keepParent === $mergeId) {
                    DB::table($table)->where('id', $keepId)->update([$column => $mergeParent]);
                }
            }

            // Alihkan seluruh referensi.
            foreach (self::REFERENCE_LINKS[$type] as [$refTable, $column, $excludeKeep]) {
                if (!Schema::hasTable($refTable) || !Schema::hasColumn($refTable, $column)) {
                    continue;
                }
                $query = DB::table($refTable)->where($column, $mergeId);
                if ($excludeKeep) {
                    $query->where('id', '!=', $keepId);
                }
                $patch = [$column => $keepId];
                if (Schema::hasColumn($refTable, 'updated_at')) {
                    $patch['updated_at'] = now();
                }
                $query->update($patch);
            }

            // Alihkan koneksi peta (from/to).
            if (Schema::hasTable('map_connections')) {
                DB::table('map_connections')
                    ->whereRaw('LOWER(from_type) = ?', [$type])
                    ->where('from_id', $mergeId)
                    ->update(['from_id' => $keepId]);
                DB::table('map_connections')
                    ->whereRaw('LOWER(to_type) = ?', [$type])
                    ->where('to_id', $mergeId)
                    ->update(['to_id' => $keepId]);
            }

            // Hapus (soft delete) record duplikat & bebaskan kodenya.
            $patch = [];
            if (Schema::hasColumn($table, 'code')) {
                $existingCode = (string) DB::table($table)->where('id', $mergeId)->value('code');
                $patch['code'] = mb_substr($existingCode, 0, 200) . '-MERGED-' . $mergeId;
            }
            if (Schema::hasColumn($table, 'deleted_at')) {
                $patch['deleted_at'] = now();
            }
            if (Schema::hasColumn($table, 'updated_at')) {
                $patch['updated_at'] = now();
            }
            DB::table($table)->where('id', $mergeId)->update($patch);
        });

        $this->newLine();
        $this->info(sprintf('Selesai. Record #%d digabungkan ke #%d dan dihapus (soft delete).', $mergeId, $keepId));

        return self::SUCCESS;
    }

    /**
     * @return array<int, array{0:string,1:int}>
     */
    private function buildPlan(string $type, string $table, int $keepId, int $mergeId): array
    {
        $plan = [];

        foreach (self::REFERENCE_LINKS[$type] as [$refTable, $column, $excludeKeep]) {
            if (!Schema::hasTable($refTable) || !Schema::hasColumn($refTable, $column)) {
                continue;
            }
            $query = DB::table($refTable)->where($column, $mergeId);
            if ($excludeKeep) {
                $query->where('id', '!=', $keepId);
            }
            $count = $query->count();
            if ($count > 0) {
                $plan[] = [sprintf('%s.%s', $refTable, $column), $count];
            }
        }

        if (Schema::hasTable('map_connections')) {
            $mapCount = DB::table('map_connections')
                ->where(function ($q) use ($type, $mergeId) {
                    $q->where(function ($qq) use ($type, $mergeId) {
                        $qq->whereRaw('LOWER(from_type) = ?', [$type])->where('from_id', $mergeId);
                    })->orWhere(function ($qq) use ($type, $mergeId) {
                        $qq->whereRaw('LOWER(to_type) = ?', [$type])->where('to_id', $mergeId);
                    });
                })
                ->count();
            if ($mapCount > 0) {
                $plan[] = ['map_connections (from/to)', $mapCount];
            }
        }

        $plan[] = ['soft-delete record duplikat', 1];

        return $plan;
    }
}
