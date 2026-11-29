<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Non-destructive enhancements for Unified Field Service Lifecycle, Material Custody, and Auto-Close.
     */
    public function up(): void
    {
        // 1. work_orders enhancements
        if (Schema::hasTable('work_orders')) {
            Schema::table('work_orders', function (Blueprint $table) {
                if (!Schema::hasColumn('work_orders', 'auto_close_status')) {
                    $table->string('auto_close_status', 40)->nullable()->after('sla_status')->index();
                }
                if (!Schema::hasColumn('work_orders', 'auto_close_notes')) {
                    $table->text('auto_close_notes')->nullable()->after('auto_close_status');
                }
                if (!Schema::hasColumn('work_orders', 'auto_close_evaluated_at')) {
                    $table->timestamp('auto_close_evaluated_at')->nullable()->after('auto_close_notes');
                }
                if (!Schema::hasColumn('work_orders', 'idempotency_key')) {
                    $table->string('idempotency_key', 100)->nullable()->after('uuid')->index();
                }
            });
        }

        // 2. inventory_usages enhancements
        if (Schema::hasTable('inventory_usages')) {
            Schema::table('inventory_usages', function (Blueprint $table) {
                if (!Schema::hasColumn('inventory_usages', 'work_order_id')) {
                    $table->unsignedBigInteger('work_order_id')->nullable()->after('ticket_id')->index();
                }
            });
        }

        // 3. material_usages enhancements
        if (Schema::hasTable('material_usages')) {
            Schema::table('material_usages', function (Blueprint $table) {
                if (!Schema::hasColumn('material_usages', 'inventory_usage_id')) {
                    $table->unsignedBigInteger('inventory_usage_id')->nullable()->after('work_order_id')->index();
                }
                if (!Schema::hasColumn('material_usages', 'custody_id')) {
                    $table->unsignedBigInteger('custody_id')->nullable()->after('inventory_usage_id')->index();
                }
                if (!Schema::hasColumn('material_usages', 'ticket_id')) {
                    $table->unsignedBigInteger('ticket_id')->nullable()->after('installation_id')->index();
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('work_orders')) {
            Schema::table('work_orders', function (Blueprint $table) {
                $columns = ['auto_close_status', 'auto_close_notes', 'auto_close_evaluated_at', 'idempotency_key'];
                foreach ($columns as $column) {
                    if (Schema::hasColumn('work_orders', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        if (Schema::hasTable('inventory_usages')) {
            Schema::table('inventory_usages', function (Blueprint $table) {
                if (Schema::hasColumn('inventory_usages', 'work_order_id')) {
                    $table->dropColumn('work_order_id');
                }
            });
        }

        if (Schema::hasTable('material_usages')) {
            Schema::table('material_usages', function (Blueprint $table) {
                $columns = ['inventory_usage_id', 'custody_id', 'ticket_id'];
                foreach ($columns as $column) {
                    if (Schema::hasColumn('material_usages', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
