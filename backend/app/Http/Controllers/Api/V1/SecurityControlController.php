
<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\SecurityControls\SecurityControlManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SecurityControlController extends Controller
{
    public function __construct(
        private readonly SecurityControlManagementService $service
    ) {
    }

    /**
     * List security controls.
     */
    public function index(
        Request $request,
        string $tenant_id
    ): JsonResponse {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],

            'control_type' => [
                'nullable',
                Rule::in([
                    'PREVENTIVE',
                    'DETECTIVE',
                    'CORRECTIVE',
                ]),
            ],

            'control_domain' => [
                'nullable',
                'string',
                'max:100',
            ],

            'framework' => [
                'nullable',
                'string',
                'max:100',
            ],

            'implementation_status' => [
                'nullable',
                Rule::in([
                    'NOT_IMPLEMENTED',
                    'PLANNED',
                    'IMPLEMENTED',
                    'PARTIALLY_IMPLEMENTED',
                    'NOT_APPLICABLE',
                ]),
            ],

            'effectiveness' => [
                'nullable',
                Rule::in([
                    'NOT_ASSESSED',
                    'EFFECTIVE',
                    'PARTIALLY_EFFECTIVE',
                    'INEFFECTIVE',
                ]),
            ],

            'owner_user_id' => ['nullable', 'uuid'],

            'sort_by' => [
                'nullable',
                Rule::in([
                    'control_code',
                    'name',
                    'control_domain',
                    'control_type',
                    'implementation_status',
                    'effectiveness',
                    'created_at',
                    'updated_at',
                ]),
            ],

            'sort_direction' => [
                'nullable',
                Rule::in(['asc', 'desc']),
            ],

            'per_page' => [
                'nullable',
                'integer',
                'min:1',
                'max:100',
            ],
        ]);

        $result = $this->service->index(
            $tenant_id,
            $this->resolveUserId($request),
            $validated
        );

        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
    }

    /**
     * Show a security control.
     */
    public function show(
        Request $request,
        string $tenant_id,
        string $control_id
    ): JsonResponse {
        $control = $this->service->show(
            $tenant_id,
            $this->resolveUserId($request),
            $control_id
        );

        return response()->json([
            'success' => true,
            'data' => $control,
        ]);
    }

    /**
     * Create a security control.
     */
    public function store(
        Request $request,
        string $tenant_id
    ): JsonResponse {
        $validated = $request->validate([
            'control_code' => [
                'required',
                'string',
                'max:100',
            ],

            'name' => [
                'required',
                'string',
                'max:255',
            ],

            'description' => [
                'nullable',
                'string',
            ],

            'control_domain' => [
                'nullable',
                'string',
                'max:100',
            ],

            'control_type' => [
                'required',
                Rule::in([
                    'PREVENTIVE',
                    'DETECTIVE',
                    'CORRECTIVE',
                ]),
            ],

            'control_objective' => [
                'nullable',
                'string',
            ],

            'implementation_guidance' => [
                'nullable',
                'string',
            ],

            'operating_procedure' => [
                'nullable',
                'string',
            ],

            'frequency' => [
                'nullable',
                'string',
                'max:50',
            ],

            'owner_user_id' => [
                'nullable',
                'uuid',
            ],

            'frameworks' => [
                'nullable',
                'array',
                'max:50',
            ],

            'frameworks.*' => [
                'string',
                'max:100',
            ],

            'evidence_requirements' => [
                'nullable',
                'array',
                'max:100',
            ],

            'evidence_requirements.*' => [
                'string',
                'max:500',
            ],

            'metadata' => [
                'nullable',
                'array',
            ],
        ]);

        $control = $this->service->create(
            $tenant_id,
            $this->resolveUserId($request),
            $validated
        );

        return response()->json([
            'success' => true,
            'message' => 'Security control created successfully.',
            'data' => $control,
        ], 201);
    }

    /**
     * Update a security control.
     */
    public function update(
        Request $request,
        string $tenant_id,
        string $control_id
    ): JsonResponse {
        $validated = $request->validate([
            'control_code' => [
                'sometimes',
                'required',
                'string',
                'max:100',
            ],

            'name' => [
                'sometimes',
                'required',
                'string',
                'max:255',
            ],

            'description' => [
                'sometimes',
                'nullable',
                'string',
            ],

            'control_domain' => [
                'sometimes',
                'nullable',
                'string',
                'max:100',
            ],

            'control_type' => [
                'sometimes',
                'required',
                Rule::in([
                    'PREVENTIVE',
                    'DETECTIVE',
                    'CORRECTIVE',
                ]),
            ],

            'control_objective' => [
                'sometimes',
                'nullable',
                'string',
            ],

            'implementation_guidance' => [
                'sometimes',
                'nullable',
                'string',
            ],

            'operating_procedure' => [
                'sometimes',
                'nullable',
                'string',
            ],

            'frequency' => [
                'sometimes',
                'nullable',
                'string',
                'max:50',
            ],

            'owner_user_id' => [
                'sometimes',
                'nullable',
                'uuid',
            ],

            'frameworks' => [
                'sometimes',
                'nullable',
                'array',
                'max:50',
            ],

            'frameworks.*' => [
                'string',
                'max:100',
            ],

            'evidence_requirements' => [
                'sometimes',
                'nullable',
                'array',
                'max:100',
            ],

            'evidence_requirements.*' => [
                'string',
                'max:500',
            ],

            'metadata' => [
                'sometimes',
                'nullable',
                'array',
            ],
        ]);

        $control = $this->service->update(
            $tenant_id,
            $this->resolveUserId($request),
            $control_id,
            $validated
        );

        return response()->json([
            'success' => true,
            'message' => 'Security control updated successfully.',
            'data' => $control,
        ]);
    }

    /**
     * Change implementation status.
     */
    public function changeStatus(
        Request $request,
        string $tenant_id,
        string $control_id
    ): JsonResponse {
        $validated = $request->validate([
            'implementation_status' => [
                'required',
                Rule::in([
                    'NOT_IMPLEMENTED',
                    'PLANNED',
                    'IMPLEMENTED',
                    'PARTIALLY_IMPLEMENTED',
                    'NOT_APPLICABLE',
                ]),
            ],
        ]);

        $control = $this->service->changeStatus(
            $tenant_id,
            $this->resolveUserId($request),
            $control_id,
            $validated['implementation_status']
        );

        return response()->json([
            'success' => true,
            'message' => 'Security control status updated successfully.',
            'data' => $control,
        ]);
    }

    /**
     * Resolve authenticated user.
     */
    private function resolveUserId(Request $request): string
    {
        $userId = $request->user()?->getAuthIdentifier();

        if (!$userId) {
            abort(401, 'Unauthenticated.');
        }

        return (string) $userId;
    }
}
