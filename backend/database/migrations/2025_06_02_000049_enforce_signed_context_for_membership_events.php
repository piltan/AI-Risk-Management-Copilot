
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
            v_validator_oid OID;
            v_app_oid OID;
            v_context_function_oid OID;
            v_events_oid OID;
        BEGIN
            SELECT oid
            INTO v_validator_oid
            FROM pg_roles
            WHERE rolname = 'aprm_rls_validator'
              AND rolcanlogin = FALSE
              AND rolsuper = FALSE
              AND rolbypassrls = TRUE;

            IF v_validator_oid IS NULL THEN
                RAISE EXCEPTION
                    'Invalid aprm_rls_validator role.';
            END IF;

            SELECT oid
            INTO v_app_oid
            FROM pg_roles
            WHERE rolname = 'risk_raymand'
              AND rolcanlogin = TRUE
              AND rolsuper = FALSE
              AND rolbypassrls = FALSE;

            IF v_app_oid IS NULL THEN
                RAISE EXCEPTION
                    'Invalid risk_raymand role.';
            END IF;

            v_events_oid := to_regclass(
                'public.tenant_membership_events'
            );

            IF v_events_oid IS NULL THEN
                RAISE EXCEPTION
                    'tenant_membership_events does not exist.';
            END IF;

            v_context_function_oid := to_regprocedure(
                'public.aprm_is_valid_tenant_context()'
            );

            IF v_context_function_oid IS NULL THEN
                RAISE EXCEPTION
                    'Original signed tenant context validator is missing.';
            END IF;

            IF NOT EXISTS (
                SELECT 1
                FROM pg_proc
                WHERE oid = v_context_function_oid
                  AND prosecdef = TRUE
            ) THEN
                RAISE EXCEPTION
                    'Signed tenant context validator must be SECURITY DEFINER.';
            END IF;

            IF NOT EXISTS (
                SELECT 1
                FROM pg_class
                WHERE oid = v_events_oid
                  AND relrowsecurity = TRUE
                  AND relforcerowsecurity = TRUE
            ) THEN
                RAISE EXCEPTION
                    'Membership event table must enforce RLS.';
            END IF;

            IF pg_has_role(
                'risk_raymand',
                'aprm_rls_validator',
                'MEMBER'
            ) THEN
                RAISE EXCEPTION
                    'Application role must not inherit validator privileges.';
            END IF;

            IF to_regclass(
                'public.tenant_user_memberships'
            ) IS NULL
            OR to_regclass(
                'public.users'
            ) IS NULL THEN
                RAISE EXCEPTION
                    'Required membership or users table is missing.';
            END IF;
        END
        $$;
        SQL);

        /*
         * Replace the previous weak context validator.
         *
         * The signed context validator is now mandatory.
         */
        DB::unprepared(<<<'SQL'
        CREATE OR REPLACE FUNCTION
            public.aprm_membership_event_context_valid()
        RETURNS BOOLEAN
        LANGUAGE plpgsql
        VOLATILE
        SECURITY DEFINER
        SET search_path = pg_catalog, pg_temp
        SET row_security = on
        AS $function$
        DECLARE
            v_tenant_id UUID;
            v_user_id UUID;
        BEGIN
            v_tenant_id := NULLIF(
                current_setting('app.tenant_id', TRUE),
                ''
            )::UUID;

            v_user_id := NULLIF(
                current_setting('app.user_id', TRUE),
                ''
            )::UUID;

            IF v_tenant_id IS NULL OR v_user_id IS NULL THEN
                RETURN FALSE;
            END IF;

            /*
             * Cryptographically validate the signed context.
             *
             * Do not trust tenant_id or user_id settings alone.
             */
            IF NOT public.aprm_is_valid_tenant_context() THEN
                RETURN FALSE;
            END IF;

            /*
             * Validate active and unexpired membership
             * and active global user status.
             */
            RETURN EXISTS (
                SELECT 1
                FROM public.tenant_user_memberships AS m
                INNER JOIN public.users AS u
                    ON u.id = m.user_id
                WHERE m.tenant_id = v_tenant_id
                  AND m.user_id = v_user_id
                  AND m.status = 'ACTIVE'
                  AND (
                      m.expires_at IS NULL
                      OR m.expires_at > CURRENT_TIMESTAMP
                  )
                  AND u.is_active = TRUE
            );

        EXCEPTION
            WHEN invalid_text_representation THEN
                RETURN FALSE;
        END;
        $function$;
        SQL);

        DB::unprepared(<<<'SQL'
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

        /*
         * Ensure the event table uses the corrected validator.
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
            )::UUID
            AND public.aprm_membership_event_context_valid()
        );

        ALTER TABLE public.tenant_membership_events
            ENABLE ROW LEVEL SECURITY;

        ALTER TABLE public.tenant_membership_events
            FORCE ROW LEVEL SECURITY;

        /*
         * Keep direct writes disabled.
         */
        REVOKE INSERT, UPDATE, DELETE, TRUNCATE
        ON public.tenant_membership_events
        FROM risk_raymand, PUBLIC;

        GRANT SELECT
        ON public.tenant_membership_events
        TO risk_raymand;
        SQL);
    }

    public function down(): void
    {
        /*
         * Do not restore the previous weak validator.
         * Cryptographic context validation must remain enforced.
         */
    }
};
