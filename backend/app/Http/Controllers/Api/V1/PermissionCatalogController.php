<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Rbac\PermissionCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PermissionCatalogController extends Controller
{
    public function __construct(
        private readonly PermissionCatalogService $permissionCatalogService
    ) {
    }

    /**
     * Display the permission catalog.
     */
    public function index(
        Request $request,
        string $tenant_id
    ): JsonResponse {
        $user = $request->user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $result = $this->permissionCatalogService->index(
            $tenant_id,
            (string) $user->getAuthIdentifier(),
            $request->only([
                'module',
                'search',
                'is_system',
                'per_page',
                'page',
            ])
        );

        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
    }
}
