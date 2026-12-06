<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Satukan kunci setting "jatuh tempo" (due days) ke SSOT tunggal: billing.due_days.
     *
     * Sebelumnya ada 3 kunci berbeda (invoice_due_days, billing.invoice_due_days, billing.due_days)
     * sehingga nilai yang diatur admin tidak terbaca oleh komputasi jatuh tempo PPPoE/Hotspot/Invoice.
     */
    public function up(): void
    {
        $canonical = 'billing.due_days';
        $aliases = ['invoice_due_days', 'billing.invoice_due_days'];

        $canonicalExists = DB::table('settings')->where('key', $canonical)->exists();

        foreach ($aliases as $alias) {
            $row = DB::table('settings')->where('key', $alias)->first();
            if (! $row) {
                continue;
            }

            if ($canonicalExists) {
                // Kanonik sudah ada -> cukup buang duplikat lama agar tidak ada dua sumber.
                DB::table('settings')->where('key', $alias)->delete();
            } else {
                DB::table('settings')->where('key', $alias)->update(['key' => $canonical]);
                $canonicalExists = true;
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('settings')
            ->where('key', 'billing.due_days')
            ->update(['key' => 'invoice_due_days']);
    }
};
