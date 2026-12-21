
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CorrectiveAction extends Model
{
    use HasUuids;

    public const PRIORITY_LOW = 'LOW';
    public const PRIORITY_MEDIUM = 'MEDIUM';
    public const PRIORITY_HIGH = 'HIGH';
    public const PRIORITY_CRITICAL = 'CRITICAL';

    public const PRIORITIES = [
        self::PRIORITY_LOW,
        self::PRIORITY_MEDIUM,
        self::PRIORITY_HIGH,
        self::PRIORITY_CRITICAL,
    ];

    public const STATUS_OPEN = 'OPEN';
    public const STATUS_ASSIGNED = 'ASSIGNED';
    public const STATUS_IN_PROGRESS = 'IN_PROGRESS';
    public const STATUS_COMPLETED = 'COMPLETED';
    public const STATUS_CANCELLED = 'CANCELLED';
    public const STATUS_CLOSED = 'CLOSED';

    public const STATUSES = [
        self::STATUS_OPEN,
        self::STATUS_ASSIGNED,
        self::STATUS_IN_PROGRESS,
        self::STATUS_COMPLETED,
        self::STATUS_CANCELLED,
        self::STATUS_CLOSED,
    ];

    public const VERIFICATION_PENDING = 'PENDING';
    public const VERIFICATION_EFFECTIVE = 'EFFECTIVE';
    public const VERIFICATION_PARTIALLY_EFFECTIVE = 'PARTIALLY_EFFECTIVE';
    public const VERIFICATION_INEFFECTIVE = 'INEFFECTIVE';
    public const VERIFICATION_REJECTED = 'REJECTED';

    public const VERIFICATION_STATUSES = [
        self::VERIFICATION_PENDING,
        self::VERIFICATION_EFFECTIVE,
        self::VERIFICATION_PARTIALLY_EFFECTIVE,
        self::VERIFICATION_INEFFECTIVE,
        self::VERIFICATION_REJECTED,
    ];

    protected $table = 'corrective_actions';

    protected $fillable = [
        'tenant_id',
        'action_code',
        'title',
        'description',
        'source_type',
        'source_id',
        'security_control_id',
        'assessment_id',
        'finding_description',
        'priority',
        'status',
        'owner_user_id',
        'assigned_by',
        'assigned_at',
        'started_at',
        'due_at',
        'completed_at',
        'completion_notes',
        'verification_status',
        'verified_by',
        'verified_at',
        'verification_notes',
        'closed_at',
        'closed_by',
        'evidence_references',
        'metadata',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'assigned_at' => 'datetime',
            'started_at' => 'datetime',
            'due_at' => 'datetime',
            'completed_at' => 'datetime',
            'verified_at' => 'datetime',
            'closed_at' => 'datetime',
            'evidence_references' => 'array',
            'metadata' => 'array',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function securityControl(): BelongsTo
    {
        return $this->belongsTo(
            SecurityControl::class,
            'security_control_id'
        );
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(
            SecurityControlAssessment::class,
            'assessment_id'
        );
    }

    public function history(): HasMany
    {
        return $this->hasMany(
            CorrectiveActionHistory::class,
            'corrective_action_id'
        );
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [
            self::STATUS_OPEN,
            self::STATUS_ASSIGNED,
            self::STATUS_IN_PROGRESS,
        ], true);
    }

    public function isOverdue(): bool
    {
        return $this->isOpen()
            && $this->due_at !== null
            && $this->due_at->isPast();
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    public function isClosed(): bool
    {
        return $this->status === self::STATUS_CLOSED;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function isVerifiedEffective(): bool
    {
        return $this->verification_status === self::VERIFICATION_EFFECTIVE;
    }

    public function requiresVerification(): bool
    {
        return $this->status === self::STATUS_COMPLETED
            && in_array($this->verification_status, [
                self::VERIFICATION_PENDING,
                self::VERIFICATION_PARTIALLY_EFFECTIVE,
                self::VERIFICATION_INEFFECTIVE,
                self::VERIFICATION_REJECTED,
            ], true);
    }

    public function canBeStarted(): bool
    {
        return in_array($this->status, [
            self::STATUS_OPEN,
            self::STATUS_ASSIGNED,
        ], true);
    }

    public function canBeCompleted(): bool
    {
        return $this->status === self::STATUS_IN_PROGRESS;
    }

    public function canBeClosed(): bool
    {
        return $this->status === self::STATUS_COMPLETED
            && $this->verification_status === self::VERIFICATION_EFFECTIVE;
    }
}
