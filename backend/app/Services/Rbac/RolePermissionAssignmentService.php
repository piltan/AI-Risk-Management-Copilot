
<?php

namespace App\Services\Rbac;

use App\Services\Tenant\TenantContextRunner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RolePermissionAssignmentService
{
    public function __construct(
        private readonly TenantContextRunner $tenantContextRunner
    ) {
    }

    /**
     * Build a permission assignment view for a tenant role.
     */
    public function catalog(
        string $tenantId,
        string $userId,
        string $actorRoleCode,
        string $targetRoleId,
        array $filters = []
    ): array {
        return $this->tenantContextRunner->run(
            $tenantId,
            $userId,
            'role.permissions.view',
            function () use (
                $tenantId,
                $actorRoleCode,
                $targetRoleId,
                $filters
            ): array {
                if (!Str::isUuid($targetRoleId)) {
                    throw ValidationException::withMessages([
                        'role_id' => 'Invalid role identifier.',
                    ]);
                }

                if (
                    !preg_match(
                        '/\A[A-Z][A-Z0-9_]{1,49}\z/',
                        $actorRoleCode
                    )
                ) {
                    throw ValidationException::withMessages([
                        'actor_role' => 'Invalid actor role.',
                    ]);
                }

                $validated = validator($filters, [
                    'module' => ['nullable', 'string', 'max:50'],
                    'search' => ['nullable', 'string', 'max:255'],
                ])->validate();

                $targetRole = DB::table('tenant_roles')
                    ->where('tenant_id', $tenantId)
                    ->where('id', strtolower($targetRoleId))
                    ->first();

                if (!$targetRole) {
                    throw ValidationException::withMessages([
                        'role_id' => 'Tenant role not found.',
                    ]);
                }

                $actorRole = DB::table('tenant_roles')
                    ->where('tenant_id', $tenantId)
                    ->where('role_code', $actorRoleCode)
                    ->where('is_active', true)
                    ->first();

                if (!$actorRole) {
                    throw ValidationException::withMessages([
                        'actor_role' => 'Active actor role not found.',
                    ]);
                }

                $actorPermissionIds = DB::table('role_permissions')
                    ->where('tenant_id', $tenantId)
                    ->where('role_id', $actorRole->id)
                    ->pluck('permission_id')
                    ->map(fn ($id) => (string) $id)
                    ->all();

                $assignedPermissionIds = DB::table('role_permissions')
                    ->where('tenant_id', $tenantId)
                    ->where('role_id', $targetRole->id)
                    ->pluck('permission_id')
                    ->map(fn ($id) => (string) $id)
                    ->all();

                $query = DB::table('permissions')
                    ->select([
                        'id',
                        'code',
                        'module',
                        'name',
                        'description',
                        'is_system',
                    ]);

                if (!empty($validated['module'])) {
                    $query->where('module', $validated['module']);
                }

                if (!empty($validated['search'])) {
                    $search = trim($validated['search']);
                    $pattern = '%' . $search . '%';

                    $query->where(function ($subQuery) use ($pattern) {
                        $subQuery
                            ->where('code', 'ILIKE', $pattern)
                            ->orWhere('name', 'ILIKE', $pattern)
                            ->orWhere('description', 'ILIKE', $pattern);
                    });
                }

                $permissions = $query
                    ->orderBy('module')
                    ->orderBy('code')
                    ->get();

                $items = $permissions->map(
                    function ($permission) use (
                        $actorPermissionIds,
                        $assignedPermissionIds
                    ): array {
                        $permissionId = (string) $permission->id;

                        $canManage = in_array(
                            $permissionId,
                            $actorPermissionIds,
                            true
                        );

                        $isAssigned = in_array(
                            $permissionId,
                            $assignedPermissionIds,
                            true
                        );

                        return [
                            'id' => $permission->id,
                            'code' => $permission->code,
                            'module' => $permission->module,
                            'name' => $permission->name,
                            'description' => $permission->description,
                            'is_system' => (bool) $permission->is_system,
                            'is_assigned' => $isAssigned,
                            'can_grant' => $canManage && !$isAssigned,
                            'can_revoke' => $canManage && $isAssigned,
                        ];
                    }
                );

                $modules = $items
                    ->groupBy('module')
                    ->map(function ($modulePermissions, $module) {
                        return [
                            'module' => $module,
                            'total' => $modulePermissions->count(),
                            'assigned' => $modulePermissions
                                ->where('is_assigned', true)
                                ->count(),
                            'available_to_grant' => $modulePermissions
                                ->where('can_grant', true)
                                ->count(),
                            'permissions' => $modulePermissions->values(),
                        ];
                    })
                    ->values();

                return [
                    'role' => [
                        'id' => $targetRole->id,
                        'code' => $targetRole->role_code,
                        'name' => $targetRole->name,
                        'is_active' => (bool) $targetRole->is_active,
                    ],
                    'summary' => [
                        'total_permissions' => $items->count(),
                        'assigned_permissions' => $items
                            ->where('is_assigned', true)
                            ->count(),
                        'available_to_grant' => $items
                            ->where('can_grant', true)
                            ->count(),
                        'available_to_revoke' => $items
                            ->where('can_revoke', true)
                            ->count(),
                    ],
                    'modules' => $modules,
                    'filters' => [
                        'module' => $validated['module'] ?? null,
                        'search' => $validated['search'] ?? null,
                    ],
                ];
            }
        );
    }
}
