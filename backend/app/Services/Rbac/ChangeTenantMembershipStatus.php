
<?php

namespace App\Services\Rbac;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class ChangeTenantMembershipStatus
{
    /**
     * Suspend or revoke a tenant membership.
     *
     * @return array<string, mixed>
     */
    public function change(
        string $tenantId,
        string $actorMembershipId,
        string $targetMembershipId,
        string $action
    ): array {
        /*
         * 1. Validate UUID inputs.
         */
        foreach ([
            $tenantId,
            $actorMembershipId,
            $targetMembershipId,
        ] as $uuid) {
            if (! Str::isUuid($uuid)) {
                throw new InvalidArgumentException(
                    'Invalid UUID supplied for membership status change.'
                );
            }
        }

        /*
         * 2. Validate supported actions.
         */
        $action = strtoupper(trim($action));

        if (! in_array($action, ['SUSPEND', 'REVOKE'], true)) {
            throw new InvalidArgumentException(
                'Unsupported membership status action.'
            );
        }

        /*
         * 3. Execute the controlled database operation.
         */
        $connection = DB::connection();

        return $connection->transaction(function () use (
            $connection,
            $tenantId,
            $actorMembershipId,
            $targetMembershipId,
            $action
        ): array {
            $row = $connection->selectOne(
                <<<'SQL'
                    SELECT public.aprm_manage_tenant_membership(
                        ?::uuid,
                        ?::uuid,
                        ?::uuid,
                        NULL::uuid,
                        ?::text,
                        NULL::text,
                        NULL::timestamptz
                    ) AS result
                SQL,
                [
                    $tenantId,
                    $actorMembershipId,
                    $targetMembershipId,
                    $action,
                ]
            );

            if (! $row || $row->result === null) {
                throw new RuntimeException(
                    'Membership status change returned no result.'
                );
            }

            /*
             * 4. Decode PostgreSQL JSONB result.
             */
            $result = is_string($row->result)
                ? json_decode(
                    $row->result,
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                )
                : (array) $row->result;

            /*
             * 5. Validate the returned result.
             */
            $requiredKeys = [
                'membership_id',
                'user_id',
                'previous_status',
                'new_status',
                'action',
            ];

            foreach ($requiredKeys as $key) {
                if (
                    ! array_key_exists($key, $result)
                    || $result[$key] === null
                ) {
                    throw new RuntimeException(
                        "Invalid membership status result: {$key}"
                    );
                }
            }

            $expectedStatus = match ($action) {
                'SUSPEND' => 'SUSPENDED',
                'REVOKE' => 'REVOKED',
            };

            if (
                strtoupper((string) $result['action']) !== $action
                || strtoupper((string) $result['new_status']) !== $expectedStatus
            ) {
                throw new RuntimeException(
                    'Unexpected membership status transition.'
                );
            }

            if (
                ! Str::isUuid((string) $result['membership_id'])
                || ! Str::isUuid((string) $result['user_id'])
            ) {
                throw new RuntimeException(
                    'Invalid identifiers returned by membership status change.'
                );
            }

            return $result;
        });
    }
}
