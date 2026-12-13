
<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Rbac\AssignTenantRole;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TenantRoleController extends Controller
{
    /**
     * Assign a tenant role to a membership.
     */
    public function store(
        Request $request,
        string $tenant_id,
        string $membership_id,
        AssignTenantRole $assignTenantRole
    ): JsonResponse {

        /*
         * 1. Validate route UUIDs.
         */

        abort_unless(
            Str::isUuid($tenant_id),
            404,
            'Invalid tenant identifier.'
        );

        abort_unless(
            Str::isUuid($membership_id),
            404,
            'Invalid membership identifier.'
        );


        /*
         * 2. Resolve trusted tenant context.
         *
         * This value must be established by
         * EstablishTenantContext middleware.
         */

        $trustedTenantId =
            $request->attributes->get('tenant_id');

        abort_unless(
            is_string($trustedTenantId) &&
            Str::isUuid($trustedTenantId) &&
            hash_equals(
                strtolower($trustedTenantId),
                strtolower($tenant_id)
            ),
            403,
            'Tenant context mismatch.'
        );


        /*
         * 3. Resolve actor membership context.
         */

        $actorMembershipId =
            $request->attributes->get(
                'tenant_membership_id'
            );

        abort_unless(
            is_string($actorMembershipId) &&
            Str::isUuid($actorMembershipId),
            403,
            'Invalid actor membership context.'
        );


        /*
         * 4. Validate requested role.
         */

        $validated = $request->validate([
            'role_code' => [
                'required',
                'string',
                'min:2',
                'max:50',
                'regex:/\A[A-Z][A-Z0-9_]{1,49}\z/',
                'not_in:OWNER',
            ],
        ]);


        /*
         * 5. Execute controlled role assignment.
         *
         * The PostgreSQL SECURITY DEFINER function
         * performs authorization and database updates.
         */

        $result = $assignTenantRole->assign(
            tenantId: strtolower($trustedTenantId),
            actorMembershipId: strtolower($actorMembershipId),
            targetMembershipId: strtolower($membership_id),
            targetRoleCode: $validated['role_code']
        );


        /*
         * 6. Return API response.
         */

        return response()->json([
            'message' => 'Tenant role assigned successfully.',
            'data' => $result,
        ], 200);
    }
}
