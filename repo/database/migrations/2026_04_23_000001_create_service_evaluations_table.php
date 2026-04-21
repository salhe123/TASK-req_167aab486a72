<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_evaluations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('delivery_request_id');
            $table->uuid('submitted_by_user_id');
            $table->smallInteger('timeliness');
            $table->smallInteger('professionalism');
            $table->smallInteger('handling');
            $table->smallInteger('communication');
            $table->decimal('overall_score', 3, 1);
            $table->binary('comment_encrypted')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('delivery_request_id')->references('id')->on('delivery_requests')->cascadeOnDelete();
            $table->foreign('submitted_by_user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->index(['tenant_id', 'submitted_by_user_id', 'created_at']);
        });

        DB::statement("ALTER TABLE service_evaluations ADD CONSTRAINT chk_timeliness    CHECK (timeliness    BETWEEN 1 AND 5)");
        DB::statement("ALTER TABLE service_evaluations ADD CONSTRAINT chk_professionalism CHECK (professionalism BETWEEN 1 AND 5)");
        DB::statement("ALTER TABLE service_evaluations ADD CONSTRAINT chk_handling      CHECK (handling      BETWEEN 1 AND 5)");
        DB::statement("ALTER TABLE service_evaluations ADD CONSTRAINT chk_communication CHECK (communication BETWEEN 1 AND 5)");

        DB::statement('ALTER TABLE service_evaluations ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE service_evaluations FORCE ROW LEVEL SECURITY');
        DB::statement("
            CREATE POLICY tenant_isolation ON service_evaluations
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
        Schema::dropIfExists('service_evaluations');
    }
};
