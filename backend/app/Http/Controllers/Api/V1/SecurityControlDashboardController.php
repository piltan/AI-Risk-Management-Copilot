
<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SecurityControl;
use App\Services\SecurityControls\SecurityControlDashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SecurityControlDashboardController extends Controller
{
    public function __construct(
        private readonly SecurityControlDashboardService $dashboardService
    ) {
    }

    /**
     * Display organization-wide controls dashboard.
     */
    public function __invoke(
        Request $request,
        string $tenant_id
    ): JsonResponse {
        $validated = $request->validate([
            'date_from' => [
                'nullable',
                'date',
            ],
            'date_to' => [
                'nullable',
                'date',
                'after_or_equal:date_from',
            ],
            'control_domain' => [
                'nullable',
                'string',
                'max:100',
            ],
            'control_type' => [
                'nullable',
                'string',
                Rule::in(SecurityControl::TYPES),
            ],
            'implementation_status' => [
                'nullable',
                'string',
                Rule::in(SecurityControl::IMPLEMENTATION_STATUSES),
            ],
            'effectiveness' => [
                'nullable',
                'string',
                Rule::in(SecurityControl::EFFECTIVENESS_LEVELS),
            ],
            'owner_user_id' => [
                'nullable',
                'uuid',
            ],
        ]);

        $dashboard = $this->dashboardService->dashboard(
            $tenant_id,
            (string) $request->user()->getAuthIdentifier(),
            $validated
        );

        return response()->json([
            'success' => true,
            'data' => $dashboard,
        ]);
    }
}
