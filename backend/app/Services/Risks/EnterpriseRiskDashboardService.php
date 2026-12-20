
<?php

namespace App\Services\Risks;

use App\Models\Risk;
use App\Services\Tenant\TenantContextRunner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;

class EnterpriseRiskDashboardService
{
    public function __construct(
        private readonly TenantContextRunner $tenantContextRunner
    ) {
    }

    /**
     * Build an organization-wide risk dashboard.
     */
    public function dashboard(
        string $tenantId,
        string $userId,
        array $filters = []
    ): array {
        return $this->tenantContextRunner->run(
            $tenantId,
            $userId,
            'risk.view',
            function () use ($tenantId, $filters): array {
                $query = $this->buildFilteredQuery($tenantId, $filters);

                $total = (clone $query)->count();

                $statusDistribution = (clone $query)
                    ->select('status')
                    ->selectRaw('COUNT(*) AS total')
                    ->groupBy('status')
                    ->orderBy('status')
                    ->get()
                    ->map(fn ($row) => [
                        'status' => $row->status,
                        'total' => (int) $row->total,
                    ])
                    ->values()
                    ->all();

                $categoryDistribution = (clone $query)
                    ->selectRaw(
                        "COALESCE(category_code, 'UNCLASSIFIED') AS category"
                    )
                    ->selectRaw('COUNT(*) AS total')
                    ->groupBy('category')
                    ->orderByDesc('total')
                    ->get()
                    ->map(fn ($row) => [
                        'category' => $row->category,
                        'total' => (int) $row->total,
                    ])
                    ->values()
                    ->all();

                $sourceDistribution = (clone $query)
                    ->selectRaw(
                        "COALESCE(source, 'UNSPECIFIED') AS source"
                    )
                    ->selectRaw('COUNT(*) AS total')
                    ->groupBy('source')
                    ->orderByDesc('total')
                    ->get()
                    ->map(fn ($row) => [
                        'source' => $row->source,
                        'total' => (int) $row->total,
                    ])
                    ->values()
                    ->all();

                $monthlyTrend = (clone $query)
                    ->whereNotNull('identified_at')
                    ->selectRaw(
                        "TO_CHAR(DATE_TRUNC('month', identified_at), 'YYYY-MM') AS period"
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

                $overdueReviews = (clone $query)
                    ->whereNotNull('next_review_at')
                    ->where('next_review_at', '<', now())
                    ->whereNotIn('status', [
                        Risk::STATUS_CLOSED,
                        Risk::STATUS_ARCHIVED,
                    ])
                    ->count();

                $withoutOwner = (clone $query)
                    ->whereNull('owner_user_id')
                    ->count();

                $openStatuses = [
                    Risk::STATUS_OPEN,
                    Risk::STATUS_UNDER_TREATMENT,
                    Risk::STATUS_ACCEPTED,
                ];

                $activeRisks = (clone $query)
                    ->whereIn('status', $openStatuses)
                    ->count();

                return [
                    'overview' => [
                        'total_risks' => (int) $total,
                        'active_risks' => (int) $activeRisks,
                        'overdue_reviews' => (int) $overdueReviews,
                        'risks_without_owner' => (int) $withoutOwner,
                    ],
                    'status_distribution' => $statusDistribution,
                    'category_distribution' => $categoryDistribution,
                    'source_distribution' => $sourceDistribution,
                    'monthly_trend' => $monthlyTrend,
                    'filters' => [
                        'date_from' => $filters['date_from'] ?? null,
                        'date_to' => $filters['date_to'] ?? null,
                        'status' => $filters['status'] ?? null,
                        'category_code' => $filters['category_code'] ?? null,
                        'source' => $filters['source'] ?? null,
                        'owner_user_id' => $filters['owner_user_id'] ?? null,
                    ],
                    'generated_at' => now()->toIso8601String(),
                ];
            }
        );
    }

    /**
     * Create a tenant-scoped query and apply managerial filters.
     */
    private function buildFilteredQuery(
        string $tenantId,
        array $filters
    ) {
        $query = DB::table('risks')
            ->where('tenant_id', $tenantId);

        if (!empty($filters['date_from'])) {
            $query->whereDate(
                'identified_at',
                '>=',
                $filters['date_from']
            );
        }

        if (!empty($filters['date_to'])) {
            $query->whereDate(
                'identified_at',
                '<=',
                $filters['date_to']
            );
        }

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (!empty($filters['category_code'])) {
            $query->where(
                'category_code',
                $filters['category_code']
            );
        }

        if (!empty($filters['source'])) {
            $query->where('source', $filters['source']);
        }

        if (!empty($filters['owner_user_id'])) {
            $query->where(
                'owner_user_id',
                $filters['owner_user_id']
            );
        }

        if (!empty($filters['search'])) {
            $search = trim($filters['search']);

            $query->where(function ($subQuery) use ($search) {
                $subQuery
                    ->where('code', 'ILIKE', "%{$search}%")
                    ->orWhere('title', 'ILIKE', "%{$search}%");
            });
        }

        return $query;
    }
}
