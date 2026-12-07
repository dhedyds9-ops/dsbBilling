<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'commission_percent')) {
            Schema::table('users', function (Blueprint $table) {
                $table->decimal('commission_percent', 5, 2)->nullable()->default(null)->after('balance');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'commission_percent')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('commission_percent');
            });
        }
    }
};
