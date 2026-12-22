
<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Rbac\GrantRolePermissions;
use App\Services\Rbac\RevokeRolePermissions;
use App\Services\Tenant\TenantContextRunner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;

class RolePermissionController extends Controller
{
    public function __construct(
        private readonly TenantContextRunner $tenantContextRunner
    ) {
    }

    /**
     * List permissions assigned to a tenant role.
     */
    public function index(
        Request $request,
        string $tenant_id,
        string $role_id
    ): JsonResponse {
        $trustedTenantId = $this->resolveTenantContext(
            $request,
            $tenant_id
        );

        $actorUserId = $this->resolveActorUserId($request);

        $result = $this->tenantContextRunner->run(
            $trustedTenantId,
            $actorUserId,
            'role.permissions.view',
            function () use ($trustedTenantId, $role_id): array {
                $connection = DB::connection();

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

                return [
                    'role' => [
                        'id' => $role->id,
                        'code' => $role->role_code,
                        'name' => $role->name,
                        'is_active' => $role->is_active,
                    ],
                    'permissions' => $permissions,
                ];
            }
        );

        return response()->json([
            'success' => true,
            'data' => $result,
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
        $trustedTenantId = $this->resolveTenantContext(
            $request,
            $tenant_id
        );

        $this->findTenantRole(
            DB::connection(),
            $trustedTenantId,
            $role_id
        );

        $actorRoleCode = $this->resolveActorRole($request);
        $actorUserId = $this->resolveActorUserId($request);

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
            tenantId: $trustedTenantId,
            actorRoleCode: $actorRoleCode,
            targetRoleId: $role_id,
            permissionCodes: $validated['permissions'],
            actorUserId: $actorUserId,
            source: 'API'
        );

        return response()->json([
            'success' => true,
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
        $trustedTenantId = $this->resolveTenantContext(
            $request,
            $tenant_id
        );

        $this->findTenantRole(
            DB::connection(),
            $trustedTenantId,
            $role_id
        );

        $actorRoleCode = $this->resolveActorRole($request);
        $actorUserId = $this->resolveActorUserId($request);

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
            tenantId: $trustedTenantId,
            actorRoleCode: $actorRoleCode,
            targetRoleId: $role_id,
            permissionCodes: $validated['permissions'],
            actorUserId: $actorUserId,
            source: 'API'
        );

        return response()->json([
            'success' => true,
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
        $trustedTenantId = $request->attributes->get('tenant_id');

        abort_unless(
            is_string($trustedTenantId) &&
            Str::isUuid($trustedTenantId) &&
            hash_equals(
                strtolower($trustedTenantId),
                strtolower($routeTenantId)
            ),
            403,
            'Tenant context mismatch.'
        );

        return strtolower($trustedTenantId);
    }

    /**
     * Find a role belonging to the current tenant.
     */
    private function findTenantRole(
        $connection,
        string $tenantId,
        string $roleId
    ): object {
        abort_unless(
            Str::isUuid($roleId),
            404,
            'Invalid role identifier.'
        );

        $role = $connection
            ->table('tenant_roles')
            ->where('tenant_id', $tenantId)
            ->where('id', strtolower($roleId))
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
    private function resolveActorRole(Request $request): string
    {
        $actorRoleCode = $request->attributes->get('tenant_role');

        abort_unless(
            is_string($actorRoleCode) &&
            preg_match('/\A[A-Z][A-Z0-9_]{1,49}\z/', $actorRoleCode) === 1,
            403,
            'Valid tenant role is required.'
        );

        return $actorRoleCode;
    }

    /**
     * Resolve the authenticated actor user identifier.
     */
    private function resolveActorUserId(Request $request): string
    {
        $userId = $request->user()?->getAuthIdentifier();

        abort_unless(
            is_string($userId) && Str::isUuid($userId),
            403,
            'Authenticated user identifier is invalid.'
        );

        return strtolower($userId);
    }
}
