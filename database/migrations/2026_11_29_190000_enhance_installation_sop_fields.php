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
        // 1. Kolom operasional SOP PSB pada tabel installations
        Schema::table('installations', function (Blueprint $table) {
            if (!Schema::hasColumn('installations', 'odp_id')) {
                $table->unsignedBigInteger('odp_id')->nullable()->after('pop_id')->index();
            }
            if (!Schema::hasColumn('installations', 'odp_port')) {
                $table->unsignedInteger('odp_port')->nullable()->after('odp_id');
            }
            if (!Schema::hasColumn('installations', 'dropcore_length_meters')) {
                $table->double('dropcore_length_meters', 8, 2)->nullable()->after('optical_power');
            }
            if (!Schema::hasColumn('installations', 'rejection_reason')) {
                $table->text('rejection_reason')->nullable()->after('notes');
            }
            if (!Schema::hasColumn('installations', 'acknowledged_at')) {
                $table->timestamp('acknowledged_at')->nullable()->after('completed_at');
            }
            if (!Schema::hasColumn('installations', 'acknowledged_by')) {
                $table->unsignedBigInteger('acknowledged_by')->nullable()->after('acknowledged_at');
            }
        });

        // 2. Kolom koordinat langsung pada tabel work_orders untuk geolokasi SPK instan
        Schema::table('work_orders', function (Blueprint $table) {
            if (!Schema::hasColumn('work_orders', 'latitude')) {
                $table->decimal('latitude', 10, 8)->nullable()->after('optical_tx_power');
            }
            if (!Schema::hasColumn('work_orders', 'longitude')) {
                $table->decimal('longitude', 11, 8)->nullable()->after('latitude');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('installations', function (Blueprint $table) {
            $cols = ['odp_id', 'odp_port', 'dropcore_length_meters', 'rejection_reason', 'acknowledged_at', 'acknowledged_by'];
            foreach ($cols as $col) {
                if (Schema::hasColumn('installations', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('work_orders', function (Blueprint $table) {
            $cols = ['latitude', 'longitude'];
            foreach ($cols as $col) {
                if (Schema::hasColumn('work_orders', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
