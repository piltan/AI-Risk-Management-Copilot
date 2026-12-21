<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use LogicException;

class CorrectiveActionHistory extends Model
{
    use HasUuids;

    public const EVENT_CREATED = 'CREATED';
    public const EVENT_ASSIGNED = 'ASSIGNED';
    public const EVENT_STARTED = 'STARTED';
    public const EVENT_COMPLETED = 'COMPLETED';
    public const EVENT_VERIFIED = 'VERIFIED';
    public const EVENT_CLOSED = 'CLOSED';
    public const EVENT_CANCELLED = 'CANCELLED';
    public const EVENT_UPDATED = 'UPDATED';

    protected $table = 'corrective_action_histories';

    protected $fillable = [
        'tenant_id',
        'corrective_action_id',
        'event_type',
        'actor_user_id',
        'old_values',
        'new_values',
        'description',
        'metadata',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'metadata' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    public function correctiveAction(): BelongsTo
    {
        return $this->belongsTo(
            CorrectiveAction::class,
            'corrective_action_id'
        );
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'actor_user_id'
        );
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException(
                'Corrective action history records are append-only.'
            );
        });

        static::deleting(function (): never {
            throw new LogicException(
                'Corrective action history records cannot be deleted through the application.'
            );
        });
    }
}
