/*
|--------------------------------------------------------------------------
| APRM Security Audit 005
|--------------------------------------------------------------------------
| File:
|   database/audits/005_aprm_sensitive_table_privilege_audit.sql
|
| Purpose:
|   Audit effective privileges on sensitive tables and columns.
|
| Application role:
|   risk_raymand
|
| Privileged function owner:
|   aprm_rls_validator
|
| PostgreSQL:
|   15+
|
| READ ONLY
|--------------------------------------------------------------------------
*/

BEGIN;

SET TRANSACTION READ ONLY;

SET LOCAL statement_timeout = '60s';
SET LOCAL lock_timeout = '5s';


/*
|--------------------------------------------------------------------------
| 1. Verify sensitive tables exist
|--------------------------------------------------------------------------
*/

WITH expected_tables(schema_name, table_name, sensitivity) AS (
    VALUES
        ('public', 'aprm_context_secrets', 'CRITICAL'),
        ('public', 'tenant_user_memberships', 'HIGH'),
        ('public', 'tenant_membership_events', 'HIGH'),
        ('public', 'tenants', 'HIGH'),
        ('public', 'tenant_roles', 'HIGH'),
        ('public', 'role_permissions', 'HIGH'),
        ('public', 'permissions', 'MEDIUM'),
        ('public', 'users', 'HIGH')
)
SELECT
    expected.schema_name,
    expected.table_name,
    expected.sensitivity,
    to_regclass(
        format(
            '%I.%I',
            expected.schema_name,
            expected.table_name
        )
    ) IS NOT NULL AS table_exists,

    CASE
        WHEN to_regclass(
            format(
                '%I.%I',
                expected.schema_name,
                expected.table_name
            )
        ) IS NULL
            THEN 'TABLE_MISSING_OR_SCHEMA_MISMATCH'
        ELSE 'TABLE_EXISTS'
    END AS assessment

FROM expected_tables expected
ORDER BY expected.sensitivity, expected.table_name;


/*
|--------------------------------------------------------------------------
| 2. Effective table privileges
|--------------------------------------------------------------------------
*/

WITH expected_tables(schema_name, table_name, sensitivity) AS (
    VALUES
        ('public', 'aprm_context_secrets', 'CRITICAL'),
        ('public', 'tenant_user_memberships', 'HIGH'),
        ('public', 'tenant_membership_events', 'HIGH'),
        ('public', 'tenants', 'HIGH'),
        ('public', 'tenant_roles', 'HIGH'),
        ('public', 'role_permissions', 'HIGH'),
        ('public', 'permissions', 'MEDIUM'),
        ('public', 'users', 'HIGH')
),
target_roles(role_name) AS (
    VALUES
        ('risk_raymand'),
        ('aprm_rls_validator')
)
SELECT
    roles.role_name,
    expected.table_name,
    expected.sensitivity,

    privilege.privilege_type,

    pg_catalog.has_table_privilege(
        roles.role_name,
        format(
            '%I.%I',
            expected.schema_name,
            expected.table_name
        ),
        privilege.privilege_type
    ) AS has_effective_privilege

FROM expected_tables expected
CROSS JOIN target_roles roles
CROSS JOIN (
    VALUES
        ('SELECT'),
        ('INSERT'),
        ('UPDATE'),
        ('DELETE'),
        ('TRUNCATE'),
        ('REFERENCES'),
        ('TRIGGER')
) AS privilege(privilege_type)

WHERE to_regclass(
    format(
        '%I.%I',
        expected.schema_name,
        expected.table_name
    )
) IS NOT NULL

ORDER BY
    expected.sensitivity,
    roles.role_name,
    expected.table_name,
    privilege.privilege_type;


/*
|--------------------------------------------------------------------------
| 3. Direct table ACL entries
|--------------------------------------------------------------------------
|
| Shows explicitly granted privileges.
| This is not the same as effective privileges.
|--------------------------------------------------------------------------
*/

WITH expected_tables(schema_name, table_name) AS (
    VALUES
        ('public', 'aprm_context_secrets'),
        ('public', 'tenant_user_memberships'),
        ('public', 'tenant_membership_events'),
        ('public', 'tenants'),
        ('public', 'tenant_roles'),
        ('public', 'role_permissions'),
        ('public', 'permissions'),
        ('public', 'users')
)
SELECT
    table_schema.nspname AS schema_name,
    table_info.relname AS table_name,

    CASE
        WHEN acl.grantee = 0 THEN 'PUBLIC'
        ELSE pg_catalog.pg_get_userbyid(acl.grantee)
    END AS grantee,

    CASE
        WHEN acl.grantor = 0 THEN 'PUBLIC'
        ELSE pg_catalog.pg_get_userbyid(acl.grantor)
    END AS grantor,

    acl.privilege_type,
    acl.is_grantable

FROM pg_catalog.pg_class table_info
JOIN pg_catalog.pg_namespace table_schema
    ON table_schema.oid = table_info.relnamespace

JOIN expected_tables expected
    ON expected.schema_name = table_schema.nspname
   AND expected.table_name = table_info.relname

CROSS JOIN LATERAL
    pg_catalog.aclexplode(
        COALESCE(
            table_info.relacl,
            pg_catalog.acldefault(
                'r',
                table_info.relowner
            )
        )
    ) AS acl

WHERE table_info.relkind IN ('r', 'p', 'v', 'm', 'f')

ORDER BY
    table_info.relname,
    grantee,
    acl.privilege_type;


/*
|--------------------------------------------------------------------------
| 4. Critical table: aprm_context_secrets
|--------------------------------------------------------------------------
*/

SELECT
    role_info.rolname AS role_name,

    pg_catalog.has_table_privilege(
        role_info.oid,
        secrets_table.oid,
        'SELECT'
    ) AS can_select,

    pg_catalog.has_table_privilege(
        role_info.oid,
        secrets_table.oid,
        'INSERT'
    ) AS can_insert,

    pg_catalog.has_table_privilege(
        role_info.oid,
        secrets_table.oid,
        'UPDATE'
    ) AS can_update,

    pg_catalog.has_table_privilege(
        role_info.oid,
        secrets_table.oid,
        'DELETE'
    ) AS can_delete,

    pg_catalog.has_table_privilege(
        role_info.oid,
        secrets_table.oid,
        'TRUNCATE'
    ) AS can_truncate,

    CASE
        WHEN role_info.rolname = 'risk_raymand'
         AND (
             pg_catalog.has_table_privilege(
                 role_info.oid,
                 secrets_table.oid,
                 'SELECT'
             )
             OR pg_catalog.has_table_privilege(
                 role_info.oid,
                 secrets_table.oid,
                 'INSERT'
             )
             OR pg_catalog.has_table_privilege(
                 role_info.oid,
                 secrets_table.oid,
                 'UPDATE'
             )
             OR pg_catalog.has_table_privilege(
                 role_info.oid,
                 secrets_table.oid,
                 'DELETE'
             )
         )
            THEN 'CRITICAL_APPLICATION_SECRET_ACCESS'

        WHEN role_info.rolname = 'aprm_rls_validator'
            THEN 'REVIEW_VALIDATOR_ACCESS'

        ELSE 'REVIEW'
    END AS assessment

FROM pg_catalog.pg_roles role_info

CROSS JOIN pg_catalog.pg_class secrets_table

JOIN pg_catalog.pg_namespace secrets_schema
    ON secrets_schema.oid = secrets_table.relnamespace

WHERE role_info.rolname IN (
    'risk_raymand',
    'aprm_rls_validator'
)
AND secrets_schema.nspname = 'public'
AND secrets_table.relname = 'aprm_context_secrets';


/*
|--------------------------------------------------------------------------
| 5. Membership table write restrictions
|--------------------------------------------------------------------------
*/

SELECT
    role_info.rolname AS role_name,
    membership_table.relname AS table_name,

    pg_catalog.has_table_privilege(
        role_info.oid,
        membership_table.oid,
        'SELECT'
    ) AS can_select,

    pg_catalog.has_table_privilege(
        role_info.oid,
        membership_table.oid,
        'INSERT'
    ) AS can_insert,

    pg_catalog.has_table_privilege(
        role_info.oid,
        membership_table.oid,
        'UPDATE'
    ) AS can_update,

    pg_catalog.has_table_privilege(
        role_info.oid,
        membership_table.oid,
        'DELETE'
    ) AS can_delete,

    CASE
        WHEN role_info.rolname = 'risk_raymand'
         AND (
             pg_catalog.has_table_privilege(
                 role_info.oid,
                 membership_table.oid,
                 'INSERT'
             )
             OR pg_catalog.has_table_privilege(
                 role_info.oid,
                 membership_table.oid,
                 'UPDATE'
             )
             OR pg_catalog.has_table_privilege(
                 role_info.oid,
                 membership_table.oid,
                 'DELETE'
             )
         )
            THEN 'REVIEW_DIRECT_MEMBERSHIP_WRITE'

        ELSE 'REVIEW'
    END AS assessment

FROM pg_catalog.pg_roles role_info

CROSS JOIN pg_catalog.pg_class membership_table

JOIN pg_catalog.pg_namespace membership_schema
    ON membership_schema.oid = membership_table.relnamespace

WHERE role_info.rolname IN (
    'risk_raymand',
    'aprm_rls_validator'
)
AND membership_schema.nspname = 'public'
AND membership_table.relname = 'tenant_user_memberships';


/*
|--------------------------------------------------------------------------
| 6. Membership event table write restrictions
|--------------------------------------------------------------------------
*/

SELECT
    role_info.rolname AS role_name,
    event_table.relname AS table_name,

    pg_catalog.has_table_privilege(
        role_info.oid,
        event_table.oid,
        'SELECT'
    ) AS can_select,

    pg_catalog.has_table_privilege(
        role_info.oid,
        event_table.oid,
        'INSERT'
    ) AS can_insert,

    pg_catalog.has_table_privilege(
        role_info.oid,
        event_table.oid,
        'UPDATE'
    ) AS can_update,

    pg_catalog.has_table_privilege(
        role_info.oid,
        event_table.oid,
        'DELETE'
    ) AS can_delete,

    CASE
        WHEN role_info.rolname = 'risk_raymand'
         AND (
             pg_catalog.has_table_privilege(
                 role_info.oid,
                 event_table.oid,
                 'INSERT'
             )
             OR pg_catalog.has_table_privilege(
                 role_info.oid,
                 event_table.oid,
                 'UPDATE'
             )
             OR pg_catalog.has_table_privilege(
                 role_info.oid,
                 event_table.oid,
                 'DELETE'
             )
         )
            THEN 'CRITICAL_AUDIT_EVENT_TAMPERING_ACCESS'

        ELSE 'REVIEW'
    END AS assessment

FROM pg_catalog.pg_roles role_info

CROSS JOIN pg_catalog.pg_class event_table

JOIN pg_catalog.pg_namespace event_schema
    ON event_schema.oid = event_table.relnamespace

WHERE role_info.rolname IN (
    'risk_raymand',
    'aprm_rls_validator'
)
AND event_schema.nspname = 'public'
AND event_table.relname = 'tenant_membership_events';


/*
|--------------------------------------------------------------------------
| 7. Column-level privileges
|--------------------------------------------------------------------------
|
| Column grants may exist even when table-level privileges are absent.
|--------------------------------------------------------------------------
*/

WITH sensitive_columns(schema_name, table_name, column_name) AS (
    VALUES
        ('public', 'aprm_context_secrets', 'secret_value'),
        ('public', 'tenant_user_memberships', 'role_code'),
        ('public', 'tenant_user_memberships', 'status'),
        ('public', 'tenant_user_memberships', 'invited_by'),
        ('public', 'tenant_user_memberships', 'expires_at'),
        ('public', 'tenant_membership_events', 'event_type'),
        ('public', 'tenant_membership_events', 'actor_user_id'),
        ('public', 'tenant_membership_events', 'metadata'),
        ('public', 'users', 'is_active')
),
target_roles(role_name) AS (
    VALUES
        ('risk_raymand'),
        ('aprm_rls_validator')
)
SELECT
    roles.role_name,
    columns_info.table_name,
    columns_info.column_name,

    privilege.privilege_type,

    CASE
        WHEN to_regclass(
            format(
                '%I.%I',
                columns_info.schema_name,
                columns_info.table_name
            )
        ) IS NULL
            THEN NULL

        ELSE pg_catalog.has_column_privilege(
            roles.role_name,
            format(
                '%I.%I',
                columns_info.schema_name,
                columns_info.table_name
            ),
            columns_info.column_name,
            privilege.privilege_type
        )
    END AS has_effective_privilege

FROM target_roles roles
CROSS JOIN sensitive_columns columns_info
CROSS JOIN (
    VALUES
        ('SELECT'),
        ('INSERT'),
        ('UPDATE'),
        ('REFERENCES')
) AS privilege(privilege_type)

ORDER BY
    roles.role_name,
    columns_info.table_name,
    columns_info.column_name,
    privilege.privilege_type;


/*
|--------------------------------------------------------------------------
| 8. Object ownership audit
|--------------------------------------------------------------------------
*/

WITH expected_tables(schema_name, table_name) AS (
    VALUES
        ('public', 'aprm_context_secrets'),
        ('public', 'tenant_user_memberships'),
        ('public', 'tenant_membership_events'),
        ('public', 'tenants'),
        ('public', 'tenant_roles'),
        ('public', 'role_permissions'),
        ('public', 'permissions'),
        ('public', 'users')
)
SELECT
    table_schema.nspname AS schema_name,
    table_info.relname AS object_name,

    pg_catalog.pg_get_userbyid(
        table_info.relowner
    ) AS object_owner,

    CASE
        WHEN pg_catalog.pg_get_userbyid(
            table_info.relowner
        ) = 'risk_raymand'
            THEN 'APPLICATION_OWNS_OBJECT_REVIEW'

        WHEN pg_catalog.pg_get_userbyid(
            table_info.relowner
        ) = 'aprm_rls_validator'
            THEN 'VALIDATOR_OWNS_OBJECT_REVIEW'

        ELSE 'OTHER_OWNER_REVIEW'
    END AS assessment

FROM pg_catalog.pg_class table_info

JOIN pg_catalog.pg_namespace table_schema
    ON table_schema.oid = table_info.relnamespace

JOIN expected_tables expected
    ON expected.schema_name = table_schema.nspname
   AND expected.table_name = table_info.relname

WHERE table_info.relkind IN ('r', 'p')

ORDER BY
    table_info.relname;


/*
|--------------------------------------------------------------------------
| 9. RLS status of sensitive tables
|--------------------------------------------------------------------------
*/

SELECT
    table_schema.nspname AS schema_name,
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

JOIN pg_catalog.pg_namespace table_schema
    ON table_schema.oid = table_info.relnamespace

WHERE table_schema.nspname = 'public'
AND table_info.relname IN (
    'tenant_user_memberships',
    'tenant_membership_events',
    'tenants',
    'tenant_roles',
    'role_permissions'
)

ORDER BY table_info.relname;


/*
|--------------------------------------------------------------------------
| 10. Final critical access summary
|--------------------------------------------------------------------------
*/

SELECT
    role_info.rolname AS role_name,

    CASE
        WHEN to_regclass('public.aprm_context_secrets') IS NULL
            THEN 'TABLE_NOT_FOUND'

        WHEN role_info.rolname = 'risk_raymand'
         AND pg_catalog.has_table_privilege(
             role_info.oid,
             'public.aprm_context_secrets',
             'SELECT'
         )
            THEN 'CRITICAL_SECRET_READ_ACCESS'

        WHEN role_info.rolname = 'risk_raymand'
            THEN 'NO_DIRECT_SECRET_TABLE_SELECT'

        ELSE 'VALIDATOR_ACCESS_REQUIRES_REVIEW'
    END AS secret_access_assessment

FROM pg_catalog.pg_roles role_info

WHERE role_info.rolname IN (
    'risk_raymand',
    'aprm_rls_validator'
)

ORDER BY role_info.rolname;


COMMIT;
