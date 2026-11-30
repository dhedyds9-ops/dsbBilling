<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Non-destructive: Add unified field service and branch isolation columns across inventory tables.
     */
    public function up(): void
    {
        // 1. Assets table: link to WorkOrder, Customer, and Branch
        if (Schema::hasTable('assets')) {
            Schema::table('assets', function (Blueprint $table) {
                if (!Schema::hasColumn('assets', 'branch_id')) {
                    $table->unsignedBigInteger('branch_id')->nullable()->index()->after('id');
                }
                if (!Schema::hasColumn('assets', 'work_order_id')) {
                    $table->unsignedBigInteger('work_order_id')->nullable()->index()->after('installation_id');
                }
                if (!Schema::hasColumn('assets', 'customer_id')) {
                    $table->unsignedBigInteger('customer_id')->nullable()->index()->after('assigned_to_id');
                }
            });
        }

        // 2. Inventory Custodies: link to WorkOrder and receipt acknowledgment
        if (Schema::hasTable('inventory_custodies')) {
            Schema::table('inventory_custodies', function (Blueprint $table) {
                if (!Schema::hasColumn('inventory_custodies', 'work_order_id')) {
                    $table->unsignedBigInteger('work_order_id')->nullable()->index()->after('ticket_id');
                }
                if (!Schema::hasColumn('inventory_custodies', 'acknowledged_at')) {
                    $table->timestamp('acknowledged_at')->nullable()->after('returned_quantity');
                }
                if (!Schema::hasColumn('inventory_custodies', 'acknowledged_by')) {
                    $table->unsignedBigInteger('acknowledged_by')->nullable()->after('acknowledged_at');
                }
            });
        }

        // 3. Inventory Requisitions: link to WorkOrder
        if (Schema::hasTable('inventory_requisitions')) {
            Schema::table('inventory_requisitions', function (Blueprint $table) {
                if (!Schema::hasColumn('inventory_requisitions', 'work_order_id')) {
                    $table->unsignedBigInteger('work_order_id')->nullable()->index()->after('ticket_id');
                }
            });
        }

        // 4. Inventory Dispatches: link to WorkOrder
        if (Schema::hasTable('inventory_dispatches')) {
            Schema::table('inventory_dispatches', function (Blueprint $table) {
                if (!Schema::hasColumn('inventory_dispatches', 'work_order_id')) {
                    $table->unsignedBigInteger('work_order_id')->nullable()->index()->after('ticket_id');
                }
            });
        }

        // 5. Inventory Returns: link to WorkOrder
        if (Schema::hasTable('inventory_returns')) {
            Schema::table('inventory_returns', function (Blueprint $table) {
                if (!Schema::hasColumn('inventory_returns', 'work_order_id')) {
                    $table->unsignedBigInteger('work_order_id')->nullable()->index()->after('warehouse_id');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('assets')) {
            Schema::table('assets', function (Blueprint $table) {
                $cols = array_filter(['branch_id', 'work_order_id', 'customer_id'], fn($c) => Schema::hasColumn('assets', $c));
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('inventory_custodies')) {
            Schema::table('inventory_custodies', function (Blueprint $table) {
                $cols = array_filter(['work_order_id', 'acknowledged_at', 'acknowledged_by'], fn($c) => Schema::hasColumn('inventory_custodies', $c));
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('inventory_requisitions')) {
            Schema::table('inventory_requisitions', function (Blueprint $table) {
                if (Schema::hasColumn('inventory_requisitions', 'work_order_id')) {
                    $table->dropColumn('work_order_id');
                }
            });
        }

        if (Schema::hasTable('inventory_dispatches')) {
            Schema::table('inventory_dispatches', function (Blueprint $table) {
                if (Schema::hasColumn('inventory_dispatches', 'work_order_id')) {
                    $table->dropColumn('work_order_id');
                }
            });
        }

        if (Schema::hasTable('inventory_returns')) {
            Schema::table('inventory_returns', function (Blueprint $table) {
                if (Schema::hasColumn('inventory_returns', 'work_order_id')) {
                    $table->dropColumn('work_order_id');
                }
            });
        }
    }
};
