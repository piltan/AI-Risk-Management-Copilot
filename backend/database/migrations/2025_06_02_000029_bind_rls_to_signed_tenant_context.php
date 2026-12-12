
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
            user_expr TEXT;
            signed_context_expr TEXT :=
                'public.aprm_is_valid_tenant_context()';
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

            tenant_expr :=
                'NULLIF(
                    current_setting(''app.tenant_id'', true),
                    ''''
                )::uuid';

            user_expr :=
                'NULLIF(
                    current_setting(''app.user_id'', true),
                    ''''
                )';


            /*
             * Step 1:
             * Replace policies on tenant-scoped tables.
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
                    'DROP POLICY IF EXISTS aprm_tenant_scope_allow
                     ON %I.%I',
                    schema_name,
                    r.table_name
                );

                EXECUTE format(
                    'DROP POLICY IF EXISTS aprm_tenant_scope_enforce
                     ON %I.%I',
                    schema_name,
                    r.table_name
                );


                EXECUTE format(
                    'CREATE POLICY aprm_tenant_scope_allow
                     ON %I.%I
                     AS PERMISSIVE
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


                EXECUTE format(
                    'CREATE POLICY aprm_tenant_scope_enforce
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
             * Step 2:
             * Protect tenant table.
             */

            DROP POLICY IF EXISTS aprm_tenant_select_allow
                ON public.tenants;

            DROP POLICY IF EXISTS aprm_tenant_select_enforce
                ON public.tenants;


            CREATE POLICY aprm_tenant_select_allow
                ON public.tenants
                AS PERMISSIVE
                FOR SELECT
                USING (
                    id = NULLIF(
                        current_setting('app.tenant_id', true),
                        ''
                    )::uuid
                    AND public.aprm_is_valid_tenant_context()
                );

            CREATE POLICY aprm_tenant_select_enforce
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
             * Step 3:
             * Protect membership SELECT.
             *
             * INSERT / UPDATE / DELETE deny policies
             * from Migration 20 remain unchanged.
             */

            DROP POLICY IF EXISTS aprm_membership_select_allow
                ON public.tenant_user_memberships;

            DROP POLICY IF EXISTS aprm_membership_select_enforce
                ON public.tenant_user_memberships;


            CREATE POLICY aprm_membership_select_allow
                ON public.tenant_user_memberships
                AS PERMISSIVE
                FOR SELECT
                USING (
                    user_id::text = NULLIF(
                        current_setting('app.user_id', true),
                        ''
                    )
                    AND tenant_id = NULLIF(
                        current_setting('app.tenant_id', true),
                        ''
                    )::uuid
                    AND public.aprm_is_valid_tenant_context()
                );

            CREATE POLICY aprm_membership_select_enforce
                ON public.tenant_user_memberships
                AS RESTRICTIVE
                FOR SELECT
                USING (
                    user_id::text = NULLIF(
                        current_setting('app.user_id', true),
                        ''
                    )
                    AND tenant_id = NULLIF(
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
            tenant_expr TEXT;
            user_expr TEXT;
        BEGIN

            IF schema_name <> 'public' THEN
                RAISE EXCEPTION
                    'Migration 29 rollback must run in public schema';
            END IF;

            tenant_expr :=
                'NULLIF(
                    current_setting(''app.tenant_id'', true),
                    ''''
                )::uuid';

            user_expr :=
                'NULLIF(
                    current_setting(''app.user_id'', true),
                    ''''
                )';


            /*
             * Restore tenant-scoped policies.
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

                DROP POLICY IF EXISTS aprm_tenant_scope_allow
                    ON public.tenants;

                EXECUTE format(
                    'DROP POLICY IF EXISTS aprm_tenant_scope_allow
                     ON %I.%I',
                    schema_name,
                    r.table_name
                );

                EXECUTE format(
                    'DROP POLICY IF EXISTS aprm_tenant_scope_enforce
                     ON %I.%I',
                    schema_name,
                    r.table_name
                );


                EXECUTE format(
                    'CREATE POLICY aprm_tenant_scope_allow
                     ON %I.%I
                     AS PERMISSIVE
                     FOR ALL
                     USING (tenant_id = %s)
                     WITH CHECK (tenant_id = %s)',
                    schema_name,
                    r.table_name,
                    tenant_expr,
                    tenant_expr
                );

                EXECUTE format(
                    'CREATE POLICY aprm_tenant_scope_enforce
                     ON %I.%I
                     AS RESTRICTIVE
                     FOR ALL
                     USING (tenant_id = %s)
                     WITH CHECK (tenant_id = %s)',
                    schema_name,
                    r.table_name,
                    tenant_expr,
                    tenant_expr
                );

            END LOOP;


            /*
             * Restore tenant policies.
             */

            DROP POLICY IF EXISTS aprm_tenant_select_allow
                ON public.tenants;

            DROP POLICY IF EXISTS aprm_tenant_select_enforce
                ON public.tenants;

            CREATE POLICY aprm_tenant_select_allow
                ON public.tenants
                AS PERMISSIVE
                FOR SELECT
                USING (id = NULLIF(
                    current_setting('app.tenant_id', true),
                    ''
                )::uuid);

            CREATE POLICY aprm_tenant_select_enforce
                ON public.tenants
                AS RESTRICTIVE
                FOR SELECT
                USING (id = NULLIF(
                    current_setting('app.tenant_id', true),
                    ''
                )::uuid);


            /*
             * Restore membership SELECT policies.
             */

            DROP POLICY IF EXISTS aprm_membership_select_allow
                ON public.tenant_user_memberships;

            DROP POLICY IF EXISTS aprm_membership_select_enforce
                ON public.tenant_user_memberships;

            CREATE POLICY aprm_membership_select_allow
                ON public.tenant_user_memberships
                AS PERMISSIVE
                FOR SELECT
                USING (
                    user_id::text = NULLIF(
                        current_setting('app.user_id', true),
                        ''
                    )
                    AND (
                        NULLIF(
                            current_setting('app.tenant_id', true),
                            ''
                        ) IS NULL
                        OR tenant_id = NULLIF(
                            current_setting('app.tenant_id', true),
                            ''
                        )::uuid
                    )
                );

            CREATE POLICY aprm_membership_select_enforce
                ON public.tenant_user_memberships
                AS RESTRICTIVE
                FOR SELECT
                USING (
                    user_id::text = NULLIF(
                        current_setting('app.user_id', true),
                        ''
                    )
                    AND (
                        NULLIF(
                            current_setting('app.tenant_id', true),
                            ''
                        ) IS NULL
                        OR tenant_id = NULLIF(
                            current_setting('app.tenant_id', true),
                            ''
                        )::uuid
                    )
                );

        END
        $$;
        SQL);
    }
};
