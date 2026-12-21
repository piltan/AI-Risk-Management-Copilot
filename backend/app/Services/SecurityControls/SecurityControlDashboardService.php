
<?php

namespace App\Services\SecurityControls;

use App\Models\SecurityControl;
use App\Services\Tenant\TenantContextRunner;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SecurityControlDashboardService
{
    public function __construct(
        private readonly TenantContextRunner $tenantContext
    ) {
    }

    /**
     * Return organization-wide controls dashboard metrics.
     */
    public function dashboard(
        string $tenantId,
        string $userId,
        array $filters = []
    ): array {
        return $this->tenantContext->run(
            $tenantId,
            $userId,
            'securitycontrols.view',
            function () use ($tenantId, $filters): array {

                $this->validateFilters($filters);

                $baseQuery = SecurityControl::query()
                    ->where('tenant_id', $tenantId);

                $this->applyFilters($baseQuery, $filters);

                $totalControls = (clone $baseQuery)->count();

                $applicableQuery = (clone $baseQuery)
                    ->where(
                        'implementation_status',
                        '!=',
                        'NOT_APPLICABLE'
                    );

                $applicableControls = (clone $applicableQuery)->count();

                /*
                 * Implementation distribution.
                 */
                $implementation = [];

                foreach (SecurityControl::IMPLEMENTATION_STATUSES as $status) {
                    $implementation[$status] = 0;
                }

                $implementationRows = (clone $baseQuery)
                    ->select('implementation_status')
                    ->selectRaw('COUNT(*) AS total')
                    ->groupBy('implementation_status')
                    ->get();

                foreach ($implementationRows as $row) {
                    $implementation[$row->implementation_status] =
                        (int) $row->total;
                }

                /*
                 * Effectiveness distribution.
                 */
                $effectiveness = [];

                foreach (SecurityControl::EFFECTIVENESS_LEVELS as $level) {
                    $effectiveness[$level] = 0;
                }

                $effectivenessRows = (clone $baseQuery)
                    ->select('effectiveness')
                    ->selectRaw('COUNT(*) AS total')
                    ->groupBy('effectiveness')
                    ->get();

                foreach ($effectivenessRows as $row) {
                    $effectiveness[$row->effectiveness] =
                        (int) $row->total;
                }

                /*
                 * Implementation rate excludes non-applicable controls.
                 */
                $implementedCount = $implementation['IMPLEMENTED'];

                $implementationRate = $applicableControls > 0
                    ? round(
                        ($implementedCount / $applicableControls) * 100,
                        2
                    )
                    : 0;

                /*
                 * Effectiveness rate.
                 */
                $assessedCount = $totalControls
                    - $effectiveness['NOT_ASSESSED'];

                $effectiveCount = $effectiveness['EFFECTIVE'];

                $effectivenessRate = $assessedCount > 0
                    ? round(
                        ($effectiveCount / $assessedCount) * 100,
                        2
                    )
                    : 0;

                /*
                 * Organization-wide domain distribution.
                 */
                $domainDistribution = (clone $baseQuery)
                    ->selectRaw(
                        "COALESCE(NULLIF(control_domain, ''), 'UNCLASSIFIED') AS domain"
                    )
                    ->selectRaw('COUNT(*) AS total')
                    ->groupBy('domain')
                    ->orderByDesc('total')
                    ->get()
                    ->mapWithKeys(fn ($row) => [
                        $row->domain => (int) $row->total,
                    ])
                    ->all();

                /*
                 * Control type distribution.
                 */
                $typeDistribution = (clone $baseQuery)
                    ->select('control_type')
                    ->selectRaw('COUNT(*) AS total')
                    ->groupBy('control_type')
                    ->orderByDesc('total')
                    ->get()
                    ->mapWithKeys(fn ($row) => [
                        $row->control_type => (int) $row->total,
                    ])
                    ->all();

                /*
                 * Framework distribution.
                 *
                 * frameworks is expected to be a JSON array of strings.
                 */
                $frameworkDistribution = DB::table('security_controls as sc')
                    ->where('sc.tenant_id', $tenantId)
                    ->when(
                        !empty($filters['control_domain']),
                        fn ($query) => $query->where(
                            'sc.control_domain',
                            $filters['control_domain']
                        )
                    )
                    ->when(
                        !empty($filters['implementation_status']),
                        fn ($query) => $query->where(
                            'sc.implementation_status',
                            $filters['implementation_status']
                        )
                    )
                    ->when(
                        !empty($filters['effectiveness']),
                        fn ($query) => $query->where(
                            'sc.effectiveness',
                            $filters['effectiveness']
                        )
                    )
                    ->when(
                        !empty($filters['owner_user_id']),
                        fn ($query) => $query->where(
                            'sc.owner_user_id',
                            $filters['owner_user_id']
                        )
                    )
                    ->when(
                        !empty($filters['date_from']),
                        fn ($query) => $query->whereDate(
                            'sc.created_at',
                            '>=',
                            $filters['date_from']
                        )
                    )
                    ->when(
                        !empty($filters['date_to']),
                        fn ($query) => $query->whereDate(
                            'sc.created_at',
                            '<=',
                            $filters['date_to']
                        )
                    )
                    ->join(
                        DB::raw(
                            "LATERAL jsonb_array_elements_text(sc.frameworks) AS framework(value)"
                        ),
                        DB::raw('TRUE'),
                        '=',
                        DB::raw('TRUE')
                    )
                    ->select('framework.value as framework')
                    ->selectRaw('COUNT(DISTINCT sc.id) AS total')
                    ->groupBy('framework.value')
                    ->orderByDesc('total')
                    ->get()
                    ->mapWithKeys(fn ($row) => [
                        $row->framework => (int) $row->total,
                    ])
                    ->all();

                /*
                 * Latest completed assessment per control.
                 */
                $latestAssessments = DB::table(
                    'security_control_assessments as assessment'
                )
                    ->where('assessment.tenant_id', $tenantId)
                    ->where('assessment.assessment_status', 'COMPLETED')
                    ->whereExists(function ($query) use ($tenantId, $filters) {
                        $query->selectRaw('1')
                            ->from('security_controls as control')
                            ->whereColumn(
                                'control.id',
                                'assessment.security_control_id'
                            )
                            ->where('control.tenant_id', $tenantId);

                        $this->applyQueryFilters($query, $filters);
                    })
                    ->whereNotExists(function ($query) {
                        $query->selectRaw('1')
                            ->from(
                                'security_control_assessments as newer'
                            )
                            ->whereColumn(
                                'newer.security_control_id',
                                'assessment.security_control_id'
                            )
                            ->whereColumn(
                                'newer.tenant_id',
                                'assessment.tenant_id'
                            )
                            ->where('newer.assessment_status', 'COMPLETED')
                            ->where(function ($subQuery) {
                                $subQuery->whereColumn(
                                    'newer.assessed_at',
                                    '>',
                                    'assessment.assessed_at'
                                )->orWhere(function ($tieQuery) {
                                    $tieQuery->whereColumn(
                                        'newer.assessed_at',
                                        '=',
                                        'assessment.assessed_at'
                                    )->whereColumn(
                                        'newer.created_at',
                                        '>',
                                        'assessment.created_at'
                                    );
                                });
                            });
                    });

                /*
                 * Overdue latest assessments.
                 */
                $overdueAssessments = (clone $latestAssessments)
                    ->whereNotNull('assessment.next_assessment_at')
                    ->where('assessment.next_assessment_at', '<', now())
                    ->distinct()
                    ->count('assessment.security_control_id');

                /*
                 * Controls with no completed assessment.
                 */
                $controlsWithoutAssessment = (clone $baseQuery)
                    ->whereNotExists(function ($query) use ($tenantId) {
                        $query->selectRaw('1')
                            ->from(
                                'security_control_assessments as assessment'
                            )
                            ->whereColumn(
                                'assessment.security_control_id',
                                'security_controls.id'
                            )
                            ->where(
                                'assessment.tenant_id',
                                $tenantId
                            )
                            ->where(
                                'assessment.assessment_status',
                                'COMPLETED'
                            );
                    })
                    ->count();

                /*
                 * Latest assessment findings.
                 */
                $controlsWithFindings = (clone $latestAssessments)
                    ->whereNotNull('assessment.findings')
                    ->whereRaw("BTRIM(assessment.findings) <> ''")
                    ->distinct()
                    ->count('assessment.security_control_id');

                /*
                 * Controls requiring attention are counted only once.
                 */
                $controlsRequiringAttention = (clone $baseQuery)
                    ->where(function ($query) {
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
                    ->count();

                /*
                 * Monthly control creation trend.
                 */
                $monthlyTrend = (clone $baseQuery)
                    ->selectRaw(
                        "TO_CHAR(DATE_TRUNC('month', created_at), 'YYYY-MM') AS period"
                    )
                    ->selectRaw('COUNT(*) AS total')
                    ->groupBy('period')
                    ->orderBy('period')
                    ->get()
                    ->map(fn ($row) => [
                        'period' => $row->period,
                        'total' => (int) $row->total,
                    ])
                    ->values()
                    ->all();

                /*
                 * Latest completed assessment effectiveness distribution.
                 */
                $latestEffectiveness = (clone $latestAssessments)
                    ->select('assessment.effectiveness')
                    ->selectRaw('COUNT(*) AS total')
                    ->groupBy('assessment.effectiveness')
                    ->get()
                    ->mapWithKeys(fn ($row) => [
                        $row->effectiveness => (int) $row->total,
                    ])
                    ->all();

                return [
                    'overview' => [
                        'total_controls' => $totalControls,
                        'applicable_controls' => $applicableControls,
                        'implemented_controls' => $implementedCount,
                        'effective_controls' => $effectiveCount,
                        'assessed_controls' => $assessedCount,
                        'controls_without_assessment' => $controlsWithoutAssessment,
                        'controls_with_findings' => $controlsWithFindings,
                        'overdue_assessments' => $overdueAssessments,
                        'controls_requiring_attention' => $controlsRequiringAttention,
                    ],

                    'rates' => [
                        'implementation_rate' => $implementationRate,
                        'effectiveness_rate' => $effectivenessRate,
                    ],

                    'implementation_distribution' => $implementation,

                    'effectiveness_distribution' => $effectiveness,

                    'latest_assessment_effectiveness' => $latestEffectiveness,

                    'domain_distribution' => $domainDistribution,

                    'type_distribution' => $typeDistribution,

                    'framework_distribution' => $frameworkDistribution,

                    'monthly_trend' => $monthlyTrend,

                    'filters' => $filters,

                    'generated_at' => now()->toIso8601String(),
                ];
            }
        );
    }

    private function validateFilters(array $filters): void
    {
        if (
            !empty($filters['date_from'])
            && !empty($filters['date_to'])
            && $filters['date_from'] > $filters['date_to']
        ) {
            throw ValidationException::withMessages([
                'date_to' => [
                    'The date_to field must be after or equal to date_from.',
                ],
            ]);
        }
    }

    private function applyFilters($query, array $filters): void
    {
        $this->applyQueryFilters($query, $filters);
    }

    private function applyQueryFilters($query, array $filters): void
    {
        if (!empty($filters['control_domain'])) {
            $query->where(
                'control_domain',
                $filters['control_domain']
            );
        }

        if (!empty($filters['control_type'])) {
            $query->where(
                'control_type',
                $filters['control_type']
            );
        }

        if (!empty($filters['implementation_status'])) {
            $query->where(
                'implementation_status',
                $filters['implementation_status']
            );
        }

        if (!empty($filters['effectiveness'])) {
            $query->where(
                'effectiveness',
                $filters['effectiveness']
            );
        }

        if (!empty($filters['owner_user_id'])) {
            $query->where(
                'owner_user_id',
                $filters['owner_user_id']
            );
        }

        if (!empty($filters['date_from'])) {
            $query->whereDate(
                'created_at',
                '>=',
                $filters['date_from']
            );
        }

        if (!empty($filters['date_to'])) {
            $query->whereDate(
                'created_at',
                '<=',
                $filters['date_to']
            );
        }
    }
}
