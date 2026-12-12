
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

            tenant_expr TEXT :=
                'NULLIF(
                    current_setting(''app.tenant_id'', true),
                    ''''
                )::uuid';

            signed_context_expr TEXT :=
                'public.aprm_is_valid_tenant_context()';

        BEGIN

            /*
             * Step 1:
             * Validate schema.
             */

            IF schema_name <> 'public' THEN
                RAISE EXCEPTION
                    'Migration 29 must run in public schema.';
            END IF;


            /*
             * Step 2:
             * Validate required function.
             */

            IF to_regprocedure(
                'public.aprm_is_valid_tenant_context()'
            ) IS NULL THEN
                RAISE EXCEPTION
                    'Signed tenant context validator is missing.';
            END IF;


            /*
             * Step 3:
             * Validate required tables.
             */

            IF to_regclass(
                'public.tenants'
            ) IS NULL THEN
                RAISE EXCEPTION
                    'Required table public.tenants does not exist.';
            END IF;


            IF to_regclass(
                'public.tenant_user_memberships'
            ) IS NULL THEN
                RAISE EXCEPTION
                    'Required table public.tenant_user_memberships does not exist.';
            END IF;


            /*
             * Step 4:
             * Validate tenants RLS.
             */

            IF NOT EXISTS (
                SELECT 1
                FROM pg_class c
                JOIN pg_namespace n
                    ON n.oid = c.relnamespace
                WHERE n.nspname = 'public'
                  AND c.relname = 'tenants'
                  AND c.relrowsecurity = TRUE
                  AND c.relforcerowsecurity = TRUE
            ) THEN
                RAISE EXCEPTION
                    'RLS must be enabled and forced on public.tenants.';
            END IF;


            /*
             * Step 5:
             * Validate membership RLS.
             *
             * Membership policies are intentionally
             * not modified by this migration.
             */

            IF NOT EXISTS (
                SELECT 1
                FROM pg_class c
                JOIN pg_namespace n
                    ON n.oid = c.relnamespace
                WHERE n.nspname = 'public'
                  AND c.relname = 'tenant_user_memberships'
                  AND c.relrowsecurity = TRUE
                  AND c.relforcerowsecurity = TRUE
            ) THEN
                RAISE EXCEPTION
                    'RLS must be enabled and forced on tenant_user_memberships.';
            END IF;


            /*
             * Step 6:
             * Add signed-context enforcement to
             * tenant-scoped tables.
             *
             * Existing Migration 20 policies remain intact.
             */

            FOR r IN

                SELECT
                    c.oid,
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

            LOOP

                /*
                 * Every tenant-scoped table must already
                 * have RLS enabled and forced.
                 */

                IF NOT EXISTS (
                    SELECT 1
                    FROM pg_class c
                    WHERE c.oid = r.oid
                      AND c.relrowsecurity = TRUE
                      AND c.relforcerowsecurity = TRUE
                ) THEN
                    RAISE EXCEPTION
                        'RLS must be enabled and forced on table %.%',
                        schema_name,
                        r.table_name;
                END IF;


                /*
                 * Require an existing permissive policy.
                 *
                 * Migration 20 is expected to provide it.
                 */

                IF NOT EXISTS (
                    SELECT 1
                    FROM pg_policy p
                    WHERE p.polrelid = r.oid
                      AND p.polpermissive = TRUE
                ) THEN
                    RAISE EXCEPTION
                        'No existing permissive RLS policy found on %.%',
                        schema_name,
                        r.table_name;
                END IF;


                /*
                 * Do not overwrite policies owned by
                 * another migration.
                 */

                IF EXISTS (
                    SELECT 1
                    FROM pg_policy p
                    WHERE p.polrelid = r.oid
                      AND p.polname =
                          'aprm_signed_context_enforce'
                ) THEN
                    RAISE EXCEPTION
                        'Policy aprm_signed_context_enforce already exists on %.%',
                        schema_name,
                        r.table_name;
                END IF;


                /*
                 * Create restrictive signed-context policy.
                 *
                 * Existing permissive policies still control
                 * which operations are allowed.
                 *
                 * This policy adds mandatory tenant isolation
                 * and signed-context validation.
                 */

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
             * Step 7:
             * Protect tenants table.
             *
             * Only SELECT is protected here.
             * Existing INSERT / UPDATE / DELETE
             * restrictions remain unchanged.
             */

            IF EXISTS (
                SELECT 1
                FROM pg_policy p
                WHERE p.polrelid =
                    'public.tenants'::regclass
                  AND p.polname =
                    'aprm_signed_tenant_context_enforce'
            ) THEN
                RAISE EXCEPTION
                    'Signed tenant policy already exists.';
            END IF;


            IF NOT EXISTS (
                SELECT 1
                FROM pg_policy p
                WHERE p.polrelid =
                    'public.tenants'::regclass
                  AND p.polpermissive = TRUE
                  AND p.polcmd IN ('r', '*')
            ) THEN
                RAISE EXCEPTION
                    'No permissive SELECT policy found on public.tenants.';
            END IF;


            CREATE POLICY aprm_signed_tenant_context_enforce

            ON public.tenants

            AS RESTRICTIVE

            FOR SELECT

            USING (
                id = NULLIF(
                    current_setting(
                        'app.tenant_id',
                        true
                    ),
                    ''
                )::uuid

                AND public.aprm_is_valid_tenant_context()
            );


            /*
             * Step 8:
             * Preserve membership policies.
             *
             * No SELECT policy is dropped or recreated.
             * No INSERT / UPDATE / DELETE policy is changed.
             *
             * Users must retain the ability to discover
             * their own tenant memberships before selecting
             * an active tenant context.
             */

        END;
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
                    'Migration 29 rollback must run in public schema.';
            END IF;


            /*
             * Step 1:
             * Remove only policies created by Migration 29.
             *
             * Original Migration 20 policies are untouched.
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
             * Step 2:
             * Remove signed tenant policy.
             */

            DROP POLICY IF EXISTS
                aprm_signed_tenant_context_enforce
                ON public.tenants;


            /*
             * Step 3:
             * Membership policies are intentionally untouched.
             */


        END;
        $$;

        SQL);
    }
};
