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
            validator_exists BOOLEAN;
            app_exists BOOLEAN;
            table_exists BOOLEAN;
            function_exists BOOLEAN;
        BEGIN
            SELECT EXISTS (
                SELECT 1
                FROM pg_roles
                WHERE rolname = 'aprm_rls_validator'
                  AND rolcanlogin = FALSE
                  AND rolbypassrls = TRUE
                  AND rolsuper = FALSE
            )
            INTO validator_exists;

            IF NOT validator_exists THEN
                RAISE EXCEPTION
                    'Required role aprm_rls_validator is missing or incorrectly configured.';
            END IF;

            SELECT EXISTS (
                SELECT 1
                FROM pg_roles
                WHERE rolname = 'risk_raymand'
                  AND rolcanlogin = TRUE
                  AND rolbypassrls = FALSE
                  AND rolsuper = FALSE
            )
            INTO app_exists;

            IF NOT app_exists THEN
                RAISE EXCEPTION
                    'Application role risk_raymand is missing or incorrectly configured.';
            END IF;

            SELECT to_regclass(
                'public.tenant_membership_events'
            ) IS NOT NULL
            INTO table_exists;

            IF NOT table_exists THEN
                RAISE EXCEPTION
                    'tenant_membership_events table does not exist.';
            END IF;

            SELECT to_regprocedure(
                'public.aprm_prevent_membership_event_mutation()'
            ) IS NOT NULL
            INTO function_exists;

            IF NOT function_exists THEN
                RAISE EXCEPTION
                    'Required immutable-event trigger function is missing.';
            END IF;

            IF NOT EXISTS (
                SELECT 1
                FROM pg_trigger
                WHERE tgrelid = 'public.tenant_membership_events'::regclass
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
        DO $$
        BEGIN
            /*
             * Application role must not write directly to the
             * append-only membership event table.
             */

            REVOKE INSERT, UPDATE, DELETE, TRUNCATE
            ON TABLE public.tenant_membership_events
            FROM risk_raymand;

            REVOKE INSERT, UPDATE, DELETE, TRUNCATE
            ON TABLE public.tenant_membership_events
            FROM PUBLIC;

            /*
             * Validator retains only the permissions required
             * by trusted SECURITY DEFINER functions.
             */

            GRANT SELECT, INSERT
            ON TABLE public.tenant_membership_events
            TO aprm_rls_validator;

            REVOKE UPDATE, DELETE, TRUNCATE
            ON TABLE public.tenant_membership_events
            FROM aprm_rls_validator;

            /*
             * Application can inspect event history only.
             */

            GRANT SELECT
            ON TABLE public.tenant_membership_events
            TO risk_raymand;
        END
        $$;
        SQL);
    }

    public function down(): void
    {
        /*
         * Intentionally do not restore direct write permissions.
         *
         * Restoring INSERT/UPDATE/DELETE/TRUNCATE without knowing
         * the exact previous privilege state could weaken the
         * append-only audit trail.
         */
    }
};
