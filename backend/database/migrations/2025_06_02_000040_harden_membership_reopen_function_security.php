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
            reopen_function_oid OID;
            reopen_owner_oid OID;
            event_function_oid OID;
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

            reopen_function_oid := to_regprocedure(
                'public.aprm_reopen_tenant_membership(uuid,uuid,uuid,text,text,timestamp with time zone)'
            );

            IF reopen_function_oid IS NULL THEN
                RAISE EXCEPTION
                    'aprm_reopen_tenant_membership function does not exist.';
            END IF;

            SELECT proowner
            INTO reopen_owner_oid
            FROM pg_proc
            WHERE oid = reopen_function_oid;

            IF reopen_owner_oid <> validator_oid THEN
                RAISE EXCEPTION
                    'Membership reopen function must be owned by aprm_rls_validator.';
            END IF;

            event_function_oid := to_regprocedure(
                'public.aprm_record_membership_event()'
            );

            IF event_function_oid IS NULL THEN
                RAISE EXCEPTION
                    'Membership event trigger function does not exist.';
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
         * Harden the membership reopen function.
         */
        ALTER FUNCTION public.aprm_reopen_tenant_membership(
            uuid,
            uuid,
            uuid,
            text,
            text,
            timestamptz
        )
        SECURITY DEFINER;

        ALTER FUNCTION public.aprm_reopen_tenant_membership(
            uuid,
            uuid,
            uuid,
            text,
            text,
            timestamptz
        )
        SET search_path = pg_catalog, pg_temp;

        ALTER FUNCTION public.aprm_reopen_tenant_membership(
            uuid,
            uuid,
            uuid,
            text,
            text,
            timestamptz
        )
        SET row_security = on;

        ALTER FUNCTION public.aprm_reopen_tenant_membership(
            uuid,
            uuid,
            uuid,
            text,
            text,
            timestamptz
        )
        OWNER TO aprm_rls_validator;

        /*
         * Restrict function execution.
         */
        REVOKE ALL PRIVILEGES
        ON FUNCTION public.aprm_reopen_tenant_membership(
            uuid,
            uuid,
            uuid,
            text,
            text,
            timestamptz
        )
        FROM PUBLIC;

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

        GRANT EXECUTE
        ON FUNCTION public.aprm_reopen_tenant_membership(
            uuid,
            uuid,
            uuid,
            text,
            text,
            timestamptz
        )
        TO aprm_rls_validator;
        SQL);
    }

    public function down(): void
    {
        /*
         * Security settings are intentionally retained.
         * Restoring unknown previous privileges or function
         * ownership could weaken tenant isolation.
         */
    }
};
