<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('reseller_sharing_lines')) {
            Schema::table('reseller_sharing_lines', function (Blueprint $table) {
                $table->unsignedBigInteger('reseller_id')->nullable()->change();
                if (!Schema::hasColumn('reseller_sharing_lines', 'line_type')) {
                    $table->string('line_type')->default('reseller')->after('period_id');
                }
                if (!Schema::hasColumn('reseller_sharing_lines', 'destination_label')) {
                    $table->string('destination_label')->nullable()->after('net_amount');
                }
            });
        }

        if (Schema::hasTable('reseller_sharing_expenses')) {
            Schema::table('reseller_sharing_expenses', function (Blueprint $table) {
                if (!Schema::hasColumn('reseller_sharing_expenses', 'expense_role')) {
                    $table->string('expense_role')->default('general')->after('category');
                }
                if (!Schema::hasColumn('reseller_sharing_expenses', 'source_ref_id')) {
                    $table->unsignedBigInteger('source_ref_id')->nullable()->after('source_expense_id');
                }
            });
        }

        if (!Schema::hasTable('reseller_sharing_ledger_entries')) {
            Schema::create('reseller_sharing_ledger_entries', function (Blueprint $table) {
                $table->id();
                $table->string('ledger_type')->index(); // monthly_cash | office_income
                $table->foreignId('period_id')->nullable()->constrained('reseller_sharing_periods')->onDelete('cascade');
                $table->string('entry_type'); // income | expense
                $table->date('entry_date')->nullable()->index();
                $table->string('period_label')->nullable();
                $table->string('description');
                $table->decimal('amount', 15, 2)->default(0);
                $table->string('source_type')->default('manual'); // auto_period | manual
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['ledger_type', 'entry_date'], 'rsle_type_date_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reseller_sharing_ledger_entries');

        if (Schema::hasTable('reseller_sharing_expenses')) {
            Schema::table('reseller_sharing_expenses', function (Blueprint $table) {
                if (Schema::hasColumn('reseller_sharing_expenses', 'source_ref_id')) {
                    $table->dropColumn('source_ref_id');
                }
                if (Schema::hasColumn('reseller_sharing_expenses', 'expense_role')) {
                    $table->dropColumn('expense_role');
                }
            });
        }

        if (Schema::hasTable('reseller_sharing_lines')) {
            Schema::table('reseller_sharing_lines', function (Blueprint $table) {
                if (Schema::hasColumn('reseller_sharing_lines', 'destination_label')) {
                    $table->dropColumn('destination_label');
                }
                if (Schema::hasColumn('reseller_sharing_lines', 'line_type')) {
                    $table->dropColumn('line_type');
                }
            });
        }
    }
};
