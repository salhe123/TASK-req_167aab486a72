<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('attorney_user_id');
            $table->string('service_tier');
            $table->uuid('pickup_location_id');
            $table->uuid('dropoff_location_id');
            $table->string('state')->default('DRAFT');
            $table->text('canceled_reason')->nullable();
            $table->uuid('assigned_courier_id')->nullable();
            $table->timestampTz('sla_due_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('attorney_user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('pickup_location_id')->references('id')->on('locations')->cascadeOnDelete();
            $table->foreign('dropoff_location_id')->references('id')->on('locations')->cascadeOnDelete();
            $table->foreign('assigned_courier_id')->references('id')->on('users')->nullOnDelete();

            $table->index(['tenant_id', 'state', 'assigned_courier_id']);
        });

        DB::statement('ALTER TABLE delivery_requests ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE delivery_requests FORCE ROW LEVEL SECURITY');
        DB::statement("
            CREATE POLICY tenant_isolation ON delivery_requests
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
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_requests');
    }
};
