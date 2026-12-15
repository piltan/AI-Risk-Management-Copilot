
<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Risk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RiskController extends Controller
{
    /**
     * List risks belonging to the trusted tenant.
     */
    public function index(
        Request $request,
        string $tenant_id
    ): JsonResponse {
        $tenantId = $this->resolveTenantContext(
            $request,
            $tenant_id
        );

        $validated = $request->validate([
            'status' => [
                'nullable',
                'string',
                Rule::in(Risk::STATUSES),
            ],
            'category_code' => [
                'nullable',
                'string',
                'max:100',
            ],
            'search' => [
                'nullable',
                'string',
                'max:200',
            ],
            'per_page' => [
                'nullable',
                'integer',
                'min:1',
                'max:100',
            ],
        ]);

        $query = Risk::query()
            ->where('tenant_id', $tenantId);

        if (! empty($validated['status'])) {
            $query->where(
                'status',
                $validated['status']
            );
        }

        if (! empty($validated['category_code'])) {
            $query->where(
                'category_code',
                $validated['category_code']
            );
        }

        if (! empty($validated['search'])) {
            $search = $validated['search'];

            $query->where(function ($builder) use ($search) {
                $builder
                    ->where('code', 'ilike', "%{$search}%")
                    ->orWhere('title', 'ilike', "%{$search}%")
                    ->orWhere('description', 'ilike', "%{$search}%");
            });
        }

        $risks = $query
            ->orderByDesc('created_at')
            ->paginate($validated['per_page'] ?? 20);

        return response()->json([
            'success' => true,
            'data' => $risks,
        ]);
    }

    /**
     * Create a risk.
     */
    public function store(
        Request $request,
        string $tenant_id
    ): JsonResponse {
        $tenantId = $this->resolveTenantContext(
            $request,
            $tenant_id
        );

        $validated = $request->validate([
            'code' => [
                'required',
                'string',
                'max:100',
                'regex:/\A\S(?:.*\S)?\z/u',
                Rule::unique('risks', 'code')
                    ->where('tenant_id', $tenantId),
            ],
            'title' => [
                'required',
                'string',
                'max:255',
                'regex:/\A\S(?:.*\S)?\z/u',
            ],
            'description' => [
                'nullable',
                'string',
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
            'cause' => [
                'nullable',
                'string',
            ],
            'event' => [
                'nullable',
                'string',
            ],
            'consequence' => [
                'nullable',
                'string',
            ],
            'status' => [
                'sometimes',
                'required',
                'string',
                Rule::in(Risk::STATUSES),
            ],
            'identified_at' => [
                'nullable',
                'date',
            ],
            'next_review_at' => [
                'nullable',
                'date',
            ],
            'metadata' => [
                'nullable',
                'array',
            ],
        ]);

        $this->validateReviewDates($validated);

        $user = $request->user();

        abort_unless($user !== null, 401);

        $risk = DB::transaction(function () use (
            $validated,
            $tenantId,
            $user
        ) {
            $risk = new Risk();

            $risk->fill($validated);

            // Never trust tenant or actor IDs from request input.
            $risk->tenant_id = $tenantId;
            $risk->created_by = $user->getAuthIdentifier();

            $risk->save();

            return $risk;
        });

        return response()->json([
            'success' => true,
            'message' => 'Risk created successfully.',
            'data' => $risk->fresh(),
        ], 201);
    }

    /**
     * Show a risk belonging to the trusted tenant.
     */
    public function show(
        Request $request,
        string $tenant_id,
        string $risk_id
    ): JsonResponse {
        $tenantId = $this->resolveTenantContext(
            $request,
            $tenant_id
        );

        $risk = $this->findTenantRisk(
            $tenantId,
            $risk_id
        );

        return response()->json([
            'success' => true,
            'data' => $risk,
        ]);
    }

    /**
     * Update risk information.
     *
     * Ownership is intentionally excluded.
     * Use the dedicated assign endpoint for that operation.
     */
    public function update(
        Request $request,
        string $tenant_id,
        string $risk_id
    ): JsonResponse {
        $tenantId = $this->resolveTenantContext(
            $request,
            $tenant_id
        );

        $risk = $this->findTenantRisk(
            $tenantId,
            $risk_id
        );

        $validated = $request->validate([
            'code' => [
                'sometimes',
                'required',
                'string',
                'max:100',
                'regex:/\A\S(?:.*\S)?\z/u',
                Rule::unique('risks', 'code')
                    ->where('tenant_id', $tenantId)
                    ->ignore($risk->id, 'id'),
            ],
            'title' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                'regex:/\A\S(?:.*\S)?\z/u',
            ],
            'description' => [
                'sometimes',
                'nullable',
                'string',
            ],
            'category_code' => [
                'sometimes',
                'nullable',
                'string',
                'max:100',
            ],
            'source' => [
                'sometimes',
                'nullable',
                'string',
                'max:100',
            ],
            'cause' => [
                'sometimes',
                'nullable',
                'string',
            ],
            'event' => [
                'sometimes',
                'nullable',
                'string',
            ],
            'consequence' => [
                'sometimes',
                'nullable',
                'string',
            ],
            'status' => [
                'sometimes',
                'required',
                'string',
                Rule::in(Risk::STATUSES),
            ],
            'identified_at' => [
                'sometimes',
                'nullable',
                'date',
            ],
            'next_review_at' => [
                'sometimes',
                'nullable',
                'date',
            ],
            'metadata' => [
                'sometimes',
                'nullable',
                'array',
            ],
        ]);

        $this->validateReviewDates(
            array_merge(
                [
                    'identified_at' => $risk->identified_at,
                    'next_review_at' => $risk->next_review_at,
                ],
                $validated
            )
        );

        DB::transaction(function () use (
            $risk,
            $validated
        ) {
            $risk->fill($validated);
            $risk->save();
        });

        return response()->json([
            'success' => true,
            'message' => 'Risk updated successfully.',
            'data' => $risk->fresh(),
        ]);
    }

    /**
     * Assign or remove a risk owner.
     *
     * The route must require risk.assign permission.
     * Migration 19 actor-membership enforcement must remain active.
     */
    public function assignOwner(
        Request $request,
        string $tenant_id,
        string $risk_id
    ): JsonResponse {
        $tenantId = $this->resolveTenantContext(
            $request,
            $tenant_id
        );

        $risk = $this->findTenantRisk(
            $tenantId,
            $risk_id
        );

        $validated = $request->validate([
            'owner_user_id' => [
                'present',
                'nullable',
                'uuid',
                Rule::exists('users', 'id'),
            ],
        ]);

        DB::transaction(function () use (
            $risk,
            $validated
        ) {
            $risk->owner_user_id =
                $validated['owner_user_id'];

            $risk->save();
        });

        return response()->json([
            'success' => true,
            'message' => 'Risk owner updated successfully.',
            'data' => $risk->fresh(),
        ]);
    }

    /**
     * Permanently delete a risk.
     */
    public function destroy(
        Request $request,
        string $tenant_id,
        string $risk_id
    ): JsonResponse {
        $tenantId = $this->resolveTenantContext(
            $request,
            $tenant_id
        );

        $risk = $this->findTenantRisk(
            $tenantId,
            $risk_id
        );

        DB::transaction(function () use ($risk) {
            $risk->delete();
        });

        return response()->json([
            'success' => true,
            'message' => 'Risk deleted successfully.',
        ]);
    }

    /**
     * Resolve trusted tenant context.
     */
    private function resolveTenantContext(
        Request $request,
        string $routeTenantId
    ): string {
        $trustedTenantId = $request->attributes->get(
            'tenant_id'
        );

        abort_unless(
            is_string($trustedTenantId) &&
            $trustedTenantId !== '' &&
            strtolower($trustedTenantId) ===
                strtolower($routeTenantId),
            403,
            'Tenant context mismatch.'
        );

        return $trustedTenantId;
    }

    /**
     * Find a risk within the active tenant only.
     */
    private function findTenantRisk(
        string $tenantId,
        string $riskId
    ): Risk {
        return Risk::query()
            ->where('tenant_id', $tenantId)
            ->whereKey($riskId)
            ->firstOrFail();
    }

    /**
     * Validate the relationship between risk dates.
     */
    private function validateReviewDates(
        array $data
    ): void {
        $identifiedAt = $data['identified_at'] ?? null;
        $nextReviewAt = $data['next_review_at'] ?? null;

        if (
            $identifiedAt !== null &&
            $nextReviewAt !== null &&
            $nextReviewAt < $identifiedAt
        ) {
            throw ValidationException::withMessages([
                'next_review_at' => [
                    'The next review date must be on or after the identification date.',
                ],
            ]);
        }
    }
}
