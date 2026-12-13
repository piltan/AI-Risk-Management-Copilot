
<?php

namespace App\Services\Rbac;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class ReopenTenantMembership
{
    /**
     * Reopen an existing tenant membership.
     *
     * Supported actions:
     * - REINVITE
     * - REACTIVATE
     */
    public function execute(
        string $tenantId,
        string $actorMembershipId,
        string $targetMembershipId,
        string $action,
        ?string $roleCode = null,
        ?string $expiresAt = null
    ): array {
        $this->validateUuid(
            $tenantId,
            'tenant_id'
        );

        $this->validateUuid(
            $actorMembershipId,
            'actor_membership_id'
        );

        $this->validateUuid(
            $targetMembershipId,
            'target_membership_id'
        );

        $action = strtoupper(trim($action));

        if (!in_array($action, ['REINVITE', 'REACTIVATE'], true)) {
            throw ValidationException::withMessages([
                'action' => 'Unsupported membership action.',
            ]);
        }

        if ($actorMembershipId === $targetMembershipId) {
            throw ValidationException::withMessages([
                'membership_id' => 'Self membership modification is not allowed.',
            ]);
        }

        if ($action === 'REINVITE') {
            $roleCode = $this->validateRoleCode($roleCode);
            $expiresAt = $this->normalizeExpiry($expiresAt);
        }

        if ($action === 'REACTIVATE') {
            if ($roleCode !== null || $expiresAt !== null) {
                throw ValidationException::withMessages([
                    'action' => 'REACTIVATE does not accept role_code or expires_at.',
                ]);
            }
        }

        return DB::connection()->transaction(function () use (
            $tenantId,
            $actorMembershipId,
            $targetMembershipId,
            $action,
            $roleCode,
            $expiresAt
        ): array {
            $row = DB::connection()->selectOne(
                <<<'SQL'
                    SELECT public.aprm_reopen_tenant_membership(
                        ?::uuid,
                        ?::uuid,
                        ?::uuid,
                        ?::text,
                        ?::text,
                        ?::timestamptz
                    ) AS result
                SQL,
                [
                    $tenantId,
                    $actorMembershipId,
                    $targetMembershipId,
                    $action,
                    $roleCode,
                    $expiresAt,
                ]
            );

            if ($row === null || !isset($row->result)) {
                throw new RuntimeException(
                    'Membership reopening function returned no result.'
                );
            }

            $result = $row->result;

            if (is_string($result)) {
                $result = json_decode(
                    $result,
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                );
            }

            if (!is_array($result)) {
                throw new RuntimeException(
                    'Invalid membership reopening response.'
                );
            }

            $requiredKeys = [
                'membership_id',
                'user_id',
                'previous_status',
                'new_status',
                'role_code',
                'action',
            ];

            foreach ($requiredKeys as $key) {
                if (!array_key_exists($key, $result)) {
                    throw new RuntimeException(
                        "Missing response field: {$key}"
                    );
                }
            }

            if (
                !is_string($result['membership_id']) ||
                !is_string($result['user_id']) ||
                !is_string($result['previous_status']) ||
                !is_string($result['new_status']) ||
                !is_string($result['role_code']) ||
                !is_string($result['action'])
            ) {
                throw new RuntimeException(
                    'Invalid membership reopening response types.'
                );
            }

            $this->validateUuid(
                $result['membership_id'],
                'membership_id'
            );

            $this->validateUuid(
                $result['user_id'],
                'user_id'
            );

            $expectedStatus = $action === 'REINVITE'
                ? 'INVITED'
                : 'ACTIVE';

            if (
                $result['new_status'] !== $expectedStatus ||
                $result['action'] !== $action
            ) {
                throw new RuntimeException(
                    'Unexpected membership reopening result.'
                );
            }

            $allowedPreviousStatuses = $action === 'REINVITE'
                ? ['REVOKED', 'INVITED']
                : ['SUSPENDED'];

            if (!in_array(
                $result['previous_status'],
                $allowedPreviousStatuses,
                true
            )) {
                throw new RuntimeException(
                    'Unexpected previous membership status.'
                );
            }

            return $result;
        });
    }

    /**
     * Validate UUID input.
     */
    private function validateUuid(
        string $value,
        string $field
    ): void {
        if (!preg_match(
            '/\A[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/i',
            $value
        )) {
            throw ValidationException::withMessages([
                $field => 'The supplied identifier must be a valid UUID.',
            ]);
        }
    }

    /**
     * Validate tenant role code.
     */
    private function validateRoleCode(?string $roleCode): string
    {
        if (
            $roleCode === null ||
            !preg_match(
                '/\A[A-Z][A-Z0-9_]{1,49}\z/',
                $roleCode
            )
        ) {
            throw ValidationException::withMessages([
                'role_code' => 'Invalid role code.',
            ]);
        }

        if ($roleCode === 'OWNER') {
            throw ValidationException::withMessages([
                'role_code' => 'OWNER role cannot be assigned through this operation.',
            ]);
        }

        return $roleCode;
    }

    /**
     * Normalize and validate invitation expiry.
     */
    private function normalizeExpiry(?string $expiresAt): ?string
    {
        if ($expiresAt === null) {
            return null;
        }

        try {
            $expiry = new DateTimeImmutable($expiresAt);

            $now = new DateTimeImmutable(
                'now',
                new DateTimeZone('UTC')
            );
        } catch (Throwable $exception) {
            throw ValidationException::withMessages([
                'expires_at' => 'Invalid expiration date.',
            ]);
        }

        if ($expiry <= $now) {
            throw ValidationException::withMessages([
                'expires_at' => 'Expiration date must be in the future.',
            ]);
        }

        return $expiry
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s.uP');
    }
}
