
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use RuntimeException;

return new class extends Migration
{
    public function up(): void
    {
        /*
         * 1. Enforce public schema.
         */

        if (
            DB::selectOne(
                'SELECT current_schema() AS schema_name'
            )->schema_name !== 'public'
        ) {
            throw new RuntimeException(
                'Migration 50 must run in public schema.'
            );
        }

        /*
         * 2. Read the canonical configuration key.
         *
         * config/tenant_context.php defines:
         * 'secret' => env('TENANT_CONTEXT_SECRET')
         *
         * The value must be Base64 encoded.
         */

        $secretBase64 = config(
            'tenant_context.secret'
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

        /*
         * 3. Validate privileged validator role.
         */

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

        /*
         * 4. Validate application role.
         */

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

        /*
         * 5. Prevent direct or indirect validator membership.
         */

        $isValidatorMember = DB::selectOne(
            "SELECT pg_catalog.pg_has_role(
                'risk_raymand',
                'aprm_rls_validator',
                'MEMBER'
            ) AS is_member"
        );

        if (
            !$isValidatorMember
            || $isValidatorMember->is_member
        ) {
            throw new RuntimeException(
                'risk_raymand must not be a member of aprm_rls_validator.'
            );
        }

        /*
         * 6. Validate secret table.
         */

        $secretTable = DB::selectOne(
            "SELECT to_regclass(
                'public.aprm_tenant_context_secrets'
            ) IS NOT NULL AS available"
        );

        if (!$secretTable || !$secretTable->available) {
            throw new RuntimeException(
                'Migration 28 secret table is missing.'
            );
        }

        /*
         * 7. Validate tenant context function.
         */

        $function = DB::selectOne(
            "SELECT to_regprocedure(
                'public.aprm_is_valid_tenant_context()'
            ) IS NOT NULL AS available"
        );

        if (!$function || !$function->available) {
            throw new RuntimeException(
                'Migration 28 tenant context validator is missing.'
            );
        }

        /*
         * 8. Validate pgcrypto HMAC function.
         */

        $hmac = DB::selectOne(
            "SELECT to_regprocedure(
                'public.hmac(bytea,bytea,text)'
            ) IS NOT NULL AS available"
        );

        if (!$hmac || !$hmac->available) {
            throw new RuntimeException(
                'pgcrypto public.hmac(bytea,bytea,text) is unavailable.'
            );
        }

        /*
         * 9. Check existing secret.
         *
         * Never silently replace an existing secret.
         */

        $existing = DB::selectOne(
            "SELECT
                secret = decode(?, 'base64') AS matches
             FROM public.aprm_tenant_context_secrets
             WHERE id = 1",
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
                "INSERT INTO public.aprm_tenant_context_secrets
                    (id, secret)
                 VALUES (1, decode(?, 'base64'))",
                [$secretBase64]
            );
        }

        /*
         * 10. Ensure application role can execute validator.
         */

        $canExecute = DB::selectOne(
            "SELECT has_function_privilege(
                'risk_raymand',
                'public.aprm_is_valid_tenant_context()',
                'EXECUTE'
            ) AS allowed"
        );

        if (!$canExecute || !$canExecute->allowed) {
            throw new RuntimeException(
                'risk_raymand cannot execute the tenant context validator.'
            );
        }
    }

    public function down(): void
    {
        /*
         * 1. Enforce public schema.
         */

        if (
            DB::selectOne(
                'SELECT current_schema() AS schema_name'
            )->schema_name !== 'public'
        ) {
            throw new RuntimeException(
                'Migration 50 rollback must run in public schema.'
            );
        }

        /*
         * 2. Read the same canonical configuration key.
         */

        $secretBase64 = config(
            'tenant_context.secret'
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
         * 3. Delete only the exact secret installed by this migration.
         *
         * Never delete a subsequently rotated secret.
         */

        DB::delete(
            "DELETE FROM public.aprm_tenant_context_secrets
             WHERE id = 1
               AND secret = decode(?, 'base64')",
            [$secretBase64]
        );
    }
};
