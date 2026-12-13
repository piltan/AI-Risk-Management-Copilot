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
            events_oid OID;
            reopen_oid OID;
            record_oid OID;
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

            events_oid := to_regclass(
                'public.tenant_membership_events'
            );

            IF events_oid IS NULL THEN
                RAISE EXCEPTION
                    'tenant_membership_events does not exist.';
            END IF;

            reopen_oid := to_regprocedure(
                'public.aprm_reopen_tenant_membership(uuid,uuid,uuid,text,text,timestamp with time zone)'
            );

            record_oid := to_regprocedure(
                'public.aprm_record_membership_event()'
            );

            IF reopen_oid IS NULL OR record_oid IS NULL THEN
                RAISE EXCEPTION
                    'Required membership functions are missing.';
            END IF;

            IF pg_has_role(
                'risk_raymand',
                'aprm_rls_validator',
                'MEMBER'
            ) THEN
                RAISE EXCEPTION
                    'risk_raymand must not inherit validator privileges.';
            END IF;
        END
        $$;
        SQL);

        DB::unprepared(<<<'SQL'
        /*
         * Validate tenant context before exposing event history.
         */
        CREATE OR REPLACE FUNCTION
            public.aprm_membership_event_context_valid()
        RETURNS boolean
        LANGUAGE plpgsql
        SECURITY DEFINER
        SET search_path = pg_catalog, pg_temp
        SET row_security = on
        AS $function$
        DECLARE
            v_tenant_id uuid;
            v_user_id uuid;
        BEGIN
            v_tenant_id := NULLIF(
                current_setting('app.tenant_id', TRUE),
                ''
            )::uuid;

            v_user_id := NULLIF(
                current_setting('app.user_id', TRUE),
                ''
            )::uuid;

            IF v_tenant_id IS NULL OR v_user_id IS NULL THEN
                RETURN FALSE;
            END IF;

            RETURN EXISTS (
                SELECT 1
                FROM public.tenant_user_memberships AS m
                WHERE m.tenant_id = v_tenant_id
                  AND m.user_id = v_user_id
                  AND m.status = 'ACTIVE'
            );
        EXCEPTION
            WHEN invalid_text_representation THEN
                RETURN FALSE;
        END;
        $function$;

        ALTER FUNCTION
            public.aprm_membership_event_context_valid()
        OWNER TO aprm_rls_validator;

        REVOKE ALL PRIVILEGES
        ON FUNCTION
            public.aprm_membership_event_context_valid()
        FROM PUBLIC;

        GRANT EXECUTE
        ON FUNCTION
            public.aprm_membership_event_context_valid()
        TO risk_raymand;

        /*
         * Recreate SELECT policy with active membership validation.
         */
        DROP POLICY IF EXISTS
            tenant_membership_events_select
        ON public.tenant_membership_events;

        CREATE POLICY tenant_membership_events_select
        ON public.tenant_membership_events
        FOR SELECT
        TO risk_raymand
        USING (
            tenant_id = NULLIF(
                current_setting('app.tenant_id', TRUE),
                ''
            )::uuid
            AND public.aprm_membership_event_context_valid()
        );

        ALTER TABLE public.tenant_membership_events
            ENABLE ROW LEVEL SECURITY;

        ALTER TABLE public.tenant_membership_events
            FORCE ROW LEVEL SECURITY;
        SQL);
    }

    public function down(): void
    {
        /*
         * The active-membership validation is retained.
         * Removing it could expose historical tenant events
         * to users without an active tenant membership.
         */
    }
};
