
<?php

namespace App\Services\Rbac;

use App\Services\Tenant\TenantContextRunner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RolePermissionAssignmentPreviewService
{
    public function __construct(
        private readonly TenantContextRunner $tenantContextRunner
    ) {
    }

    public function preview(
        string $tenantId,
        string $userId,
        string $targetRoleId,
        array $grantCodes,
        array $revokeCodes
    ): array {
        if (
            !Str::isUuid($tenantId) ||
            !Str::isUuid($userId) ||
            !Str::isUuid($targetRoleId)
        ) {
            throw ValidationException::withMessages([
                'identifiers' => 'Invalid tenant, user or role identifier.',
            ]);
        }

        $grantCodes = $this->normalizeCodes($grantCodes);
        $revokeCodes = $this->normalizeCodes($revokeCodes);

        if ($grantCodes === [] && $revokeCodes === []) {
            throw ValidationException::withMessages([
                'permissions' => 'At least one permission change is required.',
            ]);
        }

        $overlap = array_values(
            array_intersect($grantCodes, $revokeCodes)
        );

        if ($overlap !== []) {
            throw ValidationException::withMessages([
                'permissions' => 'A permission cannot be granted and revoked together.',
            ]);
        }

        return $this->tenantContextRunner->run(
            $tenantId,
            $userId,
            'role.permissions.view',
            function ($membership) use (
                $tenantId,
                $targetRoleId,
                $grantCodes,
                $revokeCodes
            ): array {

                $targetRole = DB::table('tenant_roles')
                    ->where('tenant_id', $tenantId)
                    ->where('id', $targetRoleId)
                    ->first();

                if (!$targetRole) {
                    throw ValidationException::withMessages([
                        'role_id' => 'The target role does not exist in this tenant.',
                    ]);
                }

                $actorRoleId = $membership->role_id ?? null;

                if (!is_string($actorRoleId) || !Str::isUuid($actorRoleId)) {
                    throw ValidationException::withMessages([
                        'actor_role' => 'The active membership has no valid role.',
                    ]);
                }

                $actorPermissionIds = DB::table('role_permissions')
                    ->where('tenant_id', $tenantId)
                    ->where('role_id', $actorRoleId)
                    ->pluck('permission_id')
                    ->map(fn ($id) => (string) $id)
                    ->all();

                $actorHasAssignmentPermission = DB::table('permissions')
                    ->whereIn('id', $actorPermissionIds)
                    ->where('code', 'role.assign_permissions')
                    ->exists();

                $requestedCodes = array_values(array_unique(array_merge(
                    $grantCodes,
                    $revokeCodes
                )));

                $permissionRows = DB::table('permissions')
                    ->whereIn('code', $requestedCodes)
                    ->get(['id', 'code', 'name', 'module']);

                $permissionsByCode = $permissionRows->keyBy('code');

                $assignedIds = DB::table('role_permissions')
                    ->where('tenant_id', $tenantId)
                    ->where('role_id', $targetRoleId)
                    ->pluck('permission_id')
                    ->map(fn ($id) => (string) $id)
                    ->all();

                $assignedLookup = array_fill_keys($assignedIds, true);
                $actorPermissionLookup = array_fill_keys(
                    $actorPermissionIds,
                    true
                );

                $toGrant = [];
                $toRevoke = [];
                $unchanged = [];
                $blocked = [];
                $unknown = [];

                foreach ($requestedCodes as $code) {
                    $permission = $permissionsByCode->get($code);

                    if (!$permission) {
                        $unknown[] = [
                            'code' => $code,
                            'reason' => 'PERMISSION_NOT_FOUND',
                        ];
                        continue;
                    }

                    $permissionId = (string) $permission->id;
                    $isAssigned = isset($assignedLookup[$permissionId]);
                    $isRequestedForGrant = in_array(
                        $code,
                        $grantCodes,
                        true
                    );

                    $isRequestedForRevoke = in_array(
                        $code,
                        $revokeCodes,
                        true
                    );

                    $canManagePermission =
                        $actorHasAssignmentPermission &&
                        isset($actorPermissionLookup[$permissionId]);

                    $item = [
                        'id' => $permissionId,
                        'code' => $permission->code,
                        'name' => $permission->name,
                        'module' => $permission->module,
                        'currently_assigned' => $isAssigned,
                    ];

                    if ($isRequestedForGrant) {
                        if ($isAssigned) {
                            $unchanged[] = array_merge($item, [
                                'requested_action' => 'GRANT',
                                'reason' => 'ALREADY_ASSIGNED',
                            ]);
                            continue;
                        }

                        if (!$canManagePermission) {
                            $blocked[] = array_merge($item, [
                                'requested_action' => 'GRANT',
                                'reason' => 'ACTOR_CANNOT_GRANT_PERMISSION',
                            ]);
                            continue;
                        }

                        $toGrant[] = $item;
                        continue;
                    }

                    if ($isRequestedForRevoke) {
                        if (!$isAssigned) {
                            $unchanged[] = array_merge($item, [
                                'requested_action' => 'REVOKE',
                                'reason' => 'NOT_CURRENTLY_ASSIGNED',
                            ]);
                            continue;
                        }

                        if (!$canManagePermission) {
                            $blocked[] = array_merge($item, [
                                'requested_action' => 'REVOKE',
                                'reason' => 'ACTOR_CANNOT_REVOKE_PERMISSION',
                            ]);
                            continue;
                        }

                        $toRevoke[] = $item;
                    }
                }

                return [
                    'role' => [
                        'id' => $targetRole->id,
                        'code' => $targetRole->code ?? null,
                        'name' => $targetRole->name ?? null,
                    ],
                    'preview' => [
                        'grant' => $toGrant,
                        'revoke' => $toRevoke,
                        'unchanged' => $unchanged,
                        'blocked' => $blocked,
                        'unknown' => $unknown,
                    ],
                    'summary' => [
                        'requested_grants' => count($grantCodes),
                        'requested_revocations' => count($revokeCodes),
                        'will_grant' => count($toGrant),
                        'will_revoke' => count($toRevoke),
                        'unchanged' => count($unchanged),
                        'blocked' => count($blocked),
                        'unknown' => count($unknown),
                        'applicable_changes' =>
                            count($toGrant) + count($toRevoke),
                    ],
                    'can_apply' =>
                        $blocked === [] &&
                        $unknown === [] &&
                        (count($toGrant) + count($toRevoke)) > 0,
                    'generated_at' => now()->toISOString(),
                ];
            }
        );
    }

    private function normalizeCodes(array $codes): array
    {
        $normalized = [];

        foreach ($codes as $code) {
            if (
                !is_string($code) ||
                strlen($code) > 100 ||
                !preg_match(
                    '/^[a-z][a-z0-9]*(\.[a-z][a-z0-9_]*)+$/',
                    $code
                )
            ) {
                throw ValidationException::withMessages([
                    'permissions' => 'One or more permission codes are invalid.',
                ]);
            }

            $normalized[] = $code;
        }

        return array_values(array_unique($normalized));
    }
}
