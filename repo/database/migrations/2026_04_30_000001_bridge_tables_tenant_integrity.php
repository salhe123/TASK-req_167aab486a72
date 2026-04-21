<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Enforce tenant integrity on bridge/auth tables that previously relied on
 * application-level discipline.
 *
 *   user_roles      — trigger rejects any link whose role and user live in
 *                     different tenants. No schema change, no RLS (the table
 *                     is read by auth middleware without a tenant context).
 *
 *   role_permissions — same idea: trigger-enforced invariant that the linked
 *                     role exists (permissions are global, so no tenant check
 *                     on the permission side). This is a conservative guard
 *                     that blocks direct-DB corruption.
 *
 *   personal_access_tokens & framework_sessions — intentionally left alone:
 *     these are Sanctum/Laravel-managed tables accessed without a tenant
 *     context, and their tenant linkage is transitive through tokenable_id /
 *     user_id FKs. The `EnforceActiveSession` + `EnforceActiveSessionWeb`
 *     middleware already bind these rows to tenant-scoped `active_sessions`.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION user_roles_enforce_tenant()
            RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                user_tenant uuid;
                role_tenant uuid;
            BEGIN
                SELECT tenant_id INTO user_tenant FROM users WHERE id = NEW.user_id;
                SELECT tenant_id INTO role_tenant FROM roles WHERE id = NEW.role_id;
                IF user_tenant IS NULL OR role_tenant IS NULL OR user_tenant <> role_tenant THEN
                    RAISE EXCEPTION 'user_roles tenant mismatch: user=% (tenant %), role=% (tenant %)',
                        NEW.user_id, user_tenant, NEW.role_id, role_tenant;
                END IF;
                RETURN NEW;
            END;
            $$;
        SQL);
        DB::statement('DROP TRIGGER IF EXISTS user_roles_tenant_check ON user_roles');
        DB::statement(<<<'SQL'
            CREATE TRIGGER user_roles_tenant_check
            BEFORE INSERT OR UPDATE ON user_roles
            FOR EACH ROW EXECUTE FUNCTION user_roles_enforce_tenant();
        SQL);

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION role_permissions_enforce_role_exists()
            RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM roles WHERE id = NEW.role_id) THEN
                    RAISE EXCEPTION 'role_permissions invalid role_id %', NEW.role_id;
                END IF;
                IF NOT EXISTS (SELECT 1 FROM permissions WHERE id = NEW.permission_id) THEN
                    RAISE EXCEPTION 'role_permissions invalid permission_id %', NEW.permission_id;
                END IF;
                RETURN NEW;
            END;
            $$;
        SQL);
        DB::statement('DROP TRIGGER IF EXISTS role_permissions_integrity_check ON role_permissions');
        DB::statement(<<<'SQL'
            CREATE TRIGGER role_permissions_integrity_check
            BEFORE INSERT OR UPDATE ON role_permissions
            FOR EACH ROW EXECUTE FUNCTION role_permissions_enforce_role_exists();
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS user_roles_tenant_check ON user_roles');
        DB::statement('DROP FUNCTION IF EXISTS user_roles_enforce_tenant()');
        DB::statement('DROP TRIGGER IF EXISTS role_permissions_integrity_check ON role_permissions');
        DB::statement('DROP FUNCTION IF EXISTS role_permissions_enforce_role_exists()');
    }
};
