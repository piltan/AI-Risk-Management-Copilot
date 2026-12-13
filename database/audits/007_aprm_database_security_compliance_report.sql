/*
|--------------------------------------------------------------------------
| APRM Security Audit 007
|--------------------------------------------------------------------------
| File:
|   database/audits/007_aprm_database_security_compliance_report.sql
|
| Purpose:
|   Consolidated database security compliance report.
|
| Application role:
|   risk_raymand
|
| Privileged role:
|   aprm_rls_validator
|
| PostgreSQL:
|   15+
|
| READ ONLY
|
| IMPORTANT:
|   This report evaluates database metadata.
|   It does not replace application-level penetration testing.
|--------------------------------------------------------------------------
*/

BEGIN;

SET TRANSACTION READ ONLY;

SET LOCAL statement_timeout = '60s';
SET LOCAL lock_timeout = '5s';


/*
|--------------------------------------------------------------------------
| 1. Database identity
|--------------------------------------------------------------------------
*/

SELECT
    current_database() AS database_name,
    current_user AS audit_user,
    session_user AS session_user,
    current_timestamp AS audit_timestamp,
    current_setting('server_version') AS postgres_version,
    current_setting('server_version_num') AS postgres_version_number;


/*
|--------------------------------------------------------------------------
| 2. Required role compliance
|--------------------------------------------------------------------------
*/

WITH expected_roles AS (
    SELECT
        'risk_raymand'::text AS role_name,
        TRUE AS expected_login,
        FALSE AS expected_superuser,
        FALSE AS expected_bypassrls

    UNION ALL

    SELECT
        'aprm_rls_validator',
        FALSE,
        FALSE,
        TRUE
)
SELECT
    expected.role_name,

    roles.rolcanlogin AS actual_login,
    roles.rolsuper AS actual_superuser,
    roles.rolbypassrls AS actual_bypassrls,

    CASE
        WHEN roles.oid IS NULL
            THEN 'CRITICAL_ROLE_MISSING'

        WHEN roles.rolcanlogin
             IS DISTINCT FROM expected.expected_login
          OR roles.rolsuper
             IS DISTINCT FROM expected.expected_superuser
          OR roles.rolbypassrls
             IS DISTINCT FROM expected.expected_bypassrls
            THEN 'ROLE_CONFIGURATION_MISMATCH'

        ELSE 'BASELINE_ROLE_CONFIGURATION_OK'
    END AS assessment

FROM expected_roles expected

LEFT JOIN pg_catalog.pg_roles roles
    ON roles.rolname = expected.role_name

ORDER BY expected.role_name;


/*
|--------------------------------------------------------------------------
| 3. Application role membership path to validator
|--------------------------------------------------------------------------
*/

WITH RECURSIVE role_paths AS (

    SELECT
        role_info.oid AS role_oid,
        ARRAY[role_info.oid]::oid[] AS path

    FROM pg_catalog.pg_roles role_info

    WHERE role_info.rolname = 'risk_raymand'

    UNION ALL

    SELECT
        membership.roleid,
        role_paths.path || membership.roleid

    FROM role_paths

    JOIN pg_catalog.pg_auth_members membership
        ON membership.member = role_paths.role_oid

    WHERE NOT membership.roleid = ANY(role_paths.path)
)

SELECT
    EXISTS (
        SELECT 1
        FROM role_paths
        JOIN pg_catalog.pg_roles role_info
            ON role_info.oid = role_paths.role_oid
        WHERE role_info.rolname = 'aprm_rls_validator'
    ) AS validator_membership_found,

    CASE
        WHEN EXISTS (
            SELECT 1
            FROM role_paths
            JOIN pg_catalog.pg_roles role_info
                ON role_info.oid = role_paths.role_oid
            WHERE role_info.rolname = 'aprm_rls_validator'
        )
            THEN 'CRITICAL_ROLE_ESCALATION_PATH'

        ELSE 'NO_VALIDATOR_MEMBERSHIP_PATH'
    END AS assessment;


/*
|--------------------------------------------------------------------------
| 4. SECURITY DEFINER ownership summary
|--------------------------------------------------------------------------
*/

SELECT
    COUNT(*) AS total_security_definer_functions,

    COUNT(*) FILTER (
        WHERE pg_catalog.pg_get_userbyid(
            function_info.proowner
        ) = 'aprm_rls_validator'
    ) AS validator_owned_functions,

    COUNT(*) FILTER (
        WHERE pg_catalog.pg_get_userbyid(
            function_info.proowner
        ) <> 'aprm_rls_validator'
    ) AS unexpected_owner_functions,

    CASE
        WHEN COUNT(*) = 0
            THEN 'NO_SECURITY_DEFINER_FUNCTIONS_FOUND'

        WHEN COUNT(*) FILTER (
            WHERE pg_catalog.pg_get_userbyid(
                function_info.proowner
            ) <> 'aprm_rls_validator'
        ) > 0
            THEN 'REVIEW_UNEXPECTED_FUNCTION_OWNERS'

        ELSE 'OWNER_BASELINE_OK'
    END AS assessment

FROM pg_catalog.pg_proc function_info

JOIN pg_catalog.pg_namespace namespace_info
    ON namespace_info.oid = function_info.pronamespace

WHERE function_info.prosecdef = TRUE
  AND namespace_info.nspname NOT IN (
      'pg_catalog',
      'information_schema'
  );


/*
|--------------------------------------------------------------------------
| 5. SECURITY DEFINER search_path summary
|--------------------------------------------------------------------------
*/

SELECT
    COUNT(*) AS total_functions,

    COUNT(*) FILTER (
        WHERE NOT EXISTS (
            SELECT 1
            FROM unnest(
                COALESCE(
                    function_info.proconfig,
                    ARRAY[]::text[]
                )
            ) AS setting
            WHERE setting LIKE 'search_path=%'
        )
    ) AS functions_without_explicit_search_path,

    CASE
        WHEN COUNT(*) FILTER (
            WHERE NOT EXISTS (
                SELECT 1
                FROM unnest(
                    COALESCE(
                        function_info.proconfig,
                        ARRAY[]::text[]
                    )
                ) AS setting
                WHERE setting LIKE 'search_path=%'
            )
        ) > 0
            THEN 'REVIEW_MISSING_SEARCH_PATH'

        ELSE 'EXPLICIT_SEARCH_PATH_PRESENT'
    END AS assessment

FROM pg_catalog.pg_proc function_info

JOIN pg_catalog.pg_namespace namespace_info
    ON namespace_info.oid = function_info.pronamespace

WHERE function_info.prosecdef = TRUE
  AND namespace_info.nspname NOT IN (
      'pg_catalog',
      'information_schema'
  );


/*
|--------------------------------------------------------------------------
| 6. PUBLIC EXECUTE summary
|--------------------------------------------------------------------------
*/

SELECT
    COUNT(DISTINCT function_info.oid)
        AS security_definer_functions,

    COUNT(DISTINCT function_info.oid) FILTER (
        WHERE acl.grantee = 0
          AND acl.privilege_type = 'EXECUTE'
    ) AS functions_executable_by_public,

    CASE
        WHEN COUNT(DISTINCT function_info.oid) FILTER (
            WHERE acl.grantee = 0
              AND acl.privilege_type = 'EXECUTE'
        ) > 0
            THEN 'REVIEW_PUBLIC_EXECUTE'

        ELSE 'NO_PUBLIC_EXECUTE_FOUND'
    END AS assessment

FROM pg_catalog.pg_proc function_info

JOIN pg_catalog.pg_namespace namespace_info
    ON namespace_info.oid = function_info.pronamespace

LEFT JOIN LATERAL
    pg_catalog.aclexplode(
        COALESCE(
            function_info.proacl,
            pg_catalog.acldefault(
                'f',
                function_info.proowner
            )
        )
    ) AS acl
    ON TRUE

WHERE function_info.prosecdef = TRUE
  AND namespace_info.nspname NOT IN (
      'pg_catalog',
      'information_schema'
  );


/*
|--------------------------------------------------------------------------
| 7. Tenant table RLS compliance
|--------------------------------------------------------------------------
*/

WITH tenant_tables AS (
    SELECT
        table_info.oid,
        namespace_info.nspname AS schema_name,
        table_info.relname AS table_name,
        table_info.relrowsecurity,
        table_info.relforcerowsecurity

    FROM pg_catalog.pg_class table_info

    JOIN pg_catalog.pg_namespace namespace_info
        ON namespace_info.oid = table_info.relnamespace

    WHERE table_info.relkind IN ('r', 'p')
      AND namespace_info.nspname = 'public'

      AND EXISTS (
          SELECT 1
          FROM pg_catalog.pg_attribute attribute_info
          WHERE attribute_info.attrelid = table_info.oid
            AND attribute_info.attname = 'tenant_id'
            AND attribute_info.attnum > 0
            AND NOT attribute_info.attisdropped
      )
)
SELECT
    schema_name,
    table_name,
    relrowsecurity AS rls_enabled,
    relforcerowsecurity AS rls_forced,

    CASE
        WHEN relrowsecurity
         AND relforcerowsecurity
            THEN 'RLS_BASELINE_OK'

        WHEN relrowsecurity
            THEN 'RLS_NOT_FORCED'

        ELSE 'RLS_DISABLED'
    END AS assessment

FROM tenant_tables

ORDER BY table_name;


/*
|--------------------------------------------------------------------------
| 8. Critical secret table privileges
|--------------------------------------------------------------------------
*/

SELECT
    role_info.rolname AS role_name,

    CASE
        WHEN to_regclass(
            'public.aprm_context_secrets'
        ) IS NULL
            THEN 'SECRET_TABLE_MISSING'

        WHEN pg_catalog.has_table_privilege(
            role_info.oid,
            'public.aprm_context_secrets',
            'SELECT'
        )
         AND role_info.rolname = 'risk_raymand'
            THEN 'CRITICAL_SECRET_READ_ACCESS'

        WHEN role_info.rolname = 'risk_raymand'
            THEN 'NO_DIRECT_SECRET_SELECT'

        ELSE 'VALIDATOR_PRIVILEGES_REQUIRE_REVIEW'
    END AS assessment

FROM pg_catalog.pg_roles role_info

WHERE role_info.rolname IN (
    'risk_raymand',
    'aprm_rls_validator'
)

ORDER BY role_info.rolname;


/*
|--------------------------------------------------------------------------
| 9. Membership direct write access
|--------------------------------------------------------------------------
*/

SELECT
    role_info.rolname AS role_name,

    CASE
        WHEN to_regclass(
            'public.tenant_user_memberships'
        ) IS NULL
            THEN 'MEMBERSHIP_TABLE_MISSING'

        WHEN role_info.rolname = 'risk_raymand'
         AND (
             pg_catalog.has_table_privilege(
                 role_info.oid,
                 'public.tenant_user_memberships',
                 'INSERT'
             )
             OR pg_catalog.has_table_privilege(
                 role_info.oid,
                 'public.tenant_user_memberships',
                 'UPDATE'
             )
             OR pg_catalog.has_table_privilege(
                 role_info.oid,
                 'public.tenant_user_memberships',
                 'DELETE'
             )
         )
            THEN 'REVIEW_DIRECT_MEMBERSHIP_WRITE'

        WHEN role_info.rolname = 'risk_raymand'
            THEN 'NO_DIRECT_MEMBERSHIP_WRITE'

        ELSE 'VALIDATOR_ACCESS_REQUIRES_REVIEW'
    END AS assessment

FROM pg_catalog.pg_roles role_info

WHERE role_info.rolname IN (
    'risk_raymand',
    'aprm_rls_validator'
)

ORDER BY role_info.rolname;


/*
|--------------------------------------------------------------------------
| 10. Membership event direct write access
|--------------------------------------------------------------------------
*/

SELECT
    role_info.rolname AS role_name,

    CASE
        WHEN to_regclass(
            'public.tenant_membership_events'
        ) IS NULL
            THEN 'EVENT_TABLE_MISSING'

        WHEN role_info.rolname = 'risk_raymand'
         AND (
             pg_catalog.has_table_privilege(
                 role_info.oid,
                 'public.tenant_membership_events',
                 'INSERT'
             )
             OR pg_catalog.has_table_privilege(
                 role_info.oid,
                 'public.tenant_membership_events',
                 'UPDATE'
             )
             OR pg_catalog.has_table_privilege(
                 role_info.oid,
                 'public.tenant_membership_events',
                 'DELETE'
             )
         )
            THEN 'CRITICAL_EVENT_TAMPERING_ACCESS'

        WHEN role_info.rolname = 'risk_raymand'
            THEN 'NO_DIRECT_EVENT_WRITE'

        ELSE 'VALIDATOR_ACCESS_REQUIRES_REVIEW'
    END AS assessment

FROM pg_catalog.pg_roles role_info

WHERE role_info.rolname IN (
    'risk_raymand',
    'aprm_rls_validator'
)

ORDER BY role_info.rolname;


/*
|--------------------------------------------------------------------------
| 11. Membership lifecycle trigger
|--------------------------------------------------------------------------
*/

SELECT
    COUNT(*) FILTER (
        WHERE NOT trigger_info.tgisinternal
    ) AS user_triggers,

    COUNT(*) FILTER (
        WHERE NOT trigger_info.tgisinternal
          AND trigger_info.tgenabled <> 'D'
          AND function_info.proname =
              'aprm_record_membership_event'
    ) AS enabled_event_triggers,

    CASE
        WHEN COUNT(*) FILTER (
            WHERE NOT trigger_info.tgisinternal
              AND trigger_info.tgenabled <> 'D'
              AND function_info.proname =
                  'aprm_record_membership_event'
        ) > 0
            THEN 'EVENT_TRIGGER_PRESENT'

        ELSE 'EVENT_TRIGGER_MISSING_OR_DISABLED'
    END AS assessment

FROM pg_catalog.pg_trigger trigger_info

JOIN pg_catalog.pg_class table_info
    ON table_info.oid = trigger_info.tgrelid

JOIN pg_catalog.pg_namespace namespace_info
    ON namespace_info.oid = table_info.relnamespace

JOIN pg_catalog.pg_proc function_info
    ON function_info.oid = trigger_info.tgfoid

WHERE namespace_info.nspname = 'public'
  AND table_info.relname = 'tenant_user_memberships';


/*
|--------------------------------------------------------------------------
| 12. Membership event types
|--------------------------------------------------------------------------
*/

SELECT
    constraint_info.conname AS constraint_name,

    pg_catalog.pg_get_constraintdef(
        constraint_info.oid,
        TRUE
    ) AS constraint_definition

FROM pg_catalog.pg_constraint constraint_info

JOIN pg_catalog.pg_class table_info
    ON table_info.oid = constraint_info.conrelid

JOIN pg_catalog.pg_namespace namespace_info
    ON namespace_info.oid = table_info.relnamespace

WHERE namespace_info.nspname = 'public'
  AND table_info.relname = 'tenant_membership_events'
  AND constraint_info.contype = 'c'

ORDER BY constraint_info.conname;


/*
|--------------------------------------------------------------------------
| 13. Security policy inventory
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

ORDER BY
    tablename,
    cmd,
    policyname;


/*
|--------------------------------------------------------------------------
| 14. Security findings inventory
|--------------------------------------------------------------------------
|
| This is an inventory of metadata-based findings.
| It is not an automatic certification decision.
|--------------------------------------------------------------------------
*/

WITH findings AS (

    SELECT
        'ROLE_001'::text AS finding_code,
        'CRITICAL'::text AS severity,
        'Application role must not bypass RLS'::text
            AS finding_description,

        CASE
            WHEN EXISTS (
                SELECT 1
                FROM pg_catalog.pg_roles
                WHERE rolname = 'risk_raymand'
                  AND rolbypassrls = TRUE
            )
                THEN 'FAIL'
            WHEN EXISTS (
                SELECT 1
                FROM pg_catalog.pg_roles
                WHERE rolname = 'risk_raymand'
            )
                THEN 'PASS'
            ELSE 'NOT_ASSESSED'
        END AS finding_status

    UNION ALL

    SELECT
        'ROLE_002',
        'CRITICAL',
        'Application role must not be superuser',

        CASE
            WHEN EXISTS (
                SELECT 1
                FROM pg_catalog.pg_roles
                WHERE rolname = 'risk_raymand'
                  AND rolsuper = TRUE
            )
                THEN 'FAIL'
            WHEN EXISTS (
                SELECT 1
                FROM pg_catalog.pg_roles
                WHERE rolname = 'risk_raymand'
            )
                THEN 'PASS'
            ELSE 'NOT_ASSESSED'
        END

    UNION ALL

    SELECT
        'ROLE_003',
        'CRITICAL',
        'Application role must not inherit validator membership',

        CASE
            WHEN EXISTS (
                WITH RECURSIVE role_paths AS (
                    SELECT
                        role_info.oid AS role_oid,
                        ARRAY[role_info.oid]::oid[] AS path
                    FROM pg_catalog.pg_roles role_info
                    WHERE role_info.rolname = 'risk_raymand'

                    UNION ALL

                    SELECT
                        membership.roleid,
                        role_paths.path || membership.roleid
                    FROM role_paths
                    JOIN pg_catalog.pg_auth_members membership
                        ON membership.member = role_paths.role_oid
                    WHERE NOT membership.roleid = ANY(role_paths.path)
                )
                SELECT 1
                FROM role_paths
                JOIN pg_catalog.pg_roles role_info
                    ON role_info.oid = role_paths.role_oid
                WHERE role_info.rolname = 'aprm_rls_validator'
            )
                THEN 'FAIL'
            WHEN EXISTS (
                SELECT 1
                FROM pg_catalog.pg_roles
                WHERE rolname = 'risk_raymand'
            )
                THEN 'PASS'
            ELSE 'NOT_ASSESSED'
        END

    UNION ALL

    SELECT
        'SECRET_001',
        'CRITICAL',
        'Application role must not read context secrets',

        CASE
            WHEN to_regclass(
                'public.aprm_context_secrets'
            ) IS NULL
                THEN 'NOT_ASSESSED'
            WHEN pg_catalog.has_table_privilege(
                'risk_raymand',
                'public.aprm_context_secrets',
                'SELECT'
            )
                THEN 'FAIL'
            ELSE 'PASS'
        END

    UNION ALL

    SELECT
        'MEMBER_001',
        'HIGH',
        'Application role must not directly modify memberships',

        CASE
            WHEN to_regclass(
                'public.tenant_user_memberships'
            ) IS NULL
                THEN 'NOT_ASSESSED'
            WHEN
                pg_catalog.has_table_privilege(
                    'risk_raymand',
                    'public.tenant_user_memberships',
                    'INSERT'
                )
                OR pg_catalog.has_table_privilege(
                    'risk_raymand',
                    'public.tenant_user_memberships',
                    'UPDATE'
                )
                OR pg_catalog.has_table_privilege(
                    'risk_raymand',
                    'public.tenant_user_memberships',
                    'DELETE'
                )
                THEN 'FAIL'
            ELSE 'PASS'
        END

    UNION ALL

    SELECT
        'EVENT_001',
        'CRITICAL',
        'Application role must not directly modify audit events',

        CASE
            WHEN to_regclass(
                'public.tenant_membership_events'
            ) IS NULL
                THEN 'NOT_ASSESSED'
            WHEN
                pg_catalog.has_table_privilege(
                    'risk_raymand',
                    'public.tenant_membership_events',
                    'INSERT'
                )
                OR pg_catalog.has_table_privilege(
                    'risk_raymand',
                    'public.tenant_membership_events',
                    'UPDATE'
                )
                OR pg_catalog.has_table_privilege(
                    'risk_raymand',
                    'public.tenant_membership_events',
                    'DELETE'
                )
                THEN 'FAIL'
            ELSE 'PASS'
        END

    UNION ALL

    SELECT
        'RLS_001',
        'CRITICAL',
        'All public tenant tables must enable and force RLS',

        CASE
            WHEN EXISTS (
                SELECT 1
                FROM pg_catalog.pg_class table_info
                JOIN pg_catalog.pg_namespace namespace_info
                    ON namespace_info.oid = table_info.relnamespace
                WHERE namespace_info.nspname = 'public'
                  AND table_info.relkind IN ('r', 'p')
                  AND EXISTS (
                      SELECT 1
                      FROM pg_catalog.pg_attribute attribute_info
                      WHERE attribute_info.attrelid = table_info.oid
                        AND attribute_info.attname = 'tenant_id'
                        AND attribute_info.attnum > 0
                        AND NOT attribute_info.attisdropped
                  )
                  AND (
                      NOT table_info.relrowsecurity
                      OR NOT table_info.relforcerowsecurity
                  )
            )
                THEN 'FAIL'
            ELSE 'PASS'
        END
)

SELECT
    finding_code,
    severity,
    finding_description,
    finding_status

FROM findings

ORDER BY
    CASE severity
        WHEN 'CRITICAL' THEN 1
        WHEN 'HIGH' THEN 2
        WHEN 'MEDIUM' THEN 3
        ELSE 4
    END,
    finding_code;


/*
|--------------------------------------------------------------------------
| 15. Summary
|--------------------------------------------------------------------------
*/

SELECT
    'APRM_DATABASE_SECURITY_COMPLIANCE' AS report_name,

    current_database() AS database_name,

    CURRENT_TIMESTAMP AS generated_at,

    current_user AS generated_by,

    'METADATA_BASED_REVIEW' AS report_type,

    'NOT_A_SECURITY_CERTIFICATION' AS report_status;


COMMIT;
