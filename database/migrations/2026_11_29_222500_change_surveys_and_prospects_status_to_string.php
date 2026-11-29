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
        if (Schema::hasTable('surveys')) {
            Schema::table('surveys', function (Blueprint $table) {
                $table->string('status', 30)->default('scheduled')->change();
            });
        }

        if (Schema::hasTable('prospects')) {
            Schema::table('prospects', function (Blueprint $table) {
                $table->string('status', 30)->default('new')->change();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('surveys')) {
            Schema::table('surveys', function (Blueprint $table) {
                $table->string('status', 30)->default('scheduled')->change();
            });
        }

        if (Schema::hasTable('prospects')) {
            Schema::table('prospects', function (Blueprint $table) {
                $table->string('status', 30)->default('new')->change();
            });
        }
    }
};
