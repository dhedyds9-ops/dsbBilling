<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('sales_commission_payouts')) {
            Schema::create('sales_commission_payouts', function (Blueprint $table) {
                $table->id();
                $table->string('code')->unique();
                $table->foreignId('sales_id')->constrained('users')->cascadeOnDelete();
                $table->decimal('total_amount', 15, 2)->default(0);
                $table->unsignedInteger('entry_count')->default(0);
                $table->date('payout_date')->index();
                $table->string('method')->default('cash');
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['sales_id', 'payout_date'], 'scp_sales_date_idx');
            });
        }

        if (!Schema::hasTable('sales_commission_entries')) {
            Schema::create('sales_commission_entries', function (Blueprint $table) {
                $table->id();
                $table->foreignId('sales_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
                $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
                $table->foreignId('payout_id')->nullable()->constrained('sales_commission_payouts')->nullOnDelete();
                $table->date('entry_date')->index();
                $table->string('description');
                $table->decimal('base_amount', 15, 2)->default(0);
                $table->decimal('percent', 8, 4)->default(0);
                $table->decimal('amount', 15, 2)->default(0);
                $table->string('status')->default('unpaid')->index();
                $table->string('source_type')->default('auto_invoice');
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                // Idempotensi akrual: satu invoice hanya menghasilkan satu entri komisi.
                $table->unique('invoice_id');
                $table->index(['sales_id', 'status'], 'sce_sales_status_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_commission_entries');
        Schema::dropIfExists('sales_commission_payouts');
    }
};
