
<?php

namespace App\Services\SecurityControls;

use App\Models\SecurityControl;
use App\Services\Tenant\TenantContextRunner;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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
                $baseQuery = $this->filteredControlsQuery($filters);

                $totalControls = (clone $baseQuery)->count();

                $applicableControls = (clone $baseQuery)
                    ->where(
                        'security_controls.implementation_status',
                        '!=',
                        'NOT_APPLICABLE'
                    )
                    ->count();

                $implementedControls = (clone $baseQuery)
                    ->where(
                        'security_controls.implementation_status',
                        'IMPLEMENTED'
                    )
                    ->count();

                $effectiveControls = (clone $baseQuery)
                    ->where(
                        'security_controls.effectiveness',
                        'EFFECTIVE'
                    )
                    ->count();

                $partiallyEffectiveControls = (clone $baseQuery)
                    ->where(
                        'security_controls.effectiveness',
                        'PARTIALLY_EFFECTIVE'
                    )
                    ->count();

                $ineffectiveControls = (clone $baseQuery)
                    ->where(
                        'security_controls.effectiveness',
                        'INEFFECTIVE'
                    )
                    ->count();

                $latestAssessments = $this->latestAssessmentsQuery(
                    $tenantId,
                    $filters
                );

                $assessedControls = (clone $latestAssessments)
                    ->where('a.effectiveness', '!=', 'NOT_ASSESSED')
                    ->count();

                $effectiveLatestAssessments = (clone $latestAssessments)
                    ->where('a.effectiveness', 'EFFECTIVE')
                    ->count();

                $controlsWithoutAssessment = (clone $baseQuery)
                    ->whereNotExists(function ($query): void {
                        $query
                            ->selectRaw('1')
                            ->from('security_control_assessments as a')
                            ->whereColumn(
                                'a.security_control_id',
                                'security_controls.id'
                            )
                            ->whereColumn(
                                'a.tenant_id',
                                'security_controls.tenant_id'
                            )
                            ->where('a.assessment_status', 'COMPLETED');
                    })
                    ->count();

                $overdueAssessments = (clone $latestAssessments)
                    ->whereNotNull('a.next_assessment_at')
                    ->where('a.next_assessment_at', '<', now())
                    ->count();

                $controlsWithFindings = (clone $latestAssessments)
                    ->whereRaw(
                        "NULLIF(BTRIM(a.findings), '') IS NOT NULL"
                    )
                    ->count();

                $controlsRequiringAttention = (clone $baseQuery)
                    ->where(function ($query): void {
                        $query
                            ->whereIn(
                                'security_controls.implementation_status',
                                [
                                    'NOT_IMPLEMENTED',
                                    'PARTIALLY_IMPLEMENTED',
                                ]
                            )
                            ->orWhereIn(
                                'security_controls.effectiveness',
                                [
                                    'PARTIALLY_EFFECTIVE',
                                    'INEFFECTIVE',
                                ]
                            );
                    })
                    ->count();

                $implementationRate = $applicableControls > 0
                    ? round(
                        ($implementedControls / $applicableControls) * 100,
                        2
                    )
                    : 0;

                $effectivenessRate = $assessedControls > 0
                    ? round(
                        ($effectiveLatestAssessments / $assessedControls) * 100,
                        2
                    )
                    : 0;

                return [
                    'overview' => [
                        'total_controls' => $totalControls,
                        'applicable_controls' => $applicableControls,
                        'implemented_controls' => $implementedControls,
                        'effective_controls' => $effectiveControls,
                        'assessed_controls' => $assessedControls,
                        'controls_without_assessment' => $controlsWithoutAssessment,
                        'overdue_assessments' => $overdueAssessments,
                        'controls_with_findings' => $controlsWithFindings,
                        'controls_requiring_attention' => $controlsRequiringAttention,
                    ],

                    'rates' => [
                        'implementation_rate' => $implementationRate,
                        'effectiveness_rate' => $effectivenessRate,
                    ],

                    'distributions' => [
                        'implementation' => $this->valueDistribution(
                            $baseQuery,
                            'implementation_status'
                        ),

                        'effectiveness' => $this->valueDistribution(
                            $baseQuery,
                            'effectiveness'
                        ),

                        'latest_assessment_effectiveness' =>
                            $this->latestAssessmentEffectivenessDistribution(
                                $latestAssessments
                            ),

                        'domain' => $this->columnDistribution(
                            $baseQuery,
                            'control_domain'
                        ),

                        'type' => $this->columnDistribution(
                            $baseQuery,
                            'control_type'
                        ),

                        'framework' => $this->frameworkDistribution(
                            $tenantId,
                            $filters
                        ),
                    ],

                    'monthly_trend' => $this->monthlyTrend($baseQuery),

                    'filters' => $filters,

                    'generated_at' => now()->toIso8601String(),
                ];
            }
        );
    }

    /**
     * Build the tenant-scoped controls query with dashboard filters.
     */
    private function filteredControlsQuery(
        array $filters
    ): EloquentBuilder {
        $query = SecurityControl::query()
            ->whereNotNull('security_controls.id');

        $this->applyControlFilters(
            $query,
            $filters,
            'security_controls'
        );

        return $query;
    }

    /**
     * Apply shared filters to a control query.
     */
    private function applyControlFilters(
        $query,
        array $filters,
        string $tableAlias
    ): void {
        if (!empty($filters['control_domain'])) {
            $query->where(
                "{$tableAlias}.control_domain",
                $filters['control_domain']
            );
        }

        if (!empty($filters['control_type'])) {
            $query->where(
                "{$tableAlias}.control_type",
                $filters['control_type']
            );
        }

        if (!empty($filters['implementation_status'])) {
            $query->where(
                "{$tableAlias}.implementation_status",
                $filters['implementation_status']
            );
        }

        if (!empty($filters['effectiveness'])) {
            $query->where(
                "{$tableAlias}.effectiveness",
                $filters['effectiveness']
            );
        }

        if (!empty($filters['owner_user_id'])) {
            $query->where(
                "{$tableAlias}.owner_user_id",
                $filters['owner_user_id']
            );
        }

        if (!empty($filters['framework'])) {
            $query->whereJsonContains(
                "{$tableAlias}.frameworks",
                $filters['framework']
            );
        }

        if (!empty($filters['date_from'])) {
            $query->whereDate(
                "{$tableAlias}.created_at",
                '>=',
                $filters['date_from']
            );
        }

        if (!empty($filters['date_to'])) {
            $query->whereDate(
                "{$tableAlias}.created_at",
                '<=',
                $filters['date_to']
            );
        }
    }

    /**
     * Return only the latest completed assessment for each control.
     *
     * COALESCE handles records where assessed_at is null.
     * The ID provides deterministic ordering when timestamps are equal.
     */
    private function latestAssessmentsQuery(
        string $tenantId,
        array $filters
    ) {
        $query = DB::table('security_control_assessments as a')
            ->where('a.tenant_id', $tenantId)
            ->where('a.assessment_status', 'COMPLETED')
            ->whereExists(function ($controlQuery) use ($filters): void {
                $controlQuery
                    ->selectRaw('1')
                    ->from('security_controls as sc')
                    ->whereColumn('sc.id', 'a.security_control_id')
                    ->whereColumn('sc.tenant_id', 'a.tenant_id');

                $this->applyControlFilters(
                    $controlQuery,
                    $filters,
                    'sc'
                );
            })
            ->whereNotExists(function ($newerQuery): void {
                $newerQuery
                    ->selectRaw('1')
                    ->from('security_control_assessments as newer')
                    ->whereColumn(
                        'newer.tenant_id',
                        'a.tenant_id'
                    )
                    ->whereColumn(
                        'newer.security_control_id',
                        'a.security_control_id'
                    )
                    ->where('newer.assessment_status', 'COMPLETED')
                    ->whereRaw(
                        "(
                            COALESCE(newer.assessed_at, newer.created_at)
                                > COALESCE(a.assessed_at, a.created_at)
                            OR (
                                COALESCE(newer.assessed_at, newer.created_at)
                                    = COALESCE(a.assessed_at, a.created_at)
                                AND newer.id > a.id
                            )
                        )"
                    );
            });

        return $query;
    }

    /**
     * Count records grouped by a known control column.
     */
    private function valueDistribution(
        EloquentBuilder $baseQuery,
        string $column
    ): array {
        $allowedColumns = [
            'implementation_status',
            'effectiveness',
        ];

        if (!in_array($column, $allowedColumns, true)) {
            throw new \InvalidArgumentException(
                'Unsupported distribution column.'
            );
        }

        return (clone $baseQuery)
            ->selectRaw(
                "security_controls.{$column} as value, COUNT(*)::int as total"
            )
            ->groupBy("security_controls.{$column}")
            ->orderBy("security_controls.{$column}")
            ->get()
            ->mapWithKeys(function ($row): array {
                return [
                    $row->value ?? 'UNSPECIFIED' => (int) $row->total,
                ];
            })
            ->all();
    }

    /**
     * Group controls by domain or type.
     */
    private function columnDistribution(
        EloquentBuilder $baseQuery,
        string $column
    ): array {
        $allowedColumns = [
            'control_domain',
            'control_type',
        ];

        if (!in_array($column, $allowedColumns, true)) {
            throw new \InvalidArgumentException(
                'Unsupported distribution column.'
            );
        }

        return (clone $baseQuery)
            ->selectRaw(
                "COALESCE(security_controls.{$column}, 'UNSPECIFIED') as value, COUNT(*)::int as total"
            )
            ->groupBy("security_controls.{$column}")
            ->orderBy("security_controls.{$column}")
            ->get()
            ->mapWithKeys(function ($row): array {
                return [
                    $row->value => (int) $row->total,
                ];
            })
            ->all();
    }

    /**
     * Group the latest completed assessments by effectiveness.
     */
    private function latestAssessmentEffectivenessDistribution(
        $latestAssessments
    ): array {
        return (clone $latestAssessments)
            ->selectRaw(
                "a.effectiveness as value, COUNT(*)::int as total"
            )
            ->groupBy('a.effectiveness')
            ->orderBy('a.effectiveness')
            ->get()
            ->mapWithKeys(function ($row): array {
                return [
                    $row->value ?? 'UNSPECIFIED' => (int) $row->total,
                ];
            })
            ->all();
    }

    /**
     * Expand framework arrays and count distinct controls per framework.
     */
    private function frameworkDistribution(
        string $tenantId,
        array $filters
    ): array {
        $query = DB::table('security_controls as sc')
            ->where('sc.tenant_id', $tenantId)
            ->crossJoin(
                DB::raw(
                    'LATERAL jsonb_array_elements_text(sc.frameworks) AS framework(value)'
                )
            );

        $this->applyControlFilters(
            $query,
            $filters,
            'sc'
        );

        if (!empty($filters['framework'])) {
            $query->where(
                'framework.value',
                $filters['framework']
            );
        }

        return $query
            ->selectRaw(
                'framework.value as value, COUNT(DISTINCT sc.id)::int as total'
            )
            ->groupBy('framework.value')
            ->orderBy('framework.value')
            ->get()
            ->mapWithKeys(function ($row): array {
                return [
                    $row->value => (int) $row->total,
                ];
            })
            ->all();
    }

    /**
     * Group control creation activity by calendar month.
     */
    private function monthlyTrend(
        EloquentBuilder $baseQuery
    ): array {
        return (clone $baseQuery)
            ->selectRaw(
                "TO_CHAR(DATE_TRUNC('month', security_controls.created_at), 'YYYY-MM') as month, COUNT(*)::int as total"
            )
            ->groupByRaw(
                "DATE_TRUNC('month', security_controls.created_at)"
            )
            ->orderByRaw(
                "DATE_TRUNC('month', security_controls.created_at)"
            )
            ->get()
            ->map(function ($row): array {
                return [
                    'month' => $row->month,
                    'total' => (int) $row->total,
                ];
            })
            ->all();
    }

    /**
     * Validate dashboard filters.
     */
    private function validateFilters(array $filters): array
    {
        $allowedFilters = [
            'date_from',
            'date_to',
            'control_domain',
            'control_type',
            'framework',
            'implementation_status',
            'effectiveness',
            'owner_user_id',
        ];

        $filters = array_intersect_key(
            $filters,
            array_flip($allowedFilters)
        );

        if (
            !empty($filters['date_from'])
            && !empty($filters['date_to'])
            && strtotime($filters['date_from']) > strtotime($filters['date_to'])
        ) {
            throw ValidationException::withMessages([
                'date_to' => [
                    'The date_to field must be after or equal to date_from.',
                ],
            ]);
        }

        return $filters;
    }
}
