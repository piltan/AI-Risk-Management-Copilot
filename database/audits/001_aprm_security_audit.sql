
/*
|--------------------------------------------------------------------------
| AI-Powered Risk Management System
| Database Security Audit
|--------------------------------------------------------------------------
|
| File:
| database/audits/001_aprm_security_audit.sql
|
| Purpose:
| Read-only security verification for migrations 31-35.
|
| Requirements:
| PostgreSQL 15+
|
| Execution:
| Run manually using a database administration account.
|
| IMPORTANT:
| - This script does not modify database objects.
| - This script does not change database privileges.
| - This script does not execute migration functions.
| - Review all returned results manually.
|
|--------------------------------------------------------------------------
*/


/*
|--------------------------------------------------------------------------
| 1. Database Role Configuration
|--------------------------------------------------------------------------
*/

SELECT
    rolname,
    rolcanlogin,
    rolbypassrls,
    rolsuper,
    CASE
        WHEN rolname = 'risk_raymand'
             AND rolcanlogin
             AND NOT rolbypassrls
             AND NOT rolsuper
            THEN 'PASS'

        WHEN rolname = 'aprm_rls_validator'
             AND NOT rolcanlogin
             AND rolbypassrls
             AND NOT rolsuper
            THEN 'PASS'

        ELSE 'REVIEW'
    END AS audit_status

FROM pg_roles

WHERE rolname IN (
    'risk_raymand',
    'aprm_rls_validator'
)

ORDER BY rolname;


/*
|--------------------------------------------------------------------------
| 2. Application Role Must Not Inherit Validator
|--------------------------------------------------------------------------
*/

SELECT
    CASE
        WHEN EXISTS (
            SELECT 1
            FROM pg_auth_members AS am
            JOIN pg_roles AS granted_role
                ON granted_role.oid = am.roleid
            JOIN pg_roles AS member_role
                ON member_role.oid = am.member
            WHERE granted_role.rolname = 'aprm_rls_validator'
              AND member_role.rolname = 'risk_raymand'
        )
        THEN 'FAIL'
        ELSE 'PASS'
    END AS audit_status;


/*
|--------------------------------------------------------------------------
| 3. Security Function Ownership
|--------------------------------------------------------------------------
*/

SELECT
    p.proname AS function_name,

    pg_get_userbyid(
        p.proowner
    ) AS function_owner,

    p.prosecdef AS security_definer,

    CASE
        WHEN pg_get_userbyid(p.proowner)
             = 'aprm_rls_validator'
             AND p.prosecdef
            THEN 'PASS'
        ELSE 'REVIEW'
    END AS audit_status

FROM pg_proc AS p

JOIN pg_namespace AS n
    ON n.oid = p.pronamespace

WHERE n.nspname = 'public'

  AND p.proname IN (
      'aprm_is_valid_tenant_context',
      'aprm_manage_tenant_membership',
      'aprm_record_membership_event',
      'aprm_reopen_tenant_membership'
  )

ORDER BY p.proname;


/*
|--------------------------------------------------------------------------
| 4. Function Execution Privileges
|--------------------------------------------------------------------------
*/

SELECT
    p.proname AS function_name,

    has_function_privilege(
        'risk_raymand',
        p.oid,
        'EXECUTE'
    ) AS app_can_execute,

    has_function_privilege(
        'PUBLIC',
        p.oid,
        'EXECUTE'
    ) AS public_can_execute

FROM pg_proc AS p

JOIN pg_namespace AS n
    ON n.oid = p.pronamespace

WHERE n.nspname = 'public'

  AND p.proname IN (
      'aprm_is_valid_tenant_context',
      'aprm_manage_tenant_membership',
      'aprm_record_membership_event',
      'aprm_reopen_tenant_membership'
  )

ORDER BY p.proname;


/*
|--------------------------------------------------------------------------
| 5. Validator Table Privileges
|--------------------------------------------------------------------------
*/

SELECT
    t.table_name,

    has_table_privilege(
        'aprm_rls_validator',
        'public.' || t.table_name,
        'SELECT'
    ) AS can_select,

    has_table_privilege(
        'aprm_rls_validator',
        'public.' || t.table_name,
        'INSERT'
    ) AS can_insert,

    has_table_privilege(
        'aprm_rls_validator',
        'public.' || t.table_name,
        'UPDATE'
    ) AS can_update,

    has_table_privilege(
        'aprm_rls_validator',
        'public.' || t.table_name,
        'DELETE'
    ) AS can_delete

FROM (
    VALUES
        ('users'),
        ('tenant_user_memberships'),
        ('tenant_roles'),
        ('role_permissions'),
        ('permissions'),
        ('aprm_context_secrets'),
        ('tenant_membership_events')
) AS t(table_name)

ORDER BY t.table_name;


/*
|--------------------------------------------------------------------------
| 6. Membership Event Trigger
|--------------------------------------------------------------------------
*/

SELECT
    c.relname AS table_name,

    t.tgname AS trigger_name,

    t.tgenabled AS trigger_enabled,

    p.proname AS trigger_function,

    CASE
        WHEN t.tgenabled = 'O'
            THEN 'PASS'
        ELSE 'REVIEW'
    END AS audit_status

FROM pg_trigger AS t

JOIN pg_class AS c
    ON c.oid = t.tgrelid

JOIN pg_proc AS p
    ON p.oid = t.tgfoid

JOIN pg_namespace AS n
    ON n.oid = c.relnamespace

WHERE n.nspname = 'public'

  AND c.relname = 'tenant_user_memberships'

  AND NOT t.tgisinternal;


/*
|--------------------------------------------------------------------------
| 7. Membership Event Constraints
|--------------------------------------------------------------------------
*/

SELECT
    conname,

    pg_get_constraintdef(
        oid
    ) AS constraint_definition

FROM pg_constraint

WHERE conrelid =
    'public.tenant_membership_events'::regclass

ORDER BY conname;


/*
|--------------------------------------------------------------------------
| 8. Row Level Security Configuration
|--------------------------------------------------------------------------
*/

SELECT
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

  AND c.relkind = 'r'

  AND c.relname IN (
      'tenant_user_memberships',
      'tenant_membership_events',
      'tenant_roles',
      'role_permissions'
  )

ORDER BY c.relname;


/*
|--------------------------------------------------------------------------
| 9. Membership Event Types
|--------------------------------------------------------------------------
*/

SELECT
    event_type,
    COUNT(*) AS event_count

FROM public.tenant_membership_events

GROUP BY event_type

ORDER BY event_type;


/*
|--------------------------------------------------------------------------
| 10. Migration History
|--------------------------------------------------------------------------
*/

SELECT
    migration,
    batch

FROM public.migrations

WHERE migration LIKE '%000031%'
   OR migration LIKE '%000032%'
   OR migration LIKE '%000033%'
   OR migration LIKE '%000034%'
   OR migration LIKE '%000035%'

ORDER BY migration;
