
<?php

namespace App\Services\Assets;

use App\Models\Asset;
use App\Models\AssetRiskLink;
use App\Models\Risk;
use App\Services\Tenant\TenantContextRunner;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

class AssetRiskMappingService
{
    public function __construct(
        private readonly TenantContextRunner $tenantContextRunner
    ) {
    }

    /**
     * List all risk links for an asset.
     */
    public function listForAsset(
        string $tenantId,
        string $userId,
        string $assetId
    ): Collection {
        return $this->tenantContextRunner->run(
            $tenantId,
            $userId,
            'assets.view',
            function () use ($tenantId, $assetId) {
                Asset::query()
                    ->where('tenant_id', $tenantId)
                    ->whereKey($assetId)
                    ->firstOrFail();

                return AssetRiskLink::query()
                    ->where('tenant_id', $tenantId)
                    ->where('asset_id', $assetId)
                    ->with([
                        'risk' => function ($query) use ($tenantId) {
                            $query->where('tenant_id', $tenantId);
                        },
                        'creator',
                    ])
                    ->orderByDesc('created_at')
                    ->get();
            }
        );
    }

    /**
     * List all asset links for a risk.
     */
    public function listForRisk(
        string $tenantId,
        string $userId,
        string $riskId
    ): Collection {
        return $this->tenantContextRunner->run(
            $tenantId,
            $userId,
            'risk.view',
            function () use ($tenantId, $riskId) {
                Risk::query()
                    ->where('tenant_id', $tenantId)
                    ->whereKey($riskId)
                    ->firstOrFail();

                return AssetRiskLink::query()
                    ->where('tenant_id', $tenantId)
                    ->where('risk_id', $riskId)
                    ->with([
                        'asset' => function ($query) use ($tenantId) {
                            $query->where('tenant_id', $tenantId);
                        },
                        'creator',
                    ])
                    ->orderByDesc('created_at')
                    ->get();
            }
        );
    }

    /**
     * Link an asset to a risk.
     */
    public function create(
        string $tenantId,
        string $userId,
        string $assetId,
        string $riskId,
        string $relationshipType,
        ?string $notes = null
    ): AssetRiskLink {
        if (!in_array(
            $relationshipType,
            AssetRiskLink::TYPES,
            true
        )) {
            throw ValidationException::withMessages([
                'relationship_type' => [
                    'The selected relationship type is invalid.',
                ],
            ]);
        }

        return $this->tenantContextRunner->run(
            $tenantId,
            $userId,
            'assets.linkrisk',
            function () use (
                $tenantId,
                $userId,
                $assetId,
                $riskId,
                $relationshipType,
                $notes
            ) {
                Asset::query()
                    ->where('tenant_id', $tenantId)
                    ->whereKey($assetId)
                    ->firstOrFail();

                Risk::query()
                    ->where('tenant_id', $tenantId)
                    ->whereKey($riskId)
                    ->firstOrFail();

                $existingLink = AssetRiskLink::query()
                    ->where('tenant_id', $tenantId)
                    ->where('asset_id', $assetId)
                    ->where('risk_id', $riskId)
                    ->exists();

                if ($existingLink) {
                    throw ValidationException::withMessages([
                        'risk_id' => [
                            'This risk is already linked to the asset.',
                        ],
                    ]);
                }

                return AssetRiskLink::query()->create([
                    'tenant_id' => $tenantId,
                    'asset_id' => $assetId,
                    'risk_id' => $riskId,
                    'relationship_type' => $relationshipType,
                    'notes' => $notes,
                    'created_by' => $userId,
                ]);
            }
        );
    }

    /**
     * Remove an asset-risk link.
     */
    public function delete(
        string $tenantId,
        string $userId,
        string $linkId
    ): void {
        $this->tenantContextRunner->run(
            $tenantId,
            $userId,
            'assets.unlinkrisk',
            function () use ($tenantId, $linkId) {
                $link = AssetRiskLink::query()
                    ->where('tenant_id', $tenantId)
                    ->whereKey($linkId)
                    ->firstOrFail();

                $link->delete();
            }
        );
    }
}
