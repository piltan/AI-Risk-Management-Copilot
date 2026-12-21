
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class RolePermissionAudit extends Model
{
    use HasUuids;

    public const EVENT_GRANTED = 'PERMISSION_GRANTED';
    public const EVENT_REVOKED = 'PERMISSION_REVOKED';

    public const EVENT_TYPES = [
        self::EVENT_GRANTED,
        self::EVENT_REVOKED,
    ];

    protected $table = 'role_permission_audits';

    protected $fillable = [
        'tenant_id',
        'event_type',
        'actor_user_id',
        'actor_role_code',
        'target_role_id',
        'target_role_code',
        'permission_id',
        'permission_code',
        'role_permission_id',
        'source',
        'metadata',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(
            Tenant::class,
            'tenant_id'
        );
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'actor_user_id'
        );
    }

    public function targetRole(): BelongsTo
    {
        return $this->belongsTo(
            TenantRole::class,
            'target_role_id'
        );
    }

    public function permission(): BelongsTo
    {
        return $this->belongsTo(
            Permission::class,
            'permission_id'
        );
    }

    public function isGranted(): bool
    {
        return $this->event_type === self::EVENT_GRANTED;
    }

    public function isRevoked(): bool
    {
        return $this->event_type === self::EVENT_REVOKED;
    }

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException(
                'Role permission audit records are immutable.'
            );
        });

        static::deleting(function () {
            throw new LogicException(
                'Role permission audit records cannot be deleted.'
            );
        });
    }
}
