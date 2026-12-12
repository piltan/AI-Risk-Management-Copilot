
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
         * 1. Authentication must happen before tenant resolution.
         */

        $user = Auth::user();

        if (!$user) {
            return response()->json([
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $userId = (string) $user->getAuthIdentifier();

        /*
         * 2. Resolve tenant from request header.
         *
         * The header is NOT trusted.
         * Membership validation is mandatory.
         */

        $tenantId = $request->header('X-Tenant-ID');

        if (
            !is_string($tenantId) ||
            !preg_match(
                '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i',
                $tenantId
            )
        ) {
            return response()->json([
                'message' => 'A valid X-Tenant-ID header is required.',
            ], 400);
        }

        /*
         * 3. Use the default Laravel database connection.
         *
         * All tenant-scoped queries in this request must use
         * this same connection.
         */

        $connection = DB::connection();

        return $connection->transaction(
            function () use (
                $request,
                $next,
                $connection,
                $userId,
                $tenantId
            ) {

                /*
                 * 4. Clear any previously configured tenant context.
                 *
                 * true means transaction-local.
                 */

                $connection->select(
                    "SELECT set_config('app.tenant_id', '', true)"
                );

                /*
                 * Establish authenticated user context first.
                 *
                 * This permits the user to read their own
                 * membership records under Migration 20 RLS.
                 */

                $connection->select(
                    "SELECT set_config('app.user_id', ?, true)",
                    [$userId]
                );

                /*
                 * 5. Validate user existence and active status.
                 *
                 * Shared lock prevents concurrent deactivation
                 * while this request transaction is running.
                 */

                $activeUser = $connection
                    ->table('users')
                    ->where('id', $userId)
                    ->where('is_active', true)
                    ->sharedLock()
                    ->exists();

                if (!$activeUser) {
                    return response()->json([
                        'message' => 'User account is inactive or unavailable.',
                    ], 403);
                }

                /*
                 * 6. Validate active membership in requested tenant.
                 *
                 * Conditions:
                 * - Same tenant.
                 * - Same authenticated user.
                 * - ACTIVE membership.
                 * - Not expired.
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
                    ->sharedLock()
                    ->first();

                if (!$membership) {
                    return response()->json([
                        'message' => 'You do not have an active membership in this tenant.',
                    ], 403);
                }

                /*
                 * 7. Establish tenant context.
                 *
                 * All subsequent tenant-scoped queries
                 * are restricted by PostgreSQL RLS.
                 */

                $connection->select(
                    "SELECT set_config('app.tenant_id', ?, true)",
                    [$tenantId]
                );

                /*
                 * 8. Continue request inside the same transaction.
                 */

                return $next($request);
            }
        );
    }
}
