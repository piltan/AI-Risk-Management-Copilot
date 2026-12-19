
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Asset extends Model
{
    use HasUuids;

    public const TYPE_INFORMATION = 'INFORMATION';
    public const TYPE_SOFTWARE = 'SOFTWARE';
    public const TYPE_HARDWARE = 'HARDWARE';
    public const TYPE_INFRASTRUCTURE = 'INFRASTRUCTURE';
    public const TYPE_SERVICE = 'SERVICE';
    public const TYPE_PERSONNEL = 'PERSONNEL';
    public const TYPE_OTHER = 'OTHER';

    public const TYPES = [
        self::TYPE_INFORMATION,
        self::TYPE_SOFTWARE,
        self::TYPE_HARDWARE,
        self::TYPE_INFRASTRUCTURE,
        self::TYPE_SERVICE,
        self::TYPE_PERSONNEL,
        self::TYPE_OTHER,
    ];

    public const CLASSIFICATION_PUBLIC = 'PUBLIC';
    public const CLASSIFICATION_INTERNAL = 'INTERNAL';
    public const CLASSIFICATION_CONFIDENTIAL = 'CONFIDENTIAL';
    public const CLASSIFICATION_RESTRICTED = 'RESTRICTED';

    public const CLASSIFICATIONS = [
        self::CLASSIFICATION_PUBLIC,
        self::CLASSIFICATION_INTERNAL,
        self::CLASSIFICATION_CONFIDENTIAL,
        self::CLASSIFICATION_RESTRICTED,
    ];

    public const CRITICALITY_LOW = 'LOW';
    public const CRITICALITY_MEDIUM = 'MEDIUM';
    public const CRITICALITY_HIGH = 'HIGH';
    public const CRITICALITY_CRITICAL = 'CRITICAL';

    public const CRITICALITIES = [
        self::CRITICALITY_LOW,
        self::CRITICALITY_MEDIUM,
        self::CRITICALITY_HIGH,
        self::CRITICALITY_CRITICAL,
    ];

    public const STATUS_DRAFT = 'DRAFT';
    public const STATUS_ACTIVE = 'ACTIVE';
    public const STATUS_INACTIVE = 'INACTIVE';
    public const STATUS_UNDER_MAINTENANCE = 'UNDER_MAINTENANCE';
    public const STATUS_RETIRED = 'RETIRED';
    public const STATUS_DISPOSED = 'DISPOSED';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_ACTIVE,
        self::STATUS_INACTIVE,
        self::STATUS_UNDER_MAINTENANCE,
        self::STATUS_RETIRED,
        self::STATUS_DISPOSED,
    ];

    protected $table = 'assets';

    protected $fillable = [
        'tenant_id',
        'asset_code',
        'name',
        'description',
        'asset_type',
        'classification',
        'criticality',
        'status',
        'owner_user_id',
        'custodian_user_id',
        'created_by',
        'location',
        'acquired_at',
        'retired_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'acquired_at' => 'date',
            'retired_at' => 'date',
            'metadata' => 'array',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'owner_user_id'
        );
    }

    public function custodian(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'custodian_user_id'
        );
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'created_by'
        );
    }

    /**
     * All relationship records connecting this asset to risks.
     */
    public function riskLinks(): HasMany
    {
        return $this->hasMany(
            AssetRiskLink::class,
            'asset_id'
        )->where('tenant_id', $this->tenant_id);
    }

    /**
     * Risks associated with this asset.
     */
    public function risks(): BelongsToMany
    {
        return $this->belongsToMany(
            Risk::class,
            'asset_risk_links',
            'asset_id',
            'risk_id'
        )
            ->withPivot([
                'id',
                'tenant_id',
                'relationship_type',
                'notes',
                'created_by',
            ])
            ->withTimestamps()
            ->wherePivot('tenant_id', $this->tenant_id);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isRetired(): bool
    {
        return $this->status === self::STATUS_RETIRED;
    }

    public function isCritical(): bool
    {
        return $this->criticality === self::CRITICALITY_CRITICAL;
    }

    public function isConfidential(): bool
    {
        return in_array(
            $this->classification,
            [
                self::CLASSIFICATION_CONFIDENTIAL,
                self::CLASSIFICATION_RESTRICTED,
            ],
            true
        );
    }
}
