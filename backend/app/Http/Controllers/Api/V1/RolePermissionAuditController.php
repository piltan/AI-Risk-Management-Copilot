
<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Rbac\RolePermissionAuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RolePermissionAuditController extends Controller
{
    public function __construct(
        private readonly RolePermissionAuditService $auditService
    ) {
    }

    /**
     * List role permission audit events and their state transitions.
     */
    public function index(
        Request $request,
        string $tenant_id
    ): JsonResponse {
        $userId = $request->user()?->getAuthIdentifier();

        abort_unless(
            is_string($userId),
            401,
            'Authentication is required.'
        );

        $result = $this->auditService->index(
            $tenant_id,
            $userId,
            $request->only([
                'target_role_id',
                'actor_user_id',
                'permission_code',
                'event_type',
                'source',
                'date_from',
                'date_to',
                'search',
                'per_page',
                'page',
            ])
        );

        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
    }
}
