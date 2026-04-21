<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Add tenant_id to route_stops and enable fail-closed RLS.
        Schema::table('route_stops', function (Blueprint $table) {
            $table->uuid('tenant_id')->nullable()->after('id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->index('tenant_id');
        });

        // Backfill tenant_id from the parent delivery_request.
        DB::statement("
            UPDATE route_stops rs
            SET tenant_id = dr.tenant_id
            FROM delivery_requests dr
            WHERE rs.delivery_request_id = dr.id
        ");

        Schema::table('route_stops', function (Blueprint $table) {
            $table->uuid('tenant_id')->nullable(false)->change();
        });

        DB::statement('ALTER TABLE route_stops ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE route_stops FORCE ROW LEVEL SECURITY');
        DB::statement("
            CREATE POLICY tenant_isolation ON route_stops
            USING  (tenant_id::text = current_setting('app.tenant_id', true))
            WITH CHECK (tenant_id::text = current_setting('app.tenant_id', true))
        ");

        // Add tenant_id to checkins and enable fail-closed RLS.
        Schema::table('checkins', function (Blueprint $table) {
            $table->uuid('tenant_id')->nullable()->after('id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->index('tenant_id');
        });

        DB::statement("
            UPDATE checkins c
            SET tenant_id = rs.tenant_id
            FROM route_stops rs
            WHERE c.stop_id = rs.id
        ");

        Schema::table('checkins', function (Blueprint $table) {
            $table->uuid('tenant_id')->nullable(false)->change();
        });

        DB::statement('ALTER TABLE checkins ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE checkins FORCE ROW LEVEL SECURITY');
        DB::statement("
            CREATE POLICY tenant_isolation ON checkins
            USING  (tenant_id::text = current_setting('app.tenant_id', true))
            WITH CHECK (tenant_id::text = current_setting('app.tenant_id', true))
        ");
    }

    public function down(): void
    {
        DB::statement('DROP POLICY IF EXISTS tenant_isolation ON checkins');
        DB::statement('ALTER TABLE checkins DISABLE ROW LEVEL SECURITY');
        Schema::table('checkins', function (Blueprint $table) {
            $table->dropForeign(['tenant_id']);
            $table->dropColumn('tenant_id');
        });

        DB::statement('DROP POLICY IF EXISTS tenant_isolation ON route_stops');
        DB::statement('ALTER TABLE route_stops DISABLE ROW LEVEL SECURITY');
        Schema::table('route_stops', function (Blueprint $table) {
            $table->dropForeign(['tenant_id']);
            $table->dropColumn('tenant_id');
        });
    }
};
