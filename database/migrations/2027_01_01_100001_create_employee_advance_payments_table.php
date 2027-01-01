<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel employee_advance_payments — Riwayat cicilan / pelunasan kasbon.
 *
 * Satu baris = satu pelunasan (potong gaji atau tunai/transfer).
 * unique(payroll_id) mencegah double-deduct saat slip gaji ditandai lunas berulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_advance_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_advance_id')->constrained('employee_advances')->cascadeOnDelete();
            $table->foreignId('payroll_id')->nullable()->constrained('payrolls')->nullOnDelete();
            $table->unsignedInteger('installment_no');
            $table->decimal('amount', 15, 2);
            $table->string('method');                                          // payroll_deduction | cash | transfer
            $table->date('paid_at');
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['employee_advance_id', 'installment_no']);
            $table->unique(['payroll_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_advance_payments');
    }
};
