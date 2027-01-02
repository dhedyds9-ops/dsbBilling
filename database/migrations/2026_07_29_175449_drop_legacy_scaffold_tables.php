<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::disableForeignKeyConstraints();

        $tables = [
            // 'members', // Renamed to 'customers' (2026_10_05_190852), still in use
            // 'member_incomes',       // Still in use by App\Models\Finance\MemberIncome
            // 'income_categories',    // Still in use by App\Models\Master\IncomeCategory
            // 'expense_categories',   // Still in use by App\Models\Master\ExpenseCategory
            // 'cash_accounts',        // Still in use by App\Models\Finance\CashAccount
            // 'cash_transactions',    // Still in use by App\Models\Finance\CashTransaction
            'expense_sharings',
            'revenue_sharings',
            // 'internet_packages', // Still in use by InternetPackage model
        ];

        foreach ($tables as $table) {
            Schema::dropIfExists($table);
        }

        Schema::enableForeignKeyConstraints();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // One-way migration. We don't restore the legacy tables.
    }
};
