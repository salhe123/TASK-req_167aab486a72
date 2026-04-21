<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Replaces the fail-open tenant_isolation RLS policies (which allowed reads
 * when app.tenant_id is NULL or empty) with fail-closed policies that deny
 * all access unless the setting is explicitly set and matches the row.
 */
return new class extends Migration
{
    private array $tables = [
        'users',
        'roles',
        'permission_grants',
        'active_sessions',
        'security_questions',
        'audit_logs',
        'trajectory_points',
    ];

    public function up(): void
    {
        foreach ($this->tables as $table) {
            DB::statement("DROP POLICY IF EXISTS tenant_isolation ON {$table}");

            DB::statement("
                CREATE POLICY tenant_isolation ON {$table}
                USING (
                    tenant_id::text = current_setting('app.tenant_id', true)
                )
                WITH CHECK (
                    tenant_id::text = current_setting('app.tenant_id', true)
                )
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
