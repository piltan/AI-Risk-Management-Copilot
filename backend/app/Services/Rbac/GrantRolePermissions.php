
<?php

namespace App\Services\Rbac;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GrantRolePermissions
{
    /**
     * Grant permissions to a role within the same tenant.
     *
     * This operation is additive:
     * existing permissions are never removed.
     */
    public function grant(
        string $tenantId,
        string $actorRoleCode,
        string $targetRoleId,
        array $permissionCodes
    ): int {

        if (empty($permissionCodes)) {
            throw ValidationException::withMessages([
                'permissions' => 'At least one permission is required.',
            ]);
        }

        foreach ($permissionCodes as $code) {
            if (
                !is_string($code) ||
                preg_match(
                    '/^[a-z][a-z0-9]*(\.[a-z][a-z0-9_]*)+$/',
                    $code
                ) !== 1
            ) {
                throw ValidationException::withMessages([
                    'permissions' => 'Invalid permission code.',
                ]);
            }
        }

        $permissionCodes = array_values(
            array_unique($permissionCodes)
        );

        return DB::transaction(function () use (
            $tenantId,
            $actorRoleCode,
            $targetRoleId,
            $permissionCodes
        ) {

            /*
             * Step 1:
             * Lock and validate the actor's role.
             */

            $actorRole = DB::table('tenant_roles')
                ->where('tenant_id', $tenantId)
                ->where('role_code', $actorRoleCode)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            abort_unless(
                $actorRole !== null,
                403,
                'The actor role is invalid or inactive.'
            );

            /*
             * Step 2:
             * Load permissions currently assigned to the actor.
             */

            $actorPermissions = DB::table('role_permissions as assignments')
                ->join(
                    'permissions',
                    'permissions.id',
                    '=',
                    'assignments.permission_id'
                )
                ->where('assignments.tenant_id', $tenantId)
                ->where('assignments.role_id', $actorRole->id)
                ->pluck('permissions.code')
                ->all();

            /*
             * Step 3:
             * Actor must be allowed to assign permissions.
             */

            abort_unless(
                in_array(
                    'role.assign_permissions',
                    $actorPermissions,
                    true
                ),
                403,
                'Permission assignment is not allowed.'
            );

            /*
             * Step 4:
             * Lock and validate target role.
             */

            $targetRole = DB::table('tenant_roles')
                ->where('tenant_id', $tenantId)
                ->where('id', $targetRoleId)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            abort_unless(
                $targetRole !== null,
                404,
                'Target role was not found.'
            );

            /*
             * Step 5:
             * Only OWNER can modify the OWNER role.
             */

            if ($targetRole->role_code === 'OWNER') {
                abort_unless(
                    $actorRoleCode === 'OWNER',
                    403,
                    'Only the organization owner can modify the OWNER role.'
                );
            }

            /*
             * Step 6:
             * Verify that all requested permissions exist.
             */

            $existingPermissions = DB::table('permissions')
                ->whereIn('code', $permissionCodes)
                ->pluck('code')
                ->all();

            abort_unless(
                count($existingPermissions) === count($permissionCodes),
                422,
                'One or more permissions do not exist.'
            );

            /*
             * Step 7:
             * Prevent privilege escalation.
             *
             * The actor cannot grant a permission
             * that the actor does not possess.
             */

            $unauthorizedPermissions = array_diff(
                $permissionCodes,
                $actorPermissions
            );

            abort_unless(
                empty($unauthorizedPermissions),
                403,
                'You cannot grant permissions you do not possess.'
            );

            /*
             * Step 8:
             * Resolve permission IDs.
             */

            $permissions = DB::table('permissions')
                ->whereIn('code', $permissionCodes)
                ->get(['id', 'code']);

            /*
             * Step 9:
             * Add only missing assignments.
             *
             * Existing assignments are preserved.
             */

            $existingIds = DB::table('role_permissions')
                ->where('tenant_id', $tenantId)
                ->where('role_id', $targetRole->id)
                ->whereIn(
                    'permission_id',
                    $permissions->pluck('id')->all()
                )
                ->pluck('permission_id')
                ->all();

            $existingIds = array_map(
                'strval',
                $existingIds
            );

            $now = now();

            $newAssignments = [];

            foreach ($permissions as $permission) {

                if (in_array(
                    (string) $permission->id,
                    $existingIds,
                    true
                )) {
                    continue;
                }

                $newAssignments[] = [
                    'id' => (string) \Illuminate\Support\Str::uuid(),
                    'tenant_id' => $tenantId,
                    'role_id' => $targetRole->id,
                    'permission_id' => $permission->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if (!empty($newAssignments)) {
                DB::table('role_permissions')
                    ->insert($newAssignments);
            }

            return count($newAssignments);
        });
    }
}
