
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Risk extends Model
{
    use HasUuids;

    public const STATUS_DRAFT = 'DRAFT';
    public const STATUS_OPEN = 'OPEN';
    public const STATUS_UNDER_TREATMENT = 'UNDER_TREATMENT';
    public const STATUS_ACCEPTED = 'ACCEPTED';
    public const STATUS_CLOSED = 'CLOSED';
    public const STATUS_ARCHIVED = 'ARCHIVED';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_OPEN,
        self::STATUS_UNDER_TREATMENT,
        self::STATUS_ACCEPTED,
        self::STATUS_CLOSED,
        self::STATUS_ARCHIVED,
    ];

    protected $table = 'risks';

    protected $fillable = [
        'tenant_id',
        'code',
        'title',
        'description',
        'category_code',
        'source',
        'cause',
        'event',
        'consequence',
        'status',
        'owner_user_id',
        'created_by',
        'identified_at',
        'next_review_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'identified_at' => 'datetime',
            'next_review_at' => 'datetime',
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

    /**
     * All asset-risk relationship records for this risk.
     */
    public function assetLinks(): HasMany
    {
        return $this->hasMany(
            AssetRiskLink::class,
            'risk_id'
        )->where('tenant_id', $this->tenant_id);
    }

    /**
     * Assets associated with this risk.
     */
    public function assets(): BelongsToMany
    {
        return $this->belongsToMany(
            Asset::class,
            'asset_risk_links',
            'risk_id',
            'asset_id'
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

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    public function isArchived(): bool
    {
        return $this->status === self::STATUS_ARCHIVED;
    }
}
