<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('route_stops', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('delivery_request_id');
            $table->unsignedInteger('sequence');
            $table->uuid('location_id');
            $table->string('stop_type'); // PICKUP | DROP
            $table->decimal('mile_estimate', 8, 2)->nullable();
            $table->timestamps();

            $table->unique(['delivery_request_id', 'sequence']);
            $table->foreign('delivery_request_id')->references('id')->on('delivery_requests')->cascadeOnDelete();
            $table->foreign('location_id')->references('id')->on('locations')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('route_stops');
    }
};
