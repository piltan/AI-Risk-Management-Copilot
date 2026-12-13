/*
|--------------------------------------------------------------------------
| APRM Security Audit 004
|--------------------------------------------------------------------------
| File:
|   database/audits/004_aprm_role_membership_audit.sql
|
| Purpose:
|   Audit PostgreSQL role memberships and effective privileges.
|
| Target application role:
|   risk_raymand
|
| Privileged validator role:
|   aprm_rls_validator
|
| PostgreSQL:
|   15+
|
| Read-only audit.
|--------------------------------------------------------------------------
*/

BEGIN;

SET TRANSACTION READ ONLY;

SET LOCAL statement_timeout = '60s';
SET LOCAL lock_timeout = '5s';


/*
|--------------------------------------------------------------------------
| 1. Verify required roles exist
|--------------------------------------------------------------------------
*/

SELECT
    required.role_name,
    roles.oid IS NOT NULL AS role_exists,
    CASE
        WHEN roles.oid IS NULL THEN 'MISSING_ROLE'
        ELSE 'EXISTS'
    END AS assessment
FROM (
    VALUES
        ('risk_raymand'),
        ('aprm_rls_validator')
) AS required(role_name)
LEFT JOIN pg_catalog.pg_roles roles
    ON roles.rolname = required.role_name;


/*
|--------------------------------------------------------------------------
| 2. Direct role memberships
|--------------------------------------------------------------------------
*/

SELECT
    member_role.rolname AS member_role,
    granted_role.rolname AS granted_role,
    membership.admin_option,
    membership.inherit_option,
    membership.set_option
FROM pg_catalog.pg_auth_members membership
JOIN pg_catalog.pg_roles member_role
    ON member_role.oid = membership.member
JOIN pg_catalog.pg_roles granted_role
    ON granted_role.oid = membership.roleid
WHERE member_role.rolname IN (
    'risk_raymand',
    'aprm_rls_validator'
)
   OR granted_role.rolname IN (
    'risk_raymand',
    'aprm_rls_validator'
)
ORDER BY
    member_role.rolname,
    granted_role.rolname;


/*
|--------------------------------------------------------------------------
| 3. Recursive membership paths from application role
|--------------------------------------------------------------------------
|
| This identifies direct and indirect membership paths.
|--------------------------------------------------------------------------
*/

WITH RECURSIVE role_paths AS (

    SELECT
        app_role.oid AS start_role_oid,
        app_role.oid AS current_role_oid,
        ARRAY[app_role.oid]::oid[] AS role_path,
        0 AS depth

    FROM pg_catalog.pg_roles app_role
    WHERE app_role.rolname = 'risk_raymand'

    UNION ALL

    SELECT
        paths.start_role_oid,
        membership.roleid AS current_role_oid,
        paths.role_path || membership.roleid,
        paths.depth + 1

    FROM role_paths paths

    JOIN pg_catalog.pg_auth_members membership
        ON membership.member = paths.current_role_oid

    WHERE NOT membership.roleid = ANY(paths.role_path)
      AND paths.depth < 32
)

SELECT
    start_role.rolname AS starting_role,
    current_role.rolname AS reachable_role,
    role_paths.depth,

    ARRAY(
        SELECT path_role.rolname
        FROM unnest(role_paths.role_path) AS path_oid
        JOIN pg_catalog.pg_roles path_role
            ON path_role.oid = path_oid
    ) AS membership_path,

    CASE
        WHEN current_role.rolname = 'aprm_rls_validator'
            THEN 'CRITICAL_VALIDATOR_MEMBERSHIP_PATH'
        ELSE 'ROLE_REACHABLE'
    END AS assessment

FROM role_paths

JOIN pg_catalog.pg_roles start_role
    ON start_role.oid = role_paths.start_role_oid

JOIN pg_catalog.pg_roles current_role
    ON current_role.oid = role_paths.current_role_oid

WHERE role_paths.depth > 0

ORDER BY
    role_paths.depth,
    reachable_role;


/*
|--------------------------------------------------------------------------
| 4. Direct or indirect validator access
|--------------------------------------------------------------------------
*/

WITH RECURSIVE role_paths AS (

    SELECT
        app_role.oid AS current_role_oid,
        ARRAY[app_role.oid]::oid[] AS role_path,
        0 AS depth

    FROM pg_catalog.pg_roles app_role
    WHERE app_role.rolname = 'risk_raymand'

    UNION ALL

    SELECT
        membership.roleid,
        paths.role_path || membership.roleid,
        paths.depth + 1

    FROM role_paths paths

    JOIN pg_catalog.pg_auth_members membership
        ON membership.member = paths.current_role_oid

    WHERE NOT membership.roleid = ANY(paths.role_path)
      AND paths.depth < 32
)

SELECT
    COUNT(*) FILTER (
        WHERE role.rolname = 'aprm_rls_validator'
    ) AS validator_paths,

    CASE
        WHEN COUNT(*) FILTER (
            WHERE role.rolname = 'aprm_rls_validator'
        ) > 0
            THEN 'CRITICAL'
        ELSE 'NO_VALIDATOR_MEMBERSHIP_PATH_FOUND'
    END AS assessment

FROM role_paths
JOIN pg_catalog.pg_roles role
    ON role.oid = role_paths.current_role_oid;


/*
|--------------------------------------------------------------------------
| 5. Application role configuration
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
        WHEN rolsuper THEN 'CRITICAL_SUPERUSER'
        WHEN NOT rolcanlogin THEN 'LOGIN_REQUIRED'
        WHEN rolbypassrls THEN 'CRITICAL_BYPASSRLS'
        ELSE 'BASELINE_OK_REVIEW_OTHER_PRIVILEGES'
    END AS assessment

FROM pg_catalog.pg_roles
WHERE rolname = 'risk_raymand';


/*
|--------------------------------------------------------------------------
| 6. Validator role configuration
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
        WHEN rolsuper THEN 'CRITICAL_SUPERUSER'
        WHEN rolcanlogin THEN 'CRITICAL_LOGIN_ENABLED'
        WHEN NOT rolbypassrls THEN 'BYPASSRLS_REQUIRED'
        ELSE 'BASELINE_OK_REVIEW_PRIVILEGES'
    END AS assessment

FROM pg_catalog.pg_roles
WHERE rolname = 'aprm_rls_validator';


/*
|--------------------------------------------------------------------------
| 7. Effective database privileges
|--------------------------------------------------------------------------
*/

SELECT
    role_info.rolname AS role_name,
    database_info.datname AS database_name,

    pg_catalog.has_database_privilege(
        role_info.oid,
        database_info.oid,
        'CONNECT'
    ) AS can_connect,

    pg_catalog.has_database_privilege(
        role_info.oid,
        database_info.oid,
        'CREATE'
    ) AS can_create,

    pg_catalog.has_database_privilege(
        role_info.oid,
        database_info.oid,
        'TEMP'
    ) AS can_create_temp

FROM pg_catalog.pg_roles role_info

CROSS JOIN pg_catalog.pg_database database_info

WHERE role_info.rolname IN (
    'risk_raymand',
    'aprm_rls_validator'
)
AND database_info.datallowconn = TRUE

ORDER BY
    role_info.rolname,
    database_info.datname;


/*
|--------------------------------------------------------------------------
| 8. Schema privileges
|--------------------------------------------------------------------------
*/

SELECT
    role_info.rolname AS role_name,
    schema_info.nspname AS schema_name,

    pg_catalog.has_schema_privilege(
        role_info.oid,
        schema_info.oid,
        'USAGE'
    ) AS can_use_schema,

    pg_catalog.has_schema_privilege(
        role_info.oid,
        schema_info.oid,
        'CREATE'
    ) AS can_create_objects

FROM pg_catalog.pg_roles role_info

CROSS JOIN pg_catalog.pg_namespace schema_info

WHERE role_info.rolname IN (
    'risk_raymand',
    'aprm_rls_validator'
)
AND schema_info.nspname NOT LIKE 'pg_%'
AND schema_info.nspname <> 'information_schema'

ORDER BY
    role_info.rolname,
    schema_info.nspname;


/*
|--------------------------------------------------------------------------
| 9. Role attributes and dangerous capabilities
|--------------------------------------------------------------------------
*/

SELECT
    rolname,

    rolsuper AS is_superuser,
    rolcreaterole AS can_create_roles,
    rolcreatedb AS can_create_databases,
    rolreplication AS can_replicate,
    rolbypassrls AS bypasses_rls,

    CASE
        WHEN rolsuper
          OR rolcreaterole
          OR rolreplication
            THEN 'HIGH_PRIVILEGE_REVIEW'

        WHEN rolbypassrls
            THEN 'BYPASS_RLS_REVIEW'

        ELSE 'NO_LISTED_HIGH_PRIVILEGE_ATTRIBUTE'
    END AS assessment

FROM pg_catalog.pg_roles

WHERE rolname IN (
    'risk_raymand',
    'aprm_rls_validator'
);


/*
|--------------------------------------------------------------------------
| 10. Final role membership summary
|--------------------------------------------------------------------------
*/

WITH RECURSIVE role_paths AS (

    SELECT
        app_role.oid AS current_role_oid,
        ARRAY[app_role.oid]::oid[] AS role_path

    FROM pg_catalog.pg_roles app_role
    WHERE app_role.rolname = 'risk_raymand'

    UNION ALL

    SELECT
        membership.roleid,
        paths.role_path || membership.roleid

    FROM role_paths paths

    JOIN pg_catalog.pg_auth_members membership
        ON membership.member = paths.current_role_oid

    WHERE NOT membership.roleid = ANY(paths.role_path)
)

SELECT
    'risk_raymand' AS application_role,

    EXISTS (
        SELECT 1
        FROM role_paths paths
        JOIN pg_catalog.pg_roles role_info
            ON role_info.oid = paths.current_role_oid
        WHERE role_info.rolname = 'aprm_rls_validator'
    ) AS has_validator_membership_path,

    CASE
        WHEN EXISTS (
            SELECT 1
            FROM role_paths paths
            JOIN pg_catalog.pg_roles role_info
                ON role_info.oid = paths.current_role_oid
            WHERE role_info.rolname = 'aprm_rls_validator'
        )
            THEN 'CRITICAL'
        ELSE 'NO_MEMBERSHIP_PATH_FOUND'
    END AS final_assessment;


COMMIT;
