
<?php

namespace App\Services\Rbac;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class ActivateTenantMember
{
    /**
     * Activate an invited tenant membership.
     *
     * @return array<string, mixed>
     */
    public function activate(
        string $tenantId,
        string $actorMembershipId,
        string $targetMembershipId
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
                throw new RuntimeException(
                    'Invalid UUID supplied to membership activation.'
                );
            }
        }

        /*
         * 2. Execute the controlled database operation.
         */
        $connection = DB::connection();

        return $connection->transaction(function () use (
            $connection,
            $tenantId,
            $actorMembershipId,
            $targetMembershipId
        ): array {
            $row = $connection->selectOne(
                <<<'SQL'
                    SELECT public.aprm_manage_tenant_membership(
                        ?::uuid,
                        ?::uuid,
                        ?::uuid,
                        NULL::uuid,
                        'ACTIVATE'::text,
                        NULL::text,
                        NULL::timestamptz
                    ) AS result
                SQL,
                [
                    $tenantId,
                    $actorMembershipId,
                    $targetMembershipId,
                ]
            );

            if (! $row || $row->result === null) {
                throw new RuntimeException(
                    'Membership activation returned no result.'
                );
            }

            /*
             * 3. Decode PostgreSQL JSONB result.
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
             * 4. Validate the returned operation.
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
                        "Invalid membership activation result: {$key}"
                    );
                }
            }

            if (
                strtoupper((string) $result['action']) !== 'ACTIVATE'
                || strtoupper((string) $result['previous_status']) !== 'INVITED'
                || strtoupper((string) $result['new_status']) !== 'ACTIVE'
            ) {
                throw new RuntimeException(
                    'Unexpected membership activation state transition.'
                );
            }

            if (
                ! Str::isUuid((string) $result['membership_id'])
                || ! Str::isUuid((string) $result['user_id'])
            ) {
                throw new RuntimeException(
                    'Invalid identifiers returned by membership activation.'
                );
            }

            return $result;
        });
    }
}
