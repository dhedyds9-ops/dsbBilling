<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Audit & normalisasi kode/nama node jaringan (ODC/ODP).
 *
 * Default: AUDIT (read-only) — hanya melaporkan temuan.
 * --apply : menulis perbaikan yang aman & deterministik (rapikan spasi, ubah ke huruf besar).
 *
 * Perubahan yang ambigu/berisiko (record duplikat, format kode tak standar, port kosong)
 * sengaja TIDAK diubah otomatis — dilaporkan untuk ditinjau manual.
 */
class NormalizeNetworkNodesCommand extends Command
{
    protected $signature = 'isp:normalize-network-nodes
        {--apply : Tulis perubahan ke database (default hanya audit/read-only)}
        {--type=all : Batasi ke jenis node tertentu: odc|odp|all}';

    protected $description = 'Audit & normalisasi kode/nama node ODC/ODP (spasi & huruf besar) serta deteksi duplikat/port kosong.';

    private const TABLES = [
        'odc' => 'odcs',
        'odp' => 'odps',
    ];

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $type = strtolower((string) $this->option('type'));

        if (!array_key_exists($type, self::TABLES) && $type !== 'all') {
            $this->error('Opsi --type tidak valid. Gunakan: all|odc|odp.');
            return self::FAILURE;
        }

        $this->info($apply
            ? 'MODE APPLY — perubahan aman akan ditulis ke database.'
            : 'MODE AUDIT — read-only. Tambahkan --apply untuk menerapkan perbaikan.');
        $this->newLine();

        $tables = $type === 'all' ? self::TABLES : [$type => self::TABLES[$type]];

        $fixedTotal = 0;
        $flaggedTotal = 0;

        foreach ($tables as $nodeType => $table) {
            [$fixed, $flagged] = $this->processTable($nodeType, $table, $apply);
            $fixedTotal += $fixed;
            $flaggedTotal += $flagged;
        }

        $this->newLine();
        $this->line(sprintf(
            '<fg=green>Ringkasan:</> %d baris %s, %d baris perlu ditinjau manual (duplikat/format ambigu/port kosong).',
            $fixedTotal,
            $apply ? 'diperbaiki' : 'dapat diperbaiki',
            $flaggedTotal
        ));

        if (!$apply && $fixedTotal > 0) {
            $this->warn('Jalankan ulang dengan --apply untuk menerapkan perbaikan spasi & huruf besar.');
        }

        return self::SUCCESS;
    }

    /**
     * @return array{0:int,1:int} [fixedCount, flaggedCount]
     */
    private function processTable(string $nodeType, string $table, bool $apply): array
    {
        $rows = DB::table($table)->whereNull('deleted_at')
            ->orderBy('id')
            ->get(['id', 'code', 'name', 'port_count']);

        $fixed = 0;
        $flagged = 0;

        $this->line(sprintf(
            '<fg=cyan>== %s (%s) ==</> %d baris aktif',
            strtoupper($nodeType),
            $table,
            $rows->count()
        ));

        // Peta kode (huruf besar) -> id, untuk deteksi bentrok saat menaikkan ke huruf besar.
        $upperCodeMap = [];
        foreach ($rows as $row) {
            $upperCodeMap[strtoupper(trim((string) $row->code))][] = $row->id;
        }

        // 1) Duplikat kode (beda hanya huruf besar/kecil) — tidak diubah otomatis.
        foreach ($upperCodeMap as $normalized => $ids) {
            if ($normalized === '' || count($ids) < 2) {
                continue;
            }
            $flagged += count($ids);
            $this->warn(sprintf(
                '  [DUPLIKAT-KODE] %s "%s" dipakai oleh id: %s — tinjau manual.',
                strtoupper($nodeType),
                $normalized,
                implode(', ', $ids)
            ));
        }

        // 2) Duplikat nama — indikasi record ganda, tidak diubah otomatis.
        $dupNames = $rows
            ->groupBy(fn ($r) => strtoupper(trim((string) $r->name)))
            ->filter(fn ($group) => $group->count() > 1);

        foreach ($dupNames as $name => $group) {
            $flagged += $group->count();
            $this->warn(sprintf(
                '  [DUPLIKAT-NAMA] %s "%s" muncul %d× (id: %s) — tinjau manual.',
                strtoupper($nodeType),
                $name,
                $group->count(),
                $group->pluck('id')->implode(', ')
            ));
        }

        // 3) Perbaikan aman: rapikan spasi & ubah kode ke huruf besar (lewati yang bentrok/kosong).
        foreach ($rows as $row) {
            $rawCode = (string) $row->code;
            $rawName = (string) $row->name;
            $trimmedCode = trim($rawCode);
            $newCode = strtoupper($trimmedCode);
            $newName = trim($rawName);

            // Port kosong/0 — hanya dilaporkan.
            if ((int) $row->port_count <= 0) {
                $flagged++;
                $this->warn(sprintf(
                    '  [PORT] id=%d kode "%s" port_count=%s — atur manual.',
                    $row->id,
                    $rawCode,
                    var_export($row->port_count, true)
                ));
            }

            $codeChanged = $newCode !== $rawCode;
            $nameChanged = $newName !== $rawName;

            if (!$codeChanged && !$nameChanged) {
                continue;
            }

            if ($newCode === '') {
                $flagged++;
                $this->warn(sprintf('  [SKIP] id=%d kode kosong/invalid ("%s").', $row->id, $rawCode));
                continue;
            }

            $collision = $newCode !== $trimmedCode
                && count(array_diff($upperCodeMap[$newCode] ?? [], [$row->id])) > 0;

            if ($collision) {
                $flagged++;
                $this->warn(sprintf(
                    '  [SKIP] id=%d kode "%s" -> "%s" bentrok dengan kode lain.',
                    $row->id,
                    $rawCode,
                    $newCode
                ));
                continue;
            }

            $this->line(sprintf(
                '  %s id=%d kode "%s" -> "%s"%s',
                $apply ? '<fg=green>[FIX]</>' : '[AUDIT]',
                $row->id,
                $rawCode,
                $newCode,
                $nameChanged ? sprintf(' ; nama "%s" -> "%s"', $rawName, $newName) : ''
            ));

            if ($apply) {
                DB::table($table)->where('id', $row->id)->update([
                    'code' => $newCode,
                    'name' => $newName,
                    'updated_at' => now(),
                ]);
            }

            $fixed++;
        }

        $this->newLine();

        return [$fixed, $flagged];
    }
}
