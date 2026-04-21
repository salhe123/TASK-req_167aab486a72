<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Close remaining RLS gaps with strict fail-closed policies.
 *
 * Replaces fail-open policies that previously allowed access when
 * app.tenant_id was NULL or empty on:
 *   - service_tiers
 *   - ops_review_queue
 *
 * Adds tenant_id + fail-closed RLS to:
 *   - training_question_versions  (backfilled from parent training_questions)
 *   - backup_archives             (tenant_id already present; make NOT NULL + RLS)
 */
return new class extends Migration
{
    public function up(): void
    {
        // ---- 1) Replace fail-open policies with strict fail-closed ----
        foreach (['service_tiers', 'ops_review_queue'] as $table) {
            DB::statement("DROP POLICY IF EXISTS tenant_isolation ON {$table}");
            DB::statement("CREATE POLICY tenant_isolation ON {$table}
                USING  (tenant_id::text = current_setting('app.tenant_id', true))
                WITH CHECK (tenant_id::text = current_setting('app.tenant_id', true))");
        }

        // ---- 2) training_question_versions: add tenant_id + RLS ----
        Schema::table('training_question_versions', function (Blueprint $table) {
            $table->uuid('tenant_id')->nullable()->after('id');
        });

        DB::statement("UPDATE training_question_versions v
                       SET tenant_id = q.tenant_id
                       FROM training_questions q
                       WHERE v.question_id = q.id
                       AND v.tenant_id IS NULL");

        DB::statement("ALTER TABLE training_question_versions ALTER COLUMN tenant_id SET NOT NULL");

        Schema::table('training_question_versions', function (Blueprint $table) {
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->index('tenant_id');
        });

        DB::statement("ALTER TABLE training_question_versions ENABLE ROW LEVEL SECURITY");
        DB::statement("ALTER TABLE training_question_versions FORCE ROW LEVEL SECURITY");
        DB::statement("CREATE POLICY tenant_isolation ON training_question_versions
            USING  (tenant_id::text = current_setting('app.tenant_id', true))
            WITH CHECK (tenant_id::text = current_setting('app.tenant_id', true))");

        // ---- 3) backup_archives: enforce tenant_id + fail-closed RLS ----
        // Backfill any legacy NULL tenant_id rows with the first tenant id (best-effort).
        DB::statement("UPDATE backup_archives SET tenant_id = (SELECT id FROM tenants ORDER BY created_at LIMIT 1)
                       WHERE tenant_id IS NULL AND EXISTS (SELECT 1 FROM tenants)");

        // Delete any truly orphaned rows (no tenants exist at all) so NOT NULL constraint holds.
        DB::statement("DELETE FROM backup_archives WHERE tenant_id IS NULL");

        DB::statement("ALTER TABLE backup_archives ALTER COLUMN tenant_id SET NOT NULL");
        DB::statement("ALTER TABLE backup_archives ENABLE ROW LEVEL SECURITY");
        DB::statement("ALTER TABLE backup_archives FORCE ROW LEVEL SECURITY");
        DB::statement("CREATE POLICY tenant_isolation ON backup_archives
            USING  (tenant_id::text = current_setting('app.tenant_id', true))
            WITH CHECK (tenant_id::text = current_setting('app.tenant_id', true))");
    }

    public function down(): void
    {
        // service_tiers / ops_review_queue: restore fail-open
        foreach (['service_tiers', 'ops_review_queue'] as $table) {
            DB::statement("DROP POLICY IF EXISTS tenant_isolation ON {$table}");
            DB::statement("CREATE POLICY tenant_isolation ON {$table}
                USING (
                    current_setting('app.tenant_id', true) IS NULL
                    OR current_setting('app.tenant_id', true) = ''
                    OR tenant_id::text = current_setting('app.tenant_id', true)
                )");
        }

        DB::statement("DROP POLICY IF EXISTS tenant_isolation ON training_question_versions");
        DB::statement("ALTER TABLE training_question_versions DISABLE ROW LEVEL SECURITY");
        Schema::table('training_question_versions', function (Blueprint $table) {
            $table->dropForeign(['tenant_id']);
            $table->dropIndex(['tenant_id']);
            $table->dropColumn('tenant_id');
        });

        DB::statement("DROP POLICY IF EXISTS tenant_isolation ON backup_archives");
        DB::statement("ALTER TABLE backup_archives DISABLE ROW LEVEL SECURITY");
        DB::statement("ALTER TABLE backup_archives ALTER COLUMN tenant_id DROP NOT NULL");
    }
};
