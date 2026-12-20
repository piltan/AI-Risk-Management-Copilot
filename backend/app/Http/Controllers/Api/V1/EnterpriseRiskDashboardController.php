
<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Risk;
use App\Services\Risks\EnterpriseRiskDashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EnterpriseRiskDashboardController extends Controller
{
    public function __construct(
        private readonly EnterpriseRiskDashboardService $dashboardService
    ) {
    }

    /**
     * Return the enterprise risk dashboard.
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
            'status' => [
                'nullable',
                'string',
                Rule::in([
                    Risk::STATUS_DRAFT,
                    Risk::STATUS_OPEN,
                    Risk::STATUS_UNDER_TREATMENT,
                    Risk::STATUS_ACCEPTED,
                    Risk::STATUS_CLOSED,
                    Risk::STATUS_ARCHIVED,
                ]),
            ],
            'category_code' => [
                'nullable',
                'string',
                'max:100',
            ],
            'source' => [
                'nullable',
                'string',
                'max:100',
            ],
            'owner_user_id' => [
                'nullable',
                'uuid',
            ],
            'search' => [
                'nullable',
                'string',
                'max:255',
            ],
        ]);

        $userId = (string) $request->user()->getAuthIdentifier();

        $dashboard = $this->dashboardService->dashboard(
            $tenant_id,
            $userId,
            $validated
        );

        return response()->json([
            'success' => true,
            'data' => $dashboard,
        ]);
    }
}
