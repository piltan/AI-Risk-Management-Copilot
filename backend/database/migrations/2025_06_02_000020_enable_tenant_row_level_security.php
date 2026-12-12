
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
            table_record RECORD;
            current_schema_name TEXT;
            state_table_name CONSTANT TEXT :=
                'aprm_rls_migration_state';

            tenant_context TEXT;
            user_context TEXT;
        BEGIN

            /*
             * 0. Validate execution schema.
             */

            current_schema_name := current_schema();

            IF current_schema_name IS NULL THEN
                RAISE EXCEPTION
                    'Unable to determine current database schema';
            END IF;

            IF current_schema_name <> 'public' THEN
                RAISE EXCEPTION
                    'RLS migration must run in the public schema';
            END IF;


            /*
             * Context expressions.
             *
             * Laravel middleware must establish these values
             * transaction-locally on the same DB connection.
             */

            tenant_context :=
                'NULLIF(
                    current_setting(''app.tenant_id'', true),
                    ''''
                )::uuid';

            user_context :=
                'NULLIF(
                    current_setting(''app.user_id'', true),
                    ''''
                )';


            /*
             * 1. Validate required tables.
             */

            IF to_regclass(
                format('%I.%I', current_schema_name, 'tenants')
            ) IS NULL THEN

                RAISE EXCEPTION
                    'tenants table must exist before RLS migration';

            END IF;

            IF to_regclass(
                format(
                    '%I.%I',
                    current_schema_name,
                    'tenant_user_memberships'
                )
            ) IS NULL THEN

                RAISE EXCEPTION
                    'tenant_user_memberships table must exist before RLS migration';

            END IF;


            /*
             * 2. Validate required UUID columns.
             */

            IF NOT EXISTS (
                SELECT 1
                FROM pg_attribute a
                JOIN pg_class c
                  ON c.oid = a.attrelid
                JOIN pg_namespace n
                  ON n.oid = c.relnamespace
                WHERE n.nspname = current_schema_name
                  AND c.relname = 'tenants'
                  AND a.attname = 'id'
                  AND a.attnum > 0
                  AND NOT a.attisdropped
                  AND a.atttypid = 'uuid'::regtype
            ) THEN

                RAISE EXCEPTION
                    'tenants.id must be UUID';

            END IF;


            IF NOT EXISTS (
                SELECT 1
                FROM pg_attribute a
                JOIN pg_class c
                  ON c.oid = a.attrelid
                JOIN pg_namespace n
                  ON n.oid = c.relnamespace
                WHERE n.nspname = current_schema_name
                  AND c.relname = 'tenant_user_memberships'
                  AND a.attname = 'tenant_id'
                  AND a.attnum > 0
                  AND NOT a.attisdropped
                  AND a.atttypid = 'uuid'::regtype
            ) THEN

                RAISE EXCEPTION
                    'tenant_user_memberships.tenant_id must be UUID';

            END IF;


            IF NOT EXISTS (
                SELECT 1
                FROM pg_attribute a
                JOIN pg_class c
                  ON c.oid = a.attrelid
                JOIN pg_namespace n
                  ON n.oid = c.relnamespace
                WHERE n.nspname = current_schema_name
                  AND c.relname = 'tenant_user_memberships'
                  AND a.attname = 'user_id'
                  AND a.attnum > 0
                  AND NOT a.attisdropped
                  AND a.atttypid = 'uuid'::regtype
            ) THEN

                RAISE EXCEPTION
                    'tenant_user_memberships.user_id must be UUID';

            END IF;


            /*
             * Every tenant_id column must use UUID.
             * Include ordinary and partitioned tables.
             */

            IF EXISTS (
                SELECT 1
                FROM pg_attribute a
                JOIN pg_class c
                  ON c.oid = a.attrelid
                JOIN pg_namespace n
                  ON n.oid = c.relnamespace
                WHERE n.nspname = current_schema_name
                  AND c.relkind IN ('r', 'p')
                  AND a.attname = 'tenant_id'
                  AND a.attnum > 0
                  AND NOT a.attisdropped
                  AND a.atttypid <> 'uuid'::regtype
            ) THEN

                RAISE EXCEPTION
                    'All tenant_id columns must use UUID data type';

            END IF;


            /*
             * 3. Create migration state table.
             *
             * Deliberately do not use IF NOT EXISTS.
             *
             * An existing state table may contain information
             * from a previous or incomplete migration.
             * Stop instead of overwriting that information.
             */

            IF to_regclass(
                format(
                    '%I.%I',
                    current_schema_name,
                    state_table_name
                )
            ) IS NOT NULL THEN

                RAISE EXCEPTION
                    'RLS migration state table already exists. Inspect it before proceeding.';

            END IF;

            EXECUTE format(
                'CREATE TABLE %I.%I
                (
                    table_schema TEXT NOT NULL,
                    table_name TEXT NOT NULL,
                    rls_enabled BOOLEAN NOT NULL,
                    rls_forced BOOLEAN NOT NULL,
                    PRIMARY KEY (table_schema, table_name)
                )',
                current_schema_name,
                state_table_name
            );

            EXECUTE format(
                'REVOKE ALL ON TABLE %I.%I FROM PUBLIC',
                current_schema_name,
                state_table_name
            );


            /*
             * 4. Capture original RLS state.
             *
             * Include:
             * - All tenant-scoped tables.
             * - tenants.
             * - tenant_user_memberships.
             *
             * Include ordinary and partitioned tables.
             */

            EXECUTE format(
                'INSERT INTO %I.%I
                (
                    table_schema,
                    table_name,
                    rls_enabled,
                    rls_forced
                )
                SELECT
                    n.nspname,
                    c.relname,
                    c.relrowsecurity,
                    c.relforcerowsecurity
                FROM pg_class c
                JOIN pg_namespace n
                  ON n.oid = c.relnamespace
                WHERE n.nspname = %L
                  AND c.relkind IN (''r'', ''p'')
                  AND (
                        c.relname IN (
                            ''tenants'',
                            ''tenant_user_memberships''
                        )
                        OR EXISTS (
                            SELECT 1
                            FROM pg_attribute a
                            WHERE a.attrelid = c.oid
                              AND a.attname = ''tenant_id''
                              AND a.attnum > 0
                              AND NOT a.attisdropped
                        )
                  )',
                current_schema_name,
                current_schema_name
            );


            /*
             * 5. Enable RLS on tenant-scoped tables.
             *
             * Each table receives:
             * - A permissive tenant policy.
             * - A restrictive tenant policy.
             *
             * The restrictive policy prevents another
             * permissive policy from bypassing tenant isolation.
             */

            FOR table_record IN

                SELECT
                    n.nspname AS table_schema,
                    c.relname AS table_name

                FROM pg_class c

                JOIN pg_namespace n
                  ON n.oid = c.relnamespace

                WHERE n.nspname = current_schema_name
                  AND c.relkind IN ('r', 'p')
                  AND c.relname NOT IN (
                      'tenant_user_memberships',
                      'tenants'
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
                    'ALTER TABLE %I.%I ENABLE ROW LEVEL SECURITY',
                    table_record.table_schema,
                    table_record.table_name
                );

                EXECUTE format(
                    'ALTER TABLE %I.%I FORCE ROW LEVEL SECURITY',
                    table_record.table_schema,
                    table_record.table_name
                );


                /*
                 * Remove only policies owned by this migration.
                 */

                EXECUTE format(
                    'DROP POLICY IF EXISTS aprm_tenant_scope_allow
                     ON %I.%I',
                    table_record.table_schema,
                    table_record.table_name
                );

                EXECUTE format(
                    'DROP POLICY IF EXISTS aprm_tenant_scope_enforce
                     ON %I.%I',
                    table_record.table_schema,
                    table_record.table_name
                );


                /*
                 * Permissive tenant policy.
                 */

                EXECUTE format(
                    'CREATE POLICY aprm_tenant_scope_allow
                     ON %I.%I
                     AS PERMISSIVE
                     FOR ALL
                     USING (tenant_id = %s)
                     WITH CHECK (tenant_id = %s)',
                    table_record.table_schema,
                    table_record.table_name,
                    tenant_context,
                    tenant_context
                );


                /*
                 * Restrictive tenant policy.
                 */

                EXECUTE format(
                    'CREATE POLICY aprm_tenant_scope_enforce
                     ON %I.%I
                     AS RESTRICTIVE
                     FOR ALL
                     USING (tenant_id = %s)
                     WITH CHECK (tenant_id = %s)',
                    table_record.table_schema,
                    table_record.table_name,
                    tenant_context,
                    tenant_context
                );

            END LOOP;


            /*
             * 6. Special RLS policies for memberships.
             *
             * SELECT:
             * - A user can see only their own memberships.
             * - If tenant context exists, only that tenant.
             *
             * INSERT / UPDATE / DELETE:
             * - Denied through ordinary application access.
             *
             * Membership management must use a separately
             * authorized administrative workflow.
             */

            EXECUTE format(
                'ALTER TABLE %I.%I ENABLE ROW LEVEL SECURITY',
                current_schema_name,
                'tenant_user_memberships'
            );

            EXECUTE format(
                'ALTER TABLE %I.%I FORCE ROW LEVEL SECURITY',
                current_schema_name,
                'tenant_user_memberships'
            );


            EXECUTE format(
                'DROP POLICY IF EXISTS aprm_membership_select_allow
                 ON %I.%I',
                current_schema_name,
                'tenant_user_memberships'
            );

            EXECUTE format(
                'DROP POLICY IF EXISTS aprm_membership_select_enforce
                 ON %I.%I',
                current_schema_name,
                'tenant_user_memberships'
            );

            EXECUTE format(
                'DROP POLICY IF EXISTS aprm_membership_insert_deny
                 ON %I.%I',
                current_schema_name,
                'tenant_user_memberships'
            );

            EXECUTE format(
                'DROP POLICY IF EXISTS aprm_membership_update_deny
                 ON %I.%I',
                current_schema_name,
                'tenant_user_memberships'
            );

            EXECUTE format(
                'DROP POLICY IF EXISTS aprm_membership_delete_deny
                 ON %I.%I',
                current_schema_name,
                'tenant_user_memberships'
            );


            /*
             * SELECT policy: own memberships only.
             */

            EXECUTE format(
                'CREATE POLICY aprm_membership_select_allow
                 ON %I.%I
                 AS PERMISSIVE
                 FOR SELECT
                 USING (
                     user_id::text = %s
                     AND (
                         %s IS NULL
                         OR tenant_id = %s
                     )
                 )',
                current_schema_name,
                'tenant_user_memberships',
                user_context,
                tenant_context,
                tenant_context
            );

            EXECUTE format(
                'CREATE POLICY aprm_membership_select_enforce
                 ON %I.%I
                 AS RESTRICTIVE
                 FOR SELECT
                 USING (
                     user_id::text = %s
                     AND (
                         %s IS NULL
                         OR tenant_id = %s
                     )
                 )',
                current_schema_name,
                'tenant_user_memberships',
                user_context,
                tenant_context,
                tenant_context
            );


            /*
             * Restrict membership INSERT.
             */

            EXECUTE format(
                'CREATE POLICY aprm_membership_insert_deny
                 ON %I.%I
                 AS RESTRICTIVE
                 FOR INSERT
                 WITH CHECK (false)',
                current_schema_name,
                'tenant_user_memberships'
            );


            /*
             * Restrict membership UPDATE.
             */

            EXECUTE format(
                'CREATE POLICY aprm_membership_update_deny
                 ON %I.%I
                 AS RESTRICTIVE
                 FOR UPDATE
                 USING (false)
                 WITH CHECK (false)',
                current_schema_name,
                'tenant_user_memberships'
            );


            /*
             * Restrict membership DELETE.
             */

            EXECUTE format(
                'CREATE POLICY aprm_membership_delete_deny
                 ON %I.%I
                 AS RESTRICTIVE
                 FOR DELETE
                 USING (false)',
                current_schema_name,
                'tenant_user_memberships'
            );


            /*
             * 7. Special RLS policies for tenants.
             *
             * Ordinary application access:
             * - SELECT only.
             * - Current tenant only.
             *
             * Tenant creation and management must use
             * a separately authorized administrative workflow.
             */

            EXECUTE format(
                'ALTER TABLE %I.%I ENABLE ROW LEVEL SECURITY',
                current_schema_name,
                'tenants'
            );

            EXECUTE format(
                'ALTER TABLE %I.%I FORCE ROW LEVEL SECURITY',
                current_schema_name,
                'tenants'
            );


            EXECUTE format(
                'DROP POLICY IF EXISTS aprm_tenant_select_allow
                 ON %I.%I',
                current_schema_name,
                'tenants'
            );

            EXECUTE format(
                'DROP POLICY IF EXISTS aprm_tenant_select_enforce
                 ON %I.%I',
                current_schema_name,
                'tenants'
            );

            EXECUTE format(
                'DROP POLICY IF EXISTS aprm_tenant_insert_deny
                 ON %I.%I',
                current_schema_name,
                'tenants'
            );

            EXECUTE format(
                'DROP POLICY IF EXISTS aprm_tenant_update_deny
                 ON %I.%I',
                current_schema_name,
                'tenants'
            );

            EXECUTE format(
                'DROP POLICY IF EXISTS aprm_tenant_delete_deny
                 ON %I.%I',
                current_schema_name,
                'tenants'
            );


            /*
             * SELECT policy: current tenant only.
             */

            EXECUTE format(
                'CREATE POLICY aprm_tenant_select_allow
                 ON %I.%I
                 AS PERMISSIVE
                 FOR SELECT
                 USING (id = %s)',
                current_schema_name,
                'tenants',
                tenant_context
            );

            EXECUTE format(
                'CREATE POLICY aprm_tenant_select_enforce
                 ON %I.%I
                 AS RESTRICTIVE
                 FOR SELECT
                 USING (id = %s)',
                current_schema_name,
                'tenants',
                tenant_context
            );


            /*
             * Restrict tenant INSERT.
             */

            EXECUTE format(
                'CREATE POLICY aprm_tenant_insert_deny
                 ON %I.%I
                 AS RESTRICTIVE
                 FOR INSERT
                 WITH CHECK (false)',
                current_schema_name,
                'tenants'
            );


            /*
             * Restrict tenant UPDATE.
             */

            EXECUTE format(
                'CREATE POLICY aprm_tenant_update_deny
                 ON %I.%I
                 AS RESTRICTIVE
                 FOR UPDATE
                 USING (false)
                 WITH CHECK (false)',
                current_schema_name,
                'tenants'
            );


            /*
             * Restrict tenant DELETE.
             */

            EXECUTE format(
                'CREATE POLICY aprm_tenant_delete_deny
                 ON %I.%I
                 AS RESTRICTIVE
                 FOR DELETE
                 USING (false)',
                current_schema_name,
                'tenants'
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
            table_record RECORD;
            current_schema_name TEXT;
            state_table_name CONSTANT TEXT :=
                'aprm_rls_migration_state';
        BEGIN

            current_schema_name := current_schema();

            IF current_schema_name IS NULL THEN
                RAISE EXCEPTION
                    'Unable to determine current database schema';
            END IF;

            IF current_schema_name <> 'public' THEN
                RAISE EXCEPTION
                    'RLS rollback must run in the public schema';
            END IF;


            /*
             * Do not attempt rollback if the state table
             * is missing. The original RLS state is unknown.
             */

            IF to_regclass(
                format(
                    '%I.%I',
                    current_schema_name,
                    state_table_name
                )
            ) IS NULL THEN

                RAISE EXCEPTION
                    'RLS migration state table is missing; safe rollback is not possible';

            END IF;


            /*
             * 1. Remove policies owned by this migration
             * from tenant-scoped tables.
             */

            FOR table_record IN

                EXECUTE format(
                    'SELECT table_schema, table_name
                     FROM %I.%I
                     WHERE table_schema = $1',
                    current_schema_name,
                    state_table_name
                )
                USING current_schema_name

            LOOP

                IF to_regclass(
                    format(
                        '%I.%I',
                        table_record.table_schema,
                        table_record.table_name
                    )
                ) IS NOT NULL THEN

                    EXECUTE format(
                        'DROP POLICY IF EXISTS aprm_tenant_scope_allow
                         ON %I.%I',
                        table_record.table_schema,
                        table_record.table_name
                    );

                    EXECUTE format(
                        'DROP POLICY IF EXISTS aprm_tenant_scope_enforce
                         ON %I.%I',
                        table_record.table_schema,
                        table_record.table_name
                    );

                END IF;

            END LOOP;


            /*
             * 2. Remove membership policies.
             */

            IF to_regclass(
                format(
                    '%I.%I',
                    current_schema_name,
                    'tenant_user_memberships'
                )
            ) IS NOT NULL THEN

                EXECUTE format(
                    'DROP POLICY IF EXISTS aprm_membership_select_allow
                     ON %I.%I',
                    current_schema_name,
                    'tenant_user_memberships'
                );

                EXECUTE format(
                    'DROP POLICY IF EXISTS aprm_membership_select_enforce
                     ON %I.%I',
                    current_schema_name,
                    'tenant_user_memberships'
                );

                EXECUTE format(
                    'DROP POLICY IF EXISTS aprm_membership_insert_deny
                     ON %I.%I',
                    current_schema_name,
                    'tenant_user_memberships'
                );

                EXECUTE format(
                    'DROP POLICY IF EXISTS aprm_membership_update_deny
                     ON %I.%I',
                    current_schema_name,
                    'tenant_user_memberships'
                );

                EXECUTE format(
                    'DROP POLICY IF EXISTS aprm_membership_delete_deny
                     ON %I.%I',
                    current_schema_name,
                    'tenant_user_memberships'
                );

            END IF;


            /*
             * 3. Remove tenant policies.
             */

            IF to_regclass(
                format('%I.%I', current_schema_name, 'tenants')
            ) IS NOT NULL THEN

                EXECUTE format(
                    'DROP POLICY IF EXISTS aprm_tenant_select_allow
                     ON %I.%I',
                    current_schema_name,
                    'tenants'
                );

                EXECUTE format(
                    'DROP POLICY IF EXISTS aprm_tenant_select_enforce
                     ON %I.%I',
                    current_schema_name,
                    'tenants'
                );

                EXECUTE format(
                    'DROP POLICY IF EXISTS aprm_tenant_insert_deny
                     ON %I.%I',
                    current_schema_name,
                    'tenants'
                );

                EXECUTE format(
                    'DROP POLICY IF EXISTS aprm_tenant_update_deny
                     ON %I.%I',
                    current_schema_name,
                    'tenants'
                );

                EXECUTE format(
                    'DROP POLICY IF EXISTS aprm_tenant_delete_deny
                     ON %I.%I',
                    current_schema_name,
                    'tenants'
                );

            END IF;


            /*
             * 4. Restore original RLS state.
             */

            FOR table_record IN

                EXECUTE format(
                    'SELECT
                        table_schema,
                        table_name,
                        rls_enabled,
                        rls_forced
                     FROM %I.%I
                     WHERE table_schema = $1',
                    current_schema_name,
                    state_table_name
                )
                USING current_schema_name

            LOOP

                IF to_regclass(
                    format(
                        '%I.%I',
                        table_record.table_schema,
                        table_record.table_name
                    )
                ) IS NOT NULL THEN

                    IF table_record.rls_enabled THEN

                        EXECUTE format(
                            'ALTER TABLE %I.%I ENABLE ROW LEVEL SECURITY',
                            table_record.table_schema,
                            table_record.table_name
                        );

                    ELSE

                        EXECUTE format(
                            'ALTER TABLE %I.%I DISABLE ROW LEVEL SECURITY',
                            table_record.table_schema,
                            table_record.table_name
                        );

                    END IF;


                    IF table_record.rls_forced THEN

                        EXECUTE format(
                            'ALTER TABLE %I.%I FORCE ROW LEVEL SECURITY',
                            table_record.table_schema,
                            table_record.table_name
                        );

                    ELSE

                        EXECUTE format(
                            'ALTER TABLE %I.%I NO FORCE ROW LEVEL SECURITY',
                            table_record.table_schema,
                            table_record.table_name
                        );

                    END IF;

                END IF;

            END LOOP;


            /*
             * 5. Remove migration state table.
             */

            EXECUTE format(
                'DROP TABLE %I.%I',
                current_schema_name,
                state_table_name
            );

        END
        $$;
        SQL);
    }
};
