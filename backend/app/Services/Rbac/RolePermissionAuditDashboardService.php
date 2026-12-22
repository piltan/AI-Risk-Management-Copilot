
<?php

namespace App\Services\Rbac;

use App\Services\Tenant\TenantContextRunner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class RolePermissionAuditDashboardService
{
    public function __construct(
        private readonly TenantContextRunner $tenantContextRunner
    ) {
    }

    /**
     * Generate tenant-scoped role permission audit analytics.
     */
    public function dashboard(
        string $tenantId,
        string $userId,
        array $filters = []
    ): array {
        $validated = Validator::make($filters, [
            'date_from' => ['nullable', 'date'],
            'date_to' => [
                'nullable',
                'date',
                'after_or_equal:date_from',
            ],
        ])->validate();

        $dateFrom = $validated['date_from']
            ?? now()->subMonths(11)->startOfMonth()->toDateString();

        $dateTo = $validated['date_to']
            ?? now()->toDateString();

        return $this->tenantContextRunner->run(
            $tenantId,
            $userId,
            'role.audit.view',
            function ($membership) use (
                $tenantId,
                $dateFrom,
                $dateTo
            ): array {
                $baseQuery = DB::table('role_permission_audits')
                    ->where('tenant_id', $tenantId)
                    ->where('occurred_at', '>=', $dateFrom . ' 00:00:00')
                    ->where(
                        'occurred_at',
                        '<',
                        date(
                            'Y-m-d',
                            strtotime($dateTo . ' +1 day')
                        ) . ' 00:00:00'
                    );

                $totalEvents = (int) (clone $baseQuery)->count();

                $grantedCount = (int) (clone $baseQuery)
                    ->where('event_type', 'PERMISSION_GRANTED')
                    ->count();

                $revokedCount = (int) (clone $baseQuery)
                    ->where('event_type', 'PERMISSION_REVOKED')
                    ->count();

                $affectedRoles = (int) (clone $baseQuery)
                    ->distinct()
                    ->count('target_role_id');

                $activeActors = (int) (clone $baseQuery)
                    ->whereNotNull('actor_user_id')
                    ->distinct()
                    ->count('actor_user_id');

                $netChange = $grantedCount - $revokedCount;

                $grantRate = $totalEvents > 0
                    ? round(($grantedCount / $totalEvents) * 100, 2)
                    : 0.0;

                $revokeRate = $totalEvents > 0
                    ? round(($revokedCount / $totalEvents) * 100, 2)
                    : 0.0;

                $topRoles = (clone $baseQuery)
                    ->select([
                        'target_role_id',
                        'target_role_code',
                    ])
                    ->selectRaw('COUNT(*) AS event_count')
                    ->selectRaw(
                        "COUNT(*) FILTER (
                            WHERE event_type = 'PERMISSION_GRANTED'
                        ) AS granted_count"
                    )
                    ->selectRaw(
                        "COUNT(*) FILTER (
                            WHERE event_type = 'PERMISSION_REVOKED'
                        ) AS revoked_count"
                    )
                    ->groupBy(
                        'target_role_id',
                        'target_role_code'
                    )
                    ->orderByDesc('event_count')
                    ->limit(10)
                    ->get()
                    ->map(function ($item) {
                        $item->event_count = (int) $item->event_count;
                        $item->granted_count = (int) $item->granted_count;
                        $item->revoked_count = (int) $item->revoked_count;
                        $item->net_change =
                            $item->granted_count - $item->revoked_count;

                        return $item;
                    });

                $topActors = (clone $baseQuery)
                    ->whereNotNull('actor_user_id')
                    ->select([
                        'actor_user_id',
                        'actor_role_code',
                    ])
                    ->selectRaw('COUNT(*) AS event_count')
                    ->selectRaw(
                        "COUNT(*) FILTER (
                            WHERE event_type = 'PERMISSION_GRANTED'
                        ) AS granted_count"
                    )
                    ->selectRaw(
                        "COUNT(*) FILTER (
                            WHERE event_type = 'PERMISSION_REVOKED'
                        ) AS revoked_count"
                    )
                    ->groupBy(
                        'actor_user_id',
                        'actor_role_code'
                    )
                    ->orderByDesc('event_count')
                    ->limit(10)
                    ->get()
                    ->map(function ($item) {
                        $item->event_count = (int) $item->event_count;
                        $item->granted_count = (int) $item->granted_count;
                        $item->revoked_count = (int) $item->revoked_count;
                        $item->net_change =
                            $item->granted_count - $item->revoked_count;

                        return $item;
                    });

                $topPermissions = (clone $baseQuery)
                    ->select('permission_code')
                    ->selectRaw('COUNT(*) AS event_count')
                    ->selectRaw(
                        "COUNT(*) FILTER (
                            WHERE event_type = 'PERMISSION_GRANTED'
                        ) AS granted_count"
                    )
                    ->selectRaw(
                        "COUNT(*) FILTER (
                            WHERE event_type = 'PERMISSION_REVOKED'
                        ) AS revoked_count"
                    )
                    ->groupBy('permission_code')
                    ->orderByDesc('event_count')
                    ->limit(10)
                    ->get()
                    ->map(function ($item) {
                        $item->event_count = (int) $item->event_count;
                        $item->granted_count = (int) $item->granted_count;
                        $item->revoked_count = (int) $item->revoked_count;
                        $item->net_change =
                            $item->granted_count - $item->revoked_count;

                        return $item;
                    });

                $eventDistribution = (clone $baseQuery)
                    ->select('event_type')
                    ->selectRaw('COUNT(*) AS event_count')
                    ->groupBy('event_type')
                    ->orderBy('event_type')
                    ->get()
                    ->map(function ($item) {
                        $item->event_count = (int) $item->event_count;

                        return $item;
                    });

                $monthlyTrend = (clone $baseQuery)
                    ->selectRaw(
                        "TO_CHAR(
                            DATE_TRUNC('month', occurred_at),
                            'YYYY-MM'
                        ) AS month"
                    )
                    ->selectRaw('COUNT(*) AS event_count')
                    ->selectRaw(
                        "COUNT(*) FILTER (
                            WHERE event_type = 'PERMISSION_GRANTED'
                        ) AS granted_count"
                    )
                    ->selectRaw(
                        "COUNT(*) FILTER (
                            WHERE event_type = 'PERMISSION_REVOKED'
                        ) AS revoked_count"
                    )
                    ->groupByRaw(
                        "DATE_TRUNC('month', occurred_at)"
                    )
                    ->orderByRaw(
                        "DATE_TRUNC('month', occurred_at)"
                    )
                    ->get()
                    ->map(function ($item) {
                        $item->event_count = (int) $item->event_count;
                        $item->granted_count = (int) $item->granted_count;
                        $item->revoked_count = (int) $item->revoked_count;
                        $item->net_change =
                            $item->granted_count - $item->revoked_count;

                        return $item;
                    });

                return [
                    'summary' => [
                        'total_events' => $totalEvents,
                        'granted_count' => $grantedCount,
                        'revoked_count' => $revokedCount,
                        'net_change' => $netChange,
                        'grant_rate' => $grantRate,
                        'revoke_rate' => $revokeRate,
                        'affected_roles' => $affectedRoles,
                        'active_actors' => $activeActors,
                    ],

                    'event_distribution' => $eventDistribution,

                    'top_roles' => $topRoles,

                    'top_actors' => $topActors,

                    'top_permissions' => $topPermissions,

                    'monthly_trend' => $monthlyTrend,

                    'filters' => [
                        'date_from' => $dateFrom,
                        'date_to' => $dateTo,
                    ],

                    'generated_at' => now()->toIso8601String(),
                ];
            }
        );
    }
}
