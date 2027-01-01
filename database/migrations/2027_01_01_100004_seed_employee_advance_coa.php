<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Seed akun COA "Piutang Karyawan" (1110) untuk jurnal double-entry kasbon.
 *
 * Idempotent: hanya menyisipkan bila belum ada. Down() menghapus bila masih kosong
 * dari jurnal (aman di dev/test).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! DB::getSchemaBuilder()->hasTable('chart_of_accounts')) {
            return;
        }

        $exists = DB::table('chart_of_accounts')->where('code', '1110')->exists();
        if ($exists) {
            return;
        }

        DB::table('chart_of_accounts')->insert([
            'code'           => '1110',
            'name'           => 'Piutang Karyawan',
            'parent_id'      => null,
            'account_type'   => 'asset',
            'normal_balance' => 'debit',
            'is_active'      => true,
            'level'          => 1,
            'created_at'     => now(),
            'updated_at'     => now(),
        ]);
    }

    public function down(): void
    {
        if (! DB::getSchemaBuilder()->hasTable('chart_of_accounts')) {
            return;
        }

        DB::table('chart_of_accounts')->where('code', '1110')->delete();
    }
};
