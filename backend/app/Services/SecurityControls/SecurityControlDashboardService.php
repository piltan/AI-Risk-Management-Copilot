
<?php

namespace App\Services\SecurityControls;

use App\Models\SecurityControl;
use App\Services\Tenant\TenantContextRunner;
use Illuminate\Support\Facades\DB;

class SecurityControlDashboardService
{
    public function __construct(
        private readonly TenantContextRunner $tenantContext
    ) {
    }

    /**
     * Return tenant security controls dashboard metrics.
     */
    public function dashboard(
        string $tenantId,
        string $userId
    ): array {
        return $this->tenantContext->run(
            $tenantId,
            $userId,
            'securitycontrols.view',
            function () use ($tenantId) {

                $baseQuery = SecurityControl::query()
                    ->where('tenant_id', $tenantId);

                /*
                 * Total controls.
                 */
                $totalControls = (clone $baseQuery)->count();

                /*
                 * Implementation status distribution.
                 */
                $implementationRows = (clone $baseQuery)
                    ->select('implementation_status')
                    ->selectRaw('COUNT(*) AS total')
                    ->groupBy('implementation_status')
                    ->get();

                $implementation = [];

                foreach (
                    SecurityControl::IMPLEMENTATION_STATUSES
                    as $status
                ) {
                    $implementation[$status] = 0;
                }

                foreach ($implementationRows as $row) {
                    $implementation[$row->implementation_status] =
                        (int) $row->total;
                }

                /*
                 * Effectiveness distribution.
                 */
                $effectivenessRows = (clone $baseQuery)
                    ->select('effectiveness')
                    ->selectRaw('COUNT(*) AS total')
                    ->groupBy('effectiveness')
                    ->get();

                $effectiveness = [];

                foreach (
                    SecurityControl::EFFECTIVENESS_LEVELS
                    as $level
                ) {
                    $effectiveness[$level] = 0;
                }

                foreach ($effectivenessRows as $row) {
                    $effectiveness[$row->effectiveness] =
                        (int) $row->total;
                }

                /*
                 * Implementation rate.
                 */
                $implementedCount =
                    $implementation['IMPLEMENTED'];

                $implementationRate = $totalControls > 0
                    ? round(
                        ($implementedCount / $totalControls) * 100,
                        2
                    )
                    : 0;

                /*
                 * Effective controls rate.
                 */
                $effectiveCount =
                    $effectiveness['EFFECTIVE'];

                $assessedCount =
                    $totalControls
                    - $effectiveness['NOT_ASSESSED'];

                $effectivenessRate = $assessedCount > 0
                    ? round(
                        ($effectiveCount / $assessedCount) * 100,
                        2
                    )
                    : 0;

                /*
                 * Controls with overdue next assessments.
                 *
                 * Only the latest completed assessment per control
                 * is considered.
                 */
                $overdueAssessments = DB::table(
                    'security_control_assessments as current_assessment'
                )
                    ->where(
                        'current_assessment.tenant_id',
                        $tenantId
                    )
                    ->where(
                        'current_assessment.assessment_status',
                        'COMPLETED'
                    )
                    ->whereNotNull(
                        'current_assessment.next_assessment_at'
                    )
                    ->where(
                        'current_assessment.next_assessment_at',
                        '<',
                        now()
                    )
                    ->whereNotExists(function ($query) use ($tenantId) {
                        $query->selectRaw('1')
                            ->from(
                                'security_control_assessments as newer_assessment'
                            )
                            ->where(
                                'newer_assessment.tenant_id',
                                $tenantId
                            )
                            ->whereColumn(
                                'newer_assessment.security_control_id',
                                'current_assessment.security_control_id'
                            )
                            ->where(
                                'newer_assessment.assessment_status',
                                'COMPLETED'
                            )
                            ->where(function ($query) {
                                $query->whereColumn(
                                    'newer_assessment.assessed_at',
                                    '>',
                                    'current_assessment.assessed_at'
                                )->orWhere(function ($query) {
                                    $query->whereColumn(
                                        'newer_assessment.assessed_at',
                                        '=',
                                        'current_assessment.assessed_at'
                                    )->whereColumn(
                                        'newer_assessment.created_at',
                                        '>',
                                        'current_assessment.created_at'
                                    );
                                });
                            });
                    })
                    ->distinct()
                    ->count(
                        'current_assessment.security_control_id'
                    );

                /*
                 * Controls with completed assessments containing findings.
                 */
                $controlsWithFindings = DB::table(
                    'security_control_assessments'
                )
                    ->where('tenant_id', $tenantId)
                    ->where('assessment_status', 'COMPLETED')
                    ->whereNotNull('findings')
                    ->whereRaw("BTRIM(findings) <> ''")
                    ->distinct()
                    ->count('security_control_id');

                /*
                 * Controls grouped by security domain.
                 */
                $domainRows = (clone $baseQuery)
                    ->select('control_domain')
                    ->selectRaw('COUNT(*) AS total')
                    ->groupBy('control_domain')
                    ->orderBy('control_domain')
                    ->get();

                $domains = [];

                foreach ($domainRows as $row) {
                    $domain = $row->control_domain
                        ?: 'UNCLASSIFIED';

                    $domains[$domain] = (int) $row->total;
                }

                /*
                 * Controls requiring attention.
                 */
                $attentionCount =
                    $implementation['PARTIALLY_IMPLEMENTED']
                    + $implementation['NOT_IMPLEMENTED']
                    + $effectiveness['PARTIALLY_EFFECTIVE']
                    + $effectiveness['INEFFECTIVE'];

                return [
                    'overview' => [
                        'total_controls' => $totalControls,
                        'implemented_controls' => $implementedCount,
                        'effective_controls' => $effectiveCount,
                        'assessed_controls' => $assessedCount,
                        'controls_with_findings' => $controlsWithFindings,
                        'overdue_assessments' => $overdueAssessments,
                        'controls_requiring_attention' => $attentionCount,
                    ],

                    'rates' => [
                        'implementation_rate' => $implementationRate,
                        'effectiveness_rate' => $effectivenessRate,
                    ],

                    'implementation_distribution' => $implementation,

                    'effectiveness_distribution' => $effectiveness,

                    'domain_distribution' => $domains,

                    'generated_at' => now()->toIso8601String(),
                ];
            }
        );
    }
}
