
<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Rbac\RolePermissionAuditDashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RolePermissionAuditDashboardController extends Controller
{
    public function __construct(
        private readonly RolePermissionAuditDashboardService $dashboardService
    ) {
    }

    /**
     * Display role permission audit analytics.
     */
    public function __invoke(
        Request $request,
        string $tenant_id
    ): JsonResponse {
        $userId = $request->user()?->getAuthIdentifier();

        abort_unless(
            is_string($userId),
            401,
            'Authentication is required.'
        );

        $result = $this->dashboardService->dashboard(
            $tenant_id,
            $userId,
            $request->only([
                'date_from',
                'date_to',
            ])
        );

        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
    }
}
