
<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Rbac\AssignTenantRole;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
         * 1. Validate trusted tenant context.
         */
        $trustedTenantId = $request->attributes->get('tenant_id');

        abort_unless(
            is_string($trustedTenantId) &&
            hash_equals($trustedTenantId, $tenant_id),
            403
        );

        /*
         * 2. Get authenticated actor membership.
         */
        $actorMembershipId = $request->attributes->get(
            'tenant_membership_id'
        );

        abort_unless(
            is_string($actorMembershipId) &&
            $actorMembershipId !== '',
            403
        );

        /*
         * 3. Validate requested role code.
         */
        $validated = $request->validate([
            'role_code' => [
                'required',
                'string',
                'min:2',
                'max:50',
                'regex:/^[A-Z][A-Z0-9_]{1,49}$/',
            ],
        ]);

        /*
         * 4. Execute role assignment.
         */
        $result = $assignTenantRole->assign(
            tenantId: $trustedTenantId,
            actorMembershipId: $actorMembershipId,
            targetMembershipId: $membership_id,
            targetRoleCode: $validated['role_code']
        );

        /*
         * 5. Return result.
         */
        return response()->json([
            'message' => 'Tenant role assigned successfully.',
            'data' => $result,
        ]);
    }
}
