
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
     * @return int Number of newly granted permissions.
     */
    public function grant(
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
            array_unique($permissionCodes, SORT_STRING)
        );

        /*
         * 2. Use the default application connection.
         *
         * This must be the same connection used by
         * EstablishTenantContext.
         */

        $connection = DB::connection();

        return $connection->transaction(
            function () use (
                $connection,
                $tenantId,
                $actorRoleCode,
                $targetRoleId,
                $permissionCodes
            ): int {

                /*
                 * 3. Serialize RBAC changes within this tenant.
                 *
                 * Grant and revoke services must use
                 * the same advisory lock.
                 */

                $connection->select(
                    'SELECT pg_advisory_xact_lock(
                        hashtextextended(?, 0)
                    )',
                    [$tenantId]
                );

                /*
                 * 4. Lock and validate actor role.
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
                 * 5. Load actor permissions.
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
                 * 6. Verify permission-management authority.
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
                 * 7. Lock target role.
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
                 * 8. Protect OWNER role.
                 *
                 * Tenant ownership is not yet modeled
                 * independently from the OWNER role.
                 *
                 * Therefore OWNER assignments cannot
                 * be modified through this service.
                 */

                if ($targetRole->role_code === 'OWNER') {
                    abort(
                        403,
                        'The OWNER role cannot be modified.'
                    );
                }

                /*
                 * 9. Resolve requested permissions
                 * from the global permission catalog.
                 */

                $permissions = $connection
                    ->table('permissions')
                    ->whereIn('code', $permissionCodes)
                    ->get([
                        'id',
                        'code',
                    ]);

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
                 * 10. Prevent privilege escalation.
                 *
                 * The actor can grant only permissions
                 * that are already assigned to its role.
                 */

                foreach ($permissionCodes as $permissionCode) {

                    if (
                        !in_array(
                            $permissionCode,
                            $actorPermissions,
                            true
                        )
                    ) {
                        abort(
                            403,
                            'You cannot grant a permission you do not possess.'
                        );
                    }
                }

                /*
                 * 11. Prepare missing assignments.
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

                /*
                 * 12. Insert assignments.
                 *
                 * Existing assignments are ignored
                 * using the database unique constraint.
                 */

                return $connection
                    ->table('role_permissions')
                    ->insertOrIgnore($rows);
            }
        );
    }

    /**
     * Validate permission code format.
     */
    private function validatePermissionCodes(
        array $permissionCodes
    ): void {

        if (empty($permissionCodes)) {
            throw ValidationException::withMessages([
                'permissions' => [
                    'At least one permission must be provided.',
                ],
            ]);
        }

        if (count($permissionCodes) > 100) {
            throw ValidationException::withMessages([
                'permissions' => [
                    'A maximum of 100 permissions is allowed.',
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
