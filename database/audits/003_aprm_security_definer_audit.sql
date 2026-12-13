/*
|--------------------------------------------------------------------------
| APRM Security Audit 003
|--------------------------------------------------------------------------
| File:
|   database/audits/003_aprm_security_definer_audit.sql
|
| Purpose:
|   Read-only audit of SECURITY DEFINER functions.
|
| Target application role:
|   risk_raymand
|
| Expected privileged function owner:
|   aprm_rls_validator
|
| PostgreSQL:
|   15+
|
| IMPORTANT:
|   Run with a database administrator/audit account.
|   This script does not modify database objects or privileges.
|--------------------------------------------------------------------------
*/

BEGIN;

SET TRANSACTION READ ONLY;

SET LOCAL statement_timeout = '60s';
SET LOCAL lock_timeout = '5s';


/*
|--------------------------------------------------------------------------
| 1. SECURITY DEFINER functions
|--------------------------------------------------------------------------
*/

SELECT
    n.nspname AS schema_name,
    p.proname AS function_name,
    pg_get_function_identity_arguments(p.oid)
        AS function_arguments,
    pg_get_userbyid(p.proowner)
        AS function_owner,
    p.prosecdef AS is_security_definer,
    p.provolatile AS volatility,
    p.proleakproof AS is_leakproof,
    p.proconfig AS function_settings
FROM pg_catalog.pg_proc p
JOIN pg_catalog.pg_namespace n
    ON n.oid = p.pronamespace
WHERE p.prosecdef = TRUE
  AND n.nspname NOT IN (
      'pg_catalog',
      'information_schema'
  )
ORDER BY
    n.nspname,
    p.proname;


/*
|--------------------------------------------------------------------------
| 2. Function owner role configuration
|--------------------------------------------------------------------------
*/

SELECT
    n.nspname AS schema_name,
    p.proname AS function_name,
    pg_get_userbyid(p.proowner) AS owner_name,

    r.rolsuper AS owner_is_superuser,
    r.rolinherit AS owner_inherits_privileges,
    r.rolcreaterole AS owner_can_create_roles,
    r.rolcreatedb AS owner_can_create_database,
    r.rolcanlogin AS owner_can_login,
    r.rolreplication AS owner_has_replication,

    r.rolbypassrls AS owner_bypasses_rls,

    CASE
        WHEN r.rolname = 'aprm_rls_validator'
            THEN 'EXPECTED_OWNER'
        ELSE 'REVIEW_REQUIRED'
    END AS owner_assessment

FROM pg_catalog.pg_proc p
JOIN pg_catalog.pg_namespace n
    ON n.oid = p.pronamespace
JOIN pg_catalog.pg_roles r
    ON r.oid = p.proowner
WHERE p.prosecdef = TRUE
  AND n.nspname NOT IN (
      'pg_catalog',
      'information_schema'
  )
ORDER BY
    owner_assessment,
    n.nspname,
    p.proname;


/*
|--------------------------------------------------------------------------
| 3. SECURITY DEFINER search_path audit
|--------------------------------------------------------------------------
|
| Review rules:
| - Missing search_path: HIGH RISK
| - "$user" in search_path: REVIEW
| - pg_temp in search_path: REVIEW
| - public in search_path: REVIEW
|
| A fixed search_path is preferred.
| For sensitive functions, explicitly schema-qualify objects.
|--------------------------------------------------------------------------
*/

WITH security_definer_functions AS (
    SELECT
        p.oid,
        n.nspname AS schema_name,
        p.proname AS function_name,
        pg_get_function_identity_arguments(p.oid)
            AS function_arguments,
        p.proconfig
    FROM pg_catalog.pg_proc p
    JOIN pg_catalog.pg_namespace n
        ON n.oid = p.pronamespace
    WHERE p.prosecdef = TRUE
      AND n.nspname NOT IN (
          'pg_catalog',
          'information_schema'
      )
),
settings AS (
    SELECT
        f.*,
        setting.search_path_setting
    FROM security_definer_functions f
    LEFT JOIN LATERAL (
        SELECT
            split_part(config, '=', 2)
                AS search_path_setting
        FROM unnest(
            COALESCE(f.proconfig, ARRAY[]::text[])
        ) AS config
        WHERE config LIKE 'search_path=%'
        LIMIT 1
    ) setting ON TRUE
)
SELECT
    schema_name,
    function_name,
    function_arguments,
    search_path_setting,

    CASE
        WHEN search_path_setting IS NULL
            THEN 'HIGH_RISK_MISSING_SEARCH_PATH'

        WHEN search_path_setting ~ '(^|,)[[:space:]]*"?\\$user"?([[:space:]]*,|$)'
            THEN 'REVIEW_USER_SCHEMA'

        WHEN search_path_setting ~ '(^|,)[[:space:]]*"?pg_temp"?([[:space:]]*,|$)'
            THEN 'REVIEW_TEMP_SCHEMA'

        WHEN search_path_setting ~ '(^|,)[[:space:]]*"?public"?([[:space:]]*,|$)'
            THEN 'REVIEW_PUBLIC_SCHEMA'

        ELSE 'REVIEW_FIXED_SEARCH_PATH'
    END AS search_path_assessment

FROM settings
ORDER BY
    search_path_assessment,
    schema_name,
    function_name;


/*
|--------------------------------------------------------------------------
| 4. Function EXECUTE privileges
|--------------------------------------------------------------------------
|
| Includes effective default ACLs when proacl is NULL.
| PUBLIC is represented by grantee = 0.
|--------------------------------------------------------------------------
*/

SELECT
    n.nspname AS schema_name,
    p.proname AS function_name,
    pg_get_function_identity_arguments(p.oid)
        AS function_arguments,

    CASE
        WHEN acl.grantee = 0
            THEN 'PUBLIC'
        ELSE pg_get_userbyid(acl.grantee)
    END AS grantee,

    acl.privilege_type,
    acl.is_grantable,

    CASE
        WHEN acl.grantee = 0
            THEN 'PUBLIC_EXECUTE_REVIEW_REQUIRED'

        WHEN grantee_role.rolname = 'risk_raymand'
            THEN 'APPLICATION_ROLE_EXECUTE'

        WHEN grantee_role.rolname = 'aprm_rls_validator'
            THEN 'VALIDATOR_ROLE_EXECUTE'

        ELSE 'OTHER_ROLE_EXECUTE_REVIEW'
    END AS privilege_assessment

FROM pg_catalog.pg_proc p
JOIN pg_catalog.pg_namespace n
    ON n.oid = p.pronamespace

CROSS JOIN LATERAL
    pg_catalog.aclexplode(
        COALESCE(
            p.proacl,
            pg_catalog.acldefault('f', p.proowner)
        )
    ) AS acl

LEFT JOIN pg_catalog.pg_roles grantee_role
    ON grantee_role.oid = acl.grantee

WHERE p.prosecdef = TRUE
  AND n.nspname NOT IN (
      'pg_catalog',
      'information_schema'
  )
  AND acl.privilege_type = 'EXECUTE'

ORDER BY
    n.nspname,
    p.proname,
    grantee;


/*
|--------------------------------------------------------------------------
| 5. Application role effective EXECUTE access
|--------------------------------------------------------------------------
*/

SELECT
    n.nspname AS schema_name,
    p.proname AS function_name,
    pg_get_function_identity_arguments(p.oid)
        AS function_arguments,

    pg_catalog.has_function_privilege(
        app_role.oid,
        p.oid,
        'EXECUTE'
    ) AS risk_raymand_can_execute,

    pg_catalog.has_function_privilege(
        validator_role.oid,
        p.oid,
        'EXECUTE'
    ) AS validator_can_execute

FROM pg_catalog.pg_proc p
JOIN pg_catalog.pg_namespace n
    ON n.oid = p.pronamespace

CROSS JOIN pg_catalog.pg_roles app_role
CROSS JOIN pg_catalog.pg_roles validator_role

WHERE p.prosecdef = TRUE
  AND n.nspname NOT IN (
      'pg_catalog',
      'information_schema'
  )
  AND app_role.rolname = 'risk_raymand'
  AND validator_role.rolname = 'aprm_rls_validator'

ORDER BY
    n.nspname,
    p.proname;


/*
|--------------------------------------------------------------------------
| 6. SECURITY DEFINER functions not owned by validator
|--------------------------------------------------------------------------
*/

SELECT
    n.nspname AS schema_name,
    p.proname AS function_name,
    pg_get_function_identity_arguments(p.oid)
        AS function_arguments,

    pg_get_userbyid(p.proowner)
        AS actual_owner,

    'OWNER_MISMATCH' AS finding

FROM pg_catalog.pg_proc p
JOIN pg_catalog.pg_namespace n
    ON n.oid = p.pronamespace

WHERE p.prosecdef = TRUE
  AND n.nspname NOT IN (
      'pg_catalog',
      'information_schema'
  )
  AND pg_get_userbyid(p.proowner)
      <> 'aprm_rls_validator'

ORDER BY
    n.nspname,
    p.proname;


/*
|--------------------------------------------------------------------------
| 7. SECURITY DEFINER functions with PUBLIC EXECUTE
|--------------------------------------------------------------------------
*/

SELECT
    n.nspname AS schema_name,
    p.proname AS function_name,
    pg_get_function_identity_arguments(p.oid)
        AS function_arguments,

    'PUBLIC_CAN_EXECUTE' AS finding

FROM pg_catalog.pg_proc p
JOIN pg_catalog.pg_namespace n
    ON n.oid = p.pronamespace

CROSS JOIN LATERAL
    pg_catalog.aclexplode(
        COALESCE(
            p.proacl,
            pg_catalog.acldefault('f', p.proowner)
        )
    ) AS acl

WHERE p.prosecdef = TRUE
  AND n.nspname NOT IN (
      'pg_catalog',
      'information_schema'
  )
  AND acl.grantee = 0
  AND acl.privilege_type = 'EXECUTE'

ORDER BY
    n.nspname,
    p.proname;


/*
|--------------------------------------------------------------------------
| 8. Validator role configuration
|--------------------------------------------------------------------------
*/

SELECT
    rolname,
    rolsuper,
    rolinherit,
    rolcreaterole,
    rolcreatedb,
    rolcanlogin,
    rolreplication,
    rolbypassrls,

    CASE
        WHEN rolname <> 'aprm_rls_validator'
            THEN 'UNEXPECTED_ROLE'
        WHEN rolsuper = TRUE
            THEN 'CRITICAL_SUPERUSER'
        WHEN rolcanlogin = TRUE
            THEN 'REVIEW_LOGIN_ENABLED'
        WHEN rolbypassrls = TRUE
            THEN 'EXPECTED_BYPASSRLS'
        ELSE 'REVIEW_BYPASSRLS_DISABLED'
    END AS role_assessment

FROM pg_catalog.pg_roles
WHERE rolname = 'aprm_rls_validator';


/*
|--------------------------------------------------------------------------
| 9. Application role configuration
|--------------------------------------------------------------------------
*/

SELECT
    rolname,
    rolsuper,
    rolinherit,
    rolcreaterole,
    rolcreatedb,
    rolcanlogin,
    rolreplication,
    rolbypassrls,

    CASE
        WHEN rolsuper = TRUE
            THEN 'CRITICAL_SUPERUSER'
        WHEN rolcanlogin = FALSE
            THEN 'APPLICATION_LOGIN_DISABLED'
        WHEN rolbypassrls = TRUE
            THEN 'CRITICAL_BYPASSRLS'
        ELSE 'REVIEW_ROLE_CONFIGURATION'
    END AS role_assessment

FROM pg_catalog.pg_roles
WHERE rolname = 'risk_raymand';


/*
|--------------------------------------------------------------------------
| 10. Direct or indirect membership in validator role
|--------------------------------------------------------------------------
*/

SELECT
    member_role.rolname AS member_role,
    parent_role.rolname AS granted_role,
    membership.admin_option

FROM pg_catalog.pg_auth_members membership

JOIN pg_catalog.pg_roles member_role
    ON member_role.oid = membership.member

JOIN pg_catalog.pg_roles parent_role
    ON parent_role.oid = membership.roleid

WHERE parent_role.rolname = 'aprm_rls_validator'
   OR member_role.rolname = 'risk_raymand'

ORDER BY
    member_role.rolname,
    parent_role.rolname;


COMMIT;
