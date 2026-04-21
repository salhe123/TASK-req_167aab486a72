<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Extends the fail-closed RLS fix to every remaining tenant table.
 * The earlier migration (000004) covered users/roles/permission_grants/
 * active_sessions/security_questions/audit_logs/trajectory_points.
 * This one covers the business-data tables that were missed.
 */
return new class extends Migration
{
    private array $tables = [
        'locations',
        'delivery_requests',
        'service_evaluations',
        'allow_block_list_entries',
        'training_questions',
        'training_question_assets',
        'training_question_imports',
        'training_question_staging',
        'photos',
    ];

    public function up(): void
    {
        foreach ($this->tables as $table) {
            DB::statement("DROP POLICY IF EXISTS tenant_isolation ON {$table}");
            DB::statement("
                CREATE POLICY tenant_isolation ON {$table}
                USING  (tenant_id::text = current_setting('app.tenant_id', true))
                WITH CHECK (tenant_id::text = current_setting('app.tenant_id', true))
            ");
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $table) {
            DB::statement("DROP POLICY IF EXISTS tenant_isolation ON {$table}");
            DB::statement("
                CREATE POLICY tenant_isolation ON {$table}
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
    }
};
