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
            event_function_oid OID;
            reopen_function_oid OID;
            event_table_oid OID;
        BEGIN
            SELECT oid
            INTO validator_oid
            FROM pg_roles
            WHERE rolname = 'aprm_rls_validator'
              AND rolcanlogin = FALSE
              AND rolbypassrls = TRUE
              AND rolsuper = FALSE;

            IF validator_oid IS NULL THEN
                RAISE EXCEPTION
                    'Invalid aprm_rls_validator role.';
            END IF;

            SELECT oid
            INTO app_oid
            FROM pg_roles
            WHERE rolname = 'risk_raymand'
              AND rolcanlogin = TRUE
              AND rolbypassrls = FALSE
              AND rolsuper = FALSE;

            IF app_oid IS NULL THEN
                RAISE EXCEPTION
                    'Invalid risk_raymand role.';
            END IF;

            event_table_oid := to_regclass(
                'public.tenant_membership_events'
            );

            IF event_table_oid IS NULL THEN
                RAISE EXCEPTION
                    'tenant_membership_events does not exist.';
            END IF;

            event_function_oid := to_regprocedure(
                'public.aprm_record_membership_event()'
            );

            reopen_function_oid := to_regprocedure(
                'public.aprm_reopen_tenant_membership(uuid,uuid,uuid,text,text,timestamp with time zone)'
            );

            IF event_function_oid IS NULL
               OR reopen_function_oid IS NULL THEN
                RAISE EXCEPTION
                    'Required membership security functions are missing.';
            END IF;

            IF NOT EXISTS (
                SELECT 1
                FROM pg_proc
                WHERE oid = event_function_oid
                  AND prosecdef = TRUE
                  AND proowner = validator_oid
            ) THEN
                RAISE EXCEPTION
                    'Event trigger function security configuration is invalid.';
            END IF;

            IF NOT EXISTS (
                SELECT 1
                FROM pg_proc
                WHERE oid = reopen_function_oid
                  AND prosecdef = TRUE
                  AND proowner = validator_oid
            ) THEN
                RAISE EXCEPTION
                    'Membership reopen function security configuration is invalid.';
            END IF;

            IF pg_has_role(
                'risk_raymand',
                'aprm_rls_validator',
                'MEMBER'
            ) THEN
                RAISE EXCEPTION
                    'Application role must not inherit validator privileges.';
            END IF;
        END
        $$;
        SQL);

        DB::unprepared(<<<'SQL'
        /*
         * Remove default PUBLIC execution permissions.
         */
        REVOKE ALL PRIVILEGES
        ON FUNCTION public.aprm_record_membership_event()
        FROM PUBLIC;

        REVOKE ALL PRIVILEGES
        ON FUNCTION public.aprm_prevent_membership_event_mutation()
        FROM PUBLIC;

        /*
         * Trigger functions are not application APIs.
         */
        REVOKE ALL PRIVILEGES
        ON FUNCTION public.aprm_record_membership_event()
        FROM risk_raymand;

        REVOKE ALL PRIVILEGES
        ON FUNCTION public.aprm_prevent_membership_event_mutation()
        FROM risk_raymand;

        /*
         * Keep trusted ownership and execution.
         */
        GRANT EXECUTE
        ON FUNCTION public.aprm_record_membership_event()
        TO aprm_rls_validator;

        GRANT EXECUTE
        ON FUNCTION public.aprm_prevent_membership_event_mutation()
        TO aprm_rls_validator;

        /*
         * Reopen function remains the only application-facing
         * membership lifecycle function in this migration.
         */
        GRANT EXECUTE
        ON FUNCTION public.aprm_reopen_tenant_membership(
            uuid,
            uuid,
            uuid,
            text,
            text,
            timestamptz
        )
        TO risk_raymand;
        SQL);
    }

    public function down(): void
    {
        /*
         * Privilege rollback is intentionally omitted.
         * The previous ACL state is not safely inferable.
         */
    }
};
