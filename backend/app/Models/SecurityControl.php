
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class SecurityControl extends Model
{
    use HasUuids;

    public const TYPE_PREVENTIVE = 'PREVENTIVE';
    public const TYPE_DETECTIVE = 'DETECTIVE';
    public const TYPE_CORRECTIVE = 'CORRECTIVE';

    public const TYPES = [
        self::TYPE_PREVENTIVE,
        self::TYPE_DETECTIVE,
        self::TYPE_CORRECTIVE,
    ];

    public const STATUS_NOT_IMPLEMENTED = 'NOT_IMPLEMENTED';
    public const STATUS_PLANNED = 'PLANNED';
    public const STATUS_IMPLEMENTED = 'IMPLEMENTED';
    public const STATUS_PARTIALLY_IMPLEMENTED = 'PARTIALLY_IMPLEMENTED';
    public const STATUS_NOT_APPLICABLE = 'NOT_APPLICABLE';

    public const IMPLEMENTATION_STATUSES = [
        self::STATUS_NOT_IMPLEMENTED,
        self::STATUS_PLANNED,
        self::STATUS_IMPLEMENTED,
        self::STATUS_PARTIALLY_IMPLEMENTED,
        self::STATUS_NOT_APPLICABLE,
    ];

    public const EFFECTIVENESS_NOT_ASSESSED = 'NOT_ASSESSED';
    public const EFFECTIVENESS_EFFECTIVE = 'EFFECTIVE';
    public const EFFECTIVENESS_PARTIALLY_EFFECTIVE = 'PARTIALLY_EFFECTIVE';
    public const EFFECTIVENESS_INEFFECTIVE = 'INEFFECTIVE';

    public const EFFECTIVENESS_LEVELS = [
        self::EFFECTIVENESS_NOT_ASSESSED,
        self::EFFECTIVENESS_EFFECTIVE,
        self::EFFECTIVENESS_PARTIALLY_EFFECTIVE,
        self::EFFECTIVENESS_INEFFECTIVE,
    ];

    protected $table = 'security_controls';

    protected $fillable = [
        'tenant_id',
        'control_code',
        'name',
        'description',
        'control_domain',
        'control_type',
        'implementation_status',
        'effectiveness',
        'control_objective',
        'implementation_guidance',
        'operating_procedure',
        'frequency',
        'owner_user_id',
        'frameworks',
        'evidence_requirements',
        'metadata',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'frameworks' => 'array',
            'evidence_requirements' => 'array',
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

    public function creator(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'created_by'
        );
    }

    public function riskLinks(): HasMany
    {
        return $this->hasMany(
            SecurityControlRiskLink::class,
            'security_control_id'
        );
    }

    public function assetLinks(): HasMany
    {
        return $this->hasMany(
            SecurityControlAssetLink::class,
            'security_control_id'
        );
    }

    public function assessments(): HasMany
    {
        return $this->hasMany(
            SecurityControlAssessment::class,
            'security_control_id'
        );
    }

    public function risks(): BelongsToMany
    {
        return $this->belongsToMany(
            Risk::class,
            'security_control_risk_links',
            'security_control_id',
            'risk_id'
        )
            ->withPivot([
                'id',
                'tenant_id',
                'relationship_type',
                'notes',
                'created_by',
            ])
            ->withTimestamps();
    }

    public function assets(): BelongsToMany
    {
        return $this->belongsToMany(
            Asset::class,
            'security_control_asset_links',
            'security_control_id',
            'asset_id'
        )
            ->withPivot([
                'id',
                'tenant_id',
                'relationship_type',
                'notes',
                'created_by',
            ])
            ->withTimestamps();
    }

    public function isImplemented(): bool
    {
        return $this->implementation_status === self::STATUS_IMPLEMENTED;
    }

    public function isEffective(): bool
    {
        return $this->effectiveness === self::EFFECTIVENESS_EFFECTIVE;
    }

    public function requiresAssessment(): bool
    {
        return $this->effectiveness === self::EFFECTIVENESS_NOT_ASSESSED;
    }

    public function isPreventive(): bool
    {
        return $this->control_type === self::TYPE_PREVENTIVE;
    }

    public function isApplicable(): bool
    {
        return $this->implementation_status !== self::STATUS_NOT_APPLICABLE;
    }
}
