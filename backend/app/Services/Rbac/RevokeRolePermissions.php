
<?php

namespace App\Services\Rbac;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RevokeRolePermissions
{
    /**
     * Revoke permissions from a role within a tenant.
     *
     * @return int Number of removed permissions
     */
    public function revoke(
        string $tenantId,
        string $actorRoleCode,
        string $targetRoleId,
        array $permissionCodes
    ): int {
        /*
         * 1. Validate input before normalization.
         */
        $this->validatePermissionCodes($permissionCodes);

        $permissionCodes = array_values(
            array_unique($permissionCodes)
        );

        $connection = DB::connection();

        return $connection->transaction(function () use (
            $connection,
            $tenantId,
            $actorRoleCode,
            $targetRoleId,
            $permissionCodes
        ) {
            /*
             * 2. Serialize RBAC changes within this tenant.
             *
             * Must use exactly the same lock as GrantRolePermissions.
             */
            $connection->select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                [$tenantId]
            );

            /*
             * 3. Lock and validate actor role.
             */
            $actorRole = $connection
                ->table('tenant_roles')
                ->where('tenant_id', $tenantId)
                ->where('role_code', $actorRoleCode)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            abort_unless($actorRole, 403);

            /*
             * 4. Load actor permissions.
             */
            $actorPermissions = $connection
                ->table('role_permissions')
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
                ->pluck('permissions.code')
                ->all();

            /*
             * 5. Verify permission-management authority.
             */
            abort_unless(
                in_array(
                    'role.assign_permissions',
                    $actorPermissions,
                    true
                ),
                403
            );

            /*
             * 6. Lock target role.
             */
            $targetRole = $connection
                ->table('tenant_roles')
                ->where('tenant_id', $tenantId)
                ->where('id', $targetRoleId)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            abort_unless($targetRole, 404);

            /*
             * 7. Protect OWNER role.
             */
            if ($targetRole->role_code === 'OWNER') {
                abort(
                    403,
                    'The OWNER role cannot be modified.'
                );
            }

            /*
             * 8. Resolve requested permissions.
             */
            $permissions = $connection
                ->table('permissions')
                ->whereIn('code', $permissionCodes)
                ->get(['id', 'code']);

            if (
                $permissions->count() !==
                count($permissionCodes)
            ) {
                throw ValidationException::withMessages([
                    'permissions' => [
                        'One or more permissions do not exist.',
                    ],
                ]);
            }

            /*
             * 9. Prevent unauthorized permission revocation.
             *
             * Actor can revoke only permissions it possesses.
             */
            foreach ($permissionCodes as $permissionCode) {
                if (
                    ! in_array(
                        $permissionCode,
                        $actorPermissions,
                        true
                    )
                ) {
                    abort(
                        403,
                        'You cannot revoke a permission you do not possess.'
                    );
                }
            }

            $permissionIds = $permissions
                ->pluck('id')
                ->all();

            /*
             * 10. Lock existing target assignments.
             */
            $existingAssignments = $connection
                ->table('role_permissions')
                ->where('tenant_id', $tenantId)
                ->where('role_id', $targetRoleId)
                ->whereIn('permission_id', $permissionIds)
                ->lockForUpdate()
                ->get([
                    'id',
                    'permission_id',
                ]);

            if ($existingAssignments->isEmpty()) {
                return 0;
            }

            /*
             * 11. Protect the last active permission administrator.
             *
             * Another role must:
             * - Be active.
             * - Have role.assign_permissions.
             * - Have at least one active, non-expired membership.
             * - Belong to an active user.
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
                    $otherAdminExists = $connection
                        ->table('tenant_roles')
                        ->join(
                            'role_permissions',
                            function ($join) {
                                $join->on(
                                    'role_permissions.role_id',
                                    '=',
                                    'tenant_roles.id'
                                )->on(
                                    'role_permissions.tenant_id',
                                    '=',
                                    'tenant_roles.tenant_id'
                                );
                            }
                        )
                        ->join(
                            'tenant_user_memberships',
                            function ($join) {
                                $join->on(
                                    'tenant_user_memberships.tenant_id',
                                    '=',
                                    'tenant_roles.tenant_id'
                                )->on(
                                    'tenant_user_memberships.role_code',
                                    '=',
                                    'tenant_roles.role_code'
                                );
                            }
                        )
                        ->join(
                            'users',
                            'users.id',
                            '=',
                            'tenant_user_memberships.user_id'
                        )
                        ->where(
                            'tenant_roles.tenant_id',
                            $tenantId
                        )
                        ->where(
                            'role_permissions.permission_id',
                            $assignPermission->id
                        )
                        ->where(
                            'tenant_roles.is_active',
                            true
                        )
                        ->where(
                            'tenant_roles.id',
                            '<>',
                            $targetRoleId
                        )
                        ->where(
                            'tenant_user_memberships.status',
                            'ACTIVE'
                        )
                        ->where(
                            'users.is_active',
                            true
                        )
                        ->where(function ($query) {
                            $query
                                ->whereNull(
                                    'tenant_user_memberships.expires_at'
                                )
                                ->orWhere(
                                    'tenant_user_memberships.expires_at',
                                    '>',
                                    now()
                                );
                        })
                        ->exists();

                    abort_unless(
                        $otherAdminExists,
                        422,
                        'Cannot remove the last active role assignment administrator.'
                    );
                }
            }

            /*
             * 12. Delete requested assignments.
             */
            return $connection
                ->table('role_permissions')
                ->where('tenant_id', $tenantId)
                ->where('role_id', $targetRoleId)
                ->whereIn('permission_id', $permissionIds)
                ->delete();
        });
    }

    /**
     * Validate permission code format.
     */
    private function validatePermissionCodes(
        array $permissionCodes
    ): void {
        if (
            empty($permissionCodes) ||
            count($permissionCodes) > 100
        ) {
            throw ValidationException::withMessages([
                'permissions' => [
                    'The permissions list must contain between 1 and 100 items.',
                ],
            ]);
        }

        foreach ($permissionCodes as $permissionCode) {
            if (
                ! is_string($permissionCode) ||
                ! preg_match(
                    '/\A[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+\z/',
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
    }
}
