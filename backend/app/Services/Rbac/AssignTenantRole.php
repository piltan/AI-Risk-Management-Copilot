
<?php

namespace App\Services\Rbac;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AssignTenantRole
{
    /**
     * Assign a role to an active tenant member.
     *
     * @return array
     */
    public function assign(
        string $tenantId,
        string $actorMembershipId,
        string $targetMembershipId,
        string $targetRoleCode
    ): array {

        if (
            ! preg_match(
                '/^[A-Z][A-Z0-9_]{1,49}$/',
                $targetRoleCode
            )
        ) {
            throw ValidationException::withMessages([
                'role_code' => ['Invalid role code.'],
            ]);
        }

        return DB::transaction(function () use (
            $tenantId,
            $actorMembershipId,
            $targetMembershipId,
            $targetRoleCode
        ) {

            /*
             * 1. Serialize membership and RBAC changes
             * within this tenant.
             */
            DB::select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                [$tenantId]
            );

            /*
             * 2. Lock and validate actor membership.
             */
            $actorMembership = DB::table('tenant_user_memberships')
                ->where('tenant_id', $tenantId)
                ->where('id', $actorMembershipId)
                ->where('status', 'ACTIVE')
                ->where(function ($query) {
                    $query->whereNull('expires_at')
                        ->orWhere('expires_at', '>', now());
                })
                ->lockForUpdate()
                ->first();

            abort_unless($actorMembership, 403);

            /*
             * 3. Validate actor account.
             */
            $actorIsActive = DB::table('users')
                ->where('id', $actorMembership->user_id)
                ->where('is_active', true)
                ->exists();

            abort_unless($actorIsActive, 403);

            /*
             * 4. Resolve actor role.
             */
            $actorRole = DB::table('tenant_roles')
                ->where('tenant_id', $tenantId)
                ->where('role_code', $actorMembership->role_code)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            abort_unless($actorRole, 403);

            /*
             * 5. Load actor permissions.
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
             * 6. Require user management permission.
             */
            abort_unless(
                in_array('user.manage', $actorPermissions, true),
                403
            );

            /*
             * 7. Protect OWNER assignment.
             *
             * Actual tenant ownership has not yet been modeled.
             * OWNER cannot be assigned through this service.
             */
            if ($targetRoleCode === 'OWNER') {
                abort(
                    403,
                    'The OWNER role cannot be assigned through ordinary membership management.'
                );
            }

            /*
             * 8. Lock target role.
             */
            $targetRole = DB::table('tenant_roles')
                ->where('tenant_id', $tenantId)
                ->where('role_code', $targetRoleCode)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            abort_unless($targetRole, 404);

            /*
             * 9. Lock target membership.
             */
            $targetMembership = DB::table('tenant_user_memberships')
                ->where('tenant_id', $tenantId)
                ->where('id', $targetMembershipId)
                ->where('status', 'ACTIVE')
                ->where(function ($query) {
                    $query->whereNull('expires_at')
                        ->orWhere('expires_at', '>', now());
                })
                ->lockForUpdate()
                ->first();

            abort_unless($targetMembership, 404);

            /*
             * 10. Validate target account.
             */
            $targetIsActive = DB::table('users')
                ->where('id', $targetMembership->user_id)
                ->where('is_active', true)
                ->exists();

            abort_unless($targetIsActive, 422);

            /*
             * 11. Prevent self-role escalation.
             */
            if ($actorMembership->id === $targetMembership->id) {
                abort(
                    403,
                    'You cannot change your own tenant role.'
                );
            }

            /*
             * 12. Load permissions of target role.
             */
            $targetPermissions = DB::table('role_permissions')
                ->join(
                    'permissions',
                    'permissions.id',
                    '=',
                    'role_permissions.permission_id'
                )
                ->where('role_permissions.tenant_id', $tenantId)
                ->where('role_permissions.role_id', $targetRole->id)
                ->pluck('permissions.code')
                ->all();

            /*
             * 13. Prevent privilege escalation.
             *
             * Actor cannot assign a role containing permissions
             * that the actor does not possess.
             */
            $unauthorizedPermissions = array_diff(
                $targetPermissions,
                $actorPermissions
            );

            if (! empty($unauthorizedPermissions)) {
                abort(
                    403,
                    'You cannot assign a role with permissions beyond your own access level.'
                );
            }

            /*
             * 14. Update membership role.
             */
            DB::table('tenant_user_memberships')
                ->where('tenant_id', $tenantId)
                ->where('id', $targetMembershipId)
                ->update([
                    'role_code' => $targetRole->role_code,
                    'updated_at' => now(),
                ]);

            return [
                'membership_id' => $targetMembership->id,
                'user_id' => $targetMembership->user_id,
                'previous_role_code' => $targetMembership->role_code,
                'new_role_code' => $targetRole->role_code,
            ];
        });
    }
}
