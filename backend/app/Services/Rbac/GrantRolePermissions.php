
<?php

namespace App\Services\Rbac;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class GrantRolePermissions
{
    /**
     * Grant permissions to a role within a tenant.
     *
     * @return int Number of newly granted permissions
     */
    public function grant(
        string $tenantId,
        string $actorRoleCode,
        string $targetRoleId,
        array $permissionCodes
    ): int {
        $permissionCodes = array_values(array_unique($permissionCodes));

        $this->validatePermissionCodes($permissionCodes);

        return DB::transaction(function () use (
            $tenantId,
            $actorRoleCode,
            $targetRoleId,
            $permissionCodes
        ) {
            /*
             * Serialize RBAC changes within this tenant.
             * Grant and revoke services must use the same lock.
             */
            DB::select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                [$tenantId]
            );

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
             * 2. Load actor permissions.
             */
            $actorPermissions = DB::table('role_permissions')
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
             * 3. Verify permission-management authority.
             */
            abort_unless(
                in_array('role.assign_permissions', $actorPermissions, true),
                403
            );

            /*
             * 4. Lock target role.
             */
            $targetRole = DB::table('tenant_roles')
                ->where('tenant_id', $tenantId)
                ->where('id', $targetRoleId)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            abort_unless($targetRole, 404);

            /*
             * 5. Protect OWNER role.
             *
             * Actual tenant ownership is not yet modeled.
             * Therefore OWNER permissions cannot be changed
             * through this service.
             */
            if ($targetRole->role_code === 'OWNER') {
                abort(403, 'The OWNER role cannot be modified.');
            }

            /*
             * 6. Resolve requested permissions.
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

            /*
             * 7. Prevent privilege escalation.
             *
             * Actor can grant only permissions it already has.
             */
            foreach ($permissionCodes as $permissionCode) {
                if (! in_array($permissionCode, $actorPermissions, true)) {
                    abort(
                        403,
                        'You cannot grant a permission you do not possess.'
                    );
                }
            }

            /*
             * 8. Insert missing assignments.
             */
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

            return DB::table('role_permissions')
                ->insertOrIgnore($rows);
        });
    }

    /**
     * Validate permission code format.
     */
    private function validatePermissionCodes(array $permissionCodes): void
    {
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
    }
}
