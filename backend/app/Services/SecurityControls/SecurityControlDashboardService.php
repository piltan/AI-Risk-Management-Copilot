
<?php

namespace App\Services\SecurityControls;

use App\Models\SecurityControl;
use App\Services\Tenant\TenantContextRunner;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class SecurityControlDashboardService
{
    public function __construct(
        private readonly TenantContextRunner $tenantContextRunner
    ) {
    }

    /**
     * Build the tenant-wide security control dashboard.
     */
    public function dashboard(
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
                $baseQuery = SecurityControl::query()
                    ->where('tenant_id', $tenantId);

                $this->applyFilters($baseQuery, $filters);

                $totalControls = (clone $baseQuery)->count();

                $applicableControls = (clone $baseQuery)
                    ->where(
                        'implementation_status',
                        '!=',
                        'NOT_APPLICABLE'
                    )
                    ->count();

                $implementedControls = (clone $baseQuery)
                    ->where('implementation_status', 'IMPLEMENTED')
                    ->count();

                $effectiveControls = (clone $baseQuery)
                    ->where('effectiveness', 'EFFECTIVE')
                    ->count();

                $assessedControls = (clone $baseQuery)
                    ->where('effectiveness', '!=', 'NOT_ASSESSED')
                    ->count();

                $controlsWithoutAssessment = $this
                    ->controlsWithoutCompletedAssessment($baseQuery);

                $latestAssessments = $this->latestCompletedAssessmentsQuery(
                    $tenantId,
                    $filters
                );

                $overdueAssessments = (clone $latestAssessments)
                    ->whereNotNull('assessment.next_assessment_at')
                    ->where('assessment.next_assessment_at', '<', now())
                    ->distinct()
                    ->count('assessment.security_control_id');

                $controlsWithFindings = (clone $latestAssessments)
                    ->whereRaw(
                        "NULLIF(BTRIM(assessment.findings), '') IS NOT NULL"
                    )
                    ->distinct()
                    ->count('assessment.security_control_id');

                $latestAssessmentEffectiveness = $this
                    ->latestAssessmentEffectivenessDistribution(
                        $latestAssessments
                    );

                $implementationDistribution = $this
                    ->implementationDistribution($baseQuery);

                $effectivenessDistribution = $this
                    ->effectivenessDistribution($baseQuery);

                $domainDistribution = $this
                    ->domainDistribution($baseQuery);

                $typeDistribution = $this
                    ->typeDistribution($baseQuery);

                $frameworkDistribution = $this
                    ->frameworkDistribution($tenantId, $filters);

                $monthlyTrend = $this
                    ->monthlyTrend($baseQuery);

                $controlsRequiringAttention = $this
                    ->controlsRequiringAttention($baseQuery);

                return [
                    'overview' => [
                        'total_controls' => $totalControls,
                        'applicable_controls' => $applicableControls,
                        'implemented_controls' => $implementedControls,
                        'effective_controls' => $effectiveControls,
                        'assessed_controls' => $assessedControls,
                        'controls_without_assessment' => $controlsWithoutAssessment,
                        'controls_with_findings' => $controlsWithFindings,
                        'overdue_assessments' => $overdueAssessments,
                        'controls_requiring_attention' => $controlsRequiringAttention,
                    ],

                    'rates' => [
                        'implementation_rate' => $applicableControls > 0
                            ? round(
                                ($implementedControls / $applicableControls) * 100,
                                2
                            )
                            : 0,

                        'effectiveness_rate' => $assessedControls > 0
                            ? round(
                                ($effectiveControls / $assessedControls) * 100,
                                2
                            )
                            : 0,
                    ],

                    'distributions' => [
                        'implementation' => $implementationDistribution,
                        'effectiveness' => $effectivenessDistribution,
                        'latest_assessment_effectiveness' => $latestAssessmentEffectiveness,
                        'domain' => $domainDistribution,
                        'type' => $typeDistribution,
                        'framework' => $frameworkDistribution,
                    ],

                    'monthly_trend' => $monthlyTrend,

                    'filters' => $filters,

                    'generated_at' => now()->toIso8601String(),
                ];
            }
        );
    }

    /**
     * Validate dashboard filters.
     */
    private function validateFilters(array $filters): array
    {
        return Validator::make($filters, [
            'date_from' => [
                'nullable',
                'date',
            ],

            'date_to' => [
                'nullable',
                'date',
                'after_or_equal:date_from',
            ],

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
        ])->validate();
    }

    /**
     * Apply filters to a security control query.
     */
    private function applyFilters(
        EloquentBuilder $query,
        array $filters
    ): void {
        $this->applyQueryFilters($query, $filters);
    }

    /**
     * Apply common control filters.
     *
     * The optional alias is used by queries containing table aliases.
     */
    private function applyQueryFilters(
        QueryBuilder|EloquentBuilder $query,
        array $filters,
        string $alias = ''
    ): void {
        $prefix = $alias !== '' ? $alias . '.' : '';

        if (!empty($filters['control_domain'])) {
            $query->where(
                $prefix . 'control_domain',
                $filters['control_domain']
            );
        }

        if (!empty($filters['control_type'])) {
            $query->where(
                $prefix . 'control_type',
                $filters['control_type']
            );
        }

        if (!empty($filters['implementation_status'])) {
            $query->where(
                $prefix . 'implementation_status',
                $filters['implementation_status']
            );
        }

        if (!empty($filters['effectiveness'])) {
            $query->where(
                $prefix . 'effectiveness',
                $filters['effectiveness']
            );
        }

        if (!empty($filters['owner_user_id'])) {
            $query->where(
                $prefix . 'owner_user_id',
                $filters['owner_user_id']
            );
        }

        if (!empty($filters['date_from'])) {
            $query->whereDate(
                $prefix . 'created_at',
                '>=',
                $filters['date_from']
            );
        }

        if (!empty($filters['date_to'])) {
            $query->whereDate(
                $prefix . 'created_at',
                '<=',
                $filters['date_to']
            );
        }

        if (!empty($filters['framework'])) {
            $query->whereJsonContains(
                $prefix . 'frameworks',
                $filters['framework']
            );
        }
    }

    /**
     * Count controls that do not have a completed assessment.
     */
    private function controlsWithoutCompletedAssessment(
        EloquentBuilder $baseQuery
    ): int {
        return (clone $baseQuery)
            ->whereNotExists(function (QueryBuilder $query): void {
                $query->selectRaw('1')
                    ->from('security_control_assessments as assessment')
                    ->whereColumn(
                        'assessment.security_control_id',
                        'security_controls.id'
                    )
                    ->whereColumn(
                        'assessment.tenant_id',
                        'security_controls.tenant_id'
                    )
                    ->where('assessment.assessment_status', 'COMPLETED');
            })
            ->count();
    }

    /**
     * Build a query containing only the latest completed assessment
     * for each control.
     *
     * Latest ordering:
     * 1. COALESCE(assessed_at, created_at)
     * 2. created_at
     * 3. id
     */
    private function latestCompletedAssessmentsQuery(
        string $tenantId,
        array $filters
    ): QueryBuilder {
        return DB::table('security_control_assessments as assessment')
            ->where('assessment.tenant_id', $tenantId)
            ->where('assessment.assessment_status', 'COMPLETED')

            ->whereExists(function (QueryBuilder $query) use ($tenantId, $filters): void {
                $query->selectRaw('1')
                    ->from('security_controls as control')
                    ->whereColumn(
                        'control.id',
                        'assessment.security_control_id'
                    )
                    ->where('control.tenant_id', $tenantId);

                $this->applyQueryFilters(
                    $query,
                    $filters,
                    'control'
                );
            })

            ->whereNotExists(function (QueryBuilder $query): void {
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
            });
    }

    /**
     * Implementation status distribution.
     */
    private function implementationDistribution(
        EloquentBuilder $baseQuery
    ): array {
        $counts = (clone $baseQuery)
            ->selectRaw('implementation_status, COUNT(*) AS total')
            ->groupBy('implementation_status')
            ->pluck('total', 'implementation_status');

        $distribution = [];

        foreach (SecurityControl::IMPLEMENTATION_STATUSES as $status) {
            $distribution[$status] = (int) ($counts[$status] ?? 0);
        }

        return $distribution;
    }

    /**
     * Effectiveness distribution.
     */
    private function effectivenessDistribution(
        EloquentBuilder $baseQuery
    ): array {
        $counts = (clone $baseQuery)
            ->selectRaw('effectiveness, COUNT(*) AS total')
            ->groupBy('effectiveness')
            ->pluck('total', 'effectiveness');

        $distribution = [];

        foreach (SecurityControl::EFFECTIVENESS_LEVELS as $level) {
            $distribution[$level] = (int) ($counts[$level] ?? 0);
        }

        return $distribution;
    }

    /**
     * Latest completed assessment effectiveness distribution.
     */
    private function latestAssessmentEffectivenessDistribution(
        QueryBuilder $latestAssessments
    ): array {
        $counts = (clone $latestAssessments)
            ->selectRaw('assessment.effectiveness, COUNT(*) AS total')
            ->groupBy('assessment.effectiveness')
            ->pluck('total', 'assessment.effectiveness');

        $distribution = [];

        foreach (SecurityControl::EFFECTIVENESS_LEVELS as $level) {
            $distribution[$level] = (int) ($counts[$level] ?? 0);
        }

        return $distribution;
    }

    /**
     * Control domain distribution.
     */
    private function domainDistribution(
        EloquentBuilder $baseQuery
    ): array {
        return (clone $baseQuery)
            ->selectRaw(
                "COALESCE(NULLIF(control_domain, ''), 'UNCLASSIFIED') AS domain, COUNT(*) AS total"
            )
            ->groupBy('domain')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row): array => [
                'domain' => $row->domain,
                'total' => (int) $row->total,
            ])
            ->all();
    }

    /**
     * Control type distribution.
     */
    private function typeDistribution(
        EloquentBuilder $baseQuery
    ): array {
        $counts = (clone $baseQuery)
            ->selectRaw('control_type, COUNT(*) AS total')
            ->groupBy('control_type')
            ->pluck('total', 'control_type');

        $distribution = [];

        foreach (SecurityControl::TYPES as $type) {
            $distribution[$type] = (int) ($counts[$type] ?? 0);
        }

        return $distribution;
    }

    /**
     * Framework distribution.
     *
     * PostgreSQL JSONB arrays are expanded using CROSS JOIN LATERAL.
     */
    private function frameworkDistribution(
        string $tenantId,
        array $filters
    ): array {
        $query = DB::table('security_controls as sc')
            ->crossJoin(
                DB::raw(
                    "LATERAL jsonb_array_elements_text(
                        COALESCE(sc.frameworks, '[]'::jsonb)
                    ) AS framework(value)"
                )
            )
            ->where('sc.tenant_id', $tenantId);

        $this->applyQueryFilters(
            $query,
            $filters,
            'sc'
        );

        return $query
            ->selectRaw(
                'framework.value AS framework, COUNT(DISTINCT sc.id) AS total'
            )
            ->whereRaw("NULLIF(BTRIM(framework.value), '') IS NOT NULL")
            ->groupBy('framework.value')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row): array => [
                'framework' => $row->framework,
                'total' => (int) $row->total,
            ])
            ->all();
    }

    /**
     * Monthly control creation trend.
     */
    private function monthlyTrend(
        EloquentBuilder $baseQuery
    ): array {
        return (clone $baseQuery)
            ->selectRaw(
                "TO_CHAR(DATE_TRUNC('month', created_at), 'YYYY-MM') AS month, COUNT(*) AS total"
            )
            ->groupByRaw("DATE_TRUNC('month', created_at)")
            ->orderByRaw("DATE_TRUNC('month', created_at) ASC")
            ->get()
            ->map(fn ($row): array => [
                'month' => $row->month,
                'total' => (int) $row->total,
            ])
            ->all();
    }

    /**
     * Count distinct controls requiring management attention.
     */
    private function controlsRequiringAttention(
        EloquentBuilder $baseQuery
    ): int {
        return (clone $baseQuery)
            ->where(function (EloquentBuilder $query): void {
                $query
                    ->whereIn('implementation_status', [
                        'NOT_IMPLEMENTED',
                        'PARTIALLY_IMPLEMENTED',
                    ])
                    ->orWhereIn('effectiveness', [
                        'PARTIALLY_EFFECTIVE',
                        'INEFFECTIVE',
                    ]);
            })
            ->distinct()
            ->count('security_controls.id');
    }
}
