
<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\SecurityControls\SecurityControlDashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SecurityControlDashboardController extends Controller
{
    public function __construct(
        private readonly SecurityControlDashboardService $dashboardService
    ) {
    }

    /**
     * Display security controls dashboard.
     */
    public function __invoke(
        Request $request,
        string $tenant_id
    ): JsonResponse {
        $dashboard = $this->dashboardService->dashboard(
            $tenant_id,
            (string) $request->user()->getAuthIdentifier()
        );

        return response()->json([
            'success' => true,
            'data' => $dashboard,
        ]);
    }
}
