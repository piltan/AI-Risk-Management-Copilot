
<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\SecurityControls\SecurityControlAttentionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SecurityControlAttentionController extends Controller
{
    public function __construct(
        private readonly SecurityControlAttentionService $attentionService
    ) {
    }

    /**
     * Return paginated controls requiring management attention.
     */
    public function index(
        Request $request,
        string $tenant_id
    ): JsonResponse {
        $result = $this->attentionService->index(
            $tenant_id,
            (string) $request->user()->getAuthIdentifier(),
            $request->only([
                'control_domain',
                'control_type',
                'framework',
                'implementation_status',
                'effectiveness',
                'owner_user_id',
                'date_from',
                'date_to',
                'priority',
                'sort_by',
                'sort_direction',
                'per_page',
            ])
        );

        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
    }
}
