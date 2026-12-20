
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SecurityControlAssessment extends Model
{
    use HasUuids;

    public const STATUSES = [
        'DRAFT',
        'COMPLETED',
        'CANCELLED',
    ];

    public const EFFECTIVENESS_LEVELS = [
        'NOT_ASSESSED',
        'EFFECTIVE',
        'PARTIALLY_EFFECTIVE',
        'INEFFECTIVE',
    ];

    public const ASSESSMENT_METHODS = [
        'DOCUMENT_REVIEW',
        'INTERVIEW',
        'OBSERVATION',
        'TECHNICAL_TEST',
        'SAMPLING',
        'AUDIT',
        'AUTOMATED',
        'OTHER',
    ];

    protected $table = 'security_control_assessments';

    protected $fillable = [
        'tenant_id',
        'security_control_id',
        'assessment_reference',
        'assessment_status',
        'effectiveness',
        'assessment_method',
        'assessment_scope',
        'summary',
        'findings',
        'recommendations',
        'evidence_references',
        'metadata',
        'assessed_by',
        'assessed_at',
        'next_assessment_at',
    ];

    protected function casts(): array
    {
        return [
            'evidence_references' => 'array',
            'metadata' => 'array',
            'assessed_at' => 'datetime',
            'next_assessment_at' => 'datetime',
        ];
    }

    public function securityControl(): BelongsTo
    {
        return $this->belongsTo(
            SecurityControl::class,
            'security_control_id'
        );
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(
            Tenant::class,
            'tenant_id'
        );
    }

    public function assessor(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'assessed_by'
        );
    }

    public function isCompleted(): bool
    {
        return $this->assessment_status === 'COMPLETED';
    }

    public function isDraft(): bool
    {
        return $this->assessment_status === 'DRAFT';
    }

    public function isCancelled(): bool
    {
        return $this->assessment_status === 'CANCELLED';
    }

    public function isEffective(): bool
    {
        return $this->effectiveness === 'EFFECTIVE';
    }

    public function requiresFollowUp(): bool
    {
        return in_array(
            $this->effectiveness,
            ['PARTIALLY_EFFECTIVE', 'INEFFECTIVE'],
            true
        );
    }

    public function hasNextAssessment(): bool
    {
        return $this->next_assessment_at !== null;
    }
}
