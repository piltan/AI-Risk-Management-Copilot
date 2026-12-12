
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'

        /*
         * Step 1:
         * Validate required database roles.
         */

        DO $$
        BEGIN

            IF NOT EXISTS (
                SELECT 1
                FROM pg_catalog.pg_roles
                WHERE rolname = 'aprm_rls_validator'
                  AND rolbypassrls = TRUE
                  AND rolsuper = FALSE
                  AND rolcanlogin = FALSE
            ) THEN
                RAISE EXCEPTION
                    'aprm_rls_validator is missing or incorrectly configured.';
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
                    'risk_raymand must exist as a non-superuser login role without BYPASSRLS.';
            END IF;


            /*
             * Reject inherited superuser or BYPASSRLS privileges.
             */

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
                    'risk_raymand must not inherit SUPERUSER or BYPASSRLS privileges.';
            END IF;

        END;
        $$;


        /*
         * Step 2:
         * Install pgcrypto.
         */

        CREATE EXTENSION IF NOT EXISTS pgcrypto
        WITH SCHEMA public;


        /*
         * Ensure pgcrypto is installed in public.
         */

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
                    'pgcrypto must be installed in the public schema.';
            END IF;

            IF to_regprocedure(
                'public.hmac(bytea,bytea,text)'
            ) IS NULL THEN
                RAISE EXCEPTION
                    'Required pgcrypto hmac function is unavailable.';
            END IF;

        END;
        $$;


        /*
         * Step 3:
         * Create protected secret storage.
         */

        CREATE TABLE public.aprm_context_secrets (

            id SMALLINT PRIMARY KEY,

            secret BYTEA NOT NULL,

            created_at TIMESTAMPTZ
                NOT NULL DEFAULT CURRENT_TIMESTAMP,

            CONSTRAINT chk_aprm_context_secret_singleton
                CHECK (id = 1),

            CONSTRAINT chk_aprm_context_secret_length
                CHECK (octet_length(secret) >= 32)

        );


        ALTER TABLE public.aprm_context_secrets
            OWNER TO aprm_rls_validator;


        REVOKE ALL
        ON TABLE public.aprm_context_secrets
        FROM PUBLIC;


        REVOKE ALL
        ON TABLE public.aprm_context_secrets
        FROM risk_raymand;


        GRANT USAGE
        ON SCHEMA public
        TO aprm_rls_validator;


        /*
         * Step 4:
         * Create signed tenant-context validator.
         *
         * Required transaction-local settings:
         *
         * app.tenant_id
         * app.user_id
         * app.context_expires_at
         * app.context_signature
         *
         * Canonical payload:
         *
         * tenant_id|user_id|expires_at|transaction_id
         */

        CREATE OR REPLACE FUNCTION
        public.aprm_is_valid_tenant_context()

        RETURNS BOOLEAN

        LANGUAGE plpgsql

        SECURITY DEFINER

        VOLATILE

        SET search_path = pg_catalog

        AS $function$

        DECLARE

            v_tenant_id UUID;

            v_user_id UUID;

            v_expires_at BIGINT;

            v_signature TEXT;

            v_secret BYTEA;

            v_payload TEXT;

            v_expected_signature BYTEA;

            v_provided_signature BYTEA;

            v_transaction_id BIGINT;

            v_membership_valid BOOLEAN := FALSE;

        BEGIN

            /*
             * Read transaction-local context.
             */

            v_tenant_id :=
                NULLIF(
                    current_setting(
                        'app.tenant_id',
                        TRUE
                    ),
                    ''
                )::UUID;


            v_user_id :=
                NULLIF(
                    current_setting(
                        'app.user_id',
                        TRUE
                    ),
                    ''
                )::UUID;


            v_expires_at :=
                NULLIF(
                    current_setting(
                        'app.context_expires_at',
                        TRUE
                    ),
                    ''
                )::BIGINT;


            v_signature :=
                NULLIF(
                    current_setting(
                        'app.context_signature',
                        TRUE
                    ),
                    ''
                );


            /*
             * Reject incomplete context.
             */

            IF v_tenant_id IS NULL
               OR v_user_id IS NULL
               OR v_expires_at IS NULL
               OR v_signature IS NULL
            THEN
                RETURN FALSE;
            END IF;


            /*
             * Validate signature format.
             */

            IF v_signature !~ '^[0-9a-fA-F]{64}$' THEN
                RETURN FALSE;
            END IF;


            /*
             * Validate expiration.
             *
             * Maximum lifetime: five minutes.
             */

            IF v_expires_at <=
                EXTRACT(
                    EPOCH FROM clock_timestamp()
                )::BIGINT
            THEN
                RETURN FALSE;
            END IF;


            IF v_expires_at >
                EXTRACT(
                    EPOCH FROM (
                        clock_timestamp()
                        + INTERVAL '5 minutes'
                    )
                )::BIGINT
            THEN
                RETURN FALSE;
            END IF;


            /*
             * Bind signature to current transaction.
             */

            v_transaction_id := txid_current();


            /*
             * Read protected secret.
             */

            SELECT s.secret
            INTO v_secret
            FROM public.aprm_context_secrets AS s
            WHERE s.id = 1;


            IF v_secret IS NULL THEN
                RETURN FALSE;
            END IF;


            /*
             * Construct canonical payload.
             */

            v_payload :=
                v_tenant_id::TEXT
                || '|'
                || v_user_id::TEXT
                || '|'
                || v_expires_at::TEXT
                || '|'
                || v_transaction_id::TEXT;


            /*
             * Calculate expected HMAC.
             */

            v_expected_signature :=
                public.hmac(
                    convert_to(
                        v_payload,
                        'UTF8'
                    ),
                    v_secret,
                    'sha256'
                );


            /*
             * Decode supplied signature.
             */

            v_provided_signature :=
                decode(
                    v_signature,
                    'hex'
                );


            /*
             * Reject invalid signatures.
             */

            IF v_expected_signature
                IS DISTINCT FROM v_provided_signature
            THEN
                RETURN FALSE;
            END IF;


            /*
             * Verify active tenant membership.
             */

            SELECT EXISTS (

                SELECT 1

                FROM public.tenant_user_memberships AS m

                WHERE m.tenant_id = v_tenant_id

                  AND m.user_id = v_user_id

                  AND m.status = 'ACTIVE'

                  AND (
                      m.expires_at IS NULL
                      OR m.expires_at > clock_timestamp()
                  )

            )
            INTO v_membership_valid;


            IF NOT v_membership_valid THEN
                RETURN FALSE;
            END IF;


            RETURN TRUE;


        EXCEPTION

            WHEN OTHERS THEN
                RETURN FALSE;

        END;

        $function$;


        /*
         * Step 5:
         * Restrict function ownership and execution.
         */

        ALTER FUNCTION
            public.aprm_is_valid_tenant_context()
        OWNER TO aprm_rls_validator;


        REVOKE ALL
        ON FUNCTION public.aprm_is_valid_tenant_context()
        FROM PUBLIC;


        REVOKE ALL
        ON FUNCTION public.aprm_is_valid_tenant_context()
        FROM risk_raymand;


        GRANT EXECUTE
        ON FUNCTION public.aprm_is_valid_tenant_context()
        TO risk_raymand;


        SQL);
    }


    public function down(): void
    {
        DB::unprepared(<<<'SQL'

        REVOKE ALL
        ON FUNCTION
            public.aprm_is_valid_tenant_context()
        FROM risk_raymand;


        DROP FUNCTION IF EXISTS
            public.aprm_is_valid_tenant_context();


        DROP TABLE IF EXISTS
            public.aprm_context_secrets;


        /*
         * pgcrypto is intentionally retained.
         *
         * It may be used by other application components.
         */

        SQL);
    }
};
