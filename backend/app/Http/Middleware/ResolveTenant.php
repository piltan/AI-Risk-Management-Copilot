
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenant
{
    public function handle(
        Request $request,
        Closure $next
    ): Response {

        $userId = Auth::id();

        if (!$userId || !Str::isUuid((string) $userId)) {
            abort(401, 'Unauthenticated or invalid user identity.');
        }

        $routeTenantId = $request->route('tenant_id');
        $headerTenantId = $request->header('X-Tenant-ID');

        if (
            $routeTenantId !== null &&
            $headerTenantId !== null &&
            !hash_equals(
                strtolower((string) $routeTenantId),
                strtolower((string) $headerTenantId)
            )
        ) {
            abort(400, 'Conflicting tenant identifiers.');
        }

        $tenantId = $routeTenantId ?? $headerTenantId;

        if (
            !is_string($tenantId) ||
            !Str::isUuid($tenantId)
        ) {
            abort(400, 'Invalid or missing tenant identifier.');
        }

        $tenantId = strtolower($tenantId);

        $connection = DB::connection();

        $membership = $connection->transaction(
            function () use (
                $connection,
                $userId,
                $tenantId
            ) {

                // Initialize transaction-local user context.
                $connection->select(
                    "SELECT set_config('app.user_id', ?, true)",
                    [(string) $userId]
                );

                // RLS allows the user to read only their own
                // membership records during tenant resolution.
                return $connection
                    ->table('tenant_user_memberships')
                    ->select([
                        'id',
                        'tenant_id',
                        'user_id',
                        'role_code',
                        'status',
                        'expires_at',
                    ])
                    ->where('tenant_id', $tenantId)
                    ->where('user_id', $userId)
                    ->where('status', 'ACTIVE')
                    ->where(function ($query) {
                        $query
                            ->whereNull('expires_at')
                            ->orWhere('expires_at', '>', now());
                    })
                    ->first();
            }
        );

        if (!$membership) {
            abort(403, 'Active tenant membership required.');
        }

        // Store validated tenant information in request attributes.
        $request->attributes->set(
            'tenant_id',
            (string) $membership->tenant_id
        );

        $request->attributes->set(
            'tenant_membership_id',
            (string) $membership->id
        );

        $request->attributes->set(
            'tenant_role',
            $membership->role_code
        );

        return $next($request);
    }
}
