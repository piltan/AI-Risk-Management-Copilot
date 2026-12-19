
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetRiskLink extends Model
{
    use HasUuids;

    public const TYPE_CAUSE = 'CAUSE';
    public const TYPE_VULNERABLE_ASSET = 'VULNERABLE_ASSET';
    public const TYPE_AFFECTED_ASSET = 'AFFECTED_ASSET';
    public const TYPE_CONTROL_ASSET = 'CONTROL_ASSET';
    public const TYPE_DEPENDENCY = 'DEPENDENCY';

    public const TYPES = [
        self::TYPE_CAUSE,
        self::TYPE_VULNERABLE_ASSET,
        self::TYPE_AFFECTED_ASSET,
        self::TYPE_CONTROL_ASSET,
        self::TYPE_DEPENDENCY,
    ];

    protected $table = 'asset_risk_links';

    protected $fillable = [
        'tenant_id',
        'asset_id',
        'risk_id',
        'relationship_type',
        'notes',
        'created_by',
    ];

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function risk(): BelongsTo
    {
        return $this->belongsTo(Risk::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'created_by'
        );
    }
}
