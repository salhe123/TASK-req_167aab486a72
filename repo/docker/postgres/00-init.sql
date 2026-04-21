-- Runs once at DB initialization inside the default database ($POSTGRES_DB).
-- Executes as the bootstrap user (POSTGRES_USER = `lexroute`), which is a
-- SUPERUSER — so CREATE EXTENSION and CREATE ROLE are allowed.
CREATE EXTENSION IF NOT EXISTS pgcrypto;

-- Laravel connects as `lexroute` (SUPERUSER); SUPERUSER bypasses RLS even
-- with FORCE ROW LEVEL SECURITY. The RLS fail-closed tests need a role that
-- actually honors RLS, so we add a second login role `lexroute_rls` and
-- grant it read access. Tests explicitly `SET ROLE lexroute_rls` for the
-- duration of the RLS check and reset at the end.
DO $$
BEGIN
  IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'lexroute_rls') THEN
    CREATE ROLE lexroute_rls LOGIN PASSWORD 'lexroute_rls_pwd';
  END IF;
END
$$;

GRANT USAGE ON SCHEMA public TO lexroute_rls;
ALTER DEFAULT PRIVILEGES FOR ROLE lexroute IN SCHEMA public
  GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO lexroute_rls;
