
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Throwable;

class SetTenantContext
{
    public function handle(
        Request $request,
        Closure $next
    ): Response {
        $tenantId = $request->attributes->get('tenant_id');
        $userId = Auth::id();

        if (!$tenantId || !$userId) {
            throw new UnauthorizedHttpException(
                'Bearer',
                'Validated tenant context is required.'
            );
        }

        $connection = DB::connection();

        $connection->beginTransaction();

        try {
            // Set transaction-local user context.
            $connection->select(
                "SELECT set_config('app.user_id', ?, true)",
                [(string) $userId]
            );

            // Set transaction-local tenant context.
            $connection->select(
                "SELECT set_config('app.tenant_id', ?, true)",
                [(string) $tenantId]
            );

            $response = $next($request);

            $connection->commit();

            return $response;

        } catch (Throwable $exception) {
            if ($connection->transactionLevel() > 0) {
                $connection->rollBack();
            }

            throw $exception;
        }
    }
}
