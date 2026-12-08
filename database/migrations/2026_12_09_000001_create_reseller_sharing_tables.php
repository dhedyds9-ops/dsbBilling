<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('reseller_sharing_periods')) {
            Schema::create('reseller_sharing_periods', function (Blueprint $table) {
                $table->id();
                $table->string('code')->unique();
                $table->string('title');
                $table->date('start_date')->index();
                $table->date('end_date')->index();
                $table->string('allocation_mode')->default('proportional');
                $table->string('revenue_basis')->default('net_setoran');
                $table->decimal('total_member_revenue', 15, 2)->default(0);
                $table->decimal('total_voucher_revenue', 15, 2)->default(0);
                $table->decimal('total_revenue', 15, 2)->default(0);
                $table->decimal('total_expense', 15, 2)->default(0);
                $table->decimal('total_net', 15, 2)->default(0);
                $table->json('settings_snapshot')->nullable();
                $table->string('status')->default('draft')->index();
                $table->foreignId('locked_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('locked_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->text('notes')->nullable();
                $table->softDeletes();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('reseller_sharing_lines')) {
            Schema::create('reseller_sharing_lines', function (Blueprint $table) {
                $table->id();
                $table->foreignId('period_id')->constrained('reseller_sharing_periods')->onDelete('cascade');
                $table->foreignId('reseller_id')->constrained('users')->onDelete('cascade');
                $table->string('reseller_name');
                $table->decimal('member_revenue', 15, 2)->default(0);
                $table->decimal('voucher_revenue', 15, 2)->default(0);
                $table->decimal('total_revenue', 15, 2)->default(0);
                $table->decimal('share_percent', 8, 4)->default(0);
                $table->decimal('expense_share', 15, 2)->default(0);
                $table->decimal('net_amount', 15, 2)->default(0);
                $table->timestamps();

                $table->index(['period_id', 'reseller_id']);
            });
        }

        if (!Schema::hasTable('reseller_sharing_expenses')) {
            Schema::create('reseller_sharing_expenses', function (Blueprint $table) {
                $table->id();
                $table->foreignId('period_id')->nullable()->constrained('reseller_sharing_periods')->onDelete('cascade');
                $table->date('range_start_date')->nullable()->index();
                $table->date('range_end_date')->nullable()->index();
                $table->string('category');
                $table->date('expense_date')->nullable();
                $table->decimal('amount', 15, 2)->default(0);
                $table->string('notes')->nullable();
                $table->string('source_type')->default('manual');
                $table->unsignedBigInteger('source_expense_id')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['range_start_date', 'range_end_date', 'period_id'], 'rse_range_period_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reseller_sharing_expenses');
        Schema::dropIfExists('reseller_sharing_lines');
        Schema::dropIfExists('reseller_sharing_periods');
    }
};
