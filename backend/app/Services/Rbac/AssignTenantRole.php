
<?php

namespace App\Services\Rbac;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use JsonException;
use RuntimeException;

class AssignTenantRole
{
    /**
     * Assign a role to an active tenant member.
     *
     * The actual membership update is performed by
     * the PostgreSQL SECURITY DEFINER function.
     *
     * @return array
     */
    public function assign(
        string $tenantId,
        string $actorMembershipId,
        string $targetMembershipId,
        string $targetRoleCode
    ): array {
        /*
         * 1. Validate target role code.
         */
        if (
            preg_match(
                '/\A[A-Z][A-Z0-9_]{1,49}\z/',
                $targetRoleCode
            ) !== 1
        ) {
            throw ValidationException::withMessages([
                'role_code' => [
                    'Invalid role code.',
                ],
            ]);
        }

        /*
         * 2. Protect OWNER assignment.
         */
        if ($targetRoleCode === 'OWNER') {
            abort(
                403,
                'The OWNER role cannot be assigned through ordinary membership management.'
            );
        }

        /*
         * 3. Use the default application connection.
         *
         * Must be the same connection used by
         * EstablishTenantContext.
         */
        $connection = DB::connection();

        return $connection->transaction(
            function () use (
                $connection,
                $tenantId,
                $actorMembershipId,
                $targetMembershipId,
                $targetRoleCode
            ): array {

                /*
                 * 4. Call the protected PostgreSQL function.
                 *
                 * The function performs:
                 * - Signed tenant context validation.
                 * - Actor membership validation.
                 * - User account validation.
                 * - user.manage authorization.
                 * - Target membership validation.
                 * - Target role validation.
                 * - Privilege escalation prevention.
                 * - Last administrator protection.
                 * - Secure membership update.
                 *
                 * Direct UPDATE is intentionally prohibited here.
                 */

                $result = $connection->selectOne(
                    <<<'SQL'
                    SELECT public.aprm_assign_tenant_role(
                        ?::uuid,
                        ?::uuid,
                        ?::uuid,
                        ?::text
                    ) AS result
                    SQL,
                    [
                        $tenantId,
                        $actorMembershipId,
                        $targetMembershipId,
                        $targetRoleCode,
                    ]
                );

                /*
                 * 5. Validate database response.
                 */
                if (
                    $result === null ||
                    ! isset($result->result)
                ) {
                    throw new RuntimeException(
                        'Tenant role assignment returned an empty database response.'
                    );
                }

                /*
                 * 6. Decode PostgreSQL JSONB response.
                 */
                try {
                    $data = is_array($result->result)
                        ? $result->result
                        : json_decode(
                            $result->result,
                            true,
                            512,
                            JSON_THROW_ON_ERROR
                        );
                } catch (JsonException $exception) {
                    throw new RuntimeException(
                        'Invalid JSON response from tenant role assignment function.',
                        0,
                        $exception
                    );
                }

                /*
                 * 7. Validate response structure.
                 */
                if (
                    ! is_array($data) ||
                    ! isset(
                        $data['membership_id'],
                        $data['user_id'],
                        $data['previous_role_code'],
                        $data['new_role_code']
                    )
                ) {
                    throw new RuntimeException(
                        'Unexpected tenant role assignment response structure.'
                    );
                }

                return $data;
            }
        );
    }
}
