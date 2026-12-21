
<?php

namespace App\Services\CorrectiveActions;

use App\Models\CorrectiveAction;
use App\Models\CorrectiveActionHistory;
use App\Models\SecurityControl;
use App\Models\SecurityControlAssessment;
use App\Services\Tenant\TenantContextRunner;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CorrectiveActionManagementService
{
    public function __construct(
        private readonly TenantContextRunner $tenantContextRunner
    ) {
    }

    /**
     * List corrective actions with filters and pagination.
     */
    public function index(
        string $tenantId,
        string $userId,
        array $filters = []
    ): array {
        $filters = Validator::make($filters, [
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in(CorrectiveAction::STATUSES)],
            'priority' => ['nullable', Rule::in(CorrectiveAction::PRIORITIES)],
            'verification_status' => [
                'nullable',
                Rule::in(CorrectiveAction::VERIFICATION_STATUSES),
            ],
            'owner_user_id' => ['nullable', 'uuid'],
            'source_type' => ['nullable', 'string', 'max:100'],
            'security_control_id' => ['nullable', 'uuid'],
            'assessment_id' => ['nullable', 'uuid'],
            'overdue' => ['nullable', 'boolean'],
            'due_from' => ['nullable', 'date'],
            'due_to' => ['nullable', 'date', 'after_or_equal:due_from'],
            'sort_by' => [
                'nullable',
                Rule::in([
                    'action_code',
                    'title',
                    'priority',
                    'status',
                    'due_at',
                    'created_at',
                    'updated_at',
                ]),
            ],
            'sort_direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ])->validate();

        return $this->tenantContextRunner->run(
            $tenantId,
            $userId,
            'correctiveactions.view',
            function () use ($tenantId, $filters): array {
                $query = CorrectiveAction::query()
                    ->where('corrective_actions.tenant_id', $tenantId)
                    ->with([
                        'owner',
                        'creator',
                        'assigner',
                        'verifier',
                        'securityControl',
                        'assessment',
                    ]);

                $this->applyFilters($query, $filters);

                $sortBy = $filters['sort_by'] ?? 'created_at';
                $sortDirection = $filters['sort_direction'] ?? 'desc';

                $query->orderBy('corrective_actions.' . $sortBy, $sortDirection)
                    ->orderBy('corrective_actions.id');

                $paginator = $query->paginate($filters['per_page'] ?? 20);

                return [
                    'items' => $paginator->items(),
                    'pagination' => [
                        'current_page' => $paginator->currentPage(),
                        'per_page' => $paginator->perPage(),
                        'total' => $paginator->total(),
                        'last_page' => $paginator->lastPage(),
                        'from' => $paginator->firstItem(),
                        'to' => $paginator->lastItem(),
                    ],
                    'filters' => $filters,
                    'generated_at' => now()->toIso8601String(),
                ];
            }
        );
    }

    /**
     * Show one corrective action and its history.
     */
    public function show(
        string $tenantId,
        string $userId,
        string $actionId
    ): CorrectiveAction {
        return $this->tenantContextRunner->run(
            $tenantId,
            $userId,
            'correctiveactions.view',
            function () use ($tenantId, $actionId): CorrectiveAction {
                return $this->findAction($tenantId, $actionId)
                    ->load([
                        'owner',
                        'creator',
                        'assigner',
                        'verifier',
                        'closer',
                        'securityControl',
                        'assessment',
                        'history',
                    ]);
            }
        );
    }

    /**
     * Create a corrective action.
     */
    public function create(
        string $tenantId,
        string $userId,
        array $data
    ): CorrectiveAction {
        $data = Validator::make($data, [
            'action_code' => ['required', 'string', 'max:100'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'source_type' => ['nullable', 'string', 'max:100'],
            'source_id' => ['nullable', 'uuid'],
            'security_control_id' => ['nullable', 'uuid'],
            'assessment_id' => ['nullable', 'uuid'],
            'finding_description' => ['nullable', 'string'],
            'priority' => [
                'nullable',
                Rule::in(CorrectiveAction::PRIORITIES),
            ],
            'owner_user_id' => ['nullable', 'uuid'],
            'due_at' => ['nullable', 'date', 'after:now'],
            'evidence_references' => ['nullable', 'array', 'max:100'],
            'metadata' => ['nullable', 'array'],
        ])->validate();

        return $this->tenantContextRunner->run(
            $tenantId,
            $userId,
            'correctiveactions.create',
            function () use ($tenantId, $userId, $data): CorrectiveAction {
                $this->assertUniqueActionCode(
                    $tenantId,
                    $data['action_code']
                );

                $this->assertRelatedRecords(
                    $tenantId,
                    $data['security_control_id'] ?? null,
                    $data['assessment_id'] ?? null
                );

                if (
                    !empty($data['assessment_id'])
                    && empty($data['security_control_id'])
                ) {
                    $assessment = SecurityControlAssessment::query()
                        ->where('tenant_id', $tenantId)
                        ->findOrFail($data['assessment_id']);

                    $data['security_control_id'] = $assessment->security_control_id;
                }

                $ownerUserId = $data['owner_user_id'] ?? null;

                $action = CorrectiveAction::query()->create([
                    'tenant_id' => $tenantId,
                    'action_code' => $data['action_code'],
                    'title' => $data['title'],
                    'description' => $data['description'] ?? null,
                    'source_type' => $data['source_type'] ?? null,
                    'source_id' => $data['source_id'] ?? null,
                    'security_control_id' => $data['security_control_id'] ?? null,
                    'assessment_id' => $data['assessment_id'] ?? null,
                    'finding_description' => $data['finding_description'] ?? null,
                    'priority' => $data['priority'] ?? CorrectiveAction::PRIORITY_MEDIUM,
                    'status' => $ownerUserId
                        ? CorrectiveAction::STATUS_ASSIGNED
                        : CorrectiveAction::STATUS_OPEN,
                    'owner_user_id' => $ownerUserId,
                    'assigned_by' => $ownerUserId ? $userId : null,
                    'assigned_at' => $ownerUserId ? now() : null,
                    'due_at' => $data['due_at'] ?? null,
                    'evidence_references' => $data['evidence_references'] ?? [],
                    'metadata' => $data['metadata'] ?? [],
                    'verification_status' => CorrectiveAction::VERIFICATION_PENDING,
                    'created_by' => $userId,
                ]);

                $this->recordHistory(
                    $action,
                    CorrectiveActionHistory::EVENT_CREATED,
                    $userId,
                    [],
                    $this->stateSnapshot($action),
                    'اقدام اصلاحی ایجاد شد.'
                );

                if ($ownerUserId) {
                    $this->recordHistory(
                        $action,
                        CorrectiveActionHistory::EVENT_ASSIGNED,
                        $userId,
                        [],
                        [
                            'owner_user_id' => $ownerUserId,
                            'assigned_by' => $userId,
                            'assigned_at' => $this->formatValue($action->assigned_at),
                            'due_at' => $this->formatValue($action->due_at),
                        ],
                        'اقدام اصلاحی هنگام ایجاد به مسئول تخصیص داده شد.'
                    );
                }

                return $action->load([
                    'owner',
                    'creator',
                    'securityControl',
                    'assessment',
                ]);
            }
        );
    }

    /**
     * Assign or reassign an action to an owner.
     */
    public function assign(
        string $tenantId,
        string $userId,
        string $actionId,
        string $ownerUserId,
        ?string $dueAt = null
    ): CorrectiveAction {
        $data = Validator::make([
            'owner_user_id' => $ownerUserId,
            'due_at' => $dueAt,
        ], [
            'owner_user_id' => ['required', 'uuid'],
            'due_at' => ['nullable', 'date', 'after:now'],
        ])->validate();

        return $this->tenantContextRunner->run(
            $tenantId,
            $userId,
            'correctiveactions.assign',
            function () use (
                $tenantId,
                $actionId,
                $userId,
                $data
            ): CorrectiveAction {
                $action = $this->lockAction($tenantId, $actionId);

                if (in_array($action->status, [
                    CorrectiveAction::STATUS_COMPLETED,
                    CorrectiveAction::STATUS_CANCELLED,
                    CorrectiveAction::STATUS_CLOSED,
                ], true)) {
                    throw ValidationException::withMessages([
                        'status' => 'این اقدام در وضعیت فعلی قابل تخصیص نیست.',
                    ]);
                }

                $oldValues = $this->stateSnapshot($action);

                $action->owner_user_id = $data['owner_user_id'];
                $action->assigned_by = $userId;
                $action->assigned_at = now();

                if (array_key_exists('due_at', $data)) {
                    $action->due_at = $data['due_at'];
                }

                if ($action->status === CorrectiveAction::STATUS_OPEN) {
                    $action->status = CorrectiveAction::STATUS_ASSIGNED;
                }

                $action->save();

                $this->recordHistory(
                    $action,
                    CorrectiveActionHistory::EVENT_ASSIGNED,
                    $userId,
                    $oldValues,
                    $this->stateSnapshot($action),
                    'مسئول اقدام اصلاحی یا مهلت انجام آن تغییر کرد.'
                );

                return $action->fresh([
                    'owner',
                    'assigner',
                    'securityControl',
                    'assessment',
                ]);
            }
        );
    }

    /**
     * Start execution of an assigned action.
     */
    public function start(
        string $tenantId,
        string $userId,
        string $actionId
    ): CorrectiveAction {
        return $this->tenantContextRunner->run(
            $tenantId,
            $userId,
            'correctiveactions.update',
            function () use ($tenantId, $userId, $actionId): CorrectiveAction {
                $action = $this->lockAction($tenantId, $actionId);

                if (!$action->canBeStarted()) {
                    throw ValidationException::withMessages([
                        'status' => 'این اقدام در وضعیت فعلی قابل شروع نیست.',
                    ]);
                }

                if (!$action->owner_user_id) {
                    throw ValidationException::withMessages([
                        'owner_user_id' => 'ابتدا باید مسئول اقدام تعیین شود.',
                    ]);
                }

                $oldValues = $this->stateSnapshot($action);

                $action->status = CorrectiveAction::STATUS_IN_PROGRESS;
                $action->started_at = now();
                $action->save();

                $this->recordHistory(
                    $action,
                    CorrectiveActionHistory::EVENT_STARTED,
                    $userId,
                    $oldValues,
                    $this->stateSnapshot($action),
                    'اجرای اقدام اصلاحی آغاز شد.'
                );

                return $action->fresh([
                    'owner',
                    'securityControl',
                    'assessment',
                ]);
            }
        );
    }

    /**
     * Complete execution of an action.
     */
    public function complete(
        string $tenantId,
        string $userId,
        string $actionId,
        array $data
    ): CorrectiveAction {
        $data = Validator::make($data, [
            'completion_notes' => ['required', 'string', 'min:5'],
            'evidence_references' => ['nullable', 'array', 'max:100'],
        ])->validate();

        return $this->tenantContextRunner->run(
            $tenantId,
            $userId,
            'correctiveactions.update',
            function () use (
                $tenantId,
                $userId,
                $actionId,
                $data
            ): CorrectiveAction {
                $action = $this->lockAction($tenantId, $actionId);

                if (!$action->canBeCompleted()) {
                    throw ValidationException::withMessages([
                        'status' => 'فقط اقدام در حال اجرا قابل تکمیل است.',
                    ]);
                }

                $oldValues = $this->stateSnapshot($action);

                $action->status = CorrectiveAction::STATUS_COMPLETED;
                $action->completed_at = now();
                $action->completion_notes = $data['completion_notes'];

                if (array_key_exists('evidence_references', $data)) {
                    $action->evidence_references = $data['evidence_references'];
                }

                $action->verification_status = CorrectiveAction::VERIFICATION_PENDING;
                $action->save();

                $this->recordHistory(
                    $action,
                    CorrectiveActionHistory::EVENT_COMPLETED,
                    $userId,
                    $oldValues,
                    $this->stateSnapshot($action),
                    'اقدام اصلاحی تکمیل شد و برای ارزیابی اثربخشی آماده است.'
                );

                return $action->fresh([
                    'owner',
                    'securityControl',
                    'assessment',
                ]);
            }
        );
    }

    /**
     * Verify the effectiveness of a completed action.
     */
    public function verify(
        string $tenantId,
        string $userId,
        string $actionId,
        array $data
    ): CorrectiveAction {
        $data = Validator::make($data, [
            'verification_status' => [
                'required',
                Rule::in([
                    CorrectiveAction::VERIFICATION_EFFECTIVE,
                    CorrectiveAction::VERIFICATION_PARTIALLY_EFFECTIVE,
                    CorrectiveAction::VERIFICATION_INEFFECTIVE,
                    CorrectiveAction::VERIFICATION_REJECTED,
                ]),
            ],
            'verification_notes' => ['required', 'string', 'min:5'],
        ])->validate();

        return $this->tenantContextRunner->run(
            $tenantId,
            $userId,
            'correctiveactions.verify',
            function () use (
                $tenantId,
                $userId,
                $actionId,
                $data
            ): CorrectiveAction {
                $action = $this->lockAction($tenantId, $actionId);

                if ($action->status !== CorrectiveAction::STATUS_COMPLETED) {
                    throw ValidationException::withMessages([
                        'status' => 'فقط اقدام تکمیل‌شده قابل ارزیابی اثربخشی است.',
                    ]);
                }

                if ($action->verification_status === CorrectiveAction::VERIFICATION_EFFECTIVE) {
                    throw ValidationException::withMessages([
                        'verification_status' => 'اقدام تأییدشده و مؤثر قابل ارزیابی مجدد نیست.',
                    ]);
                }

                $oldValues = $this->stateSnapshot($action);

                $action->verification_status = $data['verification_status'];
                $action->verification_notes = $data['verification_notes'];
                $action->verified_by = $userId;
                $action->verified_at = now();
                $action->save();

                $this->recordHistory(
                    $action,
                    CorrectiveActionHistory::EVENT_VERIFIED,
                    $userId,
                    $oldValues,
                    $this->stateSnapshot($action),
                    'نتیجه ارزیابی اثربخشی اقدام اصلاحی ثبت شد.',
                    [
                        'verification_status' => $data['verification_status'],
                    ]
                );

                return $action->fresh([
                    'owner',
                    'verifier',
                    'securityControl',
                    'assessment',
                ]);
            }
        );
    }

    /**
     * Close an effectively verified action.
     */
    public function close(
        string $tenantId,
        string $userId,
        string $actionId
    ): CorrectiveAction {
        return $this->tenantContextRunner->run(
            $tenantId,
            $userId,
            'correctiveactions.close',
            function () use (
                $tenantId,
                $userId,
                $actionId
            ): CorrectiveAction {
                $action = $this->lockAction($tenantId, $actionId);

                if (!$action->canBeClosed()) {
                    throw ValidationException::withMessages([
                        'verification_status' => 'برای بستن اقدام، ابتدا باید اثربخشی آن تأیید شود.',
                    ]);
                }

                $oldValues = $this->stateSnapshot($action);

                $action->status = CorrectiveAction::STATUS_CLOSED;
                $action->closed_at = now();
                $action->closed_by = $userId;
                $action->save();

                $this->recordHistory(
                    $action,
                    CorrectiveActionHistory::EVENT_CLOSED,
                    $userId,
                    $oldValues,
                    $this->stateSnapshot($action),
                    'اقدام اصلاحی پس از تأیید اثربخشی بسته شد.'
                );

                return $action->fresh([
                    'owner',
                    'verifier',
                    'closer',
                    'securityControl',
                    'assessment',
                ]);
            }
        );
    }

    /**
     * Cancel an action that has not been completed or closed.
     */
    public function cancel(
        string $tenantId,
        string $userId,
        string $actionId,
        string $reason
    ): CorrectiveAction {
        $data = Validator::make([
            'reason' => $reason,
        ], [
            'reason' => ['required', 'string', 'min:5', 'max:5000'],
        ])->validate();

        return $this->tenantContextRunner->run(
            $tenantId,
            $userId,
            'correctiveactions.update',
            function () use (
                $tenantId,
                $userId,
                $actionId,
                $data
            ): CorrectiveAction {
                $action = $this->lockAction($tenantId, $actionId);

                if (in_array($action->status, [
                    CorrectiveAction::STATUS_COMPLETED,
                    CorrectiveAction::STATUS_CANCELLED,
                    CorrectiveAction::STATUS_CLOSED,
                ], true)) {
                    throw ValidationException::withMessages([
                        'status' => 'این اقدام در وضعیت فعلی قابل لغو نیست.',
                    ]);
                }

                $oldValues = $this->stateSnapshot($action);

                $metadata = $action->metadata ?? [];
                $metadata['cancellation_reason'] = $data['reason'];
                $metadata['cancelled_at'] = now()->toIso8601String();

                $action->metadata = $metadata;
                $action->status = CorrectiveAction::STATUS_CANCELLED;
                $action->save();

                $this->recordHistory(
                    $action,
                    CorrectiveActionHistory::EVENT_CANCELLED,
                    $userId,
                    $oldValues,
                    $this->stateSnapshot($action),
                    'اقدام اصلاحی لغو شد.',
                    [
                        'cancellation_reason' => $data['reason'],
                    ]
                );

                return $action->fresh([
                    'owner',
                    'creator',
                    'securityControl',
                    'assessment',
                ]);
            }
        );
    }

    /**
     * Create an immutable history entry for an action event.
     */
    private function recordHistory(
        CorrectiveAction $action,
        string $eventType,
        string $actorUserId,
        array $oldValues,
        array $newValues,
        ?string $description = null,
        array $metadata = []
    ): void {
        CorrectiveActionHistory::query()->create([
            'tenant_id' => $action->tenant_id,
            'corrective_action_id' => $action->getKey(),
            'event_type' => $eventType,
            'actor_user_id' => $actorUserId,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'description' => $description,
            'metadata' => $metadata,
            'occurred_at' => now(),
        ]);
    }

    /**
     * Capture relevant action fields for audit history.
     */
    private function stateSnapshot(CorrectiveAction $action): array
    {
        $fields = [
            'action_code',
            'title',
            'priority',
            'status',
            'owner_user_id',
            'assigned_by',
            'assigned_at',
            'due_at',
            'started_at',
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
        ];

        $snapshot = [];

        foreach ($fields as $field) {
            $snapshot[$field] = $this->formatValue(
                $action->getAttribute($field)
            );
        }

        return $snapshot;
    }

    /**
     * Normalize values before storing them as JSON.
     */
    private function formatValue(mixed $value): mixed
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format(DateTimeInterface::ATOM);
        }

        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = $this->formatValue($item);
            }
        }

        return $value;
    }

    /**
     * Apply list filters.
     */
    private function applyFilters(
        Builder $query,
        array $filters
    ): void {
        if (!empty($filters['search'])) {
            $search = '%' . addcslashes($filters['search'], '%_\\') . '%';

            $query->where(function (Builder $searchQuery) use ($search): void {
                $searchQuery
                    ->where('corrective_actions.action_code', 'ILIKE', $search)
                    ->orWhere('corrective_actions.title', 'ILIKE', $search)
                    ->orWhere('corrective_actions.description', 'ILIKE', $search)
                    ->orWhere('corrective_actions.finding_description', 'ILIKE', $search);
            });
        }

        foreach ([
            'status',
            'priority',
            'verification_status',
            'owner_user_id',
            'source_type',
            'security_control_id',
            'assessment_id',
        ] as $field) {
            if (!empty($filters[$field])) {
                $query->where('corrective_actions.' . $field, $filters[$field]);
            }
        }

        if (array_key_exists('overdue', $filters)) {
            if ($filters['overdue']) {
                $query->whereNotNull('corrective_actions.due_at')
                    ->where('corrective_actions.due_at', '<', now())
                    ->whereIn('corrective_actions.status', [
                        CorrectiveAction::STATUS_OPEN,
                        CorrectiveAction::STATUS_ASSIGNED,
                        CorrectiveAction::STATUS_IN_PROGRESS,
                    ]);
            }
        }

        if (!empty($filters['due_from'])) {
            $query->whereDate(
                'corrective_actions.due_at',
                '>=',
                $filters['due_from']
            );
        }

        if (!empty($filters['due_to'])) {
            $query->whereDate(
                'corrective_actions.due_at',
                '<=',
                $filters['due_to']
            );
        }
    }

    /**
     * Find an action within the current tenant.
     */
    private function findAction(
        string $tenantId,
        string $actionId
    ): CorrectiveAction {
        return CorrectiveAction::query()
            ->where('tenant_id', $tenantId)
            ->findOrFail($actionId);
    }

    /**
     * Lock an action for a state transition.
     */
    private function lockAction(
        string $tenantId,
        string $actionId
    ): CorrectiveAction {
        return CorrectiveAction::query()
            ->where('tenant_id', $tenantId)
            ->whereKey($actionId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * Ensure action code is unique within the tenant.
     */
    private function assertUniqueActionCode(
        string $tenantId,
        string $actionCode
    ): void {
        $exists = CorrectiveAction::query()
            ->where('tenant_id', $tenantId)
            ->where('action_code', $actionCode)
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'action_code' => 'این کد اقدام قبلاً در سازمان ثبت شده است.',
            ]);
        }
    }

    /**
     * Ensure linked records belong to the same tenant.
     */
    private function assertRelatedRecords(
        string $tenantId,
        ?string $securityControlId,
        ?string $assessmentId
    ): void {
        if ($securityControlId !== null) {
            $controlExists = SecurityControl::query()
                ->where('tenant_id', $tenantId)
                ->whereKey($securityControlId)
                ->exists();

            if (!$controlExists) {
                throw ValidationException::withMessages([
                    'security_control_id' => 'کنترل انتخاب‌شده معتبر نیست.',
                ]);
            }
        }

        if ($assessmentId !== null) {
            $assessment = SecurityControlAssessment::query()
                ->where('tenant_id', $tenantId)
                ->whereKey($assessmentId)
                ->first();

            if (!$assessment) {
                throw ValidationException::withMessages([
                    'assessment_id' => 'ارزیابی انتخاب‌شده معتبر نیست.',
                ]);
            }

            if (
                $securityControlId !== null
                && $assessment->security_control_id !== $securityControlId
            ) {
                throw ValidationException::withMessages([
                    'assessment_id' => 'ارزیابی انتخاب‌شده متعلق به کنترل تعیین‌شده نیست.',
                ]);
            }
        }
    }
}
