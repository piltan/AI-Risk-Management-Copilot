
<?php

namespace App\Services\Tenancy;

use App\Services\Rbac\ChangeTenantMembershipStatus;

class RevokeTenantMembership
{
    public function __construct(
        private readonly ChangeTenantMembershipStatus $statusService
    ) {
    }

    /**
     * Revoke a tenant membership.
     *
     * Supports INVITED, ACTIVE and SUSPENDED memberships.
     *
     * @return array<string, mixed>
     */
    public function revoke(
        string $tenantId,
        string $actorMembershipId,
        string $targetMembershipId
    ): array {
        return $this->statusService->change(
            tenantId: $tenantId,
            actorMembershipId: $actorMembershipId,
            targetMembershipId: $targetMembershipId,
            action: 'REVOKE'
        );
    }
}
