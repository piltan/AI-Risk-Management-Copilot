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
            event_table_oid OID;
            function_oid OID;
            function_owner_oid OID;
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

            function_oid := to_regprocedure(
                'public.aprm_record_membership_event()'
            );

            IF function_oid IS NULL THEN
                RAISE EXCEPTION
                    'Membership event trigger function does not exist.';
            END IF;

            SELECT proowner
            INTO function_owner_oid
            FROM pg_proc
            WHERE oid = function_oid;

            IF function_owner_oid <> validator_oid THEN
                RAISE EXCEPTION
                    'Membership event trigger function must be owned by aprm_rls_validator.';
            END IF;

            IF NOT EXISTS (
                SELECT 1
                FROM pg_trigger
                WHERE tgrelid = event_table_oid
                  AND tgname = 'trg_aprm_prevent_membership_event_mutation'
                  AND NOT tgisinternal
            ) THEN
                RAISE EXCEPTION
                    'Membership event immutability trigger is missing.';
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
         * Harden the event trigger function.
         */
        ALTER FUNCTION public.aprm_record_membership_event()
            SECURITY DEFINER;

        ALTER FUNCTION public.aprm_record_membership_event()
            SET search_path = pg_catalog, pg_temp;

        ALTER FUNCTION public.aprm_record_membership_event()
            SET row_security = on;

        ALTER FUNCTION public.aprm_record_membership_event()
            OWNER TO aprm_rls_validator;

        /*
         * Prevent PUBLIC from invoking the trigger function directly.
         */
        REVOKE ALL PRIVILEGES
        ON FUNCTION public.aprm_record_membership_event()
        FROM PUBLIC;

        /*
         * Trigger execution does not require granting EXECUTE
         * to the application role.
         */
        REVOKE ALL PRIVILEGES
        ON FUNCTION public.aprm_record_membership_event()
        FROM risk_raymand;

        /*
         * Keep the trusted validator as the function owner.
         */
        GRANT EXECUTE
        ON FUNCTION public.aprm_record_membership_event()
        TO aprm_rls_validator;
        SQL);
    }

    public function down(): void
    {
        /*
         * Security hardening is intentionally retained.
         * Reverting SECURITY DEFINER or search_path settings
         * without the exact previous function definition
         * could weaken membership audit integrity.
         */
    }
};
