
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
            conflicting_policies TEXT;
            policy_name CONSTANT TEXT :=
                'aprm_signed_context_enforce';
            tenant_policy_name CONSTANT TEXT :=
                'aprm_signed_tenant_context_enforce';
        BEGIN

            /*
             * 1. Validate execution schema.
             */

            IF schema_name IS NULL OR schema_name <> 'public' THEN
                RAISE EXCEPTION
                    'Migration 29 must run in public schema';
            END IF;


            /*
             * 2. Validate signed context validator.
             */

            IF to_regprocedure(
                'public.aprm_is_valid_tenant_context()'
            ) IS NULL THEN
                RAISE EXCEPTION
                    'Signed tenant context validator is missing';
            END IF;


            /*
             * 3. Validate required tables and baseline RLS.
             */

            IF to_regclass('public.tenants') IS NULL
               OR to_regclass(
                    'public.tenant_user_memberships'
               ) IS NULL THEN

                RAISE EXCEPTION
                    'Required tenant tables are missing';

            END IF;


            IF NOT EXISTS (
                SELECT 1
                FROM pg_class c
                JOIN pg_namespace n
                  ON n.oid = c.relnamespace
                WHERE n.nspname = schema_name
                  AND c.relname = 'tenants'
                  AND c.relrowsecurity
                  AND c.relforcerowsecurity
            ) THEN
                RAISE EXCEPTION
                    'tenants must have ENABLE and FORCE RLS';
            END IF;


            IF NOT EXISTS (
                SELECT 1
                FROM pg_class c
                JOIN pg_namespace n
                  ON n.oid = c.relnamespace
                WHERE n.nspname = schema_name
                  AND c.relname = 'tenant_user_memberships'
                  AND c.relrowsecurity
                  AND c.relforcerowsecurity
            ) THEN
                RAISE EXCEPTION
                    'tenant_user_memberships must have ENABLE and FORCE RLS';
            END IF;


            /*
             * 4. Prevent policy name collisions.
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
              AND p.polname IN (
                  policy_name,
                  tenant_policy_name
              );

            IF conflicting_policies IS NOT NULL THEN
                RAISE EXCEPTION
                    'Migration 29 policy name collision'
                USING DETAIL = conflicting_policies;
            END IF;


            /*
             * 5. Validate Migration 20 baseline policies.
             */

            FOR r IN
                SELECT
                    c.relname AS table_name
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

                IF NOT EXISTS (
                    SELECT 1
                    FROM pg_class c
                    JOIN pg_namespace n
                      ON n.oid = c.relnamespace
                    JOIN pg_policy p
                      ON p.polrelid = c.oid
                    WHERE n.nspname = schema_name
                      AND c.relname = r.table_name
                      AND p.polname = 'aprm_tenant_scope_allow'
                ) OR NOT EXISTS (
                    SELECT 1
                    FROM pg_class c
                    JOIN pg_namespace n
                      ON n.oid = c.relnamespace
                    JOIN pg_policy p
                      ON p.polrelid = c.oid
                    WHERE n.nspname = schema_name
                      AND c.relname = r.table_name
                      AND p.polname = 'aprm_tenant_scope_enforce'
                ) THEN

                    RAISE EXCEPTION
                        'Migration 20 baseline policies missing on table %',
                        r.table_name;

                END IF;

                IF NOT EXISTS (
                    SELECT 1
                    FROM pg_class c
                    JOIN pg_namespace n
                      ON n.oid = c.relnamespace
                    WHERE n.nspname = schema_name
                      AND c.relname = r.table_name
                      AND c.relrowsecurity
                      AND c.relforcerowsecurity
                ) THEN

                    RAISE EXCEPTION
                        'RLS is not enabled and forced on table %',
                        r.table_name;

                END IF;

            END LOOP;


            /*
             * 6. Add signed-context restrictive policies.
             *
             * Do not replace or remove Migration 20 policies.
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
                    'CREATE POLICY %I
                     ON %I.%I
                     AS RESTRICTIVE
                     FOR ALL
                     USING (
                         tenant_id =
                         NULLIF(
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
                         tenant_id =
                         NULLIF(
                             current_setting(
                                 ''app.tenant_id'',
                                 true
                             ),
                             ''''
                         )::uuid
                         AND
                         public.aprm_is_valid_tenant_context()
                     )',
                    policy_name,
                    schema_name,
                    r.table_name
                );

            END LOOP;


            /*
             * 7. Protect tenants table.
             *
             * Preserve Migration 20 tenant policies.
             */

            IF NOT EXISTS (
                SELECT 1
                FROM pg_policy p
                JOIN pg_class c
                  ON c.oid = p.polrelid
                JOIN pg_namespace n
                  ON n.oid = c.relnamespace
                WHERE n.nspname = schema_name
                  AND c.relname = 'tenants'
                  AND p.polname = 'aprm_tenant_select_allow'
            ) OR NOT EXISTS (
                SELECT 1
                FROM pg_policy p
                JOIN pg_class c
                  ON c.oid = p.polrelid
                JOIN pg_namespace n
                  ON n.oid = c.relnamespace
                WHERE n.nspname = schema_name
                  AND c.relname = 'tenants'
                  AND p.polname = 'aprm_tenant_select_enforce'
            ) THEN

                RAISE EXCEPTION
                    'Migration 20 tenant policies are missing';

            END IF;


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

            IF schema_name IS NULL OR schema_name <> 'public' THEN
                RAISE EXCEPTION
                    'Migration 29 rollback must run in public schema';
            END IF;


            /*
             * Remove only policies created by Migration 29.
             *
             * Migration 20 policies remain untouched.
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
             * Remove signed tenant policy.
             */

            DROP POLICY IF EXISTS
                aprm_signed_tenant_context_enforce
                ON public.tenants;


            /*
             * Membership policies are intentionally untouched.
             */

        END
        $$;
        SQL);
    }
};
