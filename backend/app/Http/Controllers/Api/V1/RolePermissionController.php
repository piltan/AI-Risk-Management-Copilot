
<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Rbac\GrantRolePermissions;
use App\Services\Rbac\RevokeRolePermissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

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
        $connection = DB::connection();

        $trustedTenantId = $this->resolveTenantContext(
            $request,
            $tenant_id
        );

        $role = $this->findTenantRole(
            $connection,
            $trustedTenantId,
            $role_id
        );

        $permissions = $connection
            ->table('role_permissions')
            ->join(
                'permissions',
                'permissions.id',
                '=',
                'role_permissions.permission_id'
            )
            ->where(
                'role_permissions.tenant_id',
                $trustedTenantId
            )
            ->where(
                'role_permissions.role_id',
                $role->id
            )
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
        $connection = DB::connection();

        $trustedTenantId = $this->resolveTenantContext(
            $request,
            $tenant_id
        );

        $this->findTenantRole(
            $connection,
            $trustedTenantId,
            $role_id
        );

        $actorRoleCode = $this->resolveActorRole($request);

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
                'distinct:strict',
                'regex:/\A[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+\z/',
                Rule::exists('permissions', 'code'),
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
        $connection = DB::connection();

        $trustedTenantId = $this->resolveTenantContext(
            $request,
            $tenant_id
        );

        $this->findTenantRole(
            $connection,
            $trustedTenantId,
            $role_id
        );

        $actorRoleCode = $this->resolveActorRole($request);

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
                'distinct:strict',
                'regex:/\A[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+\z/',
                Rule::exists('permissions', 'code'),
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

    /**
     * Resolve and verify trusted tenant context.
     */
    private function resolveTenantContext(
        Request $request,
        string $routeTenantId
    ): string {
        $trustedTenantId = $request->attributes->get(
            'tenant_id'
        );

        abort_unless(
            is_string($trustedTenantId) &&
            $trustedTenantId !== '' &&
            strtolower($trustedTenantId) === strtolower($routeTenantId),
            403,
            'Tenant context mismatch.'
        );

        return $trustedTenantId;
    }

    /**
     * Find a role belonging to the current tenant.
     */
    private function findTenantRole(
        $connection,
        string $tenantId,
        string $roleId
    ): object {
        $role = $connection
            ->table('tenant_roles')
            ->where('tenant_id', $tenantId)
            ->where('id', $roleId)
            ->first();

        abort_unless(
            $role !== null,
            404,
            'Tenant role not found.'
        );

        return $role;
    }

    /**
     * Resolve the actor role from trusted middleware attributes.
     */
    private function resolveActorRole(
        Request $request
    ): string {
        $actorRoleCode = $request->attributes->get(
            'tenant_role'
        );

        abort_unless(
            is_string($actorRoleCode) &&
            $actorRoleCode !== '',
            403,
            'Valid tenant role is required.'
        );

        return $actorRoleCode;
    }
}
