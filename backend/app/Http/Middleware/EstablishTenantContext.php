
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class EstablishTenantContext
{
    private const CONTEXT_TTL = 240;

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

        if (!Str::isUuid($userId)) {
            return response()->json([
                'message' => 'Invalid authenticated user identifier.',
            ], 403);
        }

        /*
         * 2. Resolve tenant from route.
         */
        $tenantId = $request->route('tenant_id');

        if (!is_string($tenantId)) {
            return response()->json([
                'message' => 'Invalid tenant identifier.',
            ], 400);
        }

        $tenantId = strtolower($tenantId);

        if (!Str::isUuid($tenantId)) {
            return response()->json([
                'message' => 'Invalid tenant identifier.',
            ], 400);
        }

        /*
         * 3. Load HMAC secret.
         *
         * The decoded secret must be identical to the
         * secret stored in public.aprm_context_secrets.
         */
        $secretBase64 = config(
            'tenant_context.secret_base64'
        );

        if (!is_string($secretBase64) || $secretBase64 === '') {
            return response()->json([
                'message' => 'Tenant context configuration is missing.',
            ], 500);
        }

        $secret = base64_decode(
            $secretBase64,
            true
        );

        if (
            $secret === false ||
            strlen($secret) < 32
        ) {
            return response()->json([
                'message' => 'Invalid tenant context secret.',
            ], 500);
        }

        /*
         * 4. Establish transaction-scoped context.
         *
         * All tenant-scoped database operations performed
         * by the request must use this connection and transaction.
         */
        try {
            $connection = DB::connection();

            if ($connection->transactionLevel() !== 0) {
                return response()->json([
                    'message' => 'Tenant context cannot be initialized inside an existing transaction.',
                ], 500);
            }

            return $connection->transaction(
                function () use (
                    $request,
                    $next,
                    $connection,
                    $tenantId,
                    $userId,
                    $secret
                ) {

                    /*
                     * 5. Clear any previous transaction-local context.
                     */
                    $connection->statement(
                        "SELECT set_config('app.tenant_id', '', true)"
                    );

                    $connection->statement(
                        "SELECT set_config('app.user_id', '', true)"
                    );

                    $connection->statement(
                        "SELECT set_config('app.context_expires_at', '', true)"
                    );

                    $connection->statement(
                        "SELECT set_config('app.context_signature', '', true)"
                    );

                    /*
                     * 6. Obtain current PostgreSQL transaction ID.
                     */
                    $transaction = $connection->selectOne(
                        'SELECT txid_current()::text AS transaction_id'
                    );

                    if (
                        !$transaction ||
                        !isset($transaction->transaction_id)
                    ) {
                        throw new \RuntimeException(
                            'Unable to obtain PostgreSQL transaction ID.'
                        );
                    }

                    $transactionId = (string) $transaction->transaction_id;

                    /*
                     * 7. Generate expiration timestamp.
                     */
                    $expiresAt = time() + self::CONTEXT_TTL;

                    /*
                     * 8. Build canonical signed payload.
                     *
                     * Format must exactly match PostgreSQL:
                     *
                     * tenant_id|user_id|expires_at|transaction_id
                     */
                    $payload = implode('|', [
                        $tenantId,
                        $userId,
                        (string) $expiresAt,
                        $transactionId,
                    ]);

                    /*
                     * 9. Generate HMAC-SHA256 signature.
                     */
                    $signature = hash_hmac(
                        'sha256',
                        $payload,
                        $secret
                    );

                    /*
                     * 10. Set transaction-local PostgreSQL context.
                     */
                    $connection->select(
                        <<<'SQL'
                        SELECT
                            set_config('app.tenant_id', ?, true),
                            set_config('app.user_id', ?, true),
                            set_config('app.context_expires_at', ?, true),
                            set_config('app.context_signature', ?, true)
                        SQL,
                        [
                            $tenantId,
                            $userId,
                            (string) $expiresAt,
                            $signature,
                        ]
                    );

                    /*
                     * 11. Validate global user status.
                     */
                    $activeUser = $connection
                        ->table('users')
                        ->where('id', $userId)
                        ->where('is_active', true)
                        ->exists();

                    if (!$activeUser) {
                        return response()->json([
                            'message' => 'User is inactive or unavailable.',
                        ], 403);
                    }

                    /*
                     * 12. Validate signed context in PostgreSQL.
                     */
                    $contextResult = $connection->selectOne(
                        'SELECT public.aprm_is_valid_tenant_context() AS valid'
                    );

                    $contextValid = in_array(
                        $contextResult->valid ?? false,
                        [true, 1, '1', 't', 'true'],
                        true
                    );

                    if (!$contextValid) {
                        return response()->json([
                            'message' => 'Invalid or expired tenant context.',
                        ], 403);
                    }

                    /*
                     * 13. Validate active tenant membership.
                     */
                    $membership = $connection
                        ->table('tenant_user_memberships')
                        ->where('tenant_id', $tenantId)
                        ->where('user_id', $userId)
                        ->where('status', 'ACTIVE')
                        ->where(function ($query) {
                            $query->whereNull('expires_at')
                                ->orWhere(
                                    'expires_at',
                                    '>',
                                    now()
                                );
                        })
                        ->first();

                    if (!$membership) {
                        return response()->json([
                            'message' => 'Active tenant membership not found.',
                        ], 403);
                    }

                    /*
                     * 14. Attach trusted context to request.
                     */
                    $request->attributes->set(
                        'tenant_id',
                        $tenantId
                    );

                    $request->attributes->set(
                        'authenticated_user_id',
                        $userId
                    );

                    $request->attributes->set(
                        'tenant_membership',
                        $membership
                    );

                    $request->attributes->set(
                        'tenant_context_expires_at',
                        $expiresAt
                    );

                    /*
                     * 15. Execute request inside transaction.
                     *
                     * PostgreSQL transaction-local settings
                     * disappear automatically after commit/rollback.
                     */
                    return $next($request);
                },
                1
            );

        } catch (Throwable $exception) {

            report($exception);

            return response()->json([
                'message' => 'Unable to establish secure tenant context.',
            ], 500);
        }
    }
}
