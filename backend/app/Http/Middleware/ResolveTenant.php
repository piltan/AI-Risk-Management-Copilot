
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Throwable;

class ResolveTenant
{
    public function handle(
        Request $request,
        Closure $next
    ): Response {
        $userId = Auth::id();

        if (!$userId) {
            throw new UnauthorizedHttpException(
                'Bearer',
                'Authentication is required.'
            );
        }

        // Tenant identifier is untrusted until membership is validated.
        $tenantId = $request->route('tenant_id')
            ?? $request->header('X-Tenant-ID');

        if (!$tenantId) {
            throw new AccessDeniedHttpException(
                'Tenant identifier is required.'
            );
        }

        $connection = DB::connection();

        $connection->beginTransaction();

        try {
            // Bootstrap context: identify the authenticated user.
            $connection->select(
                "SELECT set_config('app.user_id', ?, true)",
                [(string) $userId]
            );

            // Membership visibility is controlled by a dedicated
            // user-scoped RLS policy on tenant_user_memberships.
            $membership = $connection
                ->table('tenant_user_memberships')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $userId)
                ->where('status', 'ACTIVE')
                ->where(function ($query) {
                    $query->whereNull('expires_at')
                        ->orWhere('expires_at', '>', now());
                })
                ->first();

            if (!$membership) {
                throw new AccessDeniedHttpException(
                    'You do not have an active membership in this tenant.'
                );
            }

            $connection->commit();

            // Store only the validated tenant context.
            $request->attributes->set(
                'tenant_id',
                $membership->tenant_id
            );

            $request->attributes->set(
                'tenant_membership_id',
                $membership->id
            );

            $request->attributes->set(
                'tenant_role',
                $membership->role_code
            );

            return $next($request);

        } catch (Throwable $exception) {
            if ($connection->transactionLevel() > 0) {
                $connection->rollBack();
            }

            throw $exception;
        }
    }
}
