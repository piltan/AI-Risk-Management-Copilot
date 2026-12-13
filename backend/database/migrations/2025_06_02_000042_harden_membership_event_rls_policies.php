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
            app_oid OID;
            validator_oid OID;
            events_oid OID;
        BEGIN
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

            events_oid := to_regclass(
                'public.tenant_membership_events'
            );

            IF events_oid IS NULL THEN
                RAISE EXCEPTION
                    'tenant_membership_events does not exist.';
            END IF;

            IF NOT EXISTS (
                SELECT 1
                FROM pg_class
                WHERE oid = events_oid
                  AND relrowsecurity = TRUE
                  AND relforcerowsecurity = TRUE
            ) THEN
                RAISE EXCEPTION
                    'RLS and FORCE RLS must be enabled.';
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
         * Remove previous application policies.
         */
        DROP POLICY IF EXISTS
            tenant_membership_events_select
        ON public.tenant_membership_events;

        DROP POLICY IF EXISTS
            tenant_membership_events_insert
        ON public.tenant_membership_events;

        DROP POLICY IF EXISTS
            tenant_membership_events_update
        ON public.tenant_membership_events;

        DROP POLICY IF EXISTS
            tenant_membership_events_delete
        ON public.tenant_membership_events;

        /*
         * Application can read events only for its signed tenant.
         */
        CREATE POLICY tenant_membership_events_select
        ON public.tenant_membership_events
        FOR SELECT
        TO risk_raymand
        USING (
            tenant_id = NULLIF(
                current_setting('app.tenant_id', TRUE),
                ''
            )::uuid
            AND NULLIF(
                current_setting('app.user_id', TRUE),
                ''
            ) IS NOT NULL
        );

        /*
         * No direct INSERT, UPDATE or DELETE policy is created.
         * Event creation is restricted to trusted functions.
         */
        REVOKE INSERT, UPDATE, DELETE, TRUNCATE
        ON public.tenant_membership_events
        FROM risk_raymand;

        GRANT SELECT
        ON public.tenant_membership_events
        TO risk_raymand;

        /*
         * Ensure RLS remains mandatory.
         */
        ALTER TABLE public.tenant_membership_events
            ENABLE ROW LEVEL SECURITY;

        ALTER TABLE public.tenant_membership_events
            FORCE ROW LEVEL SECURITY;
        SQL);
    }

    public function down(): void
    {
        /*
         * Keep restrictive RLS policies in place.
         * Reverting to unknown previous policies could expose
         * membership audit records across tenants.
         */
    }
};
