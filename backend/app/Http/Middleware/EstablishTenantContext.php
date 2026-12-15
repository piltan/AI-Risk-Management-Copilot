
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

        /*
         * 1. Resolve authenticated user.
         */

        $user = Auth::user();

        if (!$user) {
            abort(401, 'Authentication is required.');
        }

        /*
         * 2. Validate global user status.
         *
         * The authenticated user model must expose is_active.
         * Fail closed when the attribute is missing or false.
         */

        if (!(bool) $user->is_active) {
            abort(403, 'The authenticated user account is inactive.');
        }

        /*
         * 3. Resolve tenant from route.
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

        $tenantId = strtolower($tenantId);

        /*
         * 4. Validate authenticated user identifier.
         */

        $userId = (string) $user->id;

        if (!Str::isUuid($userId)) {
            abort(401, 'Invalid authenticated user.');
        }

        $userId = strtolower($userId);

        /*
         * 5. Load and validate tenant context secret.
         */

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

        /*
         * 6. Validate context TTL.
         */

        $ttl = (int) config('tenant_context.ttl', 240);

        if ($ttl < 30 || $ttl > 300) {
            throw new RuntimeException(
                'Tenant context TTL must be between 30 and 300 seconds.'
            );
        }

        /*
         * 7. Generate signed tenant context.
         */

        $expiresAt = time() + $ttl;

        $nonce = bin2hex(random_bytes(32));

        $payload = $tenantId
            . '|'
            . $userId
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
         * 8. Establish tenant context and validate membership.
         *
         * All operations execute inside the same transaction
         * and on the same database connection.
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

            /*
             * 8.1. Set transaction-local security context.
             */

            DB::select(
                "SELECT
                    set_config('app.tenant_id', ?, true),
                    set_config('app.user_id', ?, true),
                    set_config('app.context_expires_at', ?, true),
                    set_config('app.context_nonce', ?, true),
                    set_config('app.context_signature', ?, true)",
                [
                    $tenantId,
                    $userId,
                    (string) $expiresAt,
                    $nonce,
                    $signature,
                ]
            );

            /*
             * 8.2. Find active membership for this user
             *      within the selected tenant.
             */

            $membership = DB::table('tenant_user_memberships')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $userId)
                ->where('status', 'ACTIVE')
                ->where(function ($query) {
                    $query->whereNull('expires_at')
                        ->orWhere('expires_at', '>', now());
                })
                ->first([
                    'id',
                    'tenant_id',
                    'user_id',
                    'role_code',
                    'status',
                    'expires_at',
                ]);

            if (!$membership) {
                abort(
                    403,
                    'No active membership exists for this tenant.'
                );
            }

            /*
             * 8.3. Validate that the assigned role exists
             *      and is active in the same tenant.
             */

            $roleExists = DB::table('tenant_roles')
                ->where('tenant_id', $tenantId)
                ->where('role_code', $membership->role_code)
                ->where('is_active', true)
                ->exists();

            if (!$roleExists) {
                abort(
                    403,
                    'The assigned tenant role is invalid or inactive.'
                );
            }

            /*
             * 8.4. Populate trusted request attributes.
             *
             * EnsureTenantPermission consumes these attributes.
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
                (string) $membership->role_code
            );

            /*
             * 8.5. Continue request processing.
             *
             * Downstream middleware and controllers execute
             * within the same transaction and tenant context.
             */

            return $next($request);
        });
    }
}
