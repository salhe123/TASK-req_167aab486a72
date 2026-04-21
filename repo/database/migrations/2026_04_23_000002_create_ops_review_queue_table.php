<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ops_review_queue', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('rule_code');
            $table->uuid('courier_id')->nullable();
            $table->uuid('submitter_id')->nullable();
            $table->jsonb('evidence_ref')->nullable();
            $table->string('status')->default('OPEN');
            $table->text('resolution_note')->nullable();
            $table->uuid('allow_block_change_id')->nullable();
            $table->uuid('claimed_by_user_id')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->index(['tenant_id', 'status', 'rule_code']);
        });

        DB::statement('ALTER TABLE ops_review_queue ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE ops_review_queue FORCE ROW LEVEL SECURITY');
        DB::statement("
            CREATE POLICY tenant_isolation ON ops_review_queue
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
        Schema::dropIfExists('ops_review_queue');
    }
};
