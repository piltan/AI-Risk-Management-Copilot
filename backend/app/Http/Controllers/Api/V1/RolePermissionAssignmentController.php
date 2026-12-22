
<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Rbac\RolePermissionAssignmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class RolePermissionAssignmentController extends Controller
{
    public function __construct(
        private readonly RolePermissionAssignmentService $assignmentService
    ) {
    }

    /**
     * Display the permission assignment catalog for a role.
     */
    public function index(
        Request $request,
        string $tenant_id,
        string $role_id
    ): JsonResponse {
        $tenantId = $request->attributes->get('tenant_id');

        abort_unless(
            is_string($tenantId) &&
            Str::isUuid($tenantId) &&
            hash_equals(
                strtolower($tenantId),
                strtolower($tenant_id)
            ),
            403,
            'Tenant context mismatch.'
        );

        $userId = $request->user()?->getAuthIdentifier();

        abort_unless(
            is_string($userId) && Str::isUuid($userId),
            403,
            'Authenticated user identifier is invalid.'
        );

        $actorRoleCode = $request->attributes->get('tenant_role');

        abort_unless(
            is_string($actorRoleCode) &&
            preg_match('/\A[A-Z][A-Z0-9_]{1,49}\z/', $actorRoleCode) === 1,
            403,
            'Valid tenant role is required.'
        );

        $result = $this->assignmentService->catalog(
            tenantId: strtolower($tenantId),
            userId: strtolower($userId),
            actorRoleCode: $actorRoleCode,
            targetRoleId: $role_id,
            filters: $request->only([
                'module',
                'search',
            ])
        );

        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
    }
}
