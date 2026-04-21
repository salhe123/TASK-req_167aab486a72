<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('sha256', 64);
            $table->string('path');
            $table->unsignedBigInteger('bytes');
            $table->string('mime', 80);
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->unique(['tenant_id', 'sha256']);
        });

        DB::statement('ALTER TABLE photos ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE photos FORCE ROW LEVEL SECURITY');
        DB::statement("
            CREATE POLICY tenant_isolation ON photos
            USING (
                current_setting('app.tenant_id', true) IS NULL
                OR current_setting('app.tenant_id', true) = ''
                OR tenant_id::text = current_setting('app.tenant_id', true)
            )
            WITH CHECK (
                current_setting('app.tenant_id', true) IS NULL
                OR current_setting('app.tenant_id', true) = ''
                OR tenant_id::text = current_setting('app.tenant_id', true)
            )
        ");

        Schema::create('checkins', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('stop_id');
            $table->string('type'); // ARRIVED | PICKED_UP | DELIVERED
            $table->timestampTz('server_received_at');
            $table->timestampTz('observed_at');
            $table->uuid('photo_id')->nullable();
            $table->uuid('idempotency_key');
            $table->boolean('late_arrival')->default(false);
            $table->timestamps();

            $table->foreign('stop_id')->references('id')->on('route_stops')->cascadeOnDelete();
            $table->foreign('photo_id')->references('id')->on('photos')->nullOnDelete();

            $table->unique(['stop_id', 'type', 'idempotency_key']);
            $table->index(['stop_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('checkins');
        Schema::dropIfExists('photos');
    }
};
