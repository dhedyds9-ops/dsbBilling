<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Non-destructive: Menambahkan kolom bukti foto serah terima pada tabel inventaris.
     */
    public function up(): void
    {
        // 1. Dispatches: foto bukti penyerahan barang oleh Admin Gudang
        if (Schema::hasTable('inventory_dispatches')) {
            Schema::table('inventory_dispatches', function (Blueprint $table) {
                if (!Schema::hasColumn('inventory_dispatches', 'pickup_photo_path')) {
                    $table->string('pickup_photo_path')->nullable()->after('notes');
                }
            });
        }

        // 2. Custody Transfers: foto serah terima (Reseller -> Teknisi) dan foto konfirmasi terima
        if (Schema::hasTable('inventory_custody_transfers')) {
            Schema::table('inventory_custody_transfers', function (Blueprint $table) {
                if (!Schema::hasColumn('inventory_custody_transfers', 'handover_photo_path')) {
                    $table->string('handover_photo_path')->nullable()->after('notes');
                }
                if (!Schema::hasColumn('inventory_custody_transfers', 'receipt_photo_path')) {
                    $table->string('receipt_photo_path')->nullable()->after('handover_photo_path');
                }
            });
        }

        // 3. Usages: foto bukti pemakaian material di lapangan
        if (Schema::hasTable('inventory_usages')) {
            Schema::table('inventory_usages', function (Blueprint $table) {
                if (!Schema::hasColumn('inventory_usages', 'proof_photo_path')) {
                    $table->string('proof_photo_path')->nullable()->after('notes');
                }
            });
        }

        // 4. Returns: foto bukti pengembalian dan foto hasil QC
        if (Schema::hasTable('inventory_returns')) {
            Schema::table('inventory_returns', function (Blueprint $table) {
                if (!Schema::hasColumn('inventory_returns', 'pickup_photo_path')) {
                    $table->string('pickup_photo_path')->nullable()->after('notes');
                }
                if (!Schema::hasColumn('inventory_returns', 'qc_photo_path')) {
                    $table->string('qc_photo_path')->nullable()->after('pickup_photo_path');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('inventory_dispatches')) {
            Schema::table('inventory_dispatches', function (Blueprint $table) {
                if (Schema::hasColumn('inventory_dispatches', 'pickup_photo_path')) {
                    $table->dropColumn('pickup_photo_path');
                }
            });
        }

        if (Schema::hasTable('inventory_custody_transfers')) {
            Schema::table('inventory_custody_transfers', function (Blueprint $table) {
                $cols = array_filter(['handover_photo_path', 'receipt_photo_path'], fn ($c) => Schema::hasColumn('inventory_custody_transfers', $c));
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('inventory_usages')) {
            Schema::table('inventory_usages', function (Blueprint $table) {
                if (Schema::hasColumn('inventory_usages', 'proof_photo_path')) {
                    $table->dropColumn('proof_photo_path');
                }
            });
        }

        if (Schema::hasTable('inventory_returns')) {
            Schema::table('inventory_returns', function (Blueprint $table) {
                $cols = array_filter(['pickup_photo_path', 'qc_photo_path'], fn ($c) => Schema::hasColumn('inventory_returns', $c));
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
