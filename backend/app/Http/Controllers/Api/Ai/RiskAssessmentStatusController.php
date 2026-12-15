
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
         * 1. Resolve tenant and analysis identifiers.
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
         * 2. Retrieve the analysis within the current tenant.
         *
         * Tenant RLS and tenant middleware provide the
         * security boundary.
         */

        $analysis = AiRiskAnalysis::query()
            ->where('id', $analysisId)
            ->where('tenant_id', $tenantId)
            ->first();

        if (!$analysis) {
            return response()->json([
                'success' => false,
                'message' => 'Analysis not found.',
            ], 404);
        }

        /*
         * 3. Return status and expose the result only
         * after successful completion.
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
         * 4. Prevent caching of analysis information.
         */

        return response()
            ->json([
                'success' => true,
                'data' => $data,
            ])
            ->header('Cache-Control', 'no-store, private')
            ->header('Pragma', 'no-cache');
    }
}
