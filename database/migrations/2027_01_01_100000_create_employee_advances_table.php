<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel employee_advances — Kasbon / Pinjaman Karyawan.
 *
 * Aditif murni. Mengikat pengajuan, approval, pencairan, dan pelunasan kasbon
 * ke dalam satu entitas SSOT. Semua mutasi field turunan (outstanding_amount,
 * paid_installments, status) dikelola oleh App\Services\Workforce\EmployeeAdvanceService.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_advances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('code')->unique();                                  // KSB-202701-0001
            $table->decimal('principal_amount', 15, 2);                        // pokok pinjaman
            $table->decimal('installment_amount', 15, 2)->nullable();          // cicilan per periode
            $table->unsignedInteger('total_installments')->default(1);
            $table->unsignedInteger('paid_installments')->default(0);
            $table->decimal('outstanding_amount', 15, 2)->default(0);          // sisa (dikelola service)
            $table->date('request_date');
            $table->text('reason')->nullable();
            $table->string('status')->default('pending');                      // Src\Domain\Workforce\Enums\AdvanceStatus
            $table->string('method')->nullable();                              // cash | transfer
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('disbursed_at')->nullable();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('reseller_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['employee_id', 'status']);
            $table->index(['branch_id', 'status']);
            $table->index(['reseller_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_advances');
    }
};
