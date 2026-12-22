<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Rbac\BulkRolePermissionAssignmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RolePermissionBulkAssignmentController extends Controller
{
    public function __construct(
        private readonly BulkRolePermissionAssignmentService $bulkAssignmentService
    ) {
    }

    public function store(Request $request, string $tenant_id, string $role_id): JsonResponse
    {
        $validated = $request->validate([
            'permissions_to_grant' => ['sometimes', 'array', 'max:100'],
            'permissions_to_grant.*' => [
                'required',
                'string',
                'distinct',
                'max:100',
                'regex:/^[a-z][a-z0-9]*(\.[a-z][a-z0-9_]*)+$/',
                Rule::exists('permissions', 'code'),
            ],
            'permissions_to_revoke' => ['sometimes', 'array', 'max:100'],
            'permissions_to_revoke.*' => [
                'required',
                'string',
                'distinct',
                'max:100',
                'regex:/^[a-z][a-z0-9]*(\.[a-z][a-z0-9_]*)+$/',
                Rule::exists('permissions', 'code'),
            ],
        ]);

        $grantCodes = $validated['permissions_to_grant'] ?? [];
        $revokeCodes = $validated['permissions_to_revoke'] ?? [];

        if ($grantCodes === [] && $revokeCodes === []) {
            throw ValidationException::withMessages([
                'permissions' => 'At least one permission change is required.',
            ]);
        }

        $overlap = array_values(array_intersect($grantCodes, $revokeCodes));

        if ($overlap !== []) {
            throw ValidationException::withMessages([
                'permissions' => 'A permission cannot be granted and revoked in the same request.',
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

        $actorRoleCode = $request->attributes->get('tenant_role');

        if (
            !is_string($actorRoleCode) ||
            !preg_match('/^[A-Z][A-Z0-9_]{1,49}$/', $actorRoleCode)
        ) {
            abort(403, 'Invalid actor role context.');
        }

        $actorUserId = $request->user()?->getAuthIdentifier();

        if (!is_string($actorUserId) || !Str::isUuid($actorUserId)) {
            abort(403, 'Invalid authenticated user context.');
        }

        $result = $this->bulkAssignmentService->apply(
            tenantId: $trustedTenantId,
            actorRoleCode: $actorRoleCode,
            targetRoleId: $role_id,
            grantCodes: $grantCodes,
            revokeCodes: $revokeCodes,
            actorUserId: $actorUserId,
            source: 'API'
        );

        return response()->json([
            'success' => true,
            'message' => 'Role permissions updated successfully.',
            'data' => $result,
        ]);
    }
}
