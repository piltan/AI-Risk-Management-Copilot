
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
            tenant_context TEXT;
            user_context TEXT;
            current_schema_name TEXT;
        BEGIN

            current_schema_name := current_schema();

            IF current_schema_name IS NULL THEN
                RAISE EXCEPTION
                    'Unable to determine current database schema';
            END IF;

            /*
             * Context expressions.
             *
             * These values must be established by Laravel
             * middleware using transaction-local settings.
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
                format('%I.%I', current_schema_name, 'tenant_user_memberships')
            ) IS NULL THEN

                RAISE EXCEPTION
                    'tenant_user_memberships table must exist before RLS migration';

            END IF;


            /*
             * 2. Validate required membership columns.
             */

            IF NOT EXISTS (
                SELECT 1
                FROM information_schema.columns
                WHERE table_schema = current_schema_name
                  AND table_name = 'tenant_user_memberships'
                  AND column_name = 'tenant_id'
            ) OR NOT EXISTS (
                SELECT 1
                FROM information_schema.columns
                WHERE table_schema = current_schema_name
                  AND table_name = 'tenant_user_memberships'
                  AND column_name = 'user_id'
            ) THEN

                RAISE EXCEPTION
                    'tenant_user_memberships must contain tenant_id and user_id';

            END IF;


            /*
             * 3. Preserve the original RLS state.
             *
             * This table stores only migration metadata.
             * It contains no tenant business data.
             */

            CREATE TABLE IF NOT EXISTS
                aprm_rls_migration_state
            (
                table_schema TEXT NOT NULL,
                table_name TEXT NOT NULL,
                rls_enabled BOOLEAN NOT NULL,
                rls_forced BOOLEAN NOT NULL,

                PRIMARY KEY (table_schema, table_name)
            );

            REVOKE ALL ON TABLE
                aprm_rls_migration_state
                FROM PUBLIC;

            TRUNCATE TABLE aprm_rls_migration_state;


            /*
             * 4. Capture initial RLS state.
             *
             * Include:
             * - All tenant-scoped tables.
             * - tenants.
             * - tenant_user_memberships.
             */

            INSERT INTO aprm_rls_migration_state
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

            WHERE n.nspname = current_schema_name
              AND c.relkind IN ('r', 'p')
              AND (
                    c.relname IN (
                        'tenants',
                        'tenant_user_memberships'
                    )
                    OR EXISTS (
                        SELECT 1
                        FROM information_schema.columns ic
                        WHERE ic.table_schema = n.nspname
                          AND ic.table_name = c.relname
                          AND ic.column_name = 'tenant_id'
                    )
              );


            /*
             * 5. Enable tenant isolation.
             *
             * Each tenant-scoped table receives:
             *
             * - A permissive policy allowing matching tenant.
             * - A restrictive policy enforcing tenant isolation.
             *
             * The restrictive policy prevents another
             * permissive policy from bypassing tenant isolation.
             *
             * Memberships and tenants have dedicated policies.
             */

            FOR table_record IN

                SELECT
                    c.table_schema,
                    c.table_name

                FROM information_schema.columns c

                JOIN information_schema.tables t
                  ON t.table_schema = c.table_schema
                 AND t.table_name = c.table_name

                WHERE c.column_name = 'tenant_id'
                  AND c.table_schema = current_schema_name
                  AND t.table_type = 'BASE TABLE'
                  AND c.table_name NOT IN (
                      'tenant_user_memberships',
                      'tenants'
                  )

                GROUP BY
                    c.table_schema,
                    c.table_name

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
                 *
                 * This policy is combined with other applicable
                 * policies using logical AND.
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
             * Users can SELECT only their own memberships.
             *
             * If tenant context is NULL:
             * They can see their memberships across tenants.
             *
             * If tenant context is set:
             * They can see their membership in that tenant only.
             *
             * INSERT, UPDATE and DELETE are explicitly denied.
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
             * SELECT permission for own memberships.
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
             * Explicitly deny membership writes.
             *
             * Restrictive policies prevent other permissive
             * policies from granting these operations.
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
             * Ordinary application access is SELECT-only.
             * Only the selected tenant can be read.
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
             * SELECT only for the current tenant.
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
             * Explicitly deny tenant creation and modification
             * through the ordinary application role.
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
        BEGIN

            current_schema_name := current_schema();


            /*
             * 1. Remove policies owned by this migration.
             *
             * Do not remove policies created by other migrations.
             */


            FOR table_record IN

                SELECT
                    table_schema,
                    table_name

                FROM aprm_rls_migration_state

                WHERE table_schema = current_schema_name

            LOOP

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
             * 4. Restore the original RLS state.
             *
             * This avoids disabling RLS on tables that
             * already had RLS enabled before this migration.
             */

            FOR table_record IN

                SELECT
                    table_schema,
                    table_name,
                    rls_enabled,
                    rls_forced

                FROM aprm_rls_migration_state

                WHERE table_schema = current_schema_name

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
             * 5. Remove migration state metadata.
             */

            DROP TABLE IF EXISTS aprm_rls_migration_state;

        END
        $$;
        SQL);
    }
};
