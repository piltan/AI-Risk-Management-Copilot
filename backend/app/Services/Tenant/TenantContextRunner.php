
<?php

namespace App\Services\Tenant;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class TenantContextRunner
{
    /**
     * Execute a short database operation within a fresh,
     * signed tenant context and a currently valid permission.
     *
     * Do not perform external HTTP/API calls inside this callback.
     */
    public function run(
        string $tenantId,
        string $userId,
        string $permission,
        Closure $callback
    ): mixed {
        $tenantId = strtolower($tenantId);
        $userId = strtolower($userId);

        if (!Str::isUuid($tenantId) || !Str::isUuid($userId)) {
            throw new AuthorizationException(
                'Invalid tenant or user identifier.'
            );
        }

        if (
            preg_match(
                '/\A[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+\z/',
                $permission
            ) !== 1
        ) {
            throw new RuntimeException(
                'Invalid permission identifier.'
            );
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
                'Tenant context TTL is invalid.'
            );
        }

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

        $connection = DB::connection();

        return $connection->transaction(function () use (
            $connection,
            $tenantId,
            $userId,
            $expiresAt,
            $nonce,
            $signature,
            $permission,
            $callback
        ) {

            /*
             * 1. Establish transaction-local tenant context.
             */

            $connection->select(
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
             * 2. Validate global user account status.
             *
             * This check is intentionally performed inside
             * the established database context.
             */

            $activeUser = $connection
                ->table('users')
                ->where('id', $userId)
                ->where('is_active', true)
                ->exists();

            if (!$activeUser) {
                throw new AuthorizationException(
                    'The user account is inactive or unavailable.'
                );
            }

            /*
             * 3. Validate active tenant membership.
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
                ->first([
                    'id',
                    'tenant_id',
                    'user_id',
                    'role_code',
                    'status',
                    'expires_at',
                ]);

            if (!$membership) {
                throw new AuthorizationException(
                    'No active tenant membership exists.'
                );
            }

            /*
             * 4. Validate active tenant role.
             */

            $roleExists = $connection
                ->table('tenant_roles')
                ->where('tenant_id', $tenantId)
                ->where('role_code', $membership->role_code)
                ->where('is_active', true)
                ->exists();

            if (!$roleExists) {
                throw new AuthorizationException(
                    'The tenant role is invalid or inactive.'
                );
            }

            /*
             * 5. Validate requested permission.
             */

            $hasPermission = $connection
                ->table('tenant_user_memberships as memberships')
                ->join(
                    'tenant_roles as roles',
                    function ($join) {
                        $join->on(
                            'roles.tenant_id',
                            '=',
                            'memberships.tenant_id'
                        )->on(
                            'roles.role_code',
                            '=',
                            'memberships.role_code'
                        );
                    }
                )
                ->join(
                    'role_permissions as assignments',
                    function ($join) {
                        $join->on(
                            'assignments.tenant_id',
                            '=',
                            'roles.tenant_id'
                        )->on(
                            'assignments.role_id',
                            '=',
                            'roles.id'
                        );
                    }
                )
                ->join(
                    'permissions',
                    'permissions.id',
                    '=',
                    'assignments.permission_id'
                )
                ->where('memberships.id', $membership->id)
                ->where('memberships.tenant_id', $tenantId)
                ->where('memberships.user_id', $userId)
                ->where(
                    'memberships.role_code',
                    $membership->role_code
                )
                ->where('memberships.status', 'ACTIVE')
                ->where(function ($query) {
                    $query->whereNull('memberships.expires_at')
                        ->orWhereRaw(
                            'memberships.expires_at > CURRENT_TIMESTAMP'
                        );
                })
                ->where('roles.tenant_id', $tenantId)
                ->where('roles.role_code', $membership->role_code)
                ->where('roles.is_active', true)
                ->where('permissions.code', $permission)
                ->exists();

            if (!$hasPermission) {
                throw new AuthorizationException(
                    'The user does not have the required permission.'
                );
            }

            /*
             * 6. Execute the database callback.
             *
             * External API calls must remain outside this transaction.
             */

            return $callback($membership);
        });
    }
}
