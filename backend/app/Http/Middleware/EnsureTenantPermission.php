
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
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
         * Read trusted tenant context.
         */

        $tenantId = $request->attributes->get('tenant_id');

        $roleCode = $request->attributes->get('tenant_role');

        abort_unless(
            is_string($tenantId) &&
            is_string($roleCode) &&
            $tenantId !== '' &&
            $roleCode !== '',
            403,
            'Valid tenant context is required.'
        );

        /*
         * Step 2:
         * Validate permission identifier.
         */

        abort_unless(
            preg_match(
                '/^[a-z][a-z0-9]*(\.[a-z][a-z0-9_]*)+$/',
                $permission
            ) === 1,
            403,
            'Invalid permission identifier.'
        );

        /*
         * Step 3:
         * Check active role and assigned permission.
         */

        $hasPermission = DB::table('tenant_roles as roles')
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
            ->where('roles.tenant_id', $tenantId)
            ->where('roles.role_code', $roleCode)
            ->where('roles.is_active', true)
            ->where('permissions.code', $permission)
            ->exists();

        /*
         * Step 4:
         * Reject unauthorized requests.
         */

        abort_unless(
            $hasPermission,
            403,
            'You do not have the required permission.'
        );

        return $next($request);
    }
}
