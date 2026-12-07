<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * GenieACS _id values ({OUI}-{ProductClass}-{Serial}) routinely exceed 36 chars
     * (e.g. DISCOVERYSERVICE-DISCOVERYSERVICE-apdwBIcgrg = 41 chars), causing SQLSTATE[22001]
     * on MySQL CHAR(36) uuid columns.
     */
    public function up(): void
    {
        if (Schema::hasTable('acs_devices') && Schema::hasColumn('acs_devices', 'uuid')) {
            Schema::table('acs_devices', function (Blueprint $table) {
                $table->string('uuid', 191)->change();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Keep widened column on rollback to avoid truncating existing GenieACS device IDs.
    }
};
