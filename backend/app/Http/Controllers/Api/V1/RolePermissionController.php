
<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Rbac\GrantRolePermissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RolePermissionController extends Controller
{
    /**
     * Display permissions assigned to a tenant role.
     */
    public function index(
        Request $request,
        string $tenant_id,
        string $role_id
    ): JsonResponse {

        $tenantId = $request->attributes->get('tenant_id');

        abort_unless(
            is_string($tenantId) &&
            hash_equals($tenantId, $tenant_id),
            403,
            'Invalid tenant context.'
        );

        $role = DB::table('tenant_roles')
            ->where('tenant_id', $tenantId)
            ->where('id', $role_id)
            ->first();

        abort_unless(
            $role !== null,
            404,
            'Role not found.'
        );

        $permissions = DB::table('role_permissions as assignments')
            ->join(
                'permissions',
                'permissions.id',
                '=',
                'assignments.permission_id'
            )
            ->where('assignments.tenant_id', $tenantId)
            ->where('assignments.role_id', $role->id)
            ->orderBy('permissions.module')
            ->orderBy('permissions.code')
            ->get([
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
                    'is_system' => $role->is_system,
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

        $tenantId = $request->attributes->get('tenant_id');

        $actorRoleCode = $request->attributes->get('tenant_role');

        abort_unless(
            is_string($tenantId) &&
            hash_equals($tenantId, $tenant_id),
            403,
            'Invalid tenant context.'
        );

        abort_unless(
            is_string($actorRoleCode) &&
            $actorRoleCode !== '',
            403,
            'Tenant role context is required.'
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
            $tenantId,
            $actorRoleCode,
            $role_id,
            $validated['permissions']
        );

        return response()->json([
            'message' => 'Role permissions processed successfully.',
            'data' => [
                'role_id' => $role_id,
                'granted_count' => $grantedCount,
            ],
        ], 200);
    }
}
