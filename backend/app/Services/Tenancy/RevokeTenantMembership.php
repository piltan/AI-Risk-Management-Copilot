
<?php

namespace App\Services\Tenancy;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RevokeTenantMembership
{
    /**
     * Revoke an active membership from a tenant.
     *
     * @return array
     */
    public function revoke(
        string $tenantId,
        string $actorMembershipId,
        string $targetMembershipId
    ): array {

        return DB::transaction(function () use (
            $tenantId,
            $actorMembershipId,
            $targetMembershipId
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
             * 2. Lock actor membership.
             */
            $actor = DB::table('tenant_user_memberships')
                ->where('tenant_id', $tenantId)
                ->where('id', $actorMembershipId)
                ->where('status', 'ACTIVE')
                ->where(function ($query) {
                    $query->whereNull('expires_at')
                        ->orWhere('expires_at', '>', now());
                })
                ->lockForUpdate()
                ->first();

            abort_unless($actor, 403);

            /*
             * 3. Validate actor account.
             */
            $actorIsActive = DB::table('users')
                ->where('id', $actor->user_id)
                ->where('is_active', true)
                ->exists();

            abort_unless($actorIsActive, 403);

            /*
             * 4. Resolve actor role.
             */
            $actorRole = DB::table('tenant_roles')
                ->where('tenant_id', $tenantId)
                ->where('role_code', $actor->role_code)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            abort_unless($actorRole, 403);

            /*
             * 5. Check actor permissions.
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

            abort_unless(
                in_array('user.manage', $actorPermissions, true),
                403
            );

            /*
             * 6. Prevent self-revocation.
             */
            if ($actor->id === $targetMembershipId) {
                abort(
                    403,
                    'You cannot revoke your own membership through this operation.'
                );
            }

            /*
             * 7. Lock target membership.
             */
            $target = DB::table('tenant_user_memberships')
                ->where('tenant_id', $tenantId)
                ->where('id', $targetMembershipId)
                ->lockForUpdate()
                ->first();

            abort_unless($target, 404);

            if ($target->status !== 'ACTIVE') {
                throw ValidationException::withMessages([
                    'membership' => [
                        'Only active memberships can be revoked.',
                    ],
                ]);
            }

            /*
             * 8. Protect OWNER membership.
             *
             * Actual ownership must be modeled separately.
             */
            if ($target->role_code === 'OWNER') {
                abort(
                    403,
                    'OWNER membership cannot be revoked through ordinary membership management.'
                );
            }

            /*
             * 9. Validate target account.
             */
            $targetIsActive = DB::table('users')
                ->where('id', $target->user_id)
                ->where('is_active', true)
                ->exists();

            if (! $targetIsActive) {
                throw ValidationException::withMessages([
                    'membership' => [
                        'The target user account is not active.',
                    ],
                ]);
            }

            /*
             * 10. Determine whether target is an administrator.
             */
            $targetRole = DB::table('tenant_roles')
                ->where('tenant_id', $tenantId)
                ->where('role_code', $target->role_code)
                ->where('is_active', true)
                ->first();

            $targetPermissions = [];

            if ($targetRole) {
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
            }

            $targetIsAdministrator =
                in_array('user.manage', $targetPermissions, true) ||
                in_array('role.assign_permissions', $targetPermissions, true);

            /*
             * 11. Protect the last active administrator.
             */
            if ($targetIsAdministrator) {

                $otherAdministratorExists = DB::table(
                    'tenant_user_memberships as memberships'
                )
                    ->join(
                        'users',
                        'users.id',
                        '=',
                        'memberships.user_id'
                    )
                    ->join(
                        'tenant_roles',
                        function ($join) {
                            $join->on(
                                'tenant_roles.tenant_id',
                                '=',
                                'memberships.tenant_id'
                            )->on(
                                'tenant_roles.role_code',
                                '=',
                                'memberships.role_code'
                            );
                        }
                    )
                    ->join(
                        'role_permissions',
                        'role_permissions.role_id',
                        '=',
                        'tenant_roles.id'
                    )
                    ->join(
                        'permissions',
                        'permissions.id',
                        '=',
                        'role_permissions.permission_id'
                    )
                    ->where('memberships.tenant_id', $tenantId)
                    ->where('memberships.status', 'ACTIVE')
                    ->where('users.is_active', true)
                    ->where(function ($query) {
                        $query->whereNull('memberships.expires_at')
                            ->orWhere('memberships.expires_at', '>', now());
                    })
                    ->where(
                        'tenant_roles.is_active',
                        true
                    )
                    ->where(
                        'role_permissions.tenant_id',
                        $tenantId
                    )
                    ->where(
                        'permissions.code',
                        'user.manage'
                    )
                    ->where(
                        'memberships.id',
                        '<>',
                        $targetMembershipId
                    )
                    ->exists();

                abort_unless(
                    $otherAdministratorExists,
                    422,
                    'Cannot revoke the last active user administrator.'
                );
            }

            /*
             * 12. Revoke membership.
             */
            $revokedAt = now();

            DB::table('tenant_user_memberships')
                ->where('tenant_id', $tenantId)
                ->where('id', $targetMembershipId)
                ->where('status', 'ACTIVE')
                ->update([
                    'status' => 'REVOKED',
                    'revoked_at' => $revokedAt,
                    'updated_at' => $revokedAt,
                ]);

            /*
             * 13. Return operation result.
             */
            return [
                'membership_id' => $target->id,
                'user_id' => $target->user_id,
                'previous_status' => $target->status,
                'new_status' => 'REVOKED',
                'revoked_at' => $revokedAt->toISOString(),
            ];
        });
    }
}
