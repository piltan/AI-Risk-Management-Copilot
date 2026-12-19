
<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Services\Assets\AssetManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AssetController extends Controller
{
    public function __construct(
        private readonly AssetManagementService $assetService
    ) {
    }

    /**
     * List assets belonging to the trusted tenant.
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
            'search' => [
                'nullable',
                'string',
                'max:200',
            ],
            'asset_type' => [
                'nullable',
                'string',
                Rule::in(Asset::TYPES),
            ],
            'classification' => [
                'nullable',
                'string',
                Rule::in(Asset::CLASSIFICATIONS),
            ],
            'criticality' => [
                'nullable',
                'string',
                Rule::in(Asset::CRITICALITIES),
            ],
            'status' => [
                'nullable',
                'string',
                Rule::in(Asset::STATUSES),
            ],
            'owner_user_id' => [
                'nullable',
                'uuid',
            ],
            'custodian_user_id' => [
                'nullable',
                'uuid',
            ],
            'sort_by' => [
                'nullable',
                'string',
                Rule::in([
                    'asset_code',
                    'name',
                    'asset_type',
                    'classification',
                    'criticality',
                    'status',
                    'created_at',
                    'updated_at',
                ]),
            ],
            'sort_direction' => [
                'nullable',
                'string',
                Rule::in(['asc', 'desc']),
            ],
            'per_page' => [
                'nullable',
                'integer',
                'min:1',
                'max:100',
            ],
        ]);

        $userId = $this->resolveUserId($request);

        $assets = $this->assetService->index(
            $tenantId,
            $userId,
            $validated
        );

        return response()->json([
            'success' => true,
            'data' => $assets,
        ]);
    }

    /**
     * Create a new asset.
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
            'asset_code' => [
                'required',
                'string',
                'max:100',
                'regex:/\A\S(?:.*\S)?\z/u',
                Rule::unique('assets', 'asset_code')
                    ->where('tenant_id', $tenantId),
            ],
            'name' => [
                'required',
                'string',
                'max:255',
                'regex:/\A\S(?:.*\S)?\z/u',
            ],
            'description' => [
                'nullable',
                'string',
            ],
            'asset_type' => [
                'required',
                'string',
                Rule::in(Asset::TYPES),
            ],
            'classification' => [
                'required',
                'string',
                Rule::in(Asset::CLASSIFICATIONS),
            ],
            'criticality' => [
                'required',
                'string',
                Rule::in(Asset::CRITICALITIES),
            ],
            'owner_user_id' => [
                'nullable',
                'uuid',
            ],
            'custodian_user_id' => [
                'nullable',
                'uuid',
            ],
            'location' => [
                'nullable',
                'string',
                'max:500',
            ],
            'acquired_at' => [
                'nullable',
                'date',
            ],
            'metadata' => [
                'nullable',
                'array',
            ],
        ]);

        $userId = $this->resolveUserId($request);

        $asset = $this->assetService->create(
            $tenantId,
            $userId,
            $validated
        );

        return response()->json([
            'success' => true,
            'message' => 'Asset created successfully.',
            'data' => $asset,
        ], 201);
    }

    /**
     * Show one asset belonging to the trusted tenant.
     */
    public function show(
        Request $request,
        string $tenant_id,
        string $asset_id
    ): JsonResponse {
        $tenantId = $this->resolveTenantContext(
            $request,
            $tenant_id
        );

        $userId = $this->resolveUserId($request);

        $asset = $this->assetService->show(
            $tenantId,
            $userId,
            $asset_id
        );

        return response()->json([
            'success' => true,
            'data' => $asset,
        ]);
    }

    /**
     * Update asset information.
     */
    public function update(
        Request $request,
        string $tenant_id,
        string $asset_id
    ): JsonResponse {
        $tenantId = $this->resolveTenantContext(
            $request,
            $tenant_id
        );

        $existingAsset = $this->assetService->show(
            $tenantId,
            $this->resolveUserId($request),
            $asset_id
        );

        $validated = $request->validate([
            'asset_code' => [
                'sometimes',
                'required',
                'string',
                'max:100',
                'regex:/\A\S(?:.*\S)?\z/u',
                Rule::unique('assets', 'asset_code')
                    ->where('tenant_id', $tenantId)
                    ->ignore($existingAsset->id, 'id'),
            ],
            'name' => [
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
            'asset_type' => [
                'sometimes',
                'required',
                'string',
                Rule::in(Asset::TYPES),
            ],
            'classification' => [
                'sometimes',
                'required',
                'string',
                Rule::in(Asset::CLASSIFICATIONS),
            ],
            'criticality' => [
                'sometimes',
                'required',
                'string',
                Rule::in(Asset::CRITICALITIES),
            ],
            'owner_user_id' => [
                'sometimes',
                'nullable',
                'uuid',
            ],
            'custodian_user_id' => [
                'sometimes',
                'nullable',
                'uuid',
            ],
            'location' => [
                'sometimes',
                'nullable',
                'string',
                'max:500',
            ],
            'acquired_at' => [
                'sometimes',
                'nullable',
                'date',
            ],
            'retired_at' => [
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

        $this->validateAssetDates(
            $validated,
            $existingAsset
        );

        $asset = $this->assetService->update(
            $tenantId,
            $this->resolveUserId($request),
            $asset_id,
            $validated
        );

        return response()->json([
            'success' => true,
            'message' => 'Asset updated successfully.',
            'data' => $asset,
        ]);
    }

    /**
     * Change asset lifecycle status.
     */
    public function changeStatus(
        Request $request,
        string $tenant_id,
        string $asset_id
    ): JsonResponse {
        $tenantId = $this->resolveTenantContext(
            $request,
            $tenant_id
        );

        $validated = $request->validate([
            'status' => [
                'required',
                'string',
                Rule::in(Asset::STATUSES),
            ],
        ]);

        $asset = $this->assetService->changeStatus(
            $tenantId,
            $this->resolveUserId($request),
            $asset_id,
            $validated['status']
        );

        return response()->json([
            'success' => true,
            'message' => 'Asset status updated successfully.',
            'data' => $asset,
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
     * Resolve authenticated user identifier.
     */
    private function resolveUserId(Request $request): string
    {
        $user = $request->user();

        abort_unless($user !== null, 401);

        return (string) $user->getAuthIdentifier();
    }

    /**
     * Validate acquisition and retirement dates.
     */
    private function validateAssetDates(
        array $data,
        Asset $existingAsset
    ): void {
        $acquiredAt = $data['acquired_at']
            ?? $existingAsset->acquired_at?->toDateString();

        $retiredAt = $data['retired_at']
            ?? $existingAsset->retired_at?->toDateString();

        if (
            $acquiredAt !== null &&
            $retiredAt !== null &&
            $retiredAt < $acquiredAt
        ) {
            throw ValidationException::withMessages([
                'retired_at' => [
                    'The retirement date must be on or after the acquisition date.',
                ],
            ]);
        }
    }
}
