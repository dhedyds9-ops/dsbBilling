<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabel dokumen inventory + kolom pemilik (owner) + kolom tipe pemilik.
     * `reseller_id` diisi hanya bila pemilik record adalah reseller, agar
     * HasBranchScope dapat menegakkan isolasi reseller secara otomatis (SSOT).
     */
    private array $targets = [
        'inventory_requisitions' => ['owner' => 'requester_id', 'type' => 'requester_type'],
        'inventory_custodies' => ['owner' => 'holder_id', 'type' => 'holder_type'],
        'inventory_dispatches' => ['owner' => 'recipient_id', 'type' => 'recipient_type'],
        'inventory_returns' => ['owner' => 'returner_id', 'type' => 'returner_type'],
    ];

    public function up(): void
    {
        foreach (array_keys($this->targets) as $table) {
            if (! Schema::hasTable($table) || Schema::hasColumn($table, 'reseller_id')) {
                continue;
            }

            Schema::table($table, function (Blueprint $t) {
                $t->unsignedBigInteger('reseller_id')->nullable()->index();
            });
        }

        $this->backfill();
    }

    /**
     * Backfill reseller_id dari effective reseller id pemilik record.
     * Hanya untuk record yang tipenya reseller (bukan teknisi).
     */
    private function backfill(): void
    {
        foreach ($this->targets as $table => $cfg) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'reseller_id')) {
                continue;
            }

            $ownerColumn = $cfg['owner'];
            $typeColumn = $cfg['type'];

            DB::table($table)
                ->whereNull('reseller_id')
                ->where($typeColumn, 'reseller')
                ->orderBy('id')
                ->chunkById(500, function ($rows) use ($table, $ownerColumn) {
                    foreach ($rows as $row) {
                        $ownerId = $row->{$ownerColumn} ?? null;
                        if (! $ownerId) {
                            continue;
                        }

                        $owner = DB::table('users')->where('id', $ownerId)->first(['id', 'reseller_id']);
                        if (! $owner) {
                            continue;
                        }

                        // Reseller utama => id sendiri; sub-staff => parent reseller_id
                        $effective = $owner->reseller_id ?: $owner->id;

                        DB::table($table)->where('id', $row->id)->update(['reseller_id' => $effective]);
                    }
                });
        }
    }

    public function down(): void
    {
        foreach (array_keys($this->targets) as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'reseller_id')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->dropColumn('reseller_id');
                });
            }
        }
    }
};
