
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class EstablishTenantContext
{
    public function handle(
        Request $request,
        Closure $next
    ): Response {

        /*
         * 1. Resolve authenticated user.
         */

        $user = Auth::user();

        if (!$user) {
            return response()->json([
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $userId = strtolower(
            (string) $user->getAuthIdentifier()
        );

        if (!$this->isValidUuid($userId)) {
            return response()->json([
                'message' => 'Invalid authenticated user identifier.',
            ], 401);
        }


        /*
         * 2. Resolve tenant from route parameter.
         */

        $tenantId = $request->route('tenant_id');

        if (
            !is_string($tenantId) ||
            !$this->isValidUuid($tenantId)
        ) {
            return response()->json([
                'message' => 'Invalid tenant identifier.',
            ], 400);
        }

        $tenantId = strtolower($tenantId);


        /*
         * 3. Load HMAC secret.
         */

        $encodedSecret = config(
            'tenant_context.secret_base64'
        );

        if (
            !is_string($encodedSecret) ||
            $encodedSecret === ''
        ) {
            return response()->json([
                'message' => 'Tenant security configuration is unavailable.',
            ], 503);
        }

        $secret = base64_decode(
            $encodedSecret,
            true
        );

        if (
            $secret === false ||
            strlen($secret) < 32
        ) {
            return response()->json([
                'message' => 'Tenant security configuration is invalid.',
            ], 503);
        }


        /*
         * 4. Establish database transaction.
         */

        $connection = DB::connection();

        return $connection->transaction(
            function () use (
                $request,
                $next,
                $connection,
                $userId,
                $tenantId,
                $secret
            ): Response {

                /*
                 * 5. Clear previous transaction-local context.
                 */

                $settingsToClear = [
                    'app.user_id',
                    'app.tenant_id',
                    'app.context_expires_at',
                    'app.context_signature',
                ];

                foreach ($settingsToClear as $setting) {
                    $connection->select(
                        'SELECT set_config(?, ?, true)',
                        [$setting, '']
                    );
                }


                /*
                 * 6. Obtain PostgreSQL transaction ID.
                 */

                $transaction = $connection->selectOne(
                    'SELECT txid_current()::text AS transaction_id'
                );

                if (
                    !$transaction ||
                    !isset($transaction->transaction_id)
                ) {
                    return response()->json([
                        'message' => 'Unable to establish secure tenant context.',
                    ], 503);
                }

                $transactionId = (string)
                    $transaction->transaction_id;


                /*
                 * 7. Generate short-lived context.
                 *
                 * Lifetime: 240 seconds.
                 */

                $expiresAt = time() + 240;


                /*
                 * 8. Build canonical HMAC payload.
                 *
                 * Must match PostgreSQL function exactly.
                 */

                $payload = implode('|', [
                    $tenantId,
                    $userId,
                    (string) $expiresAt,
                    $transactionId,
                ]);


                /*
                 * 9. Generate HMAC-SHA256.
                 */

                $signature = hash_hmac(
                    'sha256',
                    $payload,
                    $secret
                );


                /*
                 * 10. Set transaction-local context.
                 */

                $contextSettings = [
                    'app.user_id' => $userId,
                    'app.tenant_id' => $tenantId,
                    'app.context_expires_at' => (string) $expiresAt,
                    'app.context_signature' => $signature,
                ];

                foreach (
                    $contextSettings as $setting => $value
                ) {
                    $connection->select(
                        'SELECT set_config(?, ?, true)',
                        [$setting, $value]
                    );
                }


                /*
                 * 11. Validate global user account.
                 *
                 * users is expected to be a global table.
                 */

                $activeUser = $connection
                    ->table('users')
                    ->where('id', $userId)
                    ->where('is_active', true)
                    ->sharedLock()
                    ->exists();

                if (!$activeUser) {
                    return response()->json([
                        'message' => 'User account is inactive.',
                    ], 403);
                }


                /*
                 * 12. Validate signed tenant context.
                 *
                 * PostgreSQL verifies:
                 * - Context completeness
                 * - HMAC signature
                 * - Transaction binding
                 * - Expiration
                 * - Active tenant membership
                 */

                $validation = $connection->selectOne(
                    'SELECT public.aprm_is_valid_tenant_context()
                        AS valid'
                );

                $isValid = $validation
                    && in_array(
                        $validation->valid,
                        [true, 1, '1', 't', 'true'],
                        true
                    );

                if (!$isValid) {
                    return response()->json([
                        'message' => 'Invalid or expired tenant context.',
                    ], 403);
                }


                /*
                 * 13. Load and lock active membership.
                 *
                 * This query is protected by the membership
                 * SELECT policies from Migration 20.
                 */

                $membership = $connection
                    ->table('tenant_user_memberships')
                    ->where('tenant_id', $tenantId)
                    ->where('user_id', $userId)
                    ->where('status', 'ACTIVE')
                    ->where(function ($query) {
                        $query->whereNull('expires_at')
                            ->orWhereRaw(
                                'expires_at > CURRENT_TIMESTAMP'
                            );
                    })
                    ->sharedLock()
                    ->first();

                if (!$membership) {
                    return response()->json([
                        'message' => 'Active tenant membership not found.',
                    ], 403);
                }


                /*
                 * 14. Establish trusted request attributes.
                 */

                $request->attributes->set(
                    'tenant_id',
                    $tenantId
                );

                $request->attributes->set(
                    'tenant_membership_id',
                    (string) $membership->id
                );

                $request->attributes->set(
                    'tenant_role',
                    $membership->role_code
                );


                /*
                 * 15. Continue request inside the same transaction.
                 */

                return $next($request);
            }
        );
    }


    /**
     * Validate UUID format.
     */
    private function isValidUuid(string $value): bool
    {
        return preg_match(
            '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i',
            $value
        ) === 1;
    }
}
