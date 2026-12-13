
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class EstablishTenantContext
{
    public function handle(
        Request $request,
        Closure $next
    ): Response {

        $user = Auth::user();

        if (!$user) {
            abort(401);
        }

        /*
         * Tenant is resolved from the route.
         * Supported route parameters:
         * - tenant
         * - tenant_id
         */

        $tenant = $request->route('tenant')
            ?? $request->route('tenant_id');

        if (is_object($tenant) && isset($tenant->id)) {
            $tenantId = (string) $tenant->id;
        } else {
            $tenantId = (string) $tenant;
        }

        if (!Str::isUuid($tenantId)) {
            abort(400, 'Invalid tenant identifier.');
        }

        $userId = (string) $user->id;

        if (!Str::isUuid($userId)) {
            abort(401, 'Invalid authenticated user.');
        }

        $secretBase64 = config('tenant_context.secret');

        if (!is_string($secretBase64) || $secretBase64 === '') {
            throw new RuntimeException(
                'Tenant context secret is not configured.'
            );
        }

        $secret = base64_decode($secretBase64, true);

        if ($secret === false || strlen($secret) < 32) {
            throw new RuntimeException(
                'Tenant context secret is invalid.'
            );
        }

        $ttl = (int) config('tenant_context.ttl', 240);

        if ($ttl < 30 || $ttl > 300) {
            throw new RuntimeException(
                'Tenant context TTL must be between 30 and 300 seconds.'
            );
        }

        $expiresAt = time() + $ttl;

        $nonce = bin2hex(random_bytes(32));

        $payload = strtolower($tenantId)
            . '|'
            . strtolower($userId)
            . '|'
            . $expiresAt
            . '|'
            . $nonce;

        $signature = hash_hmac(
            'sha256',
            $payload,
            $secret
        );

        /*
         * All tenant-scoped database operations must execute
         * inside this transaction and on this connection.
         */

        return DB::transaction(function () use (
            $request,
            $next,
            $tenantId,
            $userId,
            $expiresAt,
            $nonce,
            $signature
        ) {

            DB::select(
                "SELECT
                    set_config('app.tenant_id', ?, true),
                    set_config('app.user_id', ?, true),
                    set_config('app.context_expires_at', ?, true),
                    set_config('app.context_nonce', ?, true),
                    set_config('app.context_signature', ?, true)",
                [
                    strtolower($tenantId),
                    strtolower($userId),
                    (string) $expiresAt,
                    $nonce,
                    $signature,
                ]
            );

            return $next($request);
        });
    }
}
