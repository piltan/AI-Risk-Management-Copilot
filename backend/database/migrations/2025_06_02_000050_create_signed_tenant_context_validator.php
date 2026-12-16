<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use RuntimeException;

return new class extends Migration
{
    public function up(): void
    {
        if (
            DB::selectOne(
                'SELECT current_schema() AS schema_name'
            )->schema_name !== 'public'
        ) {
            throw new RuntimeException(
                'Migration 50 must run in public schema.'
            );
        }

        $secretBase64 = config(
            'tenant_context.secret_base64'
        );

        if (
            !is_string($secretBase64)
            || $secretBase64 === ''
        ) {
            throw new RuntimeException(
                'TENANT_CONTEXT_SECRET is missing from Laravel configuration.'
            );
        }

        $secret = base64_decode($secretBase64, true);

        if (
            $secret === false
            || strlen($secret) < 32
        ) {
            throw new RuntimeException(
                'TENANT_CONTEXT_SECRET must be valid Base64 containing at least 32 bytes.'
            );
        }

        $role = DB::selectOne(
            "SELECT
                rolcanlogin,
                rolsuper,
                rolbypassrls
             FROM pg_catalog.pg_roles
             WHERE rolname = 'aprm_rls_validator'"
        );

        if (
            !$role
            || $role->rolcanlogin
            || $role->rolsuper
            || !$role->rolbypassrls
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
             FROM pg_catalog.pg_roles
             WHERE rolname = 'risk_raymand'"
        );

        if (
            !$appRole
            || !$appRole->rolcanlogin
            || $appRole->rolsuper
            || $appRole->rolbypassrls
        ) {
            throw new RuntimeException(
                'Invalid risk_raymand role configuration.'
            );
        }

        $isValidatorMember = DB::selectOne(
            "SELECT pg_catalog.pg_has_role(
                'risk_raymand',
                'aprm_rls_validator',
                'MEMBER'
            ) AS is_member"
        );

        if ($isValidatorMember->is_member) {
            throw new RuntimeException(
                'risk_raymand must not be a member of aprm_rls_validator.'
            );
        }

        $secretTable = DB::selectOne(
            "SELECT to_regclass(
                'public.aprm_tenant_context_secrets'
            ) IS NOT NULL AS available"
        );

        if (!$secretTable->available) {
            throw new RuntimeException(
                'Migration 28 secret table is missing.'
            );
        }

        $function = DB::selectOne(
            "SELECT to_regprocedure(
                'public.aprm_is_valid_tenant_context()'
            ) IS NOT NULL AS available"
        );

        if (!$function->available) {
            throw new RuntimeException(
                'Migration 28 tenant context validator is missing.'
            );
        }

        $hmac = DB::selectOne(
            "SELECT to_regprocedure(
                'public.hmac(bytea,bytea,text)'
            ) IS NOT NULL AS available"
        );

        if (!$hmac->available) {
            throw new RuntimeException(
                'pgcrypto public.hmac(bytea,bytea,text) is unavailable.'
            );
        }

        /*
         * Do not silently replace an existing secret.
         */
        $existing = DB::selectOne(
            'SELECT
                secret = decode(?, \'base64\') AS matches
             FROM public.aprm_tenant_context_secrets
             WHERE id = 1',
            [$secretBase64]
        );

        if ($existing) {
            if (!$existing->matches) {
                throw new RuntimeException(
                    'A different tenant context secret already exists. '
                    . 'Secret rotation must be performed explicitly.'
                );
            }
        } else {
            DB::insert(
                'INSERT INTO public.aprm_tenant_context_secrets
                    (id, secret)
                 VALUES (1, decode(?, \'base64\'))',
                [$secretBase64]
            );
        }

        /*
         * Ensure the application role can execute the validator.
         */
        $canExecute = DB::selectOne(
            "SELECT has_function_privilege(
                'risk_raymand',
                'public.aprm_is_valid_tenant_context()',
                'EXECUTE'
            ) AS allowed"
        );

        if (!$canExecute->allowed) {
            throw new RuntimeException(
                'risk_raymand cannot execute the tenant context validator.'
            );
        }
    }

    public function down(): void
    {
        $secretBase64 = config(
            'tenant_context.secret_base64'
        );

        if (
            !is_string($secretBase64)
            || $secretBase64 === ''
        ) {
            throw new RuntimeException(
                'Cannot safely roll back Migration 50 without the configured secret.'
            );
        }

        $secret = base64_decode($secretBase64, true);

        if (
            $secret === false
            || strlen($secret) < 32
        ) {
            throw new RuntimeException(
                'Configured tenant context secret is invalid.'
            );
        }

        /*
         * Delete only the exact secret installed by this migration.
         * Never delete a subsequently rotated secret.
         */
        DB::delete(
            'DELETE FROM public.aprm_tenant_context_secrets
             WHERE id = 1
               AND secret = decode(?, \'base64\')',
            [$secretBase64]
        );
    }
};
