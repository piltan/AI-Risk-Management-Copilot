
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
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
        // This attribute must be populated by the
        // tenant-resolution middleware after authorization.
        $tenantId = $request->attributes->get('tenant_id');

        if (!$tenantId) {
            throw new UnauthorizedHttpException(
                'Bearer',
                'Tenant context is required.'
            );
        }

        $connection = DB::connection();

        $connection->beginTransaction();

        try {
            // Set tenant context for the current transaction only.
            $connection->select(
                "SELECT set_config('app.tenant_id', ?, true)",
                [$tenantId]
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
