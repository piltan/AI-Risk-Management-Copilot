
<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Rbac\GrantRolePermissions;
use App\Services\Rbac\RevokeRolePermissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RolePermissionController extends Controller
{
    /**
     * List permissions assigned to a tenant role.
     */
    public function index(
        Request $request,
        string $tenant_id,
        string $role_id
    ): JsonResponse {

        $trustedTenantId = $request->attributes->get('tenant_id');

        abort_unless(
            is_string($trustedTenantId) &&
            hash_equals($trustedTenantId, $tenant_id),
            403
        );

        $role = DB::table('tenant_roles')
            ->where('tenant_id', $trustedTenantId)
            ->where('id', $role_id)
            ->first();

        abort_unless($role, 404);

        $permissions = DB::table('role_permissions')
            ->join(
                'permissions',
                'permissions.id',
                '=',
                'role_permissions.permission_id'
            )
            ->where('role_permissions.tenant_id', $trustedTenantId)
            ->where('role_permissions.role_id', $role_id)
            ->orderBy('permissions.module')
            ->orderBy('permissions.code')
            ->get([
                'permissions.id',
                'permissions.code',
                'permissions.module',
                'permissions.name',
                'permissions.description',
            ]);

        return response()->json([
            'data' => [
                'role' => [
                    'id' => $role->id,
                    'code' => $role->role_code,
                    'name' => $role->name,
                    'is_active' => $role->is_active,
                ],
                'permissions' => $permissions,
            ],
        ]);
    }

    /**
     * Grant permissions to a tenant role.
     */
    public function store(
        Request $request,
        string $tenant_id,
        string $role_id,
        GrantRolePermissions $grantRolePermissions
    ): JsonResponse {

        $trustedTenantId = $request->attributes->get('tenant_id');

        abort_unless(
            is_string($trustedTenantId) &&
            hash_equals($trustedTenantId, $tenant_id),
            403
        );

        $actorRoleCode = $request->attributes->get('tenant_role');

        abort_unless(
            is_string($actorRoleCode) &&
            $actorRoleCode !== '',
            403
        );

        $validated = $request->validate([
            'permissions' => [
                'required',
                'array',
                'min:1',
                'max:100',
            ],
            'permissions.*' => [
                'required',
                'string',
                'max:100',
                'distinct',
            ],
        ]);

        $grantedCount = $grantRolePermissions->grant(
            $trustedTenantId,
            $actorRoleCode,
            $role_id,
            $validated['permissions']
        );

        return response()->json([
            'message' => 'Permissions processed successfully.',
            'granted_count' => $grantedCount,
        ]);
    }

    /**
     * Revoke permissions from a tenant role.
     */
    public function destroy(
        Request $request,
        string $tenant_id,
        string $role_id,
        RevokeRolePermissions $revokeRolePermissions
    ): JsonResponse {

        $trustedTenantId = $request->attributes->get('tenant_id');

        abort_unless(
            is_string($trustedTenantId) &&
            hash_equals($trustedTenantId, $tenant_id),
            403
        );

        $actorRoleCode = $request->attributes->get('tenant_role');

        abort_unless(
            is_string($actorRoleCode) &&
            $actorRoleCode !== '',
            403
        );

        $validated = $request->validate([
            'permissions' => [
                'required',
                'array',
                'min:1',
                'max:100',
            ],
            'permissions.*' => [
                'required',
                'string',
                'max:100',
                'distinct',
            ],
        ]);

        $revokedCount = $revokeRolePermissions->revoke(
            $trustedTenantId,
            $actorRoleCode,
            $role_id,
            $validated['permissions']
        );

        return response()->json([
            'message' => 'Permissions revoked successfully.',
            'revoked_count' => $revokedCount,
        ]);
    }
}
