
<?php

namespace App\Http\Controllers\Api\Ai;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessRiskAssessment;
use App\Models\AiRiskAnalysis;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class RiskAssessmentController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        /*
         * 1. Normalize user input.
         */

        $request->merge([
            'description' => is_string($request->input('description'))
                ? trim($request->input('description'))
                : $request->input('description'),

            'context' => is_string($request->input('context'))
                ? trim($request->input('context'))
                : $request->input('context'),
        ]);

        /*
         * 2. Validate incoming request.
         */

        $validated = $request->validate([
            'description' => [
                'required',
                'string',
                'min:10',
                'max:10000',
            ],

            'context' => [
                'nullable',
                'string',
                'max:10000',
            ],

            'locale' => [
                'required',
                'string',
                'in:fa,en',
            ],
        ]);

        /*
         * 3. Resolve authenticated user and tenant.
         */

        $user = $request->user();
        $tenantId = $request->route('tenant_id');

        if (!$user || !is_string($tenantId) || !Str::isUuid($tenantId)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid request context.',
            ], 400);
        }

        $userId = (string) $user->getAuthIdentifier();

        /*
         * 4. Create the analysis request.
         *
         * The current tenant middleware keeps the signed tenant
         * context active within the request transaction.
         */

        $analysis = AiRiskAnalysis::query()->create([
            'tenant_id' => $tenantId,
            'requested_by' => $userId,
            'status' => 'queued',
            'input' => [
                'description' => $validated['description'],
                'context' => $validated['context'] ?? '',
                'locale' => $validated['locale'],
            ],
            'result' => null,
            'error_code' => null,
            'started_at' => null,
            'completed_at' => null,
        ]);

        /*
         * 5. Dispatch the job only after the request transaction commits.
         */

        ProcessRiskAssessment::dispatch(
            $analysis->id,
            $tenantId,
            $userId
        )->afterCommit();

        /*
         * 6. Return HTTP 202 Accepted.
         */

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $analysis->id,
                'status' => 'queued',
            ],
        ], 202);
    }
}
