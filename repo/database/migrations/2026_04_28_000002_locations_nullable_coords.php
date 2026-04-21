<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per prompt: lat/lng capture is optional on new locations (address-only entries
 * are a valid workflow). Relax NOT NULL on the reduced-precision columns so the
 * service can persist address-only records.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->decimal('lat_reduced', 8, 3)->nullable()->change();
            $table->decimal('lng_reduced', 8, 3)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->decimal('lat_reduced', 8, 3)->nullable(false)->change();
            $table->decimal('lng_reduced', 8, 3)->nullable(false)->change();
        });
    }
};
