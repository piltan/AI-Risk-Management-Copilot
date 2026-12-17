
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'

        DO $$
        BEGIN
            IF current_schema() <> 'public' THEN
                RAISE EXCEPTION
                    'Migration 28 must run in public schema';
            END IF;

            IF NOT EXISTS (
                SELECT 1
                FROM pg_catalog.pg_roles
                WHERE rolname = 'aprm_rls_validator'
                  AND rolbypassrls = TRUE
                  AND rolsuper = FALSE
                  AND rolcanlogin = FALSE
            ) THEN
                RAISE EXCEPTION
                    'aprm_rls_validator is missing or incorrectly configured';
            END IF;

            IF NOT EXISTS (
                SELECT 1
                FROM pg_catalog.pg_roles
                WHERE rolname = 'risk_raymand'
                  AND rolcanlogin = TRUE
                  AND rolsuper = FALSE
                  AND rolbypassrls = FALSE
            ) THEN
                RAISE EXCEPTION
                    'risk_raymand must be a non-superuser login without BYPASSRLS';
            END IF;

            IF EXISTS (
                SELECT 1
                FROM pg_catalog.pg_roles AS r
                WHERE (
                    r.rolsuper = TRUE
                    OR r.rolbypassrls = TRUE
                )
                AND pg_catalog.pg_has_role(
                    'risk_raymand',
                    r.oid,
                    'MEMBER'
                )
            ) THEN
                RAISE EXCEPTION
                    'risk_raymand must not inherit SUPERUSER or BYPASSRLS';
            END IF;

            IF pg_catalog.pg_has_role(
                'risk_raymand',
                'aprm_rls_validator',
                'MEMBER'
            ) THEN
                RAISE EXCEPTION
                    'risk_raymand must not be a member of aprm_rls_validator';
            END IF;

            IF to_regclass('public.tenant_user_memberships') IS NULL
               OR to_regclass('public.users') IS NULL THEN
                RAISE EXCEPTION
                    'Required membership or users table is missing';
            END IF;

            IF NOT EXISTS (
                SELECT 1
                FROM pg_attribute
                WHERE attrelid = 'public.users'::regclass
                  AND attname = 'is_active'
                  AND attnum > 0
                  AND NOT attisdropped
            ) THEN
                RAISE EXCEPTION
                    'public.users.is_active column is missing';
            END IF;
        END;
        $$;

        CREATE EXTENSION IF NOT EXISTS pgcrypto
        WITH SCHEMA public;

        DO $$
        BEGIN
            IF NOT EXISTS (
                SELECT 1
                FROM pg_catalog.pg_extension AS e
                JOIN pg_catalog.pg_namespace AS n
                  ON n.oid = e.extnamespace
                WHERE e.extname = 'pgcrypto'
                  AND n.nspname = 'public'
            ) THEN
                RAISE EXCEPTION
                    'pgcrypto must be installed in public schema';
            END IF;

            IF to_regprocedure(
                'public.hmac(bytea,bytea,text)'
            ) IS NULL THEN
                RAISE EXCEPTION
                    'public.hmac(bytea,bytea,text) is unavailable';
            END IF;
        END;
        $$;

        CREATE TABLE public.aprm_tenant_context_secrets (
            id SMALLINT PRIMARY KEY
                CHECK (id = 1),

            secret BYTEA NOT NULL
                CHECK (octet_length(secret) >= 32),

            created_at TIMESTAMPTZ NOT NULL
                DEFAULT CURRENT_TIMESTAMP
        );

        ALTER TABLE public.aprm_tenant_context_secrets
            OWNER TO aprm_rls_validator;

        REVOKE ALL
        ON TABLE public.aprm_tenant_context_secrets
        FROM PUBLIC, risk_raymand;

        GRANT USAGE ON SCHEMA public
        TO aprm_rls_validator;

        GRANT SELECT
        ON TABLE
            public.aprm_tenant_context_secrets,
            public.tenant_user_memberships,
            public.users
        TO aprm_rls_validator;

        CREATE OR REPLACE FUNCTION
        public.aprm_is_valid_tenant_context()

        RETURNS BOOLEAN
        LANGUAGE plpgsql
        SECURITY DEFINER
        VOLATILE
        SET search_path = pg_catalog, public

        AS $function$
        DECLARE
            v_tenant_id TEXT;
            v_user_id TEXT;
            v_expires_at TEXT;
            v_nonce TEXT;
            v_signature TEXT;

            v_payload TEXT;
            v_secret BYTEA;
            v_expected_signature BYTEA;
            v_supplied_signature BYTEA;

            v_membership_valid BOOLEAN := FALSE;
        BEGIN
            v_tenant_id :=
                NULLIF(current_setting('app.tenant_id', true), '');

            v_user_id :=
                NULLIF(current_setting('app.user_id', true), '');

            v_expires_at :=
                NULLIF(current_setting('app.context_expires_at', true), '');

            v_nonce :=
                NULLIF(current_setting('app.context_nonce', true), '');

            v_signature :=
                NULLIF(current_setting('app.context_signature', true), '');

            IF v_tenant_id IS NULL
               OR v_user_id IS NULL
               OR v_expires_at IS NULL
               OR v_nonce IS NULL
               OR v_signature IS NULL THEN
                RETURN FALSE;
            END IF;

            IF v_tenant_id !~
                '^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$'
            THEN
                RETURN FALSE;
            END IF;

            IF v_user_id !~
                '^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$'
            THEN
                RETURN FALSE;
            END IF;

            IF v_expires_at !~ '^[0-9]{10}$'
               OR v_nonce !~ '^[0-9a-f]{64}$'
               OR v_signature !~ '^[0-9a-f]{64}$' THEN
                RETURN FALSE;
            END IF;

            IF v_expires_at::BIGINT <=
                EXTRACT(EPOCH FROM clock_timestamp())::BIGINT THEN
                RETURN FALSE;
            END IF;

            IF v_expires_at::BIGINT >
                EXTRACT(EPOCH FROM clock_timestamp())::BIGINT + 300 THEN
                RETURN FALSE;
            END IF;

            SELECT s.secret
            INTO v_secret
            FROM public.aprm_tenant_context_secrets AS s
            WHERE s.id = 1;

            IF v_secret IS NULL THEN
                RETURN FALSE;
            END IF;

            v_payload :=
                lower(v_tenant_id)
                || '|'
                || lower(v_user_id)
                || '|'
                || v_expires_at
                || '|'
                || v_nonce;

            v_expected_signature :=
                public.hmac(
                    convert_to(v_payload, 'UTF8'),
                    v_secret,
                    'sha256'
                );

            v_supplied_signature :=
                decode(v_signature, 'hex');

            IF v_expected_signature
                IS DISTINCT FROM v_supplied_signature THEN
                RETURN FALSE;
            END IF;

            SELECT EXISTS (
                SELECT 1
                FROM public.tenant_user_memberships AS m
                INNER JOIN public.users AS u
                    ON u.id = m.user_id
                WHERE m.tenant_id = v_tenant_id::UUID
                  AND m.user_id = v_user_id::UUID
                  AND m.status = 'ACTIVE'
                  AND (
                      m.expires_at IS NULL
                      OR m.expires_at > clock_timestamp()
                  )
                  AND u.is_active = TRUE
            )
            INTO v_membership_valid;

            RETURN COALESCE(v_membership_valid, FALSE);

        EXCEPTION
            WHEN OTHERS THEN
                RETURN FALSE;
        END;
        $function$;

        ALTER FUNCTION
            public.aprm_is_valid_tenant_context()
        OWNER TO aprm_rls_validator;

        REVOKE ALL
        ON FUNCTION public.aprm_is_valid_tenant_context()
        FROM PUBLIC;

        GRANT EXECUTE
        ON FUNCTION public.aprm_is_valid_tenant_context()
        TO risk_raymand;

        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'

        REVOKE ALL
        ON FUNCTION public.aprm_is_valid_tenant_context()
        FROM risk_raymand;

        DROP FUNCTION IF EXISTS
            public.aprm_is_valid_tenant_context();

        DROP TABLE IF EXISTS
            public.aprm_tenant_context_secrets;

        /*
         * pgcrypto is intentionally retained.
         */

        SQL);
    }
};
