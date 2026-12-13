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
            validator_oid OID;
            app_oid OID;
            context_function_oid OID;
            events_oid OID;
        BEGIN
            SELECT oid
            INTO validator_oid
            FROM pg_roles
            WHERE rolname = 'aprm_rls_validator'
              AND rolcanlogin = FALSE
              AND rolsuper = FALSE
              AND rolbypassrls = TRUE;

            IF validator_oid IS NULL THEN
                RAISE EXCEPTION
                    'Invalid aprm_rls_validator role.';
            END IF;

            SELECT oid
            INTO app_oid
            FROM pg_roles
            WHERE rolname = 'risk_raymand'
              AND rolcanlogin = TRUE
              AND rolsuper = FALSE
              AND rolbypassrls = FALSE;

            IF app_oid IS NULL THEN
                RAISE EXCEPTION
                    'Invalid risk_raymand role.';
            END IF;

            context_function_oid := to_regprocedure(
                'public.aprm_membership_event_context_valid()'
            );

            IF context_function_oid IS NULL THEN
                RAISE EXCEPTION
                    'Membership event context function is missing.';
            END IF;

            events_oid := to_regclass(
                'public.tenant_membership_events'
            );

            IF events_oid IS NULL THEN
                RAISE EXCEPTION
                    'tenant_membership_events table is missing.';
            END IF;

            IF pg_has_role(
                'risk_raymand',
                'aprm_rls_validator',
                'MEMBER'
            ) THEN
                RAISE EXCEPTION
                    'risk_raymand must not inherit validator privileges.';
            END IF;

            IF NOT EXISTS (
                SELECT 1
                FROM pg_policy
                WHERE polrelid = events_oid
                  AND polname = 'tenant_membership_events_select'
            ) THEN
                RAISE EXCEPTION
                    'Expected membership event SELECT policy is missing.';
            END IF;
        END
        $$;
        SQL);

        DB::unprepared(<<<'SQL'
        ALTER FUNCTION
            public.aprm_membership_event_context_valid()
        SECURITY DEFINER;

        ALTER FUNCTION
            public.aprm_membership_event_context_valid()
        SET search_path = pg_catalog, pg_temp;

        ALTER FUNCTION
            public.aprm_membership_event_context_valid()
        SET row_security = on;

        ALTER FUNCTION
            public.aprm_membership_event_context_valid()
        OWNER TO aprm_rls_validator;

        REVOKE ALL PRIVILEGES
        ON FUNCTION
            public.aprm_membership_event_context_valid()
        FROM PUBLIC;

        REVOKE ALL PRIVILEGES
        ON FUNCTION
            public.aprm_membership_event_context_valid()
        FROM aprm_rls_validator;

        GRANT EXECUTE
        ON FUNCTION
            public.aprm_membership_event_context_valid()
        TO risk_raymand;

        ALTER TABLE public.tenant_membership_events
            ENABLE ROW LEVEL SECURITY;

        ALTER TABLE public.tenant_membership_events
            FORCE ROW LEVEL SECURITY;
        SQL);
    }

    public function down(): void
    {
        /*
         * Security-definer ownership, restricted search_path,
         * and active-membership validation are retained.
         */
    }
};
