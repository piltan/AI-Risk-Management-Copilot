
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

            /*
             * 1. Validate schema and prerequisites.
             */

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

            IF to_regclass('public.tenants') IS NULL THEN
                RAISE EXCEPTION
                    'Required table public.tenants is missing';
            END IF;

            IF to_regclass(
                'public.tenant_user_memberships'
            ) IS NULL THEN
                RAISE EXCEPTION
                    'Required table public.tenant_user_memberships is missing';
            END IF;


            /*
             * 2. Verify RLS is enabled and forced.
             *
             * This applies to:
             * - All tenant-scoped tables.
             * - tenants.
             * - tenant_user_memberships.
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
             * 3. Every tenant-scoped table must have
             * at least one permissive policy.
             *
             * Restrictive policies alone cannot grant access.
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
             * 4. Verify tenants has a permissive SELECT policy.
             */

            IF NOT EXISTS (
                SELECT 1
                FROM pg_policy p
                WHERE p.polrelid =
                    'public.tenants'::regclass
                  AND p.polpermissive
                  AND p.polcmd IN ('*', 'r')
            ) THEN
                RAISE EXCEPTION
                    'tenants table has no permissive SELECT policy';
            END IF;


            /*
             * 5. Verify memberships retains a permissive
             * SELECT policy for tenant discovery.
             *
             * Membership policies are intentionally not
             * modified by this migration.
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
             * 6. Reject policy-name collisions.
             *
             * Never overwrite an existing policy that
             * this migration does not own.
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
                        p.polname =
                            'aprm_signed_context_enforce'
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
             * 7. Add signed-context restrictive policies
             * to every tenant-scoped table.
             *
             * Existing permissive policies remain unchanged.
             * Existing Migration 20 policies remain unchanged.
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
                             current_setting(
                                 ''app.tenant_id'',
                                 true
                             ),
                             ''''
                         )::uuid
                         AND
                         public.aprm_is_valid_tenant_context()
                     )
                     WITH CHECK (
                         tenant_id = NULLIF(
                             current_setting(
                                 ''app.tenant_id'',
                                 true
                             ),
                             ''''
                         )::uuid
                         AND
                         public.aprm_is_valid_tenant_context()
                     )',
                    schema_name,
                    r.table_name
                );

            END LOOP;


            /*
             * 8. Protect tenant records.
             *
             * Existing permissive SELECT policy is preserved.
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
             * 9. Membership policies are deliberately untouched.
             *
             * The application must be able to discover the
             * user's memberships before selecting a tenant.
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


            /*
             * 1. Remove only policies created by Migration 29.
             *
             * Do not recreate or modify Migration 20 policies.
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
            LOOP

                EXECUTE format(
                    'DROP POLICY IF EXISTS
                     aprm_signed_context_enforce
                     ON %I.%I',
                    schema_name,
                    r.table_name
                );

            END LOOP;


            /*
             * 2. Remove signed tenant policy.
             */

            DROP POLICY IF EXISTS
                aprm_signed_tenant_context_enforce
                ON public.tenants;


            /*
             * 3. Membership policies are untouched.
             *
             * Migration 20 remains responsible for them.
             */

        END
        $$;
        SQL);
    }
};
