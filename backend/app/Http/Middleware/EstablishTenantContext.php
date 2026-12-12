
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

        $userId = (string) $user->getAuthIdentifier();


        /*
         * 2. Resolve tenant from route parameter.
         */

        $tenantId = $request->route('tenant_id');

        if (
            !is_string($tenantId) ||
            !preg_match(
                '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i',
                $tenantId
            )
        ) {
            return response()->json([
                'message' => 'Invalid tenant identifier.',
            ], 400);
        }


        /*
         * 3. Establish transaction.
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
                 * 4. Clear transaction-local context.
                 */

                $connection->select(
                    "SELECT set_config('app.user_id', '', true)"
                );

                $connection->select(
                    "SELECT set_config('app.tenant_id', '', true)"
                );


                /*
                 * 5. Establish authenticated user context.
                 *
                 * Required for membership SELECT policy.
                 */

                $connection->select(
                    "SELECT set_config('app.user_id', ?, true)",
                    [$userId]
                );


                /*
                 * 6. Validate active user.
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
                 * 7. Validate active tenant membership.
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
                        'message' => 'Active tenant membership not found.',
                    ], 403);
                }


                /*
                 * 8. Establish tenant context.
                 */

                $connection->select(
                    "SELECT set_config('app.tenant_id', ?, true)",
                    [$tenantId]
                );


                /*
                 * 9. Set trusted request attributes.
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
                 * 10. Continue request inside transaction.
                 */

                return $next($request);
            }
        );
    }
}
