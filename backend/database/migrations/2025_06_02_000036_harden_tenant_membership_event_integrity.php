
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
        DO $$
        BEGIN
            IF current_schema() <> 'public' THEN
                RAISE EXCEPTION
                    'Migration 36 must run in public schema';
            END IF;

            IF to_regclass(
                'public.tenant_membership_events'
            ) IS NULL
            OR to_regclass(
                'public.tenant_user_memberships'
            ) IS NULL
            THEN
                RAISE EXCEPTION
                    'Required membership tables are missing';
            END IF;

            IF to_regprocedure(
                'public.aprm_record_membership_event()'
            ) IS NULL THEN
                RAISE EXCEPTION
                    'Membership event trigger function is missing';
            END IF;

            IF NOT EXISTS (
                SELECT 1
                FROM pg_roles
                WHERE rolname = 'aprm_rls_validator'
                  AND NOT rolcanlogin
                  AND NOT rolsuper
                  AND rolbypassrls
            ) THEN
                RAISE EXCEPTION
                    'Invalid validator role';
            END IF;

            IF EXISTS (
                SELECT 1
                FROM public.tenant_membership_events
                WHERE metadata IS NULL
                   OR jsonb_typeof(metadata) <> 'object'
            ) THEN
                RAISE EXCEPTION
                    'Invalid membership event metadata detected';
            END IF;

            IF EXISTS (
                SELECT 1
                FROM public.tenant_membership_events
                WHERE event_type NOT IN (
                    'INVITED',
                    'ACTIVATED',
                    'SUSPENDED',
                    'REVOKED',
                    'ROLE_CHANGED',
                    'REINVITED',
                    'REACTIVATED'
                )
            ) THEN
                RAISE EXCEPTION
                    'Unknown membership event type detected';
            END IF;

            /*
             * Prevent ambiguous duplicate trigger names.
             */
            IF EXISTS (
                SELECT 1
                FROM pg_trigger t
                JOIN pg_class c
                  ON c.oid = t.tgrelid
                JOIN pg_namespace n
                  ON n.oid = c.relnamespace
                WHERE n.nspname = 'public'
                  AND c.relname = 'tenant_membership_events'
                  AND t.tgname =
                      'trg_prevent_membership_event_mutation'
                  AND NOT t.tgisinternal
            )
            AND EXISTS (
                SELECT 1
                FROM pg_trigger t
                JOIN pg_class c
                  ON c.oid = t.tgrelid
                JOIN pg_namespace n
                  ON n.oid = c.relnamespace
                WHERE n.nspname = 'public'
                  AND c.relname = 'tenant_membership_events'
                  AND t.tgname =
                      'trg_aprm_prevent_membership_event_mutation'
                  AND NOT t.tgisinternal
            ) THEN
                RAISE EXCEPTION
                    'Both legacy and canonical mutation triggers exist';
            END IF;
        END
        $$;
        SQL);

        /*
         * Prevent event history modification.
         */
        DB::unprepared(<<<'SQL'
        CREATE OR REPLACE FUNCTION
            public.aprm_prevent_membership_event_mutation()
        RETURNS TRIGGER
        LANGUAGE plpgsql
        SECURITY DEFINER
        SET search_path = pg_catalog, pg_temp
        AS $function$
        BEGIN
            RAISE EXCEPTION
                'Tenant membership event history is immutable'
                USING ERRCODE = '42501';
        END;
        $function$;

        GRANT CREATE ON SCHEMA public
        TO aprm_rls_validator;

        ALTER FUNCTION
            public.aprm_prevent_membership_event_mutation()
        OWNER TO aprm_rls_validator;

        REVOKE CREATE ON SCHEMA public
        FROM aprm_rls_validator;

        REVOKE ALL
        ON FUNCTION
            public.aprm_prevent_membership_event_mutation()
        FROM PUBLIC, risk_raymand;

        DROP TRIGGER IF EXISTS
            trg_prevent_membership_event_mutation
        ON public.tenant_membership_events;

        DROP TRIGGER IF EXISTS
            trg_aprm_prevent_membership_event_mutation
        ON public.tenant_membership_events;

        CREATE TRIGGER
            trg_aprm_prevent_membership_event_mutation
        BEFORE UPDATE OR DELETE
        ON public.tenant_membership_events
        FOR EACH ROW
        EXECUTE FUNCTION
            public.aprm_prevent_membership_event_mutation();
        SQL);

        DB::statement(
            'REVOKE UPDATE, DELETE, TRUNCATE
             ON public.tenant_membership_events
             FROM risk_raymand'
        );

        DB::statement(
            'REVOKE UPDATE, DELETE, TRUNCATE
             ON public.tenant_membership_events
             FROM PUBLIC'
        );

        DB::statement(
            'GRANT INSERT
             ON public.tenant_membership_events
             TO aprm_rls_validator'
        );
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
        DROP TRIGGER IF EXISTS
            trg_aprm_prevent_membership_event_mutation
        ON public.tenant_membership_events;

        DROP FUNCTION IF EXISTS
            public.aprm_prevent_membership_event_mutation();
        SQL);
    }
};
