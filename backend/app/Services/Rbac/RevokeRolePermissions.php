
<?php

namespace App\Services\Rbac;

use App\Models\RolePermissionAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RevokeRolePermissions
{
    /**
     * Revoke permissions from a role within a tenant.
     *
     * @return int Number of removed permissions.
     */
    public function revoke(
        string $tenantId,
        string $actorRoleCode,
        string $targetRoleId,
        array $permissionCodes,
        ?string $actorUserId = null,
        string $source = 'API'
    ): int {
        $this->validatePermissionCodes($permissionCodes);

        $permissionCodes = array_values(
            array_unique($permissionCodes)
        );

        if (
            $actorUserId !== null &&
            !Str::isUuid($actorUserId)
        ) {
            throw ValidationException::withMessages([
                'actor_user_id' => ['Invalid actor identifier.'],
            ]);
        }

        $connection = DB::connection();

        return $connection->transaction(function () use (
            $connection,
            $tenantId,
            $actorRoleCode,
            $targetRoleId,
            $permissionCodes,
            $actorUserId,
            $source
        ): int {
            /*
             * 1. Serialize RBAC changes within this tenant.
             */
            $connection->select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                [$tenantId]
            );

            /*
             * 2. Lock and validate actor role.
             */
            $actorRole = $connection
                ->table('tenant_roles')
                ->where('tenant_id', $tenantId)
                ->where('role_code', $actorRoleCode)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            abort_unless(
                $actorRole !== null,
                403,
                'Active actor role not found.'
            );

            /*
             * 3. Load actor permissions.
             */
            $actorPermissions = $connection
                ->table('role_permissions')
                ->join(
                    'permissions',
                    'permissions.id',
                    '=',
                    'role_permissions.permission_id'
                )
                ->where('role_permissions.tenant_id', $tenantId)
                ->where('role_permissions.role_id', $actorRole->id)
                ->pluck('permissions.code')
                ->all();

            /*
             * 4. Verify permission-management authority.
             */
            abort_unless(
                in_array(
                    'role.assign_permissions',
                    $actorPermissions,
                    true
                ),
                403,
                'Permission management is not allowed.'
            );

            /*
             * 5. Lock target role.
             */
            $targetRole = $connection
                ->table('tenant_roles')
                ->where('tenant_id', $tenantId)
                ->where('id', $targetRoleId)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            abort_unless(
                $targetRole !== null,
                404,
                'Target role not found.'
            );

            /*
             * 6. Protect OWNER role.
             */
            abort_unless(
                $targetRole->role_code !== 'OWNER',
                403,
                'The OWNER role cannot be modified.'
            );

            /*
             * 7. Resolve requested permissions.
             */
            $permissions = $connection
                ->table('permissions')
                ->whereIn('code', $permissionCodes)
                ->get(['id', 'code']);

            if ($permissions->count() !== count($permissionCodes)) {
                throw ValidationException::withMessages([
                    'permissions' => [
                        'One or more permissions do not exist.',
                    ],
                ]);
            }

            /*
             * 8. Prevent unauthorized permission revocation.
             */
            foreach ($permissionCodes as $permissionCode) {
                abort_unless(
                    in_array(
                        $permissionCode,
                        $actorPermissions,
                        true
                    ),
                    403,
                    'You cannot revoke a permission you do not possess.'
                );
            }

            $permissionIds = $permissions
                ->pluck('id')
                ->all();

            /*
             * 9. Lock existing target assignments.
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
             * 10. Protect the last active permission administrator.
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
                        ->where('tenant_roles.tenant_id', $tenantId)
                        ->where(
                            'role_permissions.permission_id',
                            $assignPermission->id
                        )
                        ->where('tenant_roles.is_active', true)
                        ->where('tenant_roles.id', '<>', $targetRoleId)
                        ->where(
                            'tenant_user_memberships.status',
                            'ACTIVE'
                        )
                        ->where('users.is_active', true)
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
             * 11. Capture audit data before deletion.
             */
            $now = now();

            $auditRows = [];

            foreach ($existingAssignments as $assignment) {
                $permission = $permissions->firstWhere(
                    'id',
                    $assignment->permission_id
                );

                if ($permission === null) {
                    continue;
                }

                $auditRows[] = [
                    'id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'event_type' => RolePermissionAudit::EVENT_REVOKED,
                    'actor_user_id' => $actorUserId,
                    'actor_role_code' => $actorRoleCode,
                    'target_role_id' => $targetRoleId,
                    'target_role_code' => $targetRole->role_code,
                    'permission_id' => $permission->id,
                    'permission_code' => $permission->code,
                    'role_permission_id' => $assignment->id,
                    'source' => $source,
                    'metadata' => json_encode([
                        'actor_role_id' => $actorRole->id,
                    ]),
                    'occurred_at' => $now,
                ];
            }

            /*
             * 12. Record audit events.
             *
             * Same transaction as the deletion.
             */
            if (!empty($auditRows)) {
                $connection
                    ->table('role_permission_audits')
                    ->insert($auditRows);
            }

            /*
             * 13. Delete requested assignments.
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
                !is_string($permissionCode) ||
                preg_match(
                    '/\A[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+\z/',
                    $permissionCode
                ) !== 1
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
