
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
        BEGIN

            /*
             * Context expressions.
             *
             * tenant_id is UUID.
             * user_id may be UUID or numeric.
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
             * 1. Enable RLS on all tenant-scoped tables.
             *
             * tenant_user_memberships is excluded because
             * it requires a special bootstrap policy.
             */

            FOR table_record IN

                SELECT DISTINCT
                    c.table_schema,
                    c.table_name

                FROM information_schema.columns c

                JOIN information_schema.tables t
                  ON t.table_schema = c.table_schema
                 AND t.table_name = c.table_name

                WHERE c.column_name = 'tenant_id'
                  AND c.table_schema = current_schema()
                  AND t.table_type = 'BASE TABLE'
                  AND c.table_name <> 'tenant_user_memberships'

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

                EXECUTE format(
                    'DROP POLICY IF EXISTS tenant_isolation_policy
                     ON %I.%I',
                    table_record.table_schema,
                    table_record.table_name
                );

                EXECUTE format(
                    'CREATE POLICY tenant_isolation_policy
                     ON %I.%I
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
             * 2. Special RLS policy for tenant_user_memberships.
             *
             * Users can only SELECT their own memberships.
             *
             * Before tenant selection:
             * app.tenant_id is NULL or empty.
             *
             * After tenant selection:
             * access is limited to the active tenant.
             *
             * No INSERT, UPDATE or DELETE policy is created.
             */

            IF to_regclass(
                format(
                    '%I.%I',
                    current_schema(),
                    'tenant_user_memberships'
                )
            ) IS NULL THEN

                RAISE EXCEPTION
                    'tenant_user_memberships table must exist before RLS migration';

            END IF;


            EXECUTE format(
                'ALTER TABLE %I.%I ENABLE ROW LEVEL SECURITY',
                current_schema(),
                'tenant_user_memberships'
            );

            EXECUTE format(
                'ALTER TABLE %I.%I FORCE ROW LEVEL SECURITY',
                current_schema(),
                'tenant_user_memberships'
            );

            EXECUTE format(
                'DROP POLICY IF EXISTS membership_self_select_policy
                 ON %I.%I',
                current_schema(),
                'tenant_user_memberships'
            );

            EXECUTE format(
                'CREATE POLICY membership_self_select_policy
                 ON %I.%I
                 FOR SELECT
                 USING (
                     user_id::text = %s
                     AND (
                         NULLIF(
                             current_setting(''app.tenant_id'', true),
                             ''''
                         ) IS NULL
                         OR tenant_id = %s
                     )
                 )',
                current_schema(),
                'tenant_user_memberships',
                user_context,
                tenant_context
            );


            /*
             * 3. Special RLS policy for tenants.
             *
             * Users can access only the selected tenant.
             *
             * Tenant provisioning and administrative
             * operations require a separate privileged workflow.
             */

            IF to_regclass(
                format(
                    '%I.%I',
                    current_schema(),
                    'tenants'
                )
            ) IS NULL THEN

                RAISE EXCEPTION
                    'tenants table does not exist';

            END IF;


            EXECUTE format(
                'ALTER TABLE %I.%I ENABLE ROW LEVEL SECURITY',
                current_schema(),
                'tenants'
            );

            EXECUTE format(
                'ALTER TABLE %I.%I FORCE ROW LEVEL SECURITY',
                current_schema(),
                'tenants'
            );

            EXECUTE format(
                'DROP POLICY IF EXISTS tenant_self_access_policy
                 ON %I.%I',
                current_schema(),
                'tenants'
            );

            EXECUTE format(
                'CREATE POLICY tenant_self_access_policy
                 ON %I.%I
                 FOR ALL
                 USING (id = %s)
                 WITH CHECK (id = %s)',
                current_schema(),
                'tenants',
                tenant_context,
                tenant_context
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
        BEGIN

            /*
             * 1. Remove RLS from tenant-scoped tables.
             */

            FOR table_record IN

                SELECT DISTINCT
                    c.table_schema,
                    c.table_name

                FROM information_schema.columns c

                JOIN information_schema.tables t
                  ON t.table_schema = c.table_schema
                 AND t.table_name = c.table_name

                WHERE c.column_name = 'tenant_id'
                  AND c.table_schema = current_schema()
                  AND t.table_type = 'BASE TABLE'

            LOOP

                EXECUTE format(
                    'DROP POLICY IF EXISTS tenant_isolation_policy
                     ON %I.%I',
                    table_record.table_schema,
                    table_record.table_name
                );

                EXECUTE format(
                    'ALTER TABLE %I.%I NO FORCE ROW LEVEL SECURITY',
                    table_record.table_schema,
                    table_record.table_name
                );

                EXECUTE format(
                    'ALTER TABLE %I.%I DISABLE ROW LEVEL SECURITY',
                    table_record.table_schema,
                    table_record.table_name
                );

            END LOOP;


            /*
             * 2. Remove membership RLS policy.
             */

            IF to_regclass(
                format(
                    '%I.%I',
                    current_schema(),
                    'tenant_user_memberships'
                )
            ) IS NOT NULL THEN

                EXECUTE format(
                    'DROP POLICY IF EXISTS membership_self_select_policy
                     ON %I.%I',
                    current_schema(),
                    'tenant_user_memberships'
                );

                EXECUTE format(
                    'ALTER TABLE %I.%I NO FORCE ROW LEVEL SECURITY',
                    current_schema(),
                    'tenant_user_memberships'
                );

                EXECUTE format(
                    'ALTER TABLE %I.%I DISABLE ROW LEVEL SECURITY',
                    current_schema(),
                    'tenant_user_memberships'
                );

            END IF;


            /*
             * 3. Remove tenants RLS policy.
             */

            IF to_regclass(
                format(
                    '%I.%I',
                    current_schema(),
                    'tenants'
                )
            ) IS NOT NULL THEN

                EXECUTE format(
                    'DROP POLICY IF EXISTS tenant_self_access_policy
                     ON %I.%I',
                    current_schema(),
                    'tenants'
                );

                EXECUTE format(
                    'ALTER TABLE %I.%I NO FORCE ROW LEVEL SECURITY',
                    current_schema(),
                    'tenants'
                );

                EXECUTE format(
                    'ALTER TABLE %I.%I DISABLE ROW LEVEL SECURITY',
                    current_schema(),
                    'tenants'
                );

            END IF;

        END
        $$;
        SQL);
    }
};
