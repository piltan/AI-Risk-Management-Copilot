
<?php

namespace App\Services\SecurityControls;

use App\Models\SecurityControl;
use App\Models\SecurityControlAssessment;
use App\Services\Tenant\TenantContextRunner;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;

class SecurityControlAssessmentService
{
    public function __construct(
        private readonly TenantContextRunner $tenantContext
    ) {
    }

    /**
     * List assessments for a security control.
     */
    public function indexForControl(
        string $tenantId,
        string $userId,
        string $controlId,
        array $filters = []
    ): LengthAwarePaginator {
        return $this->tenantContext->run(
            $tenantId,
            $userId,
            'securitycontrols.view',
            function () use ($tenantId, $controlId, $filters) {

                SecurityControl::query()
                    ->where('tenant_id', $tenantId)
                    ->findOrFail($controlId);

                $query = SecurityControlAssessment::query()
                    ->where('tenant_id', $tenantId)
                    ->where('security_control_id', $controlId)
                    ->with('assessor');

                if (!empty($filters['assessment_status'])) {
                    $query->where(
                        'assessment_status',
                        $filters['assessment_status']
                    );
                }

                if (!empty($filters['effectiveness'])) {
                    $query->where(
                        'effectiveness',
                        $filters['effectiveness']
                    );
                }

                if (!empty($filters['date_from'])) {
                    $query->whereDate(
                        'assessed_at',
                        '>=',
                        $filters['date_from']
                    );
                }

                if (!empty($filters['date_to'])) {
                    $query->whereDate(
                        'assessed_at',
                        '<=',
                        $filters['date_to']
                    );
                }

                $perPage = min(
                    max((int) ($filters['per_page'] ?? 15), 1),
                    100
                );

                return $query
                    ->orderByDesc('created_at')
                    ->paginate($perPage);
            }
        );
    }

    /**
     * Show a single assessment.
     */
    public function show(
        string $tenantId,
        string $userId,
        string $assessmentId
    ): SecurityControlAssessment {
        return $this->tenantContext->run(
            $tenantId,
            $userId,
            'securitycontrols.view',
            function () use ($tenantId, $assessmentId) {

                return SecurityControlAssessment::query()
                    ->where('tenant_id', $tenantId)
                    ->with(['assessor', 'securityControl'])
                    ->findOrFail($assessmentId);
            }
        );
    }

    /**
     * Create a draft assessment.
     */
    public function createDraft(
        string $tenantId,
        string $userId,
        string $controlId,
        array $data
    ): SecurityControlAssessment {
        return $this->tenantContext->run(
            $tenantId,
            $userId,
            'securitycontrols.create',
            function () use ($tenantId, $userId, $controlId, $data) {

                SecurityControl::query()
                    ->where('tenant_id', $tenantId)
                    ->findOrFail($controlId);

                $this->validateAssessmentMethod(
                    $data['assessment_method'] ?? null
                );

                $reference = $data['assessment_reference'] ?? null;

                if ($reference !== null) {
                    $exists = SecurityControlAssessment::query()
                        ->where('tenant_id', $tenantId)
                        ->where('assessment_reference', $reference)
                        ->exists();

                    if ($exists) {
                        throw ValidationException::withMessages([
                            'assessment_reference' =>
                                'This assessment reference already exists.',
                        ]);
                    }
                }

                return SecurityControlAssessment::create([
                    'tenant_id' => $tenantId,
                    'security_control_id' => $controlId,
                    'assessment_reference' => $reference,
                    'assessment_status' => 'DRAFT',
                    'effectiveness' => 'NOT_ASSESSED',
                    'assessment_method' =>
                        $data['assessment_method'] ?? null,
                    'assessment_scope' =>
                        $data['assessment_scope'] ?? null,
                    'summary' => $data['summary'] ?? null,
                    'findings' => $data['findings'] ?? null,
                    'recommendations' =>
                        $data['recommendations'] ?? null,
                    'evidence_references' =>
                        $data['evidence_references'] ?? [],
                    'metadata' => $data['metadata'] ?? [],
                ]);
            }
        );
    }

    /**
     * Complete a draft assessment and update control effectiveness.
     */
    public function complete(
        string $tenantId,
        string $userId,
        string $assessmentId,
        array $data
    ): SecurityControlAssessment {
        return $this->tenantContext->run(
            $tenantId,
            $userId,
            'securitycontrols.update',
            function () use ($tenantId, $userId, $assessmentId, $data) {

                $assessment = SecurityControlAssessment::query()
                    ->where('tenant_id', $tenantId)
                    ->lockForUpdate()
                    ->findOrFail($assessmentId);

                if ($assessment->assessment_status !== 'DRAFT') {
                    throw ValidationException::withMessages([
                        'assessment_status' =>
                            'Only draft assessments can be completed.',
                    ]);
                }

                $effectiveness = $data['effectiveness'] ?? null;

                if (!in_array(
                    $effectiveness,
                    SecurityControlAssessment::EFFECTIVENESS_LEVELS,
                    true
                ) || $effectiveness === 'NOT_ASSESSED') {
                    throw ValidationException::withMessages([
                        'effectiveness' =>
                            'A valid assessed effectiveness level is required.',
                    ]);
                }

                $this->validateAssessmentMethod(
                    $data['assessment_method']
                        ?? $assessment->assessment_method
                );

                $assessedAt = $data['assessed_at'] ?? now();

                $nextAssessmentAt =
                    $data['next_assessment_at'] ?? null;

                if (
                    $nextAssessmentAt !== null
                    && strtotime((string) $nextAssessmentAt)
                        <= strtotime((string) $assessedAt)
                ) {
                    throw ValidationException::withMessages([
                        'next_assessment_at' =>
                            'The next assessment date must be later than the assessment date.',
                    ]);
                }

                $assessment->fill([
                    'assessment_status' => 'COMPLETED',
                    'effectiveness' => $effectiveness,
                    'assessment_method' =>
                        $data['assessment_method']
                        ?? $assessment->assessment_method,
                    'assessment_scope' =>
                        $data['assessment_scope']
                        ?? $assessment->assessment_scope,
                    'summary' =>
                        $data['summary'] ?? $assessment->summary,
                    'findings' =>
                        $data['findings'] ?? $assessment->findings,
                    'recommendations' =>
                        $data['recommendations']
                        ?? $assessment->recommendations,
                    'evidence_references' =>
                        $data['evidence_references']
                        ?? $assessment->evidence_references,
                    'metadata' =>
                        $data['metadata'] ?? $assessment->metadata,
                    'assessed_by' => $userId,
                    'assessed_at' => $assessedAt,
                    'next_assessment_at' => $nextAssessmentAt,
                ]);

                $assessment->save();

                $control = SecurityControl::query()
                    ->where('tenant_id', $tenantId)
                    ->lockForUpdate()
                    ->findOrFail($assessment->security_control_id);

                $control->effectiveness = $effectiveness;
                $control->save();

                return $assessment->load([
                    'assessor',
                    'securityControl',
                ]);
            }
        );
    }

    /**
     * Cancel a draft assessment.
     */
    public function cancel(
        string $tenantId,
        string $userId,
        string $assessmentId
    ): SecurityControlAssessment {
        return $this->tenantContext->run(
            $tenantId,
            $userId,
            'securitycontrols.update',
            function () use ($tenantId, $assessmentId) {

                $assessment = SecurityControlAssessment::query()
                    ->where('tenant_id', $tenantId)
                    ->lockForUpdate()
                    ->findOrFail($assessmentId);

                if ($assessment->assessment_status !== 'DRAFT') {
                    throw ValidationException::withMessages([
                        'assessment_status' =>
                            'Only draft assessments can be cancelled.',
                    ]);
                }

                $assessment->assessment_status = 'CANCELLED';
                $assessment->save();

                return $assessment;
            }
        );
    }

    /**
     * Validate the assessment method.
     */
    private function validateAssessmentMethod(
        ?string $method
    ): void {
        if (
            $method !== null
            && !in_array(
                $method,
                SecurityControlAssessment::ASSESSMENT_METHODS,
                true
            )
        ) {
            throw ValidationException::withMessages([
                'assessment_method' =>
                    'The selected assessment method is invalid.',
            ]);
        }
    }
}
