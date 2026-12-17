
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
        DO $$
        DECLARE
            r RECORD;
            schema_name TEXT := current_schema();
            missing_rls_tables TEXT;
            missing_permissive_tables TEXT;
            conflicting_policies TEXT;
        BEGIN
            IF schema_name <> 'public' THEN
                RAISE EXCEPTION
                    'Migration 29 must run in public schema';
            END IF;

            IF to_regprocedure(
                'public.aprm_is_valid_tenant_context()'
            ) IS NULL THEN
                RAISE EXCEPTION
                    'Signed tenant context validator is missing';
            END IF;

            IF NOT has_function_privilege(
                'risk_raymand',
                'public.aprm_is_valid_tenant_context()',
                'EXECUTE'
            ) THEN
                RAISE EXCEPTION
                    'risk_raymand cannot execute tenant context validator';
            END IF;

            IF to_regclass('public.tenants') IS NULL
               OR to_regclass(
                    'public.tenant_user_memberships'
               ) IS NULL THEN
                RAISE EXCEPTION
                    'Required tenant tables are missing';
            END IF;

            /*
             * Verify RLS is enabled and forced.
             */
            SELECT string_agg(
                format('%I', c.relname),
                ', ' ORDER BY c.relname
            )
            INTO missing_rls_tables
            FROM pg_class c
            JOIN pg_namespace n
              ON n.oid = c.relnamespace
            WHERE n.nspname = schema_name
              AND c.relkind IN ('r', 'p')
              AND (
                    c.relname IN (
                        'tenants',
                        'tenant_user_memberships'
                    )
                    OR EXISTS (
                        SELECT 1
                        FROM pg_attribute a
                        WHERE a.attrelid = c.oid
                          AND a.attname = 'tenant_id'
                          AND a.attnum > 0
                          AND NOT a.attisdropped
                    )
              )
              AND (
                    NOT c.relrowsecurity
                    OR NOT c.relforcerowsecurity
              );

            IF missing_rls_tables IS NOT NULL THEN
                RAISE EXCEPTION
                    'RLS is not enabled and forced on: %',
                    missing_rls_tables;
            END IF;

            /*
             * Every tenant-scoped table needs a permissive policy.
             */
            SELECT string_agg(
                format('%I', c.relname),
                ', ' ORDER BY c.relname
            )
            INTO missing_permissive_tables
            FROM pg_class c
            JOIN pg_namespace n
              ON n.oid = c.relnamespace
            WHERE n.nspname = schema_name
              AND c.relkind IN ('r', 'p')
              AND c.relname NOT IN (
                  'tenants',
                  'tenant_user_memberships'
              )
              AND EXISTS (
                  SELECT 1
                  FROM pg_attribute a
                  WHERE a.attrelid = c.oid
                    AND a.attname = 'tenant_id'
                    AND a.attnum > 0
                    AND NOT a.attisdropped
              )
              AND NOT EXISTS (
                  SELECT 1
                  FROM pg_policy p
                  WHERE p.polrelid = c.oid
                    AND p.polpermissive
              );

            IF missing_permissive_tables IS NOT NULL THEN
                RAISE EXCEPTION
                    'Tenant tables without permissive policies: %',
                    missing_permissive_tables;
            END IF;

            /*
             * Verify tenants SELECT policy.
             */
            IF NOT EXISTS (
                SELECT 1
                FROM pg_policy p
                WHERE p.polrelid = 'public.tenants'::regclass
                  AND p.polpermissive
                  AND p.polcmd IN ('*', 'r')
            ) THEN
                RAISE EXCEPTION
                    'tenants table has no permissive SELECT policy';
            END IF;

            /*
             * Preserve membership discovery.
             */
            IF NOT EXISTS (
                SELECT 1
                FROM pg_policy p
                WHERE p.polrelid =
                    'public.tenant_user_memberships'::regclass
                  AND p.polpermissive
                  AND p.polcmd IN ('*', 'r')
            ) THEN
                RAISE EXCEPTION
                    'Membership SELECT policy is missing';
            END IF;

            /*
             * Reject policy-name collisions.
             */
            SELECT string_agg(
                format(
                    '%I.%I (%I)',
                    n.nspname,
                    c.relname,
                    p.polname
                ),
                ', '
            )
            INTO conflicting_policies
            FROM pg_policy p
            JOIN pg_class c
              ON c.oid = p.polrelid
            JOIN pg_namespace n
              ON n.oid = c.relnamespace
            WHERE n.nspname = schema_name
              AND (
                    (
                        p.polname = 'aprm_signed_context_enforce'
                        AND c.relname NOT IN (
                            'tenants',
                            'tenant_user_memberships'
                        )
                        AND EXISTS (
                            SELECT 1
                            FROM pg_attribute a
                            WHERE a.attrelid = c.oid
                              AND a.attname = 'tenant_id'
                              AND a.attnum > 0
                              AND NOT a.attisdropped
                        )
                    )
                    OR (
                        p.polname =
                            'aprm_signed_tenant_context_enforce'
                        AND c.relname = 'tenants'
                    )
              );

            IF conflicting_policies IS NOT NULL THEN
                RAISE EXCEPTION
                    'Migration 29 policy-name collision: %',
                    conflicting_policies;
            END IF;

            /*
             * Add restrictive policies to tenant-scoped tables.
             */
            FOR r IN
                SELECT c.relname AS table_name
                FROM pg_class c
                JOIN pg_namespace n
                  ON n.oid = c.relnamespace
                WHERE n.nspname = schema_name
                  AND c.relkind IN ('r', 'p')
                  AND c.relname NOT IN (
                      'tenants',
                      'tenant_user_memberships'
                  )
                  AND EXISTS (
                      SELECT 1
                      FROM pg_attribute a
                      WHERE a.attrelid = c.oid
                        AND a.attname = 'tenant_id'
                        AND a.attnum > 0
                        AND NOT a.attisdropped
                  )
                ORDER BY c.relname
            LOOP
                EXECUTE format(
                    'CREATE POLICY aprm_signed_context_enforce
                     ON %I.%I
                     AS RESTRICTIVE
                     FOR ALL
                     USING (
                         tenant_id = NULLIF(
                             current_setting(''app.tenant_id'', true),
                             ''''
                         )::uuid
                         AND public.aprm_is_valid_tenant_context()
                     )
                     WITH CHECK (
                         tenant_id = NULLIF(
                             current_setting(''app.tenant_id'', true),
                             ''''
                         )::uuid
                         AND public.aprm_is_valid_tenant_context()
                     )',
                    schema_name,
                    r.table_name
                );
            END LOOP;

            /*
             * Protect tenant records.
             */
            CREATE POLICY aprm_signed_tenant_context_enforce
                ON public.tenants
                AS RESTRICTIVE
                FOR SELECT
                USING (
                    id = NULLIF(
                        current_setting('app.tenant_id', true),
                        ''
                    )::uuid
                    AND public.aprm_is_valid_tenant_context()
                );

            /*
             * Membership policies remain untouched
             * to permit tenant discovery.
             */
        END
        $$;
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
        DO $$
        DECLARE
            r RECORD;
            schema_name TEXT := current_schema();
        BEGIN
            IF schema_name <> 'public' THEN
                RAISE EXCEPTION
                    'Migration 29 rollback must run in public schema';
            END IF;

            FOR r IN
                SELECT c.relname AS table_name
                FROM pg_class c
                JOIN pg_namespace n
                  ON n.oid = c.relnamespace
                WHERE n.nspname = schema_name
                  AND c.relkind IN ('r', 'p')
                  AND c.relname NOT IN (
                      'tenants',
                      'tenant_user_memberships'
                  )
                  AND EXISTS (
                      SELECT 1
                      FROM pg_attribute a
                      WHERE a.attrelid = c.oid
                        AND a.attname = 'tenant_id'
                        AND a.attnum > 0
                        AND NOT a.attisdropped
                  )
            LOOP
                EXECUTE format(
                    'DROP POLICY IF EXISTS
                     aprm_signed_context_enforce
                     ON %I.%I',
                    schema_name,
                    r.table_name
                );
            END LOOP;

            DROP POLICY IF EXISTS
                aprm_signed_tenant_context_enforce
                ON public.tenants;
        END
        $$;
        SQL);
    }
};
