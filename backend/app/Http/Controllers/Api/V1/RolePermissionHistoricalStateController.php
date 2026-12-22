
<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Rbac\RolePermissionHistoricalStateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class RolePermissionHistoricalStateController extends Controller
{
    public function __construct(
        private readonly RolePermissionHistoricalStateService $historicalStateService
    ) {
    }

    /**
     * Reconstruct role permissions at a historical point in time.
     */
    public function show(
        Request $request,
        string $tenant_id,
        string $role_id
    ): JsonResponse {
        $validator = Validator::make($request->query(), [
            'as_of' => [
                'required',
                'date',
            ],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid historical state parameters.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $userId = (string) $request->user()?->getAuthIdentifier();

        if ($userId === '') {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        try {
            $result = $this->historicalStateService->reconstruct(
                $tenant_id,
                $userId,
                $role_id,
                (string) $validator->validated()['as_of']
            );

            return response()->json([
                'success' => true,
                'data' => $result,
            ]);
        } catch (\Illuminate\Validation\ValidationException $exception) {
            return response()->json([
                'success' => false,
                'message' => 'The supplied parameters are invalid.',
                'errors' => $exception->errors(),
            ], 422);
        }
    }
}
