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
        // 1. Enhance support_maintenances with standard maintenance SOP fields
        if (Schema::hasTable('support_maintenances')) {
            Schema::table('support_maintenances', function (Blueprint $table) {
                if (!Schema::hasColumn('support_maintenances', 'asset_id')) {
                    $table->unsignedBigInteger('asset_id')->nullable()->after('branch_id')->index();
                }
                if (!Schema::hasColumn('support_maintenances', 'device_id')) {
                    $table->unsignedBigInteger('device_id')->nullable()->after('device_type')->index();
                }
                if (!Schema::hasColumn('support_maintenances', 'is_recurring')) {
                    $table->boolean('is_recurring')->default(false)->after('scheduled_time');
                }
                if (!Schema::hasColumn('support_maintenances', 'recurrence_interval_days')) {
                    $table->integer('recurrence_interval_days')->nullable()->after('is_recurring');
                }
                if (!Schema::hasColumn('support_maintenances', 'recurrence_period')) {
                    $table->string('recurrence_period', 50)->nullable()->after('recurrence_interval_days');
                }
                if (!Schema::hasColumn('support_maintenances', 'last_recurring_run_at')) {
                    $table->dateTime('last_recurring_run_at')->nullable()->after('recurrence_period');
                }
                if (!Schema::hasColumn('support_maintenances', 'next_scheduled_date')) {
                    $table->date('next_scheduled_date')->nullable()->after('last_recurring_run_at');
                }
                if (!Schema::hasColumn('support_maintenances', 'parent_maintenance_id')) {
                    $table->unsignedBigInteger('parent_maintenance_id')->nullable()->after('next_scheduled_date')->index();
                }
                if (!Schema::hasColumn('support_maintenances', 'checklist')) {
                    $table->json('checklist')->nullable()->after('notes');
                }
                if (!Schema::hasColumn('support_maintenances', 'checklist_results')) {
                    $table->json('checklist_results')->nullable()->after('checklist');
                }
                if (!Schema::hasColumn('support_maintenances', 'measurements')) {
                    $table->json('measurements')->nullable()->after('checklist_results');
                }
                if (!Schema::hasColumn('support_maintenances', 'inspection_result')) {
                    $table->string('inspection_result', 50)->nullable()->after('measurements'); // pass, warning, fail, needs_action
                }
                if (!Schema::hasColumn('support_maintenances', 'has_critical_issue')) {
                    $table->boolean('has_critical_issue')->default(false)->after('inspection_result');
                }
                if (!Schema::hasColumn('support_maintenances', 'corrective_ticket_id')) {
                    $table->unsignedBigInteger('corrective_ticket_id')->nullable()->after('has_critical_issue')->index();
                }
                if (!Schema::hasColumn('support_maintenances', 'corrective_work_order_id')) {
                    $table->unsignedBigInteger('corrective_work_order_id')->nullable()->after('corrective_ticket_id')->index();
                }
                if (!Schema::hasColumn('support_maintenances', 'recommendations')) {
                    $table->text('recommendations')->nullable()->after('corrective_work_order_id');
                }
                if (!Schema::hasColumn('support_maintenances', 'latitude')) {
                    $table->decimal('latitude', 10, 8)->nullable()->after('location_name');
                }
                if (!Schema::hasColumn('support_maintenances', 'longitude')) {
                    $table->decimal('longitude', 11, 8)->nullable()->after('latitude');
                }
                if (!Schema::hasColumn('support_maintenances', 'before_photos')) {
                    $table->json('before_photos')->nullable()->after('recommendations');
                }
                if (!Schema::hasColumn('support_maintenances', 'after_photos')) {
                    $table->json('after_photos')->nullable()->after('before_photos');
                }
                if (!Schema::hasColumn('support_maintenances', 'rejection_reason')) {
                    $table->text('rejection_reason')->nullable()->after('after_photos');
                }
                if (!Schema::hasColumn('support_maintenances', 'acknowledged_at')) {
                    $table->timestamp('acknowledged_at')->nullable()->after('rejection_reason');
                }
                if (!Schema::hasColumn('support_maintenances', 'acknowledged_by')) {
                    $table->unsignedBigInteger('acknowledged_by')->nullable()->after('acknowledged_at')->index();
                }
            });
        }

        // 2. Enhance work_orders with maintenance checklist & inspection fields
        if (Schema::hasTable('work_orders')) {
            Schema::table('work_orders', function (Blueprint $table) {
                if (!Schema::hasColumn('work_orders', 'checklist')) {
                    $table->json('checklist')->nullable()->after('notes');
                }
                if (!Schema::hasColumn('work_orders', 'checklist_results')) {
                    $table->json('checklist_results')->nullable()->after('checklist');
                }
                if (!Schema::hasColumn('work_orders', 'measurements')) {
                    $table->json('measurements')->nullable()->after('checklist_results');
                }
                if (!Schema::hasColumn('work_orders', 'inspection_result')) {
                    $table->string('inspection_result', 50)->nullable()->after('measurements');
                }
                if (!Schema::hasColumn('work_orders', 'has_critical_issue')) {
                    $table->boolean('has_critical_issue')->default(false)->after('inspection_result');
                }
                if (!Schema::hasColumn('work_orders', 'corrective_ticket_id')) {
                    $table->unsignedBigInteger('corrective_ticket_id')->nullable()->after('has_critical_issue')->index();
                }
                if (!Schema::hasColumn('work_orders', 'corrective_work_order_id')) {
                    $table->unsignedBigInteger('corrective_work_order_id')->nullable()->after('corrective_ticket_id')->index();
                }
                if (!Schema::hasColumn('work_orders', 'recommendations')) {
                    $table->text('recommendations')->nullable()->after('corrective_work_order_id');
                }
                if (!Schema::hasColumn('work_orders', 'before_photos')) {
                    $table->json('before_photos')->nullable()->after('evidence_photos');
                }
                if (!Schema::hasColumn('work_orders', 'after_photos')) {
                    $table->json('after_photos')->nullable()->after('before_photos');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('support_maintenances')) {
            Schema::table('support_maintenances', function (Blueprint $table) {
                $columns = [
                    'asset_id',
                    'device_id',
                    'is_recurring',
                    'recurrence_interval_days',
                    'recurrence_period',
                    'last_recurring_run_at',
                    'next_scheduled_date',
                    'parent_maintenance_id',
                    'checklist',
                    'checklist_results',
                    'measurements',
                    'inspection_result',
                    'has_critical_issue',
                    'corrective_ticket_id',
                    'corrective_work_order_id',
                    'recommendations',
                    'latitude',
                    'longitude',
                    'before_photos',
                    'after_photos',
                    'rejection_reason',
                    'acknowledged_at',
                    'acknowledged_by',
                ];
                foreach ($columns as $column) {
                    if (Schema::hasColumn('support_maintenances', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        if (Schema::hasTable('work_orders')) {
            Schema::table('work_orders', function (Blueprint $table) {
                $columns = [
                    'checklist',
                    'checklist_results',
                    'measurements',
                    'inspection_result',
                    'has_critical_issue',
                    'corrective_ticket_id',
                    'corrective_work_order_id',
                    'recommendations',
                    'before_photos',
                    'after_photos',
                ];
                foreach ($columns as $column) {
                    if (Schema::hasColumn('work_orders', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
