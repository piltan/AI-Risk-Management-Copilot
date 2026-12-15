
<?php

namespace App\Http\Controllers\Api\Ai;

use App\Http\Controllers\Controller;
use App\Models\AiRiskAnalysis;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class RiskAssessmentStatusController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        /*
         * 1. Resolve authenticated user.
         */

        $user = $request->user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        /*
         * 2. Resolve and validate identifiers.
         */

        $tenantId = $request->route('tenant_id');
        $analysisId = $request->route('analysis_id');

        if (
            !is_string($tenantId) ||
            !Str::isUuid($tenantId) ||
            !is_string($analysisId) ||
            !Str::isUuid($analysisId)
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid request identifier.',
            ], 400);
        }

        /*
         * 3. Retrieve only the authenticated user's analysis
         * within the current tenant.
         *
         * Tenant RLS remains an additional security boundary.
         */

        $analysis = AiRiskAnalysis::query()
            ->where('id', $analysisId)
            ->where('tenant_id', $tenantId)
            ->where(
                'requested_by',
                $user->getAuthIdentifier()
            )
            ->first();

        if (!$analysis) {
            return response()->json([
                'success' => false,
                'message' => 'Analysis not found.',
            ], 404);
        }

        /*
         * 4. Validate analysis status.
         */

        $allowedStatuses = [
            'queued',
            'processing',
            'completed',
            'failed',
        ];

        if (!in_array($analysis->status, $allowedStatuses, true)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid analysis status.',
            ], 500);
        }

        /*
         * 5. Build response.
         */

        $data = [
            'id' => $analysis->id,
            'status' => $analysis->status,
        ];

        if ($analysis->status === 'completed') {
            $data['result'] = $analysis->result;
        }

        if ($analysis->status === 'failed') {
            $data['error'] = [
                'code' => $analysis->error_code
                    ?: 'AI_ANALYSIS_FAILED',
                'message' => 'Risk analysis could not be completed.',
            ];
        }

        /*
         * 6. Return response without caching.
         */

        return response()->json([
            'success' => true,
            'data' => $data,
        ])
            ->header('Cache-Control', 'no-store, private')
            ->header('Pragma', 'no-cache');
    }
}
