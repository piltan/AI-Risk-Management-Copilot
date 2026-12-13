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
            function_oid OID;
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
                    'Invalid or missing aprm_rls_validator role.';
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
                    'Invalid or missing risk_raymand role.';
            END IF;

            events_oid := to_regclass(
                'public.tenant_membership_events'
            );

            IF events_oid IS NULL THEN
                RAISE EXCEPTION
                    'tenant_membership_events does not exist.';
            END IF;

            function_oid := to_regprocedure(
                'public.aprm_prevent_membership_event_mutation()'
            );

            IF function_oid IS NULL THEN
                RAISE EXCEPTION
                    'Immutable event trigger function does not exist.';
            END IF;

            IF NOT EXISTS (
                SELECT 1
                FROM pg_trigger
                WHERE tgrelid = events_oid
                  AND tgname =
                      'trg_aprm_prevent_membership_event_mutation'
                  AND NOT tgisinternal
            ) THEN
                RAISE EXCEPTION
                    'Immutable event trigger is not installed.';
            END IF;

            IF NOT EXISTS (
                SELECT 1
                FROM pg_class
                WHERE oid = events_oid
                  AND relrowsecurity = TRUE
                  AND relforcerowsecurity = TRUE
            ) THEN
                RAISE EXCEPTION
                    'RLS and FORCE RLS must be enabled on membership events.';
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
         * Remove all direct table privileges from PUBLIC.
         */
        REVOKE ALL PRIVILEGES
        ON TABLE public.tenant_membership_events
        FROM PUBLIC;

        /*
         * Application role receives read-only access.
         */
        REVOKE ALL PRIVILEGES
        ON TABLE public.tenant_membership_events
        FROM risk_raymand;

        GRANT SELECT
        ON TABLE public.tenant_membership_events
        TO risk_raymand;

        /*
         * Trusted validator receives only SELECT and INSERT.
         */
        REVOKE ALL PRIVILEGES
        ON TABLE public.tenant_membership_events
        FROM aprm_rls_validator;

        GRANT SELECT, INSERT
        ON TABLE public.tenant_membership_events
        TO aprm_rls_validator;

        /*
         * Explicitly deny mutation and truncation privileges.
         */
        REVOKE UPDATE, DELETE, TRUNCATE, REFERENCES, TRIGGER
        ON TABLE public.tenant_membership_events
        FROM risk_raymand, aprm_rls_validator, PUBLIC;
        SQL);
    }

    public function down(): void
    {
        /*
         * No privilege rollback is performed.
         *
         * The previous privilege state is not safely inferable.
         * Read-only application access and append-only protections
         * must remain in place.
         */
    }
};
