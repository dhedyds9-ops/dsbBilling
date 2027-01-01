<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tanggal Permohonan (request_date) — tanggal bisnis saat permintaan diajukan,
     * dapat berbeda dari created_at (mis. pencatatan mundur / backdate).
     */
    public function up(): void
    {
        if (Schema::hasTable('inventory_requisitions') && !Schema::hasColumn('inventory_requisitions', 'request_date')) {
            Schema::table('inventory_requisitions', function (Blueprint $table) {
                $table->date('request_date')->nullable()->index()->after('requisition_number');
            });

            // Backfill data lama: gunakan tanggal created_at sebagai tanggal permohonan.
            DB::table('inventory_requisitions')
                ->whereNull('request_date')
                ->update(['request_date' => DB::raw('DATE(created_at)')]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('inventory_requisitions') && Schema::hasColumn('inventory_requisitions', 'request_date')) {
            Schema::table('inventory_requisitions', function (Blueprint $table) {
                $table->dropColumn('request_date');
            });
        }
    }
};
