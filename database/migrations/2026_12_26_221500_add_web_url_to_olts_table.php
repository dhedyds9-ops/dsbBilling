<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('olts') && !Schema::hasColumn('olts', 'web_url')) {
            Schema::table('olts', function (Blueprint $table) {
                $table->string('web_url', 255)->nullable()->after('ip_address');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('olts') && Schema::hasColumn('olts', 'web_url')) {
            Schema::table('olts', function (Blueprint $table) {
                $table->dropColumn('web_url');
            });
        }
    }
};
