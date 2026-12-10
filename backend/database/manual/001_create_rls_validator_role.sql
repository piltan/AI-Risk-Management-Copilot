
-- Purpose: Create a dedicated PostgreSQL role
-- for tenant membership validation.
--
-- Execution:
-- Run manually by a PostgreSQL DBA.
-- Required: users and tenant_user_memberships tables
-- must already exist (after migrations 0 and 18).

CREATE ROLE aprm_rls_validator
    NOLOGIN
    BYPASSRLS;

GRANT SELECT ON
    public.users,
    public.tenant_user_memberships
TO aprm_rls_validator;
