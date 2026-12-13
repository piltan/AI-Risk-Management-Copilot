
<?php

namespace App\Services\Rbac;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use JsonException;
use RuntimeException;

class InviteTenantMember
{
    /**
     * Create a new tenant membership invitation.
     *
     * The actual INSERT is performed exclusively
     * by the PostgreSQL SECURITY DEFINER function.
     */
    public function invite(
        string $tenantId,
        string $actorMembershipId,
        string $targetUserId,
        string $roleCode,
        ?string $expiresAt = null
    ): array {

        /*
         * 1. Validate UUID parameters.
         */

        if (
            ! Str::isUuid($tenantId) ||
            ! Str::isUuid($actorMembershipId) ||
            ! Str::isUuid($targetUserId)
        ) {
            throw ValidationException::withMessages([
                'membership' => [
                    'Invalid tenant, actor or target user identifier.',
                ],
            ]);
        }


        /*
         * 2. Validate role code.
         */

        if (
            preg_match(
                '/\A[A-Z][A-Z0-9_]{1,49}\z/',
                $roleCode
            ) !== 1 ||
            $roleCode === 'OWNER'
        ) {
            throw ValidationException::withMessages([
                'role_code' => [
                    'Invalid or restricted tenant role.',
                ],
            ]);
        }


        /*
         * 3. Validate expiration.
         *
         * The PostgreSQL function performs the final
         * expiration and database-side validation.
         */

        if ($expiresAt !== null) {
            try {
                $expiration = new \DateTimeImmutable($expiresAt);
            } catch (\Throwable $exception) {
                throw ValidationException::withMessages([
                    'expires_at' => [
                        'Invalid invitation expiration date.',
                    ],
                ]);
            }

            if ($expiration <= new \DateTimeImmutable('now')) {
                throw ValidationException::withMessages([
                    'expires_at' => [
                        'Invitation expiration must be in the future.',
                    ],
                ]);
            }
        }


        /*
         * 4. Use the default application connection.
         *
         * It must be the same connection used by
         * EstablishTenantContext.
         */

        $connection = DB::connection();


        return $connection->transaction(
            function () use (
                $connection,
                $tenantId,
                $actorMembershipId,
                $targetUserId,
                $roleCode,
                $expiresAt
            ): array {

                /*
                 * 5. Invoke the protected PostgreSQL function.
                 *
                 * Parameters:
                 *
                 * p_tenant_id
                 * p_actor_membership_id
                 * p_target_membership_id = NULL
                 * p_target_user_id
                 * p_action = INVITE
                 * p_role_code
                 * p_expires_at
                 */

                $row = $connection->selectOne(
                    <<<'SQL'
                    SELECT public.aprm_manage_tenant_membership(
                        ?::uuid,
                        ?::uuid,
                        NULL::uuid,
                        ?::uuid,
                        ?::text,
                        ?::text,
                        ?::timestamptz
                    ) AS result
                    SQL,
                    [
                        strtolower($tenantId),
                        strtolower($actorMembershipId),
                        strtolower($targetUserId),
                        'INVITE',
                        $roleCode,
                        $expiresAt,
                    ]
                );


                /*
                 * 6. Validate database response.
                 */

                if (
                    $row === null ||
                    ! isset($row->result)
                ) {
                    throw new RuntimeException(
                        'Membership invitation returned an empty database response.'
                    );
                }


                /*
                 * 7. Decode JSONB response.
                 */

                try {
                    $data = is_array($row->result)
                        ? $row->result
                        : json_decode(
                            $row->result,
                            true,
                            512,
                            JSON_THROW_ON_ERROR
                        );
                } catch (JsonException $exception) {
                    throw new RuntimeException(
                        'Invalid JSON response from membership invitation function.',
                        0,
                        $exception
                    );
                }


                /*
                 * 8. Validate response structure.
                 */

                if (
                    ! is_array($data) ||
                    ! isset(
                        $data['membership_id'],
                        $data['user_id'],
                        $data['role_code'],
                        $data['status']
                    )
                ) {
                    throw new RuntimeException(
                        'Unexpected membership invitation response structure.'
                    );
                }


                /*
                 * 9. Validate returned values.
                 */

                if (
                    ! Str::isUuid($data['membership_id']) ||
                    ! Str::isUuid($data['user_id']) ||
                    $data['status'] !== 'INVITED'
                ) {
                    throw new RuntimeException(
                        'Invalid membership invitation result.'
                    );
                }


                return $data;
            }
        );
    }
}
