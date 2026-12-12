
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
            tenant_expr TEXT;
            signed_context_expr TEXT :=
                'public.aprm_is_valid_tenant_context()';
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

            IF to_regclass('public.tenants') IS NULL
               OR to_regclass(
                   'public.tenant_user_memberships'
               ) IS NULL THEN
                RAISE EXCEPTION
                    'Required tenant tables are missing';
            END IF;

            tenant_expr :=
                'NULLIF(
                    current_setting(''app.tenant_id'', true),
                    ''''
                )::uuid';


            /*
             * Step 1:
             * Validate RLS prerequisites.
             */

            IF EXISTS (
                SELECT 1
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
                  AND (
                      NOT c.relrowsecurity
                      OR NOT c.relforcerowsecurity
                  )
            ) THEN
                RAISE EXCEPTION
                    'All tenant-scoped tables must have RLS enabled and forced';
            END IF;

            IF EXISTS (
                SELECT 1
                FROM pg_class c
                JOIN pg_namespace n
                  ON n.oid = c.relnamespace
                WHERE n.nspname = schema_name
                  AND c.relname IN (
                      'tenants',
                      'tenant_user_memberships'
                  )
                  AND (
                      NOT c.relrowsecurity
                      OR NOT c.relforcerowsecurity
                  )
            ) THEN
                RAISE EXCEPTION
                    'Tenant and membership tables must have RLS enabled and forced';
            END IF;


            /*
             * Step 2:
             * Ensure the new policy names are unused.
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
                  p.polname = 'aprm_signed_context_enforce'
                  OR (
                      c.relname = 'tenants'
                      AND p.polname =
                          'aprm_signed_tenant_context_enforce'
                  )
              );

            IF conflicting_policies IS NOT NULL THEN
                RAISE EXCEPTION
                    'Migration 29 policy name collision'
                USING DETAIL = conflicting_policies;
            END IF;


            /*
             * Step 3:
             * Add signed-context enforcement to tenant tables.
             *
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
                  AND EXISTS (
                      SELECT 1
                      FROM pg_policy p
                      WHERE p.polrelid = c.oid
                        AND p.polpermissive
                  )
                ORDER BY c.relname
            LOOP

                EXECUTE format(
                    'CREATE POLICY aprm_signed_context_enforce
                     ON %I.%I
                     AS RESTRICTIVE
                     FOR ALL
                     USING (
                         tenant_id = %s
                         AND %s
                     )
                     WITH CHECK (
                         tenant_id = %s
                         AND %s
                     )',
                    schema_name,
                    r.table_name,
                    tenant_expr,
                    signed_context_expr,
                    tenant_expr,
                    signed_context_expr
                );

            END LOOP;


            /*
             * Step 4:
             * Protect tenants SELECT.
             *
             * Existing tenant policies remain unchanged.
             */

            CREATE POLICY
                aprm_signed_tenant_context_enforce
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
             * Step 5:
             * Do not modify tenant_user_memberships policies.
             *
             * Membership discovery must remain possible
             * before tenant selection.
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
             * Remove only policies created by Migration 29.
             */

            FOR r IN
                SELECT c.relname AS table_name
                FROM pg_class c
                JOIN pg_namespace n
                  ON n.oid = c.relnamespace
                WHERE n.nspname = schema_name
                  AND c.relkind IN ('r', 'p')
                  AND EXISTS (
                      SELECT 1
                      FROM pg_policy p
                      WHERE p.polrelid = c.oid
                        AND p.polname =
                            'aprm_signed_context_enforce'
                  )
            LOOP

                EXECUTE format(
                    'DROP POLICY aprm_signed_context_enforce
                     ON %I.%I',
                    schema_name,
                    r.table_name
                );

            END LOOP;


            /*
             * Remove signed tenant policy.
             */

            IF EXISTS (
                SELECT 1
                FROM pg_policy p
                WHERE p.polrelid =
                    'public.tenants'::regclass
                  AND p.polname =
                    'aprm_signed_tenant_context_enforce'
            ) THEN

                DROP POLICY
                    aprm_signed_tenant_context_enforce
                ON public.tenants;

            END IF;


            /*
             * Membership policies are intentionally untouched.
             * Migration 20 remains responsible for them.
             */

        END
        $$;
        SQL);
    }
};
