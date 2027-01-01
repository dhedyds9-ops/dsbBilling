<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom advance_deduction pada payrolls — porsi potongan gaji yang berasal dari kasbon.
 *
 * `deductions` tetap = TOTAL potongan (kompatibilitas slip & pesan WA).
 * `advance_deduction` memisahkan porsi kasbon agar jejak dapat diaudit tanpa
 * mengubah semantik kolom lama.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payrolls', function (Blueprint $table) {
            $table->decimal('advance_deduction', 15, 2)->default(0)->after('deductions');
        });
    }

    public function down(): void
    {
        Schema::table('payrolls', function (Blueprint $table) {
            $table->dropColumn('advance_deduction');
        });
    }
};
