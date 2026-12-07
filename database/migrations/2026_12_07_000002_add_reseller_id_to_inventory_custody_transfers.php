<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private string $table = 'inventory_custody_transfers';

    public function up(): void
    {
        if (Schema::hasTable($this->table) && ! Schema::hasColumn($this->table, 'reseller_id')) {
            Schema::table($this->table, function (Blueprint $t) {
                $t->unsignedBigInteger('reseller_id')->nullable()->index();
            });
        }

        $this->backfill();
    }

    /**
     * Backfill reseller_id dari pihak reseller (from/to) pada serah terima.
     */
    private function backfill(): void
    {
        if (! Schema::hasTable($this->table) || ! Schema::hasColumn($this->table, 'reseller_id')) {
            return;
        }

        DB::table($this->table)
            ->whereNull('reseller_id')
            ->where(function ($q) {
                $q->where('from_user_type', 'reseller')->orWhere('to_user_type', 'reseller');
            })
            ->orderBy('id')
            ->chunkById(500, function ($rows) {
                foreach ($rows as $row) {
                    $effective = null;
                    if (($row->from_user_type ?? null) === 'reseller') {
                        $effective = $this->resolveReseller($row->from_user_id);
                    } elseif (($row->to_user_type ?? null) === 'reseller') {
                        $effective = $this->resolveReseller($row->to_user_id);
                    }

                    if ($effective) {
                        DB::table($this->table)->where('id', $row->id)->update(['reseller_id' => $effective]);
                    }
                }
            });
    }

    /**
     * Reseller utama => id sendiri; sub-staff => parent reseller_id.
     * Hanya dipanggil untuk pihak yang memang bertipe reseller.
     */
    private function resolveReseller($userId): ?int
    {
        if (! $userId) {
            return null;
        }

        $owner = DB::table('users')->where('id', $userId)->first(['id', 'reseller_id']);
        if (! $owner) {
            return null;
        }

        return (int) ($owner->reseller_id ?: $owner->id);
    }

    public function down(): void
    {
        if (Schema::hasTable($this->table) && Schema::hasColumn($this->table, 'reseller_id')) {
            Schema::table($this->table, function (Blueprint $t) {
                $t->dropColumn('reseller_id');
            });
        }
    }
};
