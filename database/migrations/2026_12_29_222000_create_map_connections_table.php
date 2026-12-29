<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('map_connections')) {
            return;
        }

        Schema::create('map_connections', function (Blueprint $table) {
            $table->id();
            $table->string('from_type', 40);
            $table->string('from_id', 64);
            $table->string('to_type', 40);
            $table->string('to_id', 64);
            $table->json('waypoints')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable()->index();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->unique(['from_type', 'from_id', 'to_type', 'to_id'], 'map_connections_edge_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('map_connections');
    }
};
