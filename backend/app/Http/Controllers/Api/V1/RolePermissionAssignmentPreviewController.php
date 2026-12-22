
<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Rbac\RolePermissionAssignmentPreviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RolePermissionAssignmentPreviewController extends Controller
{
    public function __construct(
        private readonly RolePermissionAssignmentPreviewService $previewService
    ) {
    }

    public function store(
        Request $request,
        string $tenant_id,
        string $role_id
    ): JsonResponse {
        $validated = $request->validate([
            'permissions_to_grant' => [
                'sometimes',
                'array',
                'max:100',
            ],
            'permissions_to_grant.*' => [
                'required',
                'string',
                'distinct',
                'max:100',
                'regex:/^[a-z][a-z0-9]*(\.[a-z][a-z0-9_]*)+$/',
            ],
            'permissions_to_revoke' => [
                'sometimes',
                'array',
                'max:100',
            ],
            'permissions_to_revoke.*' => [
                'required',
                'string',
                'distinct',
                'max:100',
                'regex:/^[a-z][a-z0-9]*(\.[a-z][a-z0-9_]*)+$/',
            ],
        ]);

        $grantCodes = $validated['permissions_to_grant'] ?? [];
        $revokeCodes = $validated['permissions_to_revoke'] ?? [];

        if ($grantCodes === [] && $revokeCodes === []) {
            throw ValidationException::withMessages([
                'permissions' => 'At least one permission change is required.',
            ]);
        }

        $overlap = array_values(
            array_intersect($grantCodes, $revokeCodes)
        );

        if ($overlap !== []) {
            throw ValidationException::withMessages([
                'permissions' =>
                    'A permission cannot be granted and revoked together.',
            ]);
        }

        $trustedTenantId = $request->attributes->get('tenant_id');

        if (
            !is_string($trustedTenantId) ||
            !Str::isUuid($trustedTenantId) ||
            !Str::isUuid($tenant_id) ||
            !hash_equals($trustedTenantId, $tenant_id)
        ) {
            abort(403, 'Invalid tenant context.');
        }

        if (!Str::isUuid($role_id)) {
            throw ValidationException::withMessages([
                'role_id' => 'Invalid role identifier.',
            ]);
        }

        $actorUserId = $request->user()?->getAuthIdentifier();

        if (
            !is_string($actorUserId) ||
            !Str::isUuid($actorUserId)
        ) {
            abort(403, 'Invalid authenticated user context.');
        }

        $result = $this->previewService->preview(
            tenantId: $trustedTenantId,
            userId: $actorUserId,
            targetRoleId: $role_id,
            grantCodes: $grantCodes,
            revokeCodes: $revokeCodes
        );

        return response()->json([
            'success' => true,
            'message' => 'Permission assignment preview generated.',
            'data' => $result,
        ]);
    }
}
