
<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TenantContextController extends Controller
{
    /**
     * Return the authenticated user's current tenant context.
     */
    public function show(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('tenant_id');

        $membershipId = $request->attributes->get(
            'tenant_membership_id'
        );

        $role = $request->attributes->get('tenant_role');

        if (!$tenantId || !$membershipId || !$role) {
            return response()->json([
                'message' => 'Tenant context is unavailable.',
            ], 403);
        }

        return response()->json([
            'data' => [
                'tenant_id' => $tenantId,
                'membership_id' => $membershipId,
                'role' => $role,
            ],
        ]);
    }
}
