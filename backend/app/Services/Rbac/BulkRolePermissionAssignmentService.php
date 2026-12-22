
<?php

namespace App\Services\Rbac;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BulkRolePermissionAssignmentService
{
    public function __construct(
        private readonly GrantRolePermissions $grantRolePermissions,
        private readonly RevokeRolePermissions $revokeRolePermissions
    ) {
    }

    /**
     * Apply multiple permission grants and revocations.
     *
     * The underlying grant and revoke services each maintain
     * their own transaction and audit records.
     */
    public function apply(
        string $tenantId,
        string $actorRoleCode,
        string $targetRoleId,
        array $grantCodes,
        array $revokeCodes,
        ?string $actorUserId = null,
        string $source = 'API'
    ): array {
        if (!Str::isUuid($tenantId) || !Str::isUuid($targetRoleId)) {
            throw ValidationException::withMessages([
                'role_id' => 'Invalid tenant or role identifier.',
            ]);
        }

        if ($actorUserId !== null && !Str::isUuid($actorUserId)) {
            throw ValidationException::withMessages([
                'actor_user_id' => 'Invalid actor identifier.',
            ]);
        }

        $grantCodes = $this->normalizeCodes($grantCodes, 'grant');
        $revokeCodes = $this->normalizeCodes($revokeCodes, 'revoke');

        $overlap = array_values(array_intersect(
            $grantCodes,
            $revokeCodes
        ));

        if ($overlap !== []) {
            throw ValidationException::withMessages([
                'permissions' => [
                    'A permission cannot be granted and revoked in the same request.',
                ],
            ]);
        }

        if ($grantCodes === [] && $revokeCodes === []) {
            throw ValidationException::withMessages([
                'permissions' => 'At least one permission change is required.',
            ]);
        }

        return DB::transaction(function () use (
            $tenantId,
            $actorRoleCode,
            $targetRoleId,
            $grantCodes,
            $revokeCodes,
            $actorUserId,
            $source
        ): array {
            DB::select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                [$tenantId]
            );

            $granted = 0;
            $revoked = 0;

            if ($grantCodes !== []) {
                $granted = $this->grantRolePermissions->grant(
                    tenantId: $tenantId,
                    actorRoleCode: $actorRoleCode,
                    targetRoleId: $targetRoleId,
                    permissionCodes: $grantCodes,
                    actorUserId: $actorUserId,
                    source: $source
                );
            }

            if ($revokeCodes !== []) {
                $revoked = $this->revokeRolePermissions->revoke(
                    tenantId: $tenantId,
                    actorRoleCode: $actorRoleCode,
                    targetRoleId: $targetRoleId,
                    permissionCodes: $revokeCodes,
                    actorUserId: $actorUserId,
                    source: $source
                );
            }

            return [
                'granted_count' => $granted,
                'revoked_count' => $revoked,
                'total_changes' => $granted + $revoked,
            ];
        }, 3);
    }

    /**
     * Normalize and validate permission codes.
     */
    private function normalizeCodes(
        array $codes,
        string $field
    ): array {
        $normalized = [];

        foreach ($codes as $code) {
            if (
                !is_string($code) ||
                preg_match(
                    '/\A[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+\z/',
                    $code
                ) !== 1
            ) {
                throw ValidationException::withMessages([
                    $field => 'Invalid permission code.',
                ]);
            }

            if (in_array($code, $normalized, true)) {
                throw ValidationException::withMessages([
                    $field => 'Duplicate permission codes are not allowed.',
                ]);
            }

            $normalized[] = $code;
        }

        return $normalized;
    }
}
