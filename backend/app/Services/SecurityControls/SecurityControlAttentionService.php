
<?php

namespace App\Services\SecurityControls;

use App\Models\SecurityControl;
use App\Services\Tenant\TenantContextRunner;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class SecurityControlAttentionService
{
    public function __construct(
        private readonly TenantContextRunner $tenantContextRunner
    ) {
    }

    /**
     * Return paginated controls requiring management attention.
     */
    public function index(
        string $tenantId,
        string $userId,
        array $filters = []
    ): array {
        $filters = $this->validateFilters($filters);

        return $this->tenantContextRunner->run(
            $tenantId,
            $userId,
            'securitycontrols.view',
            function () use ($tenantId, $filters): array {
                $query = SecurityControl::query()
                    ->where('security_controls.tenant_id', $tenantId)
                    ->with([
                        'owner',
                        'creator',
                    ]);

                $this->applyFilters($query, $filters);

                $query->where(function (Builder $attentionQuery) use ($filters): void {
                    $attentionQuery
                        ->whereIn('security_controls.implementation_status', [
                            'NOT_IMPLEMENTED',
                            'PARTIALLY_IMPLEMENTED',
                        ])
                        ->orWhereIn('security_controls.effectiveness', [
                            'PARTIALLY_EFFECTIVE',
                            'INEFFECTIVE',
                        ])
                        ->orWhereNotExists(
                            function (QueryBuilder $assessmentQuery): void {
                                $assessmentQuery
                                    ->selectRaw('1')
                                    ->from('security_control_assessments as assessment')
                                    ->whereColumn(
                                        'assessment.security_control_id',
                                        'security_controls.id'
                                    )
                                    ->whereColumn(
                                        'assessment.tenant_id',
                                        'security_controls.tenant_id'
                                    )
                                    ->where(
                                        'assessment.assessment_status',
                                        'COMPLETED'
                                    );
                            }
                        );

                    $this->whereLatestCompletedAssessment(
                        $attentionQuery,
                        function (QueryBuilder $assessmentQuery): void {
                            $assessmentQuery
                                ->whereNotNull('assessment.next_assessment_at')
                                ->where(
                                    'assessment.next_assessment_at',
                                    '<',
                                    now()
                                );
                        }
                    );

                    $this->whereLatestCompletedAssessment(
                        $attentionQuery,
                        function (QueryBuilder $assessmentQuery): void {
                            $assessmentQuery->whereRaw(
                                "NULLIF(BTRIM(assessment.findings), '') IS NOT NULL"
                            );
                        }
                    );
                });

                $query->addSelect([
                    'security_controls.*',
                ]);

                $query->selectSub(
                    $this->latestAssessmentValueQuery(
                        $tenantId,
                        'assessed_at'
                    ),
                    'latest_assessment_at'
                );

                $query->selectSub(
                    $this->latestAssessmentValueQuery(
                        $tenantId,
                        'next_assessment_at'
                    ),
                    'latest_next_assessment_at'
                );

                $query->selectSub(
                    $this->latestAssessmentValueQuery(
                        $tenantId,
                        'findings'
                    ),
                    'latest_assessment_findings'
                );

                $sortBy = $filters['sort_by'] ?? 'updated_at';
                $sortDirection = $filters['sort_direction'] ?? 'desc';

                $query->orderBy(
                    'security_controls.' . $sortBy,
                    $sortDirection
                );

                $query->orderBy('security_controls.id');

                $perPage = $filters['per_page'] ?? 20;

                $paginator = $query->paginate($perPage);

                $items = $paginator->getCollection()
                    ->map(function (SecurityControl $control): array {
                        $reasons = $this->resolveAttentionReasons($control);

                        return [
                            'id' => $control->id,
                            'control_code' => $control->control_code,
                            'name' => $control->name,
                            'description' => $control->description,
                            'control_domain' => $control->control_domain,
                            'control_type' => $control->control_type,
                            'implementation_status' => $control->implementation_status,
                            'effectiveness' => $control->effectiveness,
                            'frameworks' => $control->frameworks,
                            'owner' => $control->owner,
                            'creator' => $control->creator,
                            'latest_assessment' => [
                                'assessed_at' => $control->latest_assessment_at,
                                'next_assessment_at' => $control->latest_next_assessment_at,
                                'findings' => $control->latest_assessment_findings,
                            ],
                            'attention_reasons' => $reasons,
                            'attention_reason_count' => count($reasons),
                            'created_at' => $control->created_at,
                            'updated_at' => $control->updated_at,
                        ];
                    })
                    ->values()
                    ->all();

                return [
                    'items' => $items,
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
     * Validate report filters.
     */
    private function validateFilters(array $filters): array
    {
        return Validator::make($filters, [
            'control_domain' => [
                'nullable',
                'string',
                'max:100',
            ],

            'control_type' => [
                'nullable',
                Rule::in(SecurityControl::TYPES),
            ],

            'framework' => [
                'nullable',
                'string',
                'max:100',
            ],

            'implementation_status' => [
                'nullable',
                Rule::in(SecurityControl::IMPLEMENTATION_STATUSES),
            ],

            'effectiveness' => [
                'nullable',
                Rule::in(SecurityControl::EFFECTIVENESS_LEVELS),
            ],

            'owner_user_id' => [
                'nullable',
                'uuid',
            ],

            'date_from' => [
                'nullable',
                'date',
            ],

            'date_to' => [
                'nullable',
                'date',
                'after_or_equal:date_from',
            ],

            'sort_by' => [
                'nullable',
                Rule::in([
                    'control_code',
                    'name',
                    'control_domain',
                    'control_type',
                    'implementation_status',
                    'effectiveness',
                    'created_at',
                    'updated_at',
                ]),
            ],

            'sort_direction' => [
                'nullable',
                Rule::in(['asc', 'desc']),
            ],

            'per_page' => [
                'nullable',
                'integer',
                'min:1',
                'max:100',
            ],
        ])->validate();
    }

    /**
     * Apply filters to the control query.
     */
    private function applyFilters(
        Builder $query,
        array $filters
    ): void {
        if (!empty($filters['control_domain'])) {
            $query->where(
                'security_controls.control_domain',
                $filters['control_domain']
            );
        }

        if (!empty($filters['control_type'])) {
            $query->where(
                'security_controls.control_type',
                $filters['control_type']
            );
        }

        if (!empty($filters['implementation_status'])) {
            $query->where(
                'security_controls.implementation_status',
                $filters['implementation_status']
            );
        }

        if (!empty($filters['effectiveness'])) {
            $query->where(
                'security_controls.effectiveness',
                $filters['effectiveness']
            );
        }

        if (!empty($filters['owner_user_id'])) {
            $query->where(
                'security_controls.owner_user_id',
                $filters['owner_user_id']
            );
        }

        if (!empty($filters['framework'])) {
            $query->whereJsonContains(
                'security_controls.frameworks',
                $filters['framework']
            );
        }

        if (!empty($filters['date_from'])) {
            $query->whereDate(
                'security_controls.created_at',
                '>=',
                $filters['date_from']
            );
        }

        if (!empty($filters['date_to'])) {
            $query->whereDate(
                'security_controls.created_at',
                '<=',
                $filters['date_to']
            );
        }
    }

    /**
     * Add a condition that must match the latest completed assessment.
     */
    private function whereLatestCompletedAssessment(
        Builder $query,
        Closure $condition
    ): void {
        $query->orWhereExists(
            function (QueryBuilder $assessmentQuery) use ($condition): void {
                $assessmentQuery
                    ->selectRaw('1')
                    ->from('security_control_assessments as assessment')
                    ->whereColumn(
                        'assessment.security_control_id',
                        'security_controls.id'
                    )
                    ->whereColumn(
                        'assessment.tenant_id',
                        'security_controls.tenant_id'
                    )
                    ->where(
                        'assessment.assessment_status',
                        'COMPLETED'
                    );

                $condition($assessmentQuery);

                $assessmentQuery->whereNotExists(
                    function (QueryBuilder $newerQuery): void {
                        $this->applyNewerAssessmentCondition($newerQuery);
                    }
                );
            }
        );
    }

    /**
     * Apply deterministic latest-assessment comparison.
     */
    private function applyNewerAssessmentCondition(
        QueryBuilder $query
    ): void {
        $query->selectRaw('1')
            ->from('security_control_assessments as newer')
            ->whereColumn(
                'newer.security_control_id',
                'assessment.security_control_id'
            )
            ->whereColumn(
                'newer.tenant_id',
                'assessment.tenant_id'
            )
            ->where('newer.assessment_status', 'COMPLETED')
            ->whereRaw(
                "(
                    COALESCE(newer.assessed_at, newer.created_at)
                        > COALESCE(assessment.assessed_at, assessment.created_at)

                    OR (
                        COALESCE(newer.assessed_at, newer.created_at)
                            = COALESCE(assessment.assessed_at, assessment.created_at)

                        AND (
                            newer.created_at > assessment.created_at

                            OR (
                                newer.created_at = assessment.created_at
                                AND newer.id > assessment.id
                            )
                        )
                    )
                )"
            );
    }

    /**
     * Return a scalar subquery for a field from the latest completed assessment.
     */
    private function latestAssessmentValueQuery(
        string $tenantId,
        string $column
    ): QueryBuilder {
        $allowedColumns = [
            'assessed_at',
            'next_assessment_at',
            'findings',
        ];

        if (!in_array($column, $allowedColumns, true)) {
            throw new \InvalidArgumentException(
                'Unsupported assessment column.'
            );
        }

        return DB::table('security_control_assessments as assessment')
            ->select('assessment.' . $column)
            ->whereColumn(
                'assessment.security_control_id',
                'security_controls.id'
            )
            ->whereColumn(
                'assessment.tenant_id',
                'security_controls.tenant_id'
            )
            ->where('assessment.tenant_id', $tenantId)
            ->where('assessment.assessment_status', 'COMPLETED')
            ->whereNotExists(
                function (QueryBuilder $newerQuery): void {
                    $this->applyNewerAssessmentCondition($newerQuery);
                }
            )
            ->orderByRaw(
                'COALESCE(assessment.assessed_at, assessment.created_at) DESC'
            )
            ->orderByDesc('assessment.created_at')
            ->orderByDesc('assessment.id')
            ->limit(1);
    }

    /**
     * Resolve human-readable attention reasons.
     */
    private function resolveAttentionReasons(
        SecurityControl $control
    ): array {
        $reasons = [];

        if (in_array($control->implementation_status, [
            'NOT_IMPLEMENTED',
            'PARTIALLY_IMPLEMENTED',
        ], true)) {
            $reasons[] = [
                'code' => 'IMPLEMENTATION_INCOMPLETE',
                'label' => 'پیاده‌سازی کنترل کامل نشده است',
            ];
        }

        if (in_array($control->effectiveness, [
            'PARTIALLY_EFFECTIVE',
            'INEFFECTIVE',
        ], true)) {
            $reasons[] = [
                'code' => 'EFFECTIVENESS_ISSUE',
                'label' => 'اثربخشی کنترل مطلوب نیست',
            ];
        }

        if ($control->latest_assessment_at === null) {
            $reasons[] = [
                'code' => 'NO_COMPLETED_ASSESSMENT',
                'label' => 'ارزیابی تکمیل‌شده‌ای برای کنترل ثبت نشده است',
            ];
        }

        if (
            $control->latest_next_assessment_at !== null
            && $control->latest_next_assessment_at < now()
        ) {
            $reasons[] = [
                'code' => 'ASSESSMENT_OVERDUE',
                'label' => 'موعد ارزیابی بعدی گذشته است',
            ];
        }

        if (
            is_string($control->latest_assessment_findings)
            && trim($control->latest_assessment_findings) !== ''
        ) {
            $reasons[] = [
                'code' => 'ASSESSMENT_FINDINGS',
                'label' => 'آخرین ارزیابی دارای یافته است',
            ];
        }

        return $reasons;
    }
}
