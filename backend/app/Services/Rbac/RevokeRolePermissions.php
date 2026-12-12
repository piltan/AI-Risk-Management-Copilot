
<?php

namespace App\Services\Rbac;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RevokeRolePermissions
{
    /**
     * Remove permissions from a tenant role.
     *
     * @param string $tenantId
     * @param string $actorRoleCode
     * @param string $targetRoleId
     * @param array $permissionCodes
     *
     * @return int Number of removed permissions
     */
    public function revoke(
        string $tenantId,
        string $actorRoleCode,
        string $targetRoleId,
        array $permissionCodes
    ): int {
        $permissionCodes = array_values(
            array_unique($permissionCodes)
        );

        if (empty($permissionCodes)) {
            throw ValidationException::withMessages([
                'permissions' => [
                    'At least one permission must be provided.',
                ],
            ]);
        }

        foreach ($permissionCodes as $permissionCode) {
            if (
                ! is_string($permissionCode) ||
                ! preg_match(
                    '/^[a-z][a-z0-9]*(\.[a-z][a-z0-9_]*)+$/',
                    $permissionCode
                )
            ) {
                throw ValidationException::withMessages([
                    'permissions' => [
                        'One or more permission codes are invalid.',
                    ],
                ]);
            }
        }

        return DB::transaction(function () use (
            $tenantId,
            $actorRoleCode,
            $targetRoleId,
            $permissionCodes
        ) {

            /*
             * 1. Lock and validate actor role.
             */

            $actorRole = DB::table('tenant_roles')
                ->where('tenant_id', $tenantId)
                ->where('role_code', $actorRoleCode)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            abort_unless($actorRole, 403);

            /*
             * 2. Check actor authorization.
             */

            $actorCanAssignPermissions = DB::table('role_permissions')
                ->join(
                    'permissions',
                    'permissions.id',
                    '=',
                    'role_permissions.permission_id'
                )
                ->where(
                    'role_permissions.tenant_id',
                    $tenantId
                )
                ->where(
                    'role_permissions.role_id',
                    $actorRole->id
                )
                ->where(
                    'permissions.code',
                    'role.assign_permissions'
                )
                ->exists();

            abort_unless($actorCanAssignPermissions, 403);

            /*
             * 3. Lock target role.
             */

            $targetRole = DB::table('tenant_roles')
                ->where('tenant_id', $tenantId)
                ->where('id', $targetRoleId)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            abort_unless($targetRole, 404);

            /*
             * 4. Protect OWNER role.
             *
             * Until actual tenant ownership is modeled,
             * no role can modify OWNER permissions.
             */

            if ($targetRole->role_code === 'OWNER') {
                abort(403, 'The OWNER role cannot be modified.');
            }

            /*
             * 5. Resolve requested permissions.
             */

            $permissions = DB::table('permissions')
                ->whereIn('code', $permissionCodes)
                ->get(['id', 'code']);

            if ($permissions->count() !== count($permissionCodes)) {
                throw ValidationException::withMessages([
                    'permissions' => [
                        'One or more permissions do not exist.',
                    ],
                ]);
            }

            $permissionIds = $permissions
                ->pluck('id')
                ->all();

            /*
             * 6. Check existing assignments.
             */

            $existingAssignments = DB::table('role_permissions')
                ->where('tenant_id', $tenantId)
                ->where('role_id', $targetRoleId)
                ->whereIn('permission_id', $permissionIds)
                ->lockForUpdate()
                ->get(['id', 'permission_id']);

            if ($existingAssignments->isEmpty()) {
                return 0;
            }

            /*
             * 7. Protect the last permission administrator.
             *
             * If role.assign_permissions is being removed
             * from the target role, another active role
             * must retain that permission.
             */

            $assignPermission = $permissions->firstWhere(
                'code',
                'role.assign_permissions'
            );

            if ($assignPermission) {

                $targetHasAssignmentPermission =
                    $existingAssignments->contains(
                        'permission_id',
                        $assignPermission->id
                    );

                if ($targetHasAssignmentPermission) {

                    $otherAdminExists = DB::table('tenant_roles')
                        ->join(
                            'role_permissions',
                            'role_permissions.role_id',
                            '=',
                            'tenant_roles.id'
                        )
                        ->where(
                            'tenant_roles.tenant_id',
                            $tenantId
                        )
                        ->where(
                            'role_permissions.tenant_id',
                            $tenantId
                        )
                        ->where(
                            'role_permissions.permission_id',
                            $assignPermission->id
                        )
                        ->where('tenant_roles.is_active', true)
                        ->where('tenant_roles.id', '<>', $targetRoleId)
                        ->exists();

                    abort_unless(
                        $otherAdminExists,
                        422,
                        'Cannot remove the last active role assignment administrator.'
                    );
                }
            }

            /*
             * 8. Delete requested assignments.
             */

            return DB::table('role_permissions')
                ->where('tenant_id', $tenantId)
                ->where('role_id', $targetRoleId)
                ->whereIn('permission_id', $permissionIds)
                ->delete();
        });
    }
}
