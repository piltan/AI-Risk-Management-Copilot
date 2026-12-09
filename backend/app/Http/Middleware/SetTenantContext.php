
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class SetTenantContext
{
    public function handle(
        Request $request,
        Closure $next
    ): Response {

        $userId = Auth::id();

        $tenantId = $request->attributes->get('tenant_id');

        $membershipId = $request->attributes->get(
            'tenant_membership_id'
        );

        if (
            !$userId ||
            !Str::isUuid((string) $userId) ||
            !is_string($tenantId) ||
            !Str::isUuid($tenantId) ||
            !is_string($membershipId) ||
            !Str::isUuid($membershipId)
        ) {
            abort(403, 'Invalid tenant context.');
        }

        $connection = DB::connection();

        return $connection->transaction(
            function () use (
                $connection,
                $request,
                $next,
                $userId,
                $tenantId,
                $membershipId
            ) {

                // Set transaction-local security context.
                $connection->select(
                    "SELECT set_config('app.user_id', ?, true)",
                    [(string) $userId]
                );

                $connection->select(
                    "SELECT set_config('app.tenant_id', ?, true)",
                    [$tenantId]
                );

                // Revalidate membership inside the main transaction.
                $membership = $connection
                    ->table('tenant_user_memberships')
                    ->select([
                        'id',
                        'tenant_id',
                        'user_id',
                        'role_code',
                        'status',
                        'expires_at',
                    ])
                    ->where('id', $membershipId)
                    ->where('tenant_id', $tenantId)
                    ->where('user_id', $userId)
                    ->where('status', 'ACTIVE')
                    ->where(function ($query) {
                        $query
                            ->whereNull('expires_at')
                            ->orWhere('expires_at', '>', now());
                    })
                    ->first();

                if (!$membership) {
                    abort(403, 'Tenant membership is no longer valid.');
                }

                // Refresh the role from the validated database record.
                $request->attributes->set(
                    'tenant_role',
                    $membership->role_code
                );

                // Keep the transaction and RLS context alive
                // throughout normal request processing.
                return $next($request);
            }
        );
    }
}
