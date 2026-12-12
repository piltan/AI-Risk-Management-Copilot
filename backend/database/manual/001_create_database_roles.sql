
-- =====================================================
-- AI-Powered Risk Management System
-- PostgreSQL Security Roles
-- PostgreSQL 15+
--
-- Execute as raymand_db_manager (SUPERUSER).
-- =====================================================

-- 1. Schema owner
DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_roles
        WHERE rolname = 'aprm_schema_owner'
    ) THEN
        CREATE ROLE aprm_schema_owner
            NOLOGIN
            NOSUPERUSER
            NOCREATEDB
            NOCREATEROLE
            NOINHERIT
            NOBYPASSRLS;
    END IF;
END
$$;

-- 2. Migration role
DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_roles
        WHERE rolname = 'aprm_migrator'
    ) THEN
        CREATE ROLE aprm_migrator
            NOLOGIN
            NOSUPERUSER
            NOCREATEDB
            NOCREATEROLE
            NOINHERIT
            NOBYPASSRLS;
    END IF;
END
$$;

-- 3. RLS validator role
DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_roles
        WHERE rolname = 'aprm_rls_validator'
    ) THEN
        CREATE ROLE aprm_rls_validator
            NOLOGIN
            NOSUPERUSER
            NOCREATEDB
            NOCREATEROLE
            NOINHERIT
            BYPASSRLS;
    END IF;
END
$$;

-- 4. Ensure application runtime account
-- never receives privileged attributes.
ALTER ROLE raymand
    NOSUPERUSER
    NOCREATEDB
    NOCREATEROLE
    NOBYPASSRLS;

-- 5. Explicitly prevent runtime membership.
REVOKE aprm_schema_owner FROM raymand;
REVOKE aprm_migrator FROM raymand;
REVOKE aprm_rls_validator FROM raymand;

-- 6. Restrict public schema object creation.
REVOKE CREATE ON SCHEMA public FROM PUBLIC;
REVOKE CREATE ON SCHEMA public FROM raymand;

-- 7. Grant schema usage to runtime.
GRANT USAGE ON SCHEMA public TO raymand;

-- =====================================================
-- No login access is granted to internal roles.
-- Additional ownership and privileges are configured
-- in subsequent deployment steps.
-- =====================================================
