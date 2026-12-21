
<?php

namespace App\Services\Rbac;

use App\Models\RolePermissionAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class GrantRolePermissions
{
    /**
     * Grant permissions to a role within a tenant.
     *
     * @return int Number of newly granted permissions.
     */
    public function grant(
        string $tenantId,
        string $actorRoleCode,
        string $targetRoleId,
        array $permissionCodes,
        ?string $actorUserId = null,
        string $source = 'API'
    ): int {
        $this->validatePermissionCodes($permissionCodes);

        $permissionCodes = array_values(
            array_unique($permissionCodes, SORT_STRING)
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
            $connection->select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                [$tenantId]
            );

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

            abort_unless(
                in_array('role.assign_permissions', $actorPermissions, true),
                403,
                'Permission management is not allowed.'
            );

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

            abort_unless(
                $targetRole->role_code !== 'OWNER',
                403,
                'The OWNER role cannot be modified.'
            );

            $permissions = $connection
                ->table('permissions')
                ->whereIn('code', $permissionCodes)
                ->get(['id', 'code']);

            if ($permissions->count() !== count($permissionCodes)) {
                throw ValidationException::withMessages([
                    'permissions' => ['One or more permissions do not exist.'],
                ]);
            }

            foreach ($permissionCodes as $permissionCode) {
                abort_unless(
                    in_array($permissionCode, $actorPermissions, true),
                    403,
                    'You cannot grant a permission you do not possess.'
                );
            }

            $now = now();
            $rows = [];

            foreach ($permissions as $permission) {
                $rows[] = [
                    'id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'role_id' => $targetRoleId,
                    'permission_id' => $permission->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if (empty($rows)) {
                return 0;
            }

            $connection
                ->table('role_permissions')
                ->insertOrIgnore($rows);

            $insertedAssignments = $connection
                ->table('role_permissions')
                ->where('tenant_id', $tenantId)
                ->where('role_id', $targetRoleId)
                ->whereIn(
                    'permission_id',
                    $permissions->pluck('id')->all()
                )
                ->whereIn(
                    'id',
                    array_column($rows, 'id')
                )
                ->get(['id', 'permission_id']);

            if ($insertedAssignments->isEmpty()) {
                return 0;
            }

            $permissionById = $permissions->keyBy('id');

            $auditRows = [];

            foreach ($insertedAssignments as $assignment) {
                $permission = $permissionById->get(
                    $assignment->permission_id
                );

                if ($permission === null) {
                    continue;
                }

                $auditRows[] = [
                    'id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'event_type' => RolePermissionAudit::EVENT_GRANTED,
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

            if (!empty($auditRows)) {
                $connection
                    ->table('role_permission_audits')
                    ->insert($auditRows);
            }

            return count($insertedAssignments);
        });
    }

    private function validatePermissionCodes(array $permissionCodes): void
    {
        if (empty($permissionCodes) || count($permissionCodes) > 100) {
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
                    'permissions' => ['One or more permission codes are invalid.'],
                ]);
            }
        }
    }
}
