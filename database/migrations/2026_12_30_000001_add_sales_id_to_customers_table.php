<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('customers', 'sales_id')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->foreignId('sales_id')
                    ->nullable()
                    ->after('reseller_id')
                    ->constrained('users')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('customers', 'sales_id')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->dropForeign(['sales_id']);
                $table->dropColumn('sales_id');
            });
        }
    }
};
