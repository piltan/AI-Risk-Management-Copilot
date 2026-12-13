
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use RuntimeException;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::selectOne(
            "SELECT current_schema() AS schema_name"
        )->schema_name !== 'public') {
            throw new RuntimeException(
                'Migration 50 must run in public schema.'
            );
        }

        $secretBase64 = env('TENANT_CONTEXT_SECRET');

        if (!is_string($secretBase64) || $secretBase64 === '') {
            throw new RuntimeException(
                'TENANT_CONTEXT_SECRET is missing.'
            );
        }

        $secret = base64_decode($secretBase64, true);

        if ($secret === false || strlen($secret) < 32) {
            throw new RuntimeException(
                'TENANT_CONTEXT_SECRET must be valid Base64 containing at least 32 bytes.'
            );
        }

        $role = DB::selectOne(
            "SELECT
                rolcanlogin,
                rolsuper,
                rolbypassrls
             FROM pg_roles
             WHERE rolname = 'aprm_rls_validator'"
        );

        if (
            !$role ||
            $role->rolcanlogin ||
            $role->rolsuper ||
            !$role->rolbypassrls
        ) {
            throw new RuntimeException(
                'Invalid aprm_rls_validator role configuration.'
            );
        }

        $appRole = DB::selectOne(
            "SELECT
                rolcanlogin,
                rolsuper,
                rolbypassrls
             FROM pg_roles
             WHERE rolname = 'risk_raymand'"
        );

        if (
            !$appRole ||
            !$appRole->rolcanlogin ||
            $appRole->rolsuper ||
            $appRole->rolbypassrls
        ) {
            throw new RuntimeException(
                'Invalid risk_raymand role configuration.'
            );
        }

        if (
            DB::selectOne(
                "SELECT
                    pg_has_role(
                        'risk_raymand',
                        'aprm_rls_validator',
                        'MEMBER'
                    ) AS is_member"
            )->is_member
        ) {
            throw new RuntimeException(
                'risk_raymand must not be a member of aprm_rls_validator.'
            );
        }

        DB::statement(
            'CREATE EXTENSION IF NOT EXISTS pgcrypto WITH SCHEMA public'
        );

        if (
            !DB::selectOne(
                "SELECT to_regprocedure(
                    'public.hmac(bytea,bytea,text)'
                ) IS NOT NULL AS available"
            )->available
        ) {
            throw new RuntimeException(
                'pgcrypto public.hmac(bytea,bytea,text) is unavailable.'
            );
        }

        DB::statement(<<<'SQL'
            CREATE TABLE public.aprm_tenant_context_secrets (
                id SMALLINT PRIMARY KEY
                    CHECK (id = 1),

                secret BYTEA NOT NULL,

                created_at TIMESTAMPTZ NOT NULL
                    DEFAULT CURRENT_TIMESTAMP
            )
        SQL);

        DB::statement(
            'ALTER TABLE public.aprm_tenant_context_secrets
             OWNER TO aprm_rls_validator'
        );

        DB::statement(
            'REVOKE ALL ON TABLE
             public.aprm_tenant_context_secrets
             FROM PUBLIC, risk_raymand'
        );

        DB::statement(
            'GRANT SELECT ON TABLE
             public.aprm_tenant_context_secrets
             TO aprm_rls_validator'
        );

        DB::insert(
            'INSERT INTO public.aprm_tenant_context_secrets
                (id, secret)
             VALUES (1, decode(?, \'base64\'))',
            [$secretBase64]
        );

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION public.aprm_is_valid_tenant_context()
            RETURNS BOOLEAN
            LANGUAGE plpgsql
            STABLE
            SECURITY DEFINER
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

                v_membership_valid BOOLEAN;
            BEGIN
                v_tenant_id :=
                    NULLIF(
                        current_setting('app.tenant_id', true),
                        ''
                    );

                v_user_id :=
                    NULLIF(
                        current_setting('app.user_id', true),
                        ''
                    );

                v_expires_at :=
                    NULLIF(
                        current_setting('app.context_expires_at', true),
                        ''
                    );

                v_nonce :=
                    NULLIF(
                        current_setting('app.context_nonce', true),
                        ''
                    );

                v_signature :=
                    NULLIF(
                        current_setting('app.context_signature', true),
                        ''
                    );

                IF
                    v_tenant_id IS NULL
                    OR v_user_id IS NULL
                    OR v_expires_at IS NULL
                    OR v_nonce IS NULL
                    OR v_signature IS NULL
                THEN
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

                IF v_expires_at !~ '^[0-9]{10}$' THEN
                    RETURN FALSE;
                END IF;

                IF v_nonce !~ '^[0-9a-f]{64}$' THEN
                    RETURN FALSE;
                END IF;

                IF v_signature !~ '^[0-9a-f]{64}$' THEN
                    RETURN FALSE;
                END IF;

                IF v_expires_at::BIGINT <=
                    EXTRACT(EPOCH FROM clock_timestamp())::BIGINT
                THEN
                    RETURN FALSE;
                END IF;

                IF v_expires_at::BIGINT >
                    EXTRACT(EPOCH FROM clock_timestamp())::BIGINT + 300
                THEN
                    RETURN FALSE;
                END IF;

                SELECT secret
                INTO v_secret
                FROM public.aprm_tenant_context_secrets
                WHERE id = 1;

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

                IF v_expected_signature <>
                    v_supplied_signature
                THEN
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
                          OR m.expires_at > CURRENT_TIMESTAMP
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
        SQL);

        DB::statement(
            'ALTER FUNCTION
                public.aprm_is_valid_tenant_context()
             OWNER TO aprm_rls_validator'
        );

        DB::statement(
            'REVOKE ALL ON FUNCTION
                public.aprm_is_valid_tenant_context()
             FROM PUBLIC'
        );

        DB::statement(
            'GRANT EXECUTE ON FUNCTION
                public.aprm_is_valid_tenant_context()
             TO risk_raymand'
        );
    }

    public function down(): void
    {
        DB::statement(
            'DROP FUNCTION IF EXISTS
             public.aprm_is_valid_tenant_context()'
        );

        DB::statement(
            'DROP TABLE IF EXISTS
             public.aprm_tenant_context_secrets'
        );
    }
};
