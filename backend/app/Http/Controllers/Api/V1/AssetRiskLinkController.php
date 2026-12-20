
<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Assets\AssetRiskMappingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

class AssetRiskLinkController extends Controller
{
    public function __construct(
        private readonly AssetRiskMappingService $mappingService
    ) {
    }

    /**
     * List risks linked to an asset.
     */
    public function indexForAsset(
        Request $request,
        string $tenant_id,
        string $asset_id
    ): JsonResponse {
        try {
            $links = $this->mappingService->listForAsset(
                $tenant_id,
                $this->resolveUserId($request),
                $asset_id
            );

            return response()->json([
                'success' => true,
                'data' => $links,
            ]);
        } catch (Throwable $exception) {
            return $this->errorResponse($exception);
        }
    }

    /**
     * List assets linked to a risk.
     */
    public function indexForRisk(
        Request $request,
        string $tenant_id,
        string $risk_id
    ): JsonResponse {
        try {
            $links = $this->mappingService->listForRisk(
                $tenant_id,
                $this->resolveUserId($request),
                $risk_id
            );

            return response()->json([
                'success' => true,
                'data' => $links,
            ]);
        } catch (Throwable $exception) {
            return $this->errorResponse($exception);
        }
    }

    /**
     * Create an asset-risk relationship.
     */
    public function store(
        Request $request,
        string $tenant_id,
        string $asset_id
    ): JsonResponse {
        $validated = $request->validate([
            'risk_id' => [
                'required',
                'uuid',
            ],
            'relationship_type' => [
                'required',
                'string',
                Rule::in([
                    'CAUSE',
                    'VULNERABLE_ASSET',
                    'AFFECTED_ASSET',
                    'CONTROL_ASSET',
                    'DEPENDENCY',
                ]),
            ],
            'notes' => [
                'nullable',
                'string',
                'max:5000',
            ],
        ]);

        try {
            $link = $this->mappingService->create(
                $tenant_id,
                $this->resolveUserId($request),
                $asset_id,
                $validated['risk_id'],
                $validated['relationship_type'],
                $validated['notes'] ?? null
            );

            return response()->json([
                'success' => true,
                'message' => 'Asset-risk relationship created successfully.',
                'data' => $link,
            ], 201);
        } catch (Throwable $exception) {
            return $this->errorResponse($exception);
        }
    }

    /**
     * Delete an asset-risk relationship.
     */
    public function destroy(
        Request $request,
        string $tenant_id,
        string $link_id
    ): JsonResponse {
        try {
            $this->mappingService->delete(
                $tenant_id,
                $this->resolveUserId($request),
                $link_id
            );

            return response()->json([
                'success' => true,
                'message' => 'Asset-risk relationship deleted successfully.',
            ]);
        } catch (Throwable $exception) {
            return $this->errorResponse($exception);
        }
    }

    private function resolveUserId(Request $request): string
    {
        $userId = $request->user()?->getAuthIdentifier();

        if (!$userId) {
            abort(401, 'Unauthenticated.');
        }

        return (string) $userId;
    }

    private function errorResponse(Throwable $exception): JsonResponse
    {
        if ($exception instanceof \Illuminate\Database\Eloquent\ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'The requested resource was not found.',
            ], 404);
        }

        if ($exception instanceof \Illuminate\Validation\ValidationException) {
            throw $exception;
        }

        report($exception);

        return response()->json([
            'success' => false,
            'message' => 'Unable to process the asset-risk relationship.',
        ], 500);
    }
}
