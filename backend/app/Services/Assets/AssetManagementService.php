
<?php

namespace App\Services\Assets;

use App\Models\Asset;
use App\Services\Tenant\TenantContextRunner;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AssetManagementService
{
    private const PERMISSION_VIEW = 'assets.view';
    private const PERMISSION_CREATE = 'assets.create';
    private const PERMISSION_UPDATE = 'assets.update';

    private const EDITABLE_FIELDS = [
        'asset_code',
        'name',
        'description',
        'asset_type',
        'classification',
        'criticality',
        'owner_user_id',
        'custodian_user_id',
        'location',
        'acquired_at',
        'retired_at',
        'metadata',
    ];

    public function __construct(
        private readonly TenantContextRunner $tenantContext
    ) {
    }

    /**
     * List tenant assets with search, filters and pagination.
     */
    public function index(
        string $tenantId,
        string $userId,
        array $filters = []
    ): LengthAwarePaginator {
        return $this->tenantContext->run(
            $tenantId,
            $userId,
            self::PERMISSION_VIEW,
            function () use ($tenantId, $filters) {
                $query = Asset::query()
                    ->where('tenant_id', $tenantId);

                $this->applyFilters($query, $filters);

                $sortBy = $filters['sort_by'] ?? 'created_at';
                $sortDirection = strtolower(
                    $filters['sort_direction'] ?? 'desc'
                );

                $allowedSortFields = [
                    'asset_code',
                    'name',
                    'asset_type',
                    'classification',
                    'criticality',
                    'status',
                    'created_at',
                    'updated_at',
                ];

                if (!in_array($sortBy, $allowedSortFields, true)) {
                    $sortBy = 'created_at';
                }

                if (!in_array($sortDirection, ['asc', 'desc'], true)) {
                    $sortDirection = 'desc';
                }

                $perPage = (int) ($filters['per_page'] ?? 20);
                $perPage = max(1, min($perPage, 100));

                return $query
                    ->orderBy($sortBy, $sortDirection)
                    ->paginate($perPage);
            }
        );
    }

    /**
     * Show one asset.
     */
    public function show(
        string $tenantId,
        string $userId,
        string $assetId
    ): Asset {
        return $this->tenantContext->run(
            $tenantId,
            $userId,
            self::PERMISSION_VIEW,
            function () use ($tenantId, $assetId) {
                return Asset::query()
                    ->where('tenant_id', $tenantId)
                    ->whereKey($assetId)
                    ->firstOrFail();
            }
        );
    }

    /**
     * Create a new asset.
     *
     * Input must already be validated by a FormRequest.
     */
    public function create(
        string $tenantId,
        string $userId,
        array $data
    ): Asset {
        $this->validateAssetData($data);

        return $this->tenantContext->run(
            $tenantId,
            $userId,
            self::PERMISSION_CREATE,
            function () use ($tenantId, $userId, $data) {
                $asset = new Asset();

                $asset->fill(
                    $this->onlyEditableFields($data)
                );

                $asset->id = (string) Str::uuid();
                $asset->tenant_id = $tenantId;
                $asset->created_by = $userId;
                $asset->status = Asset::STATUS_DRAFT;

                $asset->save();

                return $asset->refresh();
            }
        );
    }

    /**
     * Update an existing asset.
     *
     * Tenant ID, creator and status cannot be changed here.
     */
    public function update(
        string $tenantId,
        string $userId,
        string $assetId,
        array $data
    ): Asset {
        $this->validateAssetData($data, true);

        return $this->tenantContext->run(
            $tenantId,
            $userId,
            self::PERMISSION_UPDATE,
            function () use ($tenantId, $assetId, $data) {
                $asset = Asset::query()
                    ->where('tenant_id', $tenantId)
                    ->whereKey($assetId)
                    ->lockForUpdate()
                    ->firstOrFail();

                $asset->fill(
                    $this->onlyEditableFields($data)
                );

                $asset->save();

                return $asset->refresh();
            }
        );
    }

    /**
     * Change the lifecycle status of an asset.
     */
    public function changeStatus(
        string $tenantId,
        string $userId,
        string $assetId,
        string $status
    ): Asset {
        if (!in_array($status, Asset::STATUSES, true)) {
            throw ValidationException::withMessages([
                'status' => 'The selected asset status is invalid.',
            ]);
        }

        return $this->tenantContext->run(
            $tenantId,
            $userId,
            self::PERMISSION_UPDATE,
            function () use ($tenantId, $assetId, $status) {
                $asset = Asset::query()
                    ->where('tenant_id', $tenantId)
                    ->whereKey($assetId)
                    ->lockForUpdate()
                    ->firstOrFail();

                $asset->status = $status;

                if (
                    $status === Asset::STATUS_RETIRED
                    && $asset->retired_at === null
                ) {
                    $asset->retired_at = now()->toDateString();
                }

                $asset->save();

                return $asset->refresh();
            }
        );
    }

    /**
     * Apply supported list filters.
     */
    private function applyFilters(
        Builder $query,
        array $filters
    ): void {
        if (!empty($filters['search'])) {
            $search = trim($filters['search']);

            $query->where(function (Builder $builder) use ($search) {
                $builder
                    ->where('asset_code', 'ILIKE', "%{$search}%")
                    ->orWhere('name', 'ILIKE', "%{$search}%")
                    ->orWhere('description', 'ILIKE', "%{$search}%")
                    ->orWhere('location', 'ILIKE', "%{$search}%");
            });
        }

        foreach (
            [
                'asset_type' => 'asset_type',
                'classification' => 'classification',
                'criticality' => 'criticality',
                'status' => 'status',
            ] as $filter => $column
        ) {
            if (!empty($filters[$filter])) {
                $query->where($column, $filters[$filter]);
            }
        }

        if (!empty($filters['owner_user_id'])) {
            $query->where(
                'owner_user_id',
                $filters['owner_user_id']
            );
        }

        if (!empty($filters['custodian_user_id'])) {
            $query->where(
                'custodian_user_id',
                $filters['custodian_user_id']
            );
        }
    }

    /**
     * Keep only fields that can be edited by the caller.
     */
    private function onlyEditableFields(array $data): array
    {
        return array_intersect_key(
            $data,
            array_flip(self::EDITABLE_FIELDS)
        );
    }

    /**
     * Validate domain-level asset values.
     */
    private function validateAssetData(
        array $data,
        bool $partial = false
    ): void {
        $requiredFields = [
            'asset_code',
            'name',
            'asset_type',
            'classification',
            'criticality',
        ];

        if (!$partial) {
            foreach ($requiredFields as $field) {
                if (
                    !array_key_exists($field, $data)
                    || $data[$field] === null
                    || $data[$field] === ''
                ) {
                    throw ValidationException::withMessages([
                        $field => "The {$field} field is required.",
                    ]);
                }
            }
        }

        $enumFields = [
            'asset_type' => Asset::TYPES,
            'classification' => Asset::CLASSIFICATIONS,
            'criticality' => Asset::CRITICALITIES,
        ];

        foreach ($enumFields as $field => $allowedValues) {
            if (
                array_key_exists($field, $data)
                && !in_array($data[$field], $allowedValues, true)
            ) {
                throw ValidationException::withMessages([
                    $field => "The selected {$field} value is invalid.",
                ]);
            }
        }
    }
}
