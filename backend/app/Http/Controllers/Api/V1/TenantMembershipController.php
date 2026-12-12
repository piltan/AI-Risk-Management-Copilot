
<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Tenancy\RevokeTenantMembership;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TenantMembershipController extends Controller
{
    /**
     * Revoke a tenant membership.
     */
    public function destroy(
        Request $request,
        string $tenant_id,
        string $membership_id,
        RevokeTenantMembership $revokeTenantMembership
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
         * 3. Execute membership revocation.
         */
        $result = $revokeTenantMembership->revoke(
            tenantId: $trustedTenantId,
            actorMembershipId: $actorMembershipId,
            targetMembershipId: $membership_id
        );

        /*
         * 4. Return result.
         */
        return response()->json([
            'message' => 'Tenant membership revoked successfully.',
            'data' => $result,
        ]);
    }
}
