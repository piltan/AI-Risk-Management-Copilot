
<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Rbac\AssignTenantRole;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class TenantRoleController extends Controller
{
    /**
     * Assign a role to a tenant member.
     */
    public function store(
        Request $request,
        string $tenant_id,
        string $membership_id,
        AssignTenantRole $assignTenantRole
    ): JsonResponse {
        /*
         * 1. Resolve trusted tenant context.
         */
        $trustedTenantId = $request->attributes->get(
            'tenant_id'
        );

        abort_unless(
            is_string($trustedTenantId) &&
            $trustedTenantId !== '' &&
            strcasecmp($trustedTenantId, $tenant_id) === 0,
            403,
            'Tenant context mismatch.'
        );

        /*
         * 2. Resolve authenticated actor membership.
         */
        $actorMembershipId = $request->attributes->get(
            'tenant_membership_id'
        );

        abort_unless(
            is_string($actorMembershipId) &&
            Str::isUuid($actorMembershipId),
            403,
            'Valid actor membership is required.'
        );

        /*
         * 3. Validate target membership identifier.
         */
        abort_unless(
            Str::isUuid($membership_id),
            404,
            'Tenant membership not found.'
        );

        /*
         * 4. Validate requested role code.
         */
        $validated = $request->validate([
            'role_code' => [
                'required',
                'string',
                'min:2',
                'max:50',
                'regex:/\A[A-Z][A-Z0-9_]{1,49}\z/',
            ],
        ]);

        /*
         * 5. Execute role assignment.
         *
         * The service is responsible for:
         * - Validating actor membership.
         * - Validating target membership.
         * - Validating target role.
         * - Enforcing authorization rules.
         * - Performing the controlled database operation.
         */
        $result = $assignTenantRole->assign(
            tenantId: $trustedTenantId,
            actorMembershipId: $actorMembershipId,
            targetMembershipId: $membership_id,
            targetRoleCode: $validated['role_code']
        );

        /*
         * 6. Return result.
         */
        return response()->json([
            'message' => 'Tenant role assigned successfully.',
            'data' => $result,
        ]);
    }
}
