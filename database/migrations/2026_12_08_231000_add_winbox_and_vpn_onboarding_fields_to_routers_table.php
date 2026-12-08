<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('routers', function (Blueprint $table) {
            if (!Schema::hasColumn('routers', 'hostname')) {
                $table->string('hostname', 150)->nullable()->after('name');
            }
            if (!Schema::hasColumn('routers', 'winbox_port')) {
                $table->integer('winbox_port')->nullable()->default(8291)->after('api_port');
            }
            if (!Schema::hasColumn('routers', 'connection_mode')) {
                $table->string('connection_mode', 20)->default('manual')->after('status');
            }
            if (!Schema::hasColumn('routers', 'vpn_protocol')) {
                $table->string('vpn_protocol', 20)->nullable()->after('vpn_ip');
            }
            if (!Schema::hasColumn('routers', 'vpn_username')) {
                $table->string('vpn_username', 100)->nullable()->after('vpn_protocol');
            }
            if (!Schema::hasColumn('routers', 'vpn_password')) {
                $table->string('vpn_password', 100)->nullable()->after('vpn_username');
            }
            if (!Schema::hasColumn('routers', 'provisioned_at')) {
                $table->timestamp('provisioned_at')->nullable()->after('last_seen_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('routers', function (Blueprint $table) {
            $drop = array_filter([
                Schema::hasColumn('routers', 'hostname') ? 'hostname' : null,
                Schema::hasColumn('routers', 'winbox_port') ? 'winbox_port' : null,
                Schema::hasColumn('routers', 'connection_mode') ? 'connection_mode' : null,
                Schema::hasColumn('routers', 'vpn_protocol') ? 'vpn_protocol' : null,
                Schema::hasColumn('routers', 'vpn_username') ? 'vpn_username' : null,
                Schema::hasColumn('routers', 'vpn_password') ? 'vpn_password' : null,
                Schema::hasColumn('routers', 'provisioned_at') ? 'provisioned_at' : null,
            ]);
            if (!empty($drop)) {
                $table->dropColumn($drop);
            }
        });
    }
};
