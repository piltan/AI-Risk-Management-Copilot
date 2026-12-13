/*
|--------------------------------------------------------------------------
| APRM Security Audit 006
|--------------------------------------------------------------------------
| File:
|   database/audits/006_aprm_membership_lifecycle_audit.sql
|
| Purpose:
|   Audit membership lifecycle security controls.
|
| Related migrations:
|   31 - Membership management function
|   32 - Membership event table and trigger
|   33 - Extended membership event types
|   34 - Membership reopen function
|   35 - Secure membership event actor validation
|
| Expected roles:
|   risk_raymand
|   aprm_rls_validator
|
| PostgreSQL:
|   15+
|
| READ ONLY
|
| IMPORTANT:
|   This audit inspects database metadata and function definitions.
|   It does not execute membership-management functions.
|--------------------------------------------------------------------------
*/

BEGIN;

SET TRANSACTION READ ONLY;

SET LOCAL statement_timeout = '60s';
SET LOCAL lock_timeout = '5s';


/*
|--------------------------------------------------------------------------
| 1. Required objects
|--------------------------------------------------------------------------
*/

WITH expected_objects(object_name, object_type) AS (
    VALUES
        ('tenant_user_memberships', 'TABLE'),
        ('tenant_membership_events', 'TABLE'),
        ('aprm_manage_tenant_membership', 'FUNCTION'),
        ('aprm_reopen_tenant_membership', 'FUNCTION'),
        ('aprm_record_membership_event', 'FUNCTION'),
        ('aprm_is_valid_tenant_context', 'FUNCTION')
),
actual_objects AS (
    SELECT
        'TABLE'::text AS object_type,
        c.relname AS object_name
    FROM pg_catalog.pg_class c
    JOIN pg_catalog.pg_namespace n
        ON n.oid = c.relnamespace
    WHERE n.nspname = 'public'
      AND c.relkind IN ('r', 'p')

    UNION ALL

    SELECT
        'FUNCTION'::text,
        p.proname
    FROM pg_catalog.pg_proc p
    JOIN pg_catalog.pg_namespace n
        ON n.oid = p.pronamespace
    WHERE n.nspname = 'public'
)
SELECT
    expected.object_type,
    expected.object_name,

    EXISTS (
        SELECT 1
        FROM actual_objects actual
        WHERE actual.object_type = expected.object_type
          AND actual.object_name = expected.object_name
    ) AS object_exists,

    CASE
        WHEN EXISTS (
            SELECT 1
            FROM actual_objects actual
            WHERE actual.object_type = expected.object_type
              AND actual.object_name = expected.object_name
        )
            THEN 'FOUND'
        ELSE 'MISSING'
    END AS assessment

FROM expected_objects expected

ORDER BY
    expected.object_type,
    expected.object_name;


/*
|--------------------------------------------------------------------------
| 2. Membership table structure
|--------------------------------------------------------------------------
*/

SELECT
    column_info.ordinal_position,
    column_info.column_name,
    column_info.data_type,
    column_info.udt_name,
    column_info.is_nullable,
    column_info.column_default

FROM information_schema.columns column_info

WHERE column_info.table_schema = 'public'
  AND column_info.table_name = 'tenant_user_memberships'

ORDER BY column_info.ordinal_position;


/*
|--------------------------------------------------------------------------
| 3. Membership event table structure
|--------------------------------------------------------------------------
*/

SELECT
    column_info.ordinal_position,
    column_info.column_name,
    column_info.data_type,
    column_info.udt_name,
    column_info.is_nullable,
    column_info.column_default

FROM information_schema.columns column_info

WHERE column_info.table_schema = 'public'
  AND column_info.table_name = 'tenant_membership_events'

ORDER BY column_info.ordinal_position;


/*
|--------------------------------------------------------------------------
| 4. Membership event constraints
|--------------------------------------------------------------------------
*/

SELECT
    constraint_info.conname AS constraint_name,
    constraint_info.contype AS constraint_type,

    pg_catalog.pg_get_constraintdef(
        constraint_info.oid,
        TRUE
    ) AS constraint_definition,

    constraint_info.convalidated AS is_validated

FROM pg_catalog.pg_constraint constraint_info

JOIN pg_catalog.pg_class table_info
    ON table_info.oid = constraint_info.conrelid

JOIN pg_catalog.pg_namespace schema_info
    ON schema_info.oid = table_info.relnamespace

WHERE schema_info.nspname = 'public'
  AND table_info.relname = 'tenant_membership_events'

ORDER BY
    constraint_info.contype,
    constraint_info.conname;


/*
|--------------------------------------------------------------------------
| 5. Membership event indexes
|--------------------------------------------------------------------------
*/

SELECT
    index_info.indexrelid::regclass AS index_name,

    index_info.indisprimary AS is_primary,
    index_info.indisunique AS is_unique,
    index_info.indisvalid AS is_valid,
    index_info.indisready AS is_ready,

    pg_catalog.pg_get_indexdef(
        index_info.indexrelid
    ) AS index_definition

FROM pg_catalog.pg_index index_info

JOIN pg_catalog.pg_class table_info
    ON table_info.oid = index_info.indrelid

JOIN pg_catalog.pg_namespace schema_info
    ON schema_info.oid = table_info.relnamespace

WHERE schema_info.nspname = 'public'
  AND table_info.relname = 'tenant_membership_events'

ORDER BY index_name;


/*
|--------------------------------------------------------------------------
| 6. Triggers attached to membership table
|--------------------------------------------------------------------------
*/

SELECT
    trigger_info.tgname AS trigger_name,

    trigger_info.tgenabled AS trigger_enabled_code,

    CASE trigger_info.tgenabled
        WHEN 'O' THEN 'ENABLED_ORIGIN'
        WHEN 'D' THEN 'DISABLED'
        WHEN 'R' THEN 'ENABLED_REPLICA'
        WHEN 'A' THEN 'ENABLED_ALWAYS'
        ELSE 'UNKNOWN'
    END AS trigger_status,

    trigger_info.tgisinternal AS is_internal,

    pg_catalog.pg_get_triggerdef(
        trigger_info.oid,
        TRUE
    ) AS trigger_definition,

    function_info.proname AS trigger_function,

    function_info.prosecdef AS function_is_security_definer,

    pg_catalog.pg_get_userbyid(
        function_info.proowner
    ) AS function_owner

FROM pg_catalog.pg_trigger trigger_info

JOIN pg_catalog.pg_class table_info
    ON table_info.oid = trigger_info.tgrelid

JOIN pg_catalog.pg_namespace schema_info
    ON schema_info.oid = table_info.relnamespace

JOIN pg_catalog.pg_proc function_info
    ON function_info.oid = trigger_info.tgfoid

WHERE schema_info.nspname = 'public'
  AND table_info.relname = 'tenant_user_memberships'
  AND NOT trigger_info.tgisinternal

ORDER BY trigger_info.tgname;


/*
|--------------------------------------------------------------------------
| 7. Trigger function definition
|--------------------------------------------------------------------------
|
| Displays the actual installed function source.
| Manual review is required.
|--------------------------------------------------------------------------
*/

SELECT
    namespace_info.nspname AS schema_name,
    function_info.proname AS function_name,

    pg_catalog.pg_get_function_identity_arguments(
        function_info.oid
    ) AS function_arguments,

    function_info.prosecdef AS is_security_definer,

    pg_catalog.pg_get_userbyid(
        function_info.proowner
    ) AS function_owner,

    function_info.proconfig AS function_settings,

    pg_catalog.pg_get_functiondef(
        function_info.oid
    ) AS installed_function_definition

FROM pg_catalog.pg_proc function_info

JOIN pg_catalog.pg_namespace namespace_info
    ON namespace_info.oid = function_info.pronamespace

WHERE namespace_info.nspname = 'public'
  AND function_info.proname = 'aprm_record_membership_event'

ORDER BY function_info.oid;


/*
|--------------------------------------------------------------------------
| 8. Membership lifecycle function inventory
|--------------------------------------------------------------------------
*/

SELECT
    namespace_info.nspname AS schema_name,
    function_info.proname AS function_name,

    pg_catalog.pg_get_function_identity_arguments(
        function_info.oid
    ) AS function_arguments,

    pg_catalog.pg_get_userbyid(
        function_info.proowner
    ) AS function_owner,

    function_info.prosecdef AS is_security_definer,

    function_info.provolatile AS volatility,

    function_info.proconfig AS function_settings,

    CASE
        WHEN function_info.prosecdef = FALSE
            THEN 'NOT_SECURITY_DEFINER_REVIEW'

        WHEN pg_catalog.pg_get_userbyid(
            function_info.proowner
        ) <> 'aprm_rls_validator'
            THEN 'UNEXPECTED_OWNER'

        ELSE 'SECURITY_DEFINER_OWNER_MATCH'
    END AS assessment

FROM pg_catalog.pg_proc function_info

JOIN pg_catalog.pg_namespace namespace_info
    ON namespace_info.oid = function_info.pronamespace

WHERE namespace_info.nspname = 'public'
  AND function_info.proname IN (
      'aprm_manage_tenant_membership',
      'aprm_reopen_tenant_membership',
      'aprm_assign_tenant_role',
      'aprm_record_membership_event',
      'aprm_is_valid_tenant_context'
  )

ORDER BY
    function_info.proname,
    function_info.oid;


/*
|--------------------------------------------------------------------------
| 9. Membership management function definitions
|--------------------------------------------------------------------------
|
| These definitions are for manual security review.
|--------------------------------------------------------------------------
*/

SELECT
    function_info.proname AS function_name,

    pg_catalog.pg_get_function_identity_arguments(
        function_info.oid
    ) AS function_arguments,

    pg_catalog.pg_get_functiondef(
        function_info.oid
    ) AS installed_function_definition

FROM pg_catalog.pg_proc function_info

JOIN pg_catalog.pg_namespace namespace_info
    ON namespace_info.oid = function_info.pronamespace

WHERE namespace_info.nspname = 'public'
  AND function_info.proname IN (
      'aprm_manage_tenant_membership',
      'aprm_reopen_tenant_membership'
  )

ORDER BY
    function_info.proname,
    function_info.oid;


/*
|--------------------------------------------------------------------------
| 10. Function EXECUTE privileges
|--------------------------------------------------------------------------
*/

SELECT
    function_info.proname AS function_name,

    pg_catalog.pg_get_function_identity_arguments(
        function_info.oid
    ) AS function_arguments,

    CASE
        WHEN acl.grantee = 0
            THEN 'PUBLIC'
        ELSE pg_catalog.pg_get_userbyid(acl.grantee)
    END AS grantee,

    acl.privilege_type,
    acl.is_grantable,

    CASE
        WHEN acl.grantee = 0
            THEN 'PUBLIC_EXECUTE_REVIEW'

        WHEN grantee_role.rolname = 'risk_raymand'
            THEN 'APPLICATION_EXECUTE'

        WHEN grantee_role.rolname = 'aprm_rls_validator'
            THEN 'VALIDATOR_EXECUTE'

        ELSE 'OTHER_ROLE_REVIEW'
    END AS assessment

FROM pg_catalog.pg_proc function_info

JOIN pg_catalog.pg_namespace namespace_info
    ON namespace_info.oid = function_info.pronamespace

CROSS JOIN LATERAL
    pg_catalog.aclexplode(
        COALESCE(
            function_info.proacl,
            pg_catalog.acldefault(
                'f',
                function_info.proowner
            )
        )
    ) AS acl

LEFT JOIN pg_catalog.pg_roles grantee_role
    ON grantee_role.oid = acl.grantee

WHERE namespace_info.nspname = 'public'
  AND function_info.proname IN (
      'aprm_manage_tenant_membership',
      'aprm_reopen_tenant_membership',
      'aprm_assign_tenant_role',
      'aprm_record_membership_event',
      'aprm_is_valid_tenant_context'
  )
  AND acl.privilege_type = 'EXECUTE'

ORDER BY
    function_info.proname,
    grantee;


/*
|--------------------------------------------------------------------------
| 11. Event type constraint inspection
|--------------------------------------------------------------------------
|
| Expected lifecycle event types:
|   INVITED
|   REINVITED
|   ACTIVATED
|   REACTIVATED
|   SUSPENDED
|   REVOKED
|   ROLE_CHANGED
|
| This query displays the installed constraint.
| It does not assume the constraint name.
|--------------------------------------------------------------------------
*/

SELECT
    constraint_info.conname,

    pg_catalog.pg_get_constraintdef(
        constraint_info.oid,
        TRUE
    ) AS event_type_constraint

FROM pg_catalog.pg_constraint constraint_info

JOIN pg_catalog.pg_class table_info
    ON table_info.oid = constraint_info.conrelid

JOIN pg_catalog.pg_namespace schema_info
    ON schema_info.oid = table_info.relnamespace

WHERE schema_info.nspname = 'public'
  AND table_info.relname = 'tenant_membership_events'
  AND constraint_info.contype = 'c'

ORDER BY constraint_info.conname;


/*
|--------------------------------------------------------------------------
| 12. Required lifecycle event types
|--------------------------------------------------------------------------
*/

WITH required_event_types(event_type) AS (
    VALUES
        ('INVITED'),
        ('REINVITED'),
        ('ACTIVATED'),
        ('REACTIVATED'),
        ('SUSPENDED'),
        ('REVOKED'),
        ('ROLE_CHANGED')
),
installed_constraints AS (
    SELECT
        pg_catalog.pg_get_constraintdef(
            constraint_info.oid,
            TRUE
        ) AS definition

    FROM pg_catalog.pg_constraint constraint_info

    JOIN pg_catalog.pg_class table_info
        ON table_info.oid = constraint_info.conrelid

    JOIN pg_catalog.pg_namespace schema_info
        ON schema_info.oid = table_info.relnamespace

    WHERE schema_info.nspname = 'public'
      AND table_info.relname = 'tenant_membership_events'
      AND constraint_info.contype = 'c'
)
SELECT
    required.event_type,

    CASE
        WHEN EXISTS (
            SELECT 1
            FROM installed_constraints installed
            WHERE position(
                quote_literal(required.event_type)
                IN installed.definition
            ) > 0
        )
            THEN 'FOUND_IN_CHECK_CONSTRAINT'

        ELSE 'NOT_FOUND_REVIEW_REQUIRED'
    END AS assessment

FROM required_event_types required

ORDER BY required.event_type;


/*
|--------------------------------------------------------------------------
| 13. Membership event actor-related columns
|--------------------------------------------------------------------------
*/

SELECT
    column_info.column_name,
    column_info.data_type,
    column_info.is_nullable

FROM information_schema.columns column_info

WHERE column_info.table_schema = 'public'
  AND column_info.table_name = 'tenant_membership_events'
  AND column_info.column_name IN (
      'tenant_id',
      'membership_id',
      'user_id',
      'actor_user_id',
      'event_type',
      'metadata',
      'created_at'
  )

ORDER BY column_info.ordinal_position;


/*
|--------------------------------------------------------------------------
| 14. Foreign keys involving membership events
|--------------------------------------------------------------------------
*/

SELECT
    constraint_info.conname AS constraint_name,

    pg_catalog.pg_get_constraintdef(
        constraint_info.oid,
        TRUE
    ) AS constraint_definition,

    constraint_info.convalidated AS is_validated

FROM pg_catalog.pg_constraint constraint_info

JOIN pg_catalog.pg_class table_info
    ON table_info.oid = constraint_info.conrelid

JOIN pg_catalog.pg_namespace schema_info
    ON schema_info.oid = table_info.relnamespace

WHERE schema_info.nspname = 'public'
  AND table_info.relname = 'tenant_membership_events'
  AND constraint_info.contype = 'f'

ORDER BY constraint_info.conname;


/*
|--------------------------------------------------------------------------
| 15. RLS configuration for membership tables
|--------------------------------------------------------------------------
*/

SELECT
    table_info.relname AS table_name,

    table_info.relrowsecurity AS rls_enabled,

    table_info.relforcerowsecurity AS rls_forced,

    CASE
        WHEN table_info.relrowsecurity
         AND table_info.relforcerowsecurity
            THEN 'RLS_ENABLED_AND_FORCED'

        WHEN table_info.relrowsecurity
            THEN 'RLS_ENABLED_NOT_FORCED'

        ELSE 'RLS_DISABLED'
    END AS assessment

FROM pg_catalog.pg_class table_info

JOIN pg_catalog.pg_namespace schema_info
    ON schema_info.oid = table_info.relnamespace

WHERE schema_info.nspname = 'public'
  AND table_info.relname IN (
      'tenant_user_memberships',
      'tenant_membership_events'
  )

ORDER BY table_info.relname;


/*
|--------------------------------------------------------------------------
| 16. Membership policy inventory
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

FROM pg_catalog.pg_policies

WHERE schemaname = 'public'
  AND tablename IN (
      'tenant_user_memberships',
      'tenant_membership_events'
  )

ORDER BY
    tablename,
    cmd,
    policyname;


/*
|--------------------------------------------------------------------------
| 17. Membership trigger status summary
|--------------------------------------------------------------------------
*/

SELECT
    COUNT(*) FILTER (
        WHERE NOT trigger_info.tgisinternal
    ) AS user_trigger_count,

    COUNT(*) FILTER (
        WHERE NOT trigger_info.tgisinternal
          AND trigger_info.tgenabled <> 'D'
    ) AS enabled_user_trigger_count,

    COUNT(*) FILTER (
        WHERE NOT trigger_info.tgisinternal
          AND function_info.proname =
              'aprm_record_membership_event'
    ) AS event_trigger_count,

    CASE
        WHEN COUNT(*) FILTER (
            WHERE NOT trigger_info.tgisinternal
              AND trigger_info.tgenabled <> 'D'
              AND function_info.proname =
                  'aprm_record_membership_event'
        ) > 0
            THEN 'EVENT_TRIGGER_PRESENT_AND_ENABLED'

        ELSE 'EVENT_TRIGGER_MISSING_OR_DISABLED'
    END AS assessment

FROM pg_catalog.pg_trigger trigger_info

JOIN pg_catalog.pg_class table_info
    ON table_info.oid = trigger_info.tgrelid

JOIN pg_catalog.pg_namespace schema_info
    ON schema_info.oid = table_info.relnamespace

JOIN pg_catalog.pg_proc function_info
    ON function_info.oid = trigger_info.tgfoid

WHERE schema_info.nspname = 'public'
  AND table_info.relname = 'tenant_user_memberships';


/*
|--------------------------------------------------------------------------
| 18. Final inventory
|--------------------------------------------------------------------------
*/

SELECT
    'MEMBERSHIP_LIFECYCLE_AUDIT' AS audit_name,

    CURRENT_TIMESTAMP AS audit_timestamp,

    current_database() AS database_name,

    current_user AS audit_database_user,

    'METADATA_INSPECTION_ONLY' AS audit_mode,

    'MANUAL_REVIEW_REQUIRED' AS final_assessment;


COMMIT;
