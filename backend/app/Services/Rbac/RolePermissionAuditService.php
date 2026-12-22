
<?php

namespace App\Services\Rbac;

use App\Services\Tenant\TenantContextRunner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class RolePermissionAuditService
{
    public function __construct(
        private readonly TenantContextRunner $tenantContextRunner
    ) {
    }

    /**
     * Retrieve role permission audit history within a tenant.
     */
    public function index(
        string $tenantId,
        string $userId,
        array $filters = []
    ): array {
        $validated = Validator::make($filters, [
            'target_role_id' => ['nullable', 'uuid'],
            'actor_user_id' => ['nullable', 'uuid'],
            'permission_code' => [
                'nullable',
                'string',
                'max:100',
                'regex:/\A[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+\z/',
            ],
            'event_type' => [
                'nullable',
                Rule::in([
                    'PERMISSION_GRANTED',
                    'PERMISSION_REVOKED',
                ]),
            ],
            'source' => ['nullable', 'string', 'max:50'],
            'date_from' => ['nullable', 'date'],
            'date_to' => [
                'nullable',
                'date',
                'after_or_equal:date_from',
            ],
            'search' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ])->validate();

        $perPage = (int) ($validated['per_page'] ?? 25);
        $page = (int) ($validated['page'] ?? 1);

        return $this->tenantContextRunner->run(
            $tenantId,
            $userId,
            'role.audit.view',
            function ($membership) use (
                $tenantId,
                $validated,
                $perPage,
                $page
            ): array {
                $query = DB::table('role_permission_audits')
                    ->where('tenant_id', $tenantId);

                if (!empty($validated['target_role_id'])) {
                    $query->where(
                        'target_role_id',
                        $validated['target_role_id']
                    );
                }

                if (!empty($validated['actor_user_id'])) {
                    $query->where(
                        'actor_user_id',
                        $validated['actor_user_id']
                    );
                }

                if (!empty($validated['permission_code'])) {
                    $query->where(
                        'permission_code',
                        $validated['permission_code']
                    );
                }

                if (!empty($validated['event_type'])) {
                    $query->where(
                        'event_type',
                        $validated['event_type']
                    );
                }

                if (!empty($validated['source'])) {
                    $query->where(
                        'source',
                        $validated['source']
                    );
                }

                if (!empty($validated['date_from'])) {
                    $query->where(
                        'occurred_at',
                        '>=',
                        $validated['date_from'] . ' 00:00:00'
                    );
                }

                if (!empty($validated['date_to'])) {
                    $query->where(
                        'occurred_at',
                        '<',
                        date(
                            'Y-m-d',
                            strtotime($validated['date_to'] . ' +1 day')
                        ) . ' 00:00:00'
                    );
                }

                if (!empty($validated['search'])) {
                    $search = '%' . addcslashes(
                        $validated['search'],
                        '\\%_'
                    ) . '%';

                    $query->where(function ($subQuery) use ($search) {
                        $subQuery
                            ->where('target_role_code', 'ILIKE', $search)
                            ->orWhere('permission_code', 'ILIKE', $search)
                            ->orWhere('actor_role_code', 'ILIKE', $search);
                    });
                }

                $paginator = $query
                    ->select([
                        'id',
                        'tenant_id',
                        'event_type',
                        'actor_user_id',
                        'actor_role_code',
                        'target_role_id',
                        'target_role_code',
                        'permission_id',
                        'permission_code',
                        'role_permission_id',
                        'source',
                        'metadata',
                        'occurred_at',
                    ])
                    ->orderByDesc('occurred_at')
                    ->orderByDesc('id')
                    ->paginate(
                        $perPage,
                        ['*'],
                        'page',
                        $page
                    );

                $items = collect($paginator->items())
                    ->map(function ($item) {
                        $isGranted = $item->event_type
                            === 'PERMISSION_GRANTED';

                        $item->transition = [
                            'before' => [
                                'is_assigned' => !$isGranted,
                            ],
                            'after' => [
                                'is_assigned' => $isGranted,
                            ],
                        ];

                        $item->change = [
                            'type' => $isGranted ? 'GRANT' : 'REVOKE',
                            'permission_code' => $item->permission_code,
                            'description' => $isGranted
                                ? 'Permission granted to role'
                                : 'Permission revoked from role',
                        ];

                        return $item;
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
                    'filters' => $validated,
                ];
            }
        );
    }
}
