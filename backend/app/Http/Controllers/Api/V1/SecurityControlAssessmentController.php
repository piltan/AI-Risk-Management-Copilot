
<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SecurityControlAssessment;
use App\Services\SecurityControls\SecurityControlAssessmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SecurityControlAssessmentController extends Controller
{
    public function __construct(
        private readonly SecurityControlAssessmentService $assessmentService
    ) {
    }

    /**
     * List assessments for a security control.
     */
    public function index(
        Request $request,
        string $tenant_id,
        string $control_id
    ): JsonResponse {
        $filters = $request->validate([
            'assessment_status' => [
                'nullable',
                Rule::in(SecurityControlAssessment::STATUSES),
            ],
            'effectiveness' => [
                'nullable',
                Rule::in(SecurityControlAssessment::EFFECTIVENESS_LEVELS),
            ],
            'date_from' => ['nullable', 'date'],
            'date_to' => [
                'nullable',
                'date',
                'after_or_equal:date_from',
            ],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $result = $this->assessmentService->indexForControl(
            $tenant_id,
            (string) $request->user()->getAuthIdentifier(),
            $control_id,
            $filters
        );

        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
    }

    /**
     * Show a single assessment.
     */
    public function show(
        Request $request,
        string $tenant_id,
        string $assessment_id
    ): JsonResponse {
        $assessment = $this->assessmentService->show(
            $tenant_id,
            (string) $request->user()->getAuthIdentifier(),
            $assessment_id
        );

        return response()->json([
            'success' => true,
            'data' => $assessment,
        ]);
    }

    /**
     * Create a draft assessment.
     */
    public function store(
        Request $request,
        string $tenant_id,
        string $control_id
    ): JsonResponse {
        $data = $request->validate([
            'assessment_reference' => [
                'nullable',
                'string',
                'max:100',
            ],
            'assessment_method' => [
                'nullable',
                Rule::in(SecurityControlAssessment::ASSESSMENT_METHODS),
            ],
            'assessment_scope' => [
                'nullable',
                'string',
                'max:10000',
            ],
            'summary' => [
                'nullable',
                'string',
                'max:20000',
            ],
            'findings' => [
                'nullable',
                'string',
                'max:30000',
            ],
            'recommendations' => [
                'nullable',
                'string',
                'max:30000',
            ],
            'evidence_references' => [
                'sometimes',
                'array',
                'max:100',
            ],
            'evidence_references.*' => [
                'array',
            ],
            'metadata' => [
                'sometimes',
                'array',
            ],
        ]);

        $assessment = $this->assessmentService->createDraft(
            $tenant_id,
            (string) $request->user()->getAuthIdentifier(),
            $control_id,
            $data
        );

        return response()->json([
            'success' => true,
            'message' => 'Assessment draft created successfully.',
            'data' => $assessment,
        ], 201);
    }

    /**
     * Complete a draft assessment.
     */
    public function complete(
        Request $request,
        string $tenant_id,
        string $assessment_id
    ): JsonResponse {
        $data = $request->validate([
            'effectiveness' => [
                'required',
                Rule::in([
                    'EFFECTIVE',
                    'PARTIALLY_EFFECTIVE',
                    'INEFFECTIVE',
                ]),
            ],
            'assessment_method' => [
                'sometimes',
                'nullable',
                Rule::in(SecurityControlAssessment::ASSESSMENT_METHODS),
            ],
            'assessment_scope' => [
                'sometimes',
                'nullable',
                'string',
                'max:10000',
            ],
            'summary' => [
                'sometimes',
                'nullable',
                'string',
                'max:20000',
            ],
            'findings' => [
                'sometimes',
                'nullable',
                'string',
                'max:30000',
            ],
            'recommendations' => [
                'sometimes',
                'nullable',
                'string',
                'max:30000',
            ],
            'evidence_references' => [
                'sometimes',
                'array',
                'max:100',
            ],
            'evidence_references.*' => [
                'array',
            ],
            'metadata' => [
                'sometimes',
                'array',
            ],
            'assessed_at' => [
                'sometimes',
                'date',
            ],
            'next_assessment_at' => [
                'sometimes',
                'nullable',
                'date',
            ],
        ]);

        $assessment = $this->assessmentService->complete(
            $tenant_id,
            (string) $request->user()->getAuthIdentifier(),
            $assessment_id,
            $data
        );

        return response()->json([
            'success' => true,
            'message' => 'Assessment completed successfully.',
            'data' => $assessment,
        ]);
    }

    /**
     * Cancel a draft assessment.
     */
    public function cancel(
        Request $request,
        string $tenant_id,
        string $assessment_id
    ): JsonResponse {
        $assessment = $this->assessmentService->cancel(
            $tenant_id,
            (string) $request->user()->getAuthIdentifier(),
            $assessment_id
        );

        return response()->json([
            'success' => true,
            'message' => 'Assessment cancelled successfully.',
            'data' => $assessment,
        ]);
    }
}
