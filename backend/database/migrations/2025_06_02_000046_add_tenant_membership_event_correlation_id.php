<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
        DO $$
        BEGIN
            IF to_regclass(
                'public.tenant_membership_events'
            ) IS NULL THEN
                RAISE EXCEPTION
                    'tenant_membership_events table does not exist.';
            END IF;

            IF NOT EXISTS (
                SELECT 1
                FROM pg_roles
                WHERE rolname = 'risk_raymand'
                  AND rolcanlogin = TRUE
                  AND rolsuper = FALSE
                  AND rolbypassrls = FALSE
            ) THEN
                RAISE EXCEPTION
                    'Invalid risk_raymand role.';
            END IF;
        END
        $$;
        SQL);

        Schema::table('tenant_membership_events', function (Blueprint $table) {
            $table->uuid('correlation_id')->nullable();
        });

        DB::statement(<<<'SQL'
            CREATE INDEX IF NOT EXISTS
                idx_tenant_membership_events_correlation
            ON public.tenant_membership_events (
                tenant_id,
                correlation_id
            )
            WHERE correlation_id IS NOT NULL;
        SQL);

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION
                public.aprm_prevent_membership_event_mutation()
            RETURNS trigger
            LANGUAGE plpgsql
            SECURITY DEFINER
            SET search_path = pg_catalog, pg_temp
            AS $function$
            BEGIN
                RAISE EXCEPTION
                    'Tenant membership event records are immutable.'
                    USING ERRCODE = '55000';
            END;
            $function$;
        SQL);

        DB::statement(<<<'SQL'
            ALTER FUNCTION
                public.aprm_prevent_membership_event_mutation()
            OWNER TO aprm_rls_validator;
        SQL);

        DB::statement(<<<'SQL'
            REVOKE ALL PRIVILEGES
            ON FUNCTION
                public.aprm_prevent_membership_event_mutation()
            FROM PUBLIC;
        SQL);

        DB::statement(<<<'SQL'
            REVOKE UPDATE, DELETE, TRUNCATE
            ON TABLE public.tenant_membership_events
            FROM risk_raymand, PUBLIC;
        SQL);
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
            DROP INDEX IF EXISTS
                public.idx_tenant_membership_events_correlation;
        SQL);

        Schema::table('tenant_membership_events', function (Blueprint $table) {
            $table->dropColumn('correlation_id');
        });

        /*
         * Immutability protections and restrictive privileges
         * are intentionally retained.
         */
    }
};
