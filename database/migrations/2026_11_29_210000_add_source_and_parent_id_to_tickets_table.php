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
        if (Schema::hasTable('tickets')) {
            Schema::table('tickets', function (Blueprint $table) {
                if (!Schema::hasColumn('tickets', 'source')) {
                    $table->string('source', 50)->nullable()->after('category')->index();
                }
                if (!Schema::hasColumn('tickets', 'parent_id')) {
                    $table->unsignedBigInteger('parent_id')->nullable()->after('source')->index();
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('tickets')) {
            Schema::table('tickets', function (Blueprint $table) {
                if (Schema::hasColumn('tickets', 'parent_id')) {
                    $table->dropColumn('parent_id');
                }
                if (Schema::hasColumn('tickets', 'source')) {
                    $table->dropColumn('source');
                }
            });
        }
    }
};
