
<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Rbac\ActivateTenantMember;
use App\Services\Rbac\ChangeTenantMembershipStatus;
use App\Services\Rbac\InviteTenantMember;
use App\Services\Rbac\ReopenTenantMembership;
use App\Services\Tenancy\RevokeTenantMembership;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class TenantMembershipController extends Controller
{
    public function __construct(
        private readonly InviteTenantMember $inviteService,
        private readonly ActivateTenantMember $activateService,
        private readonly ChangeTenantMembershipStatus $statusService,
        private readonly RevokeTenantMembership $revokeService,
        private readonly ReopenTenantMembership $reopenService,
    ) {
    }

    /**
     * Invite a user to the current tenant.
     */
    public function invite(
        Request $request,
        string $tenant_id
    ): JsonResponse {
        $context = $this->resolveTenantContext(
            $request,
            $tenant_id
        );

        $validated = Validator::make(
            $request->all(),
            [
                'target_user_id' => [
                    'required',
                    'uuid',
                ],
                'role_code' => [
                    'required',
                    'string',
                    'max:50',
                    'regex:/\A[A-Z][A-Z0-9_]{1,49}\z/',
                    'not_in:OWNER',
                ],
                'expires_at' => [
                    'required',
                    'date',
                    'after:now',
                ],
            ]
        )->validate();

        $result = $this->inviteService->invite(
            tenantId: $context['tenant_id'],
            actorMembershipId: $context['actor_membership_id'],
            targetUserId: $validated['target_user_id'],
            roleCode: $validated['role_code'],
            expiresAt: $validated['expires_at']
        );

        return response()->json([
            'message' => 'Tenant invitation created successfully.',
            'data' => $result,
        ], 201);
    }

    /**
     * Activate an invited membership.
     */
    public function activate(
        Request $request,
        string $tenant_id,
        string $membership_id
    ): JsonResponse {
        $context = $this->resolveTenantContext(
            $request,
            $tenant_id
        );

        $this->validateMembershipId($membership_id);

        $result = $this->activateService->activate(
            tenantId: $context['tenant_id'],
            actorMembershipId: $context['actor_membership_id'],
            targetMembershipId: $membership_id
        );

        return response()->json([
            'message' => 'Tenant membership activated successfully.',
            'data' => $result,
        ]);
    }

    /**
     * Suspend an active membership.
     */
    public function suspend(
        Request $request,
        string $tenant_id,
        string $membership_id
    ): JsonResponse {
        return $this->changeMembershipStatus(
            $request,
            $tenant_id,
            $membership_id,
            'SUSPEND'
        );
    }

    /**
     * Revoke a tenant membership.
     */
    public function destroy(
        Request $request,
        string $tenant_id,
        string $membership_id
    ): JsonResponse {
        $context = $this->resolveTenantContext(
            $request,
            $tenant_id
        );

        $this->validateMembershipId($membership_id);

        $result = $this->revokeService->revoke(
            tenantId: $context['tenant_id'],
            actorMembershipId: $context['actor_membership_id'],
            targetMembershipId: $membership_id
        );

        return response()->json([
            'message' => 'Tenant membership revoked successfully.',
            'data' => $result,
        ]);
    }

    /**
     * Reinvite a revoked or expired invited membership.
     */
    public function reinvite(
        Request $request,
        string $tenant_id,
        string $membership_id
    ): JsonResponse {
        $context = $this->resolveTenantContext(
            $request,
            $tenant_id
        );

        $this->validateMembershipId($membership_id);

        $validated = Validator::make(
            $request->all(),
            [
                'role_code' => [
                    'required',
                    'string',
                    'max:50',
                    'regex:/\A[A-Z][A-Z0-9_]{1,49}\z/',
                    'not_in:OWNER',
                ],
                'expires_at' => [
                    'nullable',
                    'date',
                    'after:now',
                ],
            ]
        )->validate();

        $result = $this->reopenService->execute(
            tenantId: $context['tenant_id'],
            actorMembershipId: $context['actor_membership_id'],
            targetMembershipId: $membership_id,
            action: 'REINVITE',
            roleCode: $validated['role_code'],
            expiresAt: $validated['expires_at'] ?? null
        );

        return response()->json([
            'message' => 'Tenant membership reinvited successfully.',
            'data' => $result,
        ], 201);
    }

    /**
     * Reactivate a suspended membership.
     */
    public function reactivate(
        Request $request,
        string $tenant_id,
        string $membership_id
    ): JsonResponse {
        $context = $this->resolveTenantContext(
            $request,
            $tenant_id
        );

        $this->validateMembershipId($membership_id);

        $result = $this->reopenService->execute(
            tenantId: $context['tenant_id'],
            actorMembershipId: $context['actor_membership_id'],
            targetMembershipId: $membership_id,
            action: 'REACTIVATE'
        );

        return response()->json([
            'message' => 'Tenant membership reactivated successfully.',
            'data' => $result,
        ]);
    }

    /**
     * Execute a controlled membership status transition.
     */
    private function changeMembershipStatus(
        Request $request,
        string $tenantId,
        string $membershipId,
        string $action
    ): JsonResponse {
        $context = $this->resolveTenantContext(
            $request,
            $tenantId
        );

        $this->validateMembershipId($membershipId);

        $result = $this->statusService->change(
            tenantId: $context['tenant_id'],
            actorMembershipId: $context['actor_membership_id'],
            targetMembershipId: $membershipId,
            action: $action
        );

        return response()->json([
            'message' => 'Tenant membership status changed successfully.',
            'data' => $result,
        ]);
    }

    /**
     * Resolve trusted tenant context established by middleware.
     *
     * @return array{
     *     tenant_id: string,
     *     actor_membership_id: string
     * }
     */
    private function resolveTenantContext(
        Request $request,
        string $routeTenantId
    ): array {
        $trustedTenantId = $request->attributes->get('tenant_id');

        $actorMembershipId = $request->attributes->get(
            'tenant_membership_id'
        );

        abort_unless(
            is_string($trustedTenantId)
            && Str::isUuid($trustedTenantId)
            && is_string($routeTenantId)
            && Str::isUuid($routeTenantId)
            && hash_equals(
                strtolower($trustedTenantId),
                strtolower($routeTenantId)
            ),
            403,
            'Invalid tenant context.'
        );

        abort_unless(
            is_string($actorMembershipId)
            && Str::isUuid($actorMembershipId),
            403,
            'Authenticated tenant membership is required.'
        );

        return [
            'tenant_id' => $trustedTenantId,
            'actor_membership_id' => $actorMembershipId,
        ];
    }

    /**
     * Validate target membership identifier.
     */
    private function validateMembershipId(
        string $membershipId
    ): void {
        abort_unless(
            Str::isUuid($membershipId),
            404,
            'Invalid membership identifier.'
        );
    }
}
