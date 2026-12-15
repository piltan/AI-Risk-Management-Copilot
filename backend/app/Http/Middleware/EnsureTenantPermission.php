
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantPermission
{
    public function handle(
        Request $request,
        Closure $next,
        string $permission
    ): Response {

        /*
         * 1. Resolve authenticated user.
         */

        $user = Auth::user();

        abort_unless(
            $user !== null,
            401,
            'Unauthenticated.'
        );

        $userId = (string) $user->getAuthIdentifier();

        abort_unless(
            Str::isUuid($userId),
            401,
            'Invalid authenticated user.'
        );

        $userId = strtolower($userId);

        /*
         * 2. Read trusted tenant context.
         */

        $tenantId = $request->attributes->get('tenant_id');

        $membershipId = $request->attributes->get(
            'tenant_membership_id'
        );

        $roleCode = $request->attributes->get('tenant_role');

        abort_unless(
            is_string($tenantId) &&
            is_string($membershipId) &&
            is_string($roleCode) &&
            Str::isUuid($tenantId) &&
            Str::isUuid($membershipId) &&
            preg_match(
                '/\A[A-Z][A-Z0-9_]{1,49}\z/',
                $roleCode
            ) === 1,
            403,
            'Valid tenant context is required.'
        );

        $tenantId = strtolower($tenantId);
        $membershipId = strtolower($membershipId);

        /*
         * 3. Validate permission identifier.
         */

        abort_unless(
            preg_match(
                '/\A[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+\z/',
                $permission
            ) === 1,
            400,
            'Invalid permission identifier.'
        );

        /*
         * 4. Resolve the current database connection.
         *
         * This must be the same connection and transaction
         * established by EstablishTenantContext.
         */

        $connection = DB::connection();

        abort_unless(
            $connection->transactionLevel() > 0,
            500,
            'Tenant database context is not active.'
        );

        /*
         * 5. Verify active membership, role and permission.
         *
         * PostgreSQL RLS policies remain enforced.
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

            ->where(
                'memberships.id',
                $membershipId
            )

            ->where(
                'memberships.tenant_id',
                $tenantId
            )

            ->where(
                'memberships.user_id',
                $userId
            )

            ->where(
                'memberships.role_code',
                $roleCode
            )

            ->where(
                'memberships.status',
                'ACTIVE'
            )

            ->where(function ($query) {
                $query->whereNull('memberships.expires_at')
                    ->orWhereRaw(
                        'memberships.expires_at > CURRENT_TIMESTAMP'
                    );
            })

            ->where(
                'roles.tenant_id',
                $tenantId
            )

            ->where(
                'roles.role_code',
                $roleCode
            )

            ->where(
                'roles.is_active',
                true
            )

            ->where(
                'permissions.code',
                $permission
            )

            ->exists();

        /*
         * 6. Reject unauthorized requests.
         */

        abort_unless(
            $hasPermission,
            403,
            'You do not have the required permission.'
        );

        /*
         * 7. Continue request.
         */

        return $next($request);
    }
}
