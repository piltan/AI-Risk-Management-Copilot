
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantPermission
{
    public function handle(
        Request $request,
        Closure $next,
        string $permission
    ): Response {

        /*
         * Step 1:
         * Resolve authenticated user.
         */

        $user = Auth::user();

        abort_unless(
            $user !== null,
            401,
            'Unauthenticated.'
        );

        $userId = (string) $user->getAuthIdentifier();

        /*
         * Step 2:
         * Read trusted tenant context.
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
            $tenantId !== '' &&
            $membershipId !== '' &&
            $roleCode !== '',
            403,
            'Valid tenant context is required.'
        );

        /*
         * Step 3:
         * Validate permission identifier.
         *
         * Supports codes such as:
         * risk.view
         * risk.assess
         * risk_model.view
         * role.assign_permissions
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
         * Step 4:
         * Use the same database connection as tenant context.
         */

        $connection = DB::connection();

        /*
         * Step 5:
         * Verify active membership, active role
         * and assigned permission.
         *
         * RLS policies remain enforced by PostgreSQL.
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
         * Step 6:
         * Reject unauthorized requests.
         */

        abort_unless(
            $hasPermission,
            403,
            'You do not have the required permission.'
        );

        /*
         * Step 7:
         * Continue request.
         */

        return $next($request);
    }
}
