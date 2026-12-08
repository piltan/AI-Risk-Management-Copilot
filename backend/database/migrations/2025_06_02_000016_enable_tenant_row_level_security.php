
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
            policy_name TEXT;
        BEGIN
            FOR table_record IN
                SELECT
                    table_schema,
                    table_name
                FROM information_schema.columns
                WHERE table_schema = current_schema()
                  AND column_name = 'tenant_id'
                  AND table_name <> 'tenants'
                GROUP BY table_schema, table_name
            LOOP
                policy_name :=
                    'tenant_isolation_policy';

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
                    'DROP POLICY IF EXISTS %I ON %I.%I',
                    policy_name,
                    table_record.table_schema,
                    table_record.table_name
                );

                EXECUTE format(
                    'CREATE POLICY %I ON %I.%I
                     FOR ALL
                     USING (
                         tenant_id =
                         NULLIF(
                             current_setting(''app.tenant_id'', true),
                             ''''
                         )::uuid
                     )
                     WITH CHECK (
                         tenant_id =
                         NULLIF(
                             current_setting(''app.tenant_id'', true),
                             ''''
                         )::uuid
                     )',
                    policy_name,
                    table_record.table_schema,
                    table_record.table_name
                );
            END LOOP;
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
            FOR table_record IN
                SELECT
                    table_schema,
                    table_name
                FROM information_schema.columns
                WHERE table_schema = current_schema()
                  AND column_name = 'tenant_id'
                  AND table_name <> 'tenants'
                GROUP BY table_schema, table_name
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
        END
        $$;
        SQL);
    }
};
