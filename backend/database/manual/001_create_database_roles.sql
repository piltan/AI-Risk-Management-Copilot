
-- =====================================================
-- AI-Powered Risk Management System
-- Database Security Roles
-- =====================================================

-- 1. Dedicated role for application schema ownership
CREATE ROLE aprm_schema_owner
    NOLOGIN
    NOSUPERUSER
    NOCREATEDB
    NOCREATEROLE
    NOINHERIT
    NOBYPASSRLS;

-- 2. Dedicated migration role
CREATE ROLE aprm_migrator
    NOLOGIN
    NOSUPERUSER
    NOCREATEDB
    NOCREATEROLE
    NOINHERIT
    NOBYPASSRLS;

-- 3. Dedicated RLS validation role
CREATE ROLE aprm_rls_validator
    NOLOGIN
    NOSUPERUSER
    NOCREATEDB
    NOCREATEROLE
    NOINHERIT
    BYPASSRLS;

-- 4. Application runtime account
-- Existing account: raymand
ALTER ROLE raymand
    NOSUPERUSER
    NOCREATEDB
    NOCREATEROLE
    NOBYPASSRLS;

-- 5. Database management account
-- Existing account: raymand_db_manager
ALTER ROLE raymand_db_manager
    NOSUPERUSER
    NOCREATEDB
    NOCREATEROLE
    NOBYPASSRLS;

-- 6. Explicitly prevent runtime account
-- from becoming privileged roles.
REVOKE aprm_schema_owner FROM raymand;
REVOKE aprm_migrator FROM raymand;
REVOKE aprm_rls_validator FROM raymand;

-- 7. Ensure runtime account cannot create objects
-- in the public schema.
REVOKE CREATE ON SCHEMA public FROM raymand;

-- =====================================================
-- Additional grants will be applied in the next step,
-- after ownership and migration execution strategy
-- have been finalized.
-- =====================================================
