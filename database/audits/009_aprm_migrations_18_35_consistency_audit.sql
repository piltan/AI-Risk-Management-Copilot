
/*
|--------------------------------------------------------------------------
| APRM Migration 18-35 Consistency Audit
|--------------------------------------------------------------------------
|
| PostgreSQL: 15+
| Mode: READ ONLY
|
| Purpose:
| - Validate application and validator roles.
| - Inspect role inheritance.
| - Inspect membership and event tables.
| - Inspect RLS configuration.
| - Inspect membership event trigger.
| - Inspect SECURITY DEFINER functions.
| - Inspect critical constraints and indexes.
|
*/

 /*
 |--------------------------------------------------------------------------
 | 1. Database environment
 |--------------------------------------------------------------------------
 */

SELECT
    current_database() AS database_name,
    current_schema() AS current_schema,
    current_user AS execution_user,
    current_setting('server_version') AS postgres_version;


/*
|--------------------------------------------------------------------------
| 2. Security roles
|--------------------------------------------------------------------------
*/

SELECT
    rolname,
    rolcanlogin,
    rolsuper,
    rolcreatedb,
    rolcreaterole,
    rolreplication,
    rolbypassrls
FROM pg_roles
WHERE rolname IN (
    'risk_raymand',
    'aprm_rls_validator'
)
ORDER BY rolname;


/*
|--------------------------------------------------------------------------
| 3. Direct and indirect role membership
|--------------------------------------------------------------------------
*/

WITH RECURSIVE role_tree AS (

    SELECT
        r.oid AS role_oid,
        r.rolname,
        0 AS depth,
        ARRAY[r.oid] AS path
    FROM pg_roles r
    WHERE r.rolname = 'risk_raymand'

    UNION ALL

    SELECT
        parent.oid,
        parent.rolname,
        child.depth + 1,
        child.path || parent.oid
    FROM role_tree child
    JOIN pg_auth_members am
      ON am.member = child.role_oid
    JOIN pg_roles parent
      ON parent.oid = am.roleid
    WHERE NOT parent.oid = ANY(child.path)

)

SELECT
    rolname AS inherited_role,
    depth
FROM role_tree
ORDER BY depth, rolname;


/*
|--------------------------------------------------------------------------
| 4. Membership tables
|--------------------------------------------------------------------------
*/

SELECT
    c.relname AS table_name,
    c.relrowsecurity AS rls_enabled,
    c.relforcerowsecurity AS rls_forced,
    pg_get_userbyid(c.relowner) AS table_owner
FROM pg_class c
JOIN pg_namespace n
  ON n.oid = c.relnamespace
WHERE n.nspname = 'public'
  AND c.relname IN (
      'tenant_user_memberships',
      'tenant_membership_events',
      'tenants'
  )
ORDER BY c.relname;


/*
|--------------------------------------------------------------------------
| 5. Membership table columns
|--------------------------------------------------------------------------
*/

SELECT
    table_name,
    column_name,
    data_type,
    is_nullable,
    column_default
FROM information_schema.columns
WHERE table_schema = 'public'
  AND table_name IN (
      'tenant_user_memberships',
      'tenant_membership_events'
  )
ORDER BY table_name, ordinal_position;


/*
|--------------------------------------------------------------------------
| 6. Membership constraints
|--------------------------------------------------------------------------
*/

SELECT
    c.conrelid::regclass AS table_name,
    c.conname AS constraint_name,
    c.contype AS constraint_type,
    pg_get_constraintdef(c.oid) AS definition,
    c.convalidated AS validated
FROM pg_constraint c
WHERE c.conrelid IN (
    to_regclass('public.tenant_user_memberships'),
    to_regclass('public.tenant_membership_events')
)
ORDER BY c.conrelid::regclass::text, c.conname;


/*
|--------------------------------------------------------------------------
| 7. Membership event indexes
|--------------------------------------------------------------------------
*/

SELECT
    schemaname,
    tablename,
    indexname,
    indexdef
FROM pg_indexes
WHERE schemaname = 'public'
  AND tablename IN (
      'tenant_user_memberships',
      'tenant_membership_events'
  )
ORDER BY tablename, indexname;


/*
|--------------------------------------------------------------------------
| 8. Membership event trigger
|--------------------------------------------------------------------------
*/

SELECT
    t.tgname AS trigger_name,
    t.tgenabled AS enabled_state,
    t.tgtype AS trigger_type_bits,

    (t.tgtype & 1) = 1 AS row_level,
    (t.tgtype & 2) = 1 AS before_trigger,
    (t.tgtype & 4) = 4 AS insert_event,
    (t.tgtype & 8) = 8 AS delete_event,
    (t.tgtype & 16) = 16 AS update_event,

    p.proname AS function_name,
    pg_get_triggerdef(t.oid) AS trigger_definition

FROM pg_trigger t

JOIN pg_class c
  ON c.oid = t.tgrelid

JOIN pg_namespace n
  ON n.oid = c.relnamespace

JOIN pg_proc p
  ON p.oid = t.tgfoid

WHERE n.nspname = 'public'
  AND c.relname = 'tenant_user_memberships'
  AND NOT t.tgisinternal

ORDER BY t.tgname;


/*
|--------------------------------------------------------------------------
| 9. SECURITY DEFINER functions
|--------------------------------------------------------------------------
*/

SELECT
    p.oid::regprocedure AS function_signature,
    pg_get_userbyid(p.proowner) AS function_owner,
    p.prosecdef AS security_definer,
    p.provolatile AS volatility,
    p.proconfig AS function_configuration,
    pg_get_functiondef(p.oid) AS function_definition

FROM pg_proc p

JOIN pg_namespace n
  ON n.oid = p.pronamespace

WHERE n.nspname = 'public'
  AND p.proname IN (
      'aprm_is_valid_tenant_context',
      'aprm_assign_tenant_role',
      'aprm_manage_tenant_membership',
      'aprm_reopen_tenant_membership',
      'aprm_record_membership_event'
  )

ORDER BY p.proname;


/*
|--------------------------------------------------------------------------
| 10. Event table RLS policies
|--------------------------------------------------------------------------
*/

SELECT
    schemaname,
    tablename,
    policyname,
    permissive,
    roles,
    cmd,
    qual,
    with_check
FROM pg_policies
WHERE schemaname = 'public'
  AND tablename IN (
      'tenant_user_memberships',
      'tenant_membership_events',
      'tenants'
  )
ORDER BY tablename, policyname;


/*
|--------------------------------------------------------------------------
| 11. Event table privileges
|--------------------------------------------------------------------------
*/

SELECT
    grantee,
    table_schema,
    table_name,
    privilege_type,
    is_grantable
FROM information_schema.role_table_grants
WHERE table_schema = 'public'
  AND table_name IN (
      'tenant_user_memberships',
      'tenant_membership_events'
  )
  AND grantee IN (
      'risk_raymand',
      'aprm_rls_validator',
      'PUBLIC'
  )
ORDER BY table_name, grantee, privilege_type;


/*
|--------------------------------------------------------------------------
| 12. Function execution privileges
|--------------------------------------------------------------------------
*/

SELECT
    p.oid::regprocedure AS function_signature,
    pg_get_userbyid(p.proowner) AS owner,
    acl.grantee,
    CASE
        WHEN acl.grantee = 0 THEN 'PUBLIC'
        ELSE pg_get_userbyid(acl.grantee)
    END AS grantee_name,
    acl.privilege_type,
    acl.is_grantable

FROM pg_proc p

JOIN pg_namespace n
  ON n.oid = p.pronamespace

CROSS JOIN LATERAL
    aclexplode(
        COALESCE(
            p.proacl,
            acldefault('f', p.proowner)
        )
    ) acl

WHERE n.nspname = 'public'
  AND p.proname IN (
      'aprm_is_valid_tenant_context',
      'aprm_assign_tenant_role',
      'aprm_manage_tenant_membership',
      'aprm_reopen_tenant_membership',
      'aprm_record_membership_event'
  )

ORDER BY p.proname, grantee_name;


/*
|--------------------------------------------------------------------------
| 13. Critical event types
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
| 14. Duplicate membership detection
|--------------------------------------------------------------------------
*/

SELECT
    tenant_id,
    user_id,
    COUNT(*) AS duplicate_count
FROM public.tenant_user_memberships
GROUP BY tenant_id, user_id
HAVING COUNT(*) > 1;


/*
|--------------------------------------------------------------------------
| 15. Membership state anomalies
|--------------------------------------------------------------------------
*/

SELECT
    id,
    tenant_id,
    user_id,
    status,
    invited_at,
    joined_at,
    suspended_at,
    revoked_at,
    expires_at
FROM public.tenant_user_memberships
WHERE
    (status = 'ACTIVE' AND joined_at IS NULL)
    OR
    (status = 'SUSPENDED' AND suspended_at IS NULL)
    OR
    (status = 'REVOKED' AND revoked_at IS NULL)
    OR
    (
        expires_at IS NOT NULL
        AND invited_at IS NOT NULL
        AND expires_at < invited_at
    )
ORDER BY tenant_id, id;
