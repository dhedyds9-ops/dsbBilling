<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom tenant (branch_id, reseller_id) pada tabel employees.
 *
 * Memberi jejak kepemilikan pegawai agar isolasi data pengurus reseller dapat
 * ditegakkan lewat HasBranchScope, dan agar kasbon dapat di-scope per cabang/reseller.
 * Aditif murni + backfill best-effort dari tabel users.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->foreignId('branch_id')->nullable()->after('user_id')->constrained('branches')->nullOnDelete();
            $table->foreignId('reseller_id')->nullable()->after('branch_id')->constrained('users')->nullOnDelete();
            $table->index(['reseller_id', 'status']);
        });

        // Backfill: salin branch_id & reseller_id dari user terkait (bila ada).
        if (Schema::hasTable('users')) {
            DB::table('employees')
                ->whereNotNull('user_id')
                ->orderBy('id')
                ->chunkById(200, function ($rows) {
                    foreach ($rows as $row) {
                        $user = DB::table('users')->where('id', $row->user_id)->first();
                        if (! $user) {
                            continue;
                        }

                        $resellerId = $user->reseller_id ?? null;
                        if (! $resellerId && strtoupper((string) ($user->job_function ?? '')) === 'RESELLER') {
                            $resellerId = $user->id;
                        }

                        DB::table('employees')->where('id', $row->id)->update([
                            'branch_id'   => $user->branch_id ?? null,
                            'reseller_id' => $resellerId,
                        ]);
                    }
                });
        }
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropIndex(['reseller_id', 'status']);
            $table->dropForeign(['branch_id']);
            $table->dropForeign(['reseller_id']);
            $table->dropColumn(['branch_id', 'reseller_id']);
        });
    }
};
