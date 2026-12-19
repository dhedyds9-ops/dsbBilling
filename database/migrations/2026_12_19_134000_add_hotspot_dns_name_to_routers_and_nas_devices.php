<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('routers') && !Schema::hasColumn('routers', 'hotspot_dns_name')) {
            Schema::table('routers', function (Blueprint $table) {
                $table->string('hotspot_dns_name', 150)->nullable()->after('hostname');
            });
        }

        if (Schema::hasTable('nas_devices') && !Schema::hasColumn('nas_devices', 'hotspot_dns_name')) {
            Schema::table('nas_devices', function (Blueprint $table) {
                $table->string('hotspot_dns_name', 150)->nullable()->after('ip_address');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('routers') && Schema::hasColumn('routers', 'hotspot_dns_name')) {
            Schema::table('routers', function (Blueprint $table) {
                $table->dropColumn('hotspot_dns_name');
            });
        }

        if (Schema::hasTable('nas_devices') && Schema::hasColumn('nas_devices', 'hotspot_dns_name')) {
            Schema::table('nas_devices', function (Blueprint $table) {
                $table->dropColumn('hotspot_dns_name');
            });
        }
    }
};
