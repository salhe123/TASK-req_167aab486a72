<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trajectory_points', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('delivery_request_id');
            $table->uuid('courier_user_id');
            $table->timestampTz('captured_at');
            $table->decimal('lat_reduced', 8, 3);
            $table->decimal('lng_reduced', 8, 3);
            $table->binary('lat_full_encrypted');
            $table->binary('lng_full_encrypted');

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('courier_user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->index(['delivery_request_id', 'captured_at']);
        });

        DB::statement('ALTER TABLE trajectory_points ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE trajectory_points FORCE ROW LEVEL SECURITY');
        DB::statement("
            CREATE POLICY tenant_isolation ON trajectory_points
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
        Schema::dropIfExists('trajectory_points');
    }
};
