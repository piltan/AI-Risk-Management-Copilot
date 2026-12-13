
/*
|--------------------------------------------------------------------------
| AI-Powered Risk Management System
| PostgreSQL RLS and Tenant Isolation Audit
|--------------------------------------------------------------------------
|
| File:
| database/audits/002_aprm_rls_policy_audit.sql
|
| Purpose:
| - Discover all tenant-scoped tables.
| - Verify RLS and FORCE RLS.
| - Inspect permissive and restrictive policies.
| - Inspect direct application-role privileges.
| - Detect access to sensitive context secrets.
|
| PostgreSQL: 15+
|
| READ-ONLY AUDIT
|
|--------------------------------------------------------------------------
*/


/*
|--------------------------------------------------------------------------
| 1. Discover tenant-scoped tables
|--------------------------------------------------------------------------
*/

SELECT
    n.nspname AS schema_name,
    c.relname AS table_name,
    c.relrowsecurity AS rls_enabled,
    c.relforcerowsecurity AS rls_forced,

    CASE
        WHEN c.relrowsecurity
             AND c.relforcerowsecurity
            THEN 'PASS'
        ELSE 'FAIL'
    END AS audit_status

FROM pg_class AS c

JOIN pg_namespace AS n
    ON n.oid = c.relnamespace

WHERE n.nspname = 'public'
  AND c.relkind IN ('r', 'p')
  AND EXISTS (
      SELECT 1
      FROM pg_attribute AS a
      WHERE a.attrelid = c.oid
        AND a.attname = 'tenant_id'
        AND a.attnum > 0
        AND NOT a.attisdropped
  )

ORDER BY c.relname;


/*
|--------------------------------------------------------------------------
| 2. Inspect all RLS policies
|--------------------------------------------------------------------------
*/

SELECT
    schemaname,
    tablename,
    policyname,
    permissive,
    roles,
    cmd,
    qual AS using_expression,
    with_check AS check_expression

FROM pg_policies

WHERE schemaname = 'public'

ORDER BY
    tablename,
    policyname;


/*
|--------------------------------------------------------------------------
| 3. Count permissive and restrictive policies
|--------------------------------------------------------------------------
*/

SELECT
    schemaname,
    tablename,
    cmd,

    COUNT(*) FILTER (
        WHERE permissive = 'PERMISSIVE'
    ) AS permissive_policy_count,

    COUNT(*) FILTER (
        WHERE permissive = 'RESTRICTIVE'
    ) AS restrictive_policy_count,

    CASE
        WHEN COUNT(*) FILTER (
            WHERE permissive = 'PERMISSIVE'
        ) = 0
            THEN 'REVIEW_NO_PERMISSIVE_POLICY'
        ELSE 'REVIEW'
    END AS audit_status

FROM pg_policies

WHERE schemaname = 'public'

GROUP BY
    schemaname,
    tablename,
    cmd

ORDER BY
    tablename,
    cmd;


/*
|--------------------------------------------------------------------------
| 4. Verify signed tenant context policies
|--------------------------------------------------------------------------
*/

SELECT
    schemaname,
    tablename,
    policyname,
    permissive,
    cmd,
    qual,
    with_check,

    CASE
        WHEN policyname IN (
            'aprm_tenant_signed_context_allow',
            'aprm_tenant_signed_context_enforce'
        )
            THEN 'EXPECTED_POLICY_NAME'
        ELSE 'OTHER_POLICY'
    END AS policy_classification

FROM pg_policies

WHERE schemaname = 'public'

  AND (
      policyname LIKE '%signed%'
      OR policyname LIKE 'aprm_tenant_scope%'
  )

ORDER BY
    tablename,
    policyname;


/*
|--------------------------------------------------------------------------
| 5. Direct application-role table privileges
|--------------------------------------------------------------------------
*/

SELECT
    n.nspname AS schema_name,
    c.relname AS table_name,

    has_table_privilege(
        'risk_raymand',
        c.oid,
        'SELECT'
    ) AS can_select,

    has_table_privilege(
        'risk_raymand',
        c.oid,
        'INSERT'
    ) AS can_insert,

    has_table_privilege(
        'risk_raymand',
        c.oid,
        'UPDATE'
    ) AS can_update,

    has_table_privilege(
        'risk_raymand',
        c.oid,
        'DELETE'
    ) AS can_delete

FROM pg_class AS c

JOIN pg_namespace AS n
    ON n.oid = c.relnamespace

WHERE n.nspname = 'public'
  AND c.relkind IN ('r', 'p')
  AND EXISTS (
      SELECT 1
      FROM pg_attribute AS a
      WHERE a.attrelid = c.oid
        AND a.attname = 'tenant_id'
        AND a.attnum > 0
        AND NOT a.attisdropped
  )

ORDER BY c.relname;


/*
|--------------------------------------------------------------------------
| 6. Sensitive context secrets access
|--------------------------------------------------------------------------
*/

SELECT
    'aprm_context_secrets' AS table_name,

    has_table_privilege(
        'risk_raymand',
        'public.aprm_context_secrets',
        'SELECT'
    ) AS app_can_select,

    has_table_privilege(
        'risk_raymand',
        'public.aprm_context_secrets',
        'INSERT'
    ) AS app_can_insert,

    has_table_privilege(
        'risk_raymand',
        'public.aprm_context_secrets',
        'UPDATE'
    ) AS app_can_update,

    has_table_privilege(
        'risk_raymand',
        'public.aprm_context_secrets',
        'DELETE'
    ) AS app_can_delete

WHERE to_regclass(
    'public.aprm_context_secrets'
) IS NOT NULL;


/*
|--------------------------------------------------------------------------
| 7. Direct membership table write access
|--------------------------------------------------------------------------
*/

SELECT
    'tenant_user_memberships' AS table_name,

    has_table_privilege(
        'risk_raymand',
        'public.tenant_user_memberships',
        'INSERT'
    ) AS app_can_insert,

    has_table_privilege(
        'risk_raymand',
        'public.tenant_user_memberships',
        'UPDATE'
    ) AS app_can_update,

    has_table_privilege(
        'risk_raymand',
        'public.tenant_user_memberships',
        'DELETE'
    ) AS app_can_delete

WHERE to_regclass(
    'public.tenant_user_memberships'
) IS NOT NULL;


/*
|--------------------------------------------------------------------------
| 8. Direct membership event write access
|--------------------------------------------------------------------------
*/

SELECT
    'tenant_membership_events' AS table_name,

    has_table_privilege(
        'risk_raymand',
        'public.tenant_membership_events',
        'INSERT'
    ) AS app_can_insert,

    has_table_privilege(
        'risk_raymand',
        'public.tenant_membership_events',
        'UPDATE'
    ) AS app_can_update,

    has_table_privilege(
        'risk_raymand',
        'public.tenant_membership_events',
        'DELETE'
    ) AS app_can_delete

WHERE to_regclass(
    'public.tenant_membership_events'
) IS NOT NULL;


/*
|--------------------------------------------------------------------------
| 9. Inspect column-level privileges
|--------------------------------------------------------------------------
*/

SELECT
    table_name,
    column_name,
    privilege_type,
    is_grantable

FROM information_schema.column_privileges

WHERE table_schema = 'public'
  AND grantee = 'risk_raymand'
  AND table_name IN (
      'aprm_context_secrets',
      'tenant_user_memberships',
      'tenant_membership_events'
  )

ORDER BY
    table_name,
    column_name,
    privilege_type;


/*
|--------------------------------------------------------------------------
| 10. Inspect table ownership
|--------------------------------------------------------------------------
*/

SELECT
    n.nspname AS schema_name,
    c.relname AS table_name,
    pg_get_userbyid(c.relowner) AS table_owner

FROM pg_class AS c

JOIN pg_namespace AS n
    ON n.oid = c.relnamespace

WHERE n.nspname = 'public'
  AND c.relkind IN ('r', 'p')
  AND c.relname IN (
      'aprm_context_secrets',
      'tenant_user_memberships',
      'tenant_membership_events',
      'tenant_roles',
      'role_permissions'
  )

ORDER BY c.relname;


/*
|--------------------------------------------------------------------------
| END OF READ-ONLY AUDIT
|--------------------------------------------------------------------------
*/
