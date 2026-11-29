<?php

declare(strict_types=1);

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
        // 1. Tambah field SOP Tiket Gangguan ke tabel tickets
        if (Schema::hasTable('tickets')) {
            Schema::table('tickets', function (Blueprint $table) {
                if (!Schema::hasColumn('tickets', 'root_cause')) {
                    $table->string('root_cause', 100)->nullable()->index()->after('category');
                }
                if (!Schema::hasColumn('tickets', 'resolution_code')) {
                    $table->string('resolution_code', 100)->nullable()->index()->after('root_cause');
                }
                if (!Schema::hasColumn('tickets', 'is_mass_outage')) {
                    $table->boolean('is_mass_outage')->default(false)->index()->after('priority');
                }
                if (!Schema::hasColumn('tickets', 'affected_odp_id')) {
                    $table->unsignedBigInteger('affected_odp_id')->nullable()->index()->after('is_mass_outage');
                }
                if (!Schema::hasColumn('tickets', 'affected_onu_count')) {
                    $table->integer('affected_onu_count')->nullable()->after('affected_odp_id');
                }
                if (!Schema::hasColumn('tickets', 'preliminary_diagnosis')) {
                    $table->text('preliminary_diagnosis')->nullable()->after('description');
                }
                if (!Schema::hasColumn('tickets', 'remote_troubleshoot_result')) {
                    $table->text('remote_troubleshoot_result')->nullable()->after('preliminary_diagnosis');
                }
                if (!Schema::hasColumn('tickets', 'rejection_reason')) {
                    $table->text('rejection_reason')->nullable()->after('resolution_notes');
                }
                if (!Schema::hasColumn('tickets', 'acknowledged_at')) {
                    $table->timestamp('acknowledged_at')->nullable()->after('rejection_reason');
                }
                if (!Schema::hasColumn('tickets', 'acknowledged_by')) {
                    $table->unsignedBigInteger('acknowledged_by')->nullable()->index()->after('acknowledged_at');
                }
            });
        }

        // 2. Tambah field SOP ke tabel work_orders agar selaras dengan tiket
        if (Schema::hasTable('work_orders')) {
            Schema::table('work_orders', function (Blueprint $table) {
                if (!Schema::hasColumn('work_orders', 'root_cause')) {
                    $table->string('root_cause', 100)->nullable()->index()->after('type');
                }
                if (!Schema::hasColumn('work_orders', 'resolution_code')) {
                    $table->string('resolution_code', 100)->nullable()->index()->after('root_cause');
                }
                if (!Schema::hasColumn('work_orders', 'rejection_reason')) {
                    $table->text('rejection_reason')->nullable()->after('notes');
                }
                if (!Schema::hasColumn('work_orders', 'acknowledged_at')) {
                    $table->timestamp('acknowledged_at')->nullable()->after('rejection_reason');
                }
                if (!Schema::hasColumn('work_orders', 'acknowledged_by')) {
                    $table->unsignedBigInteger('acknowledged_by')->nullable()->index()->after('acknowledged_at');
                }
            });
        }
    }

    /**
     * Reverse the migrations (Non-destructive down).
     */
    public function down(): void
    {
        // Tetap non-destruktif untuk menjaga integritas data produksi.
    }
};
