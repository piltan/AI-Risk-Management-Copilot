
<?php

namespace App\Services\Rbac;

use App\Models\RolePermissionAudit;
use App\Services\Tenant\TenantContextRunner;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class RolePermissionHistoricalStateService
{
    public function __construct(
        private readonly TenantContextRunner $tenantContextRunner
    ) {
    }

    /**
     * Reconstruct the permission state of a role at a historical point.
     *
     * The reconstruction starts from current assignments and reverses
     * audit events occurring after the requested timestamp.
     */
    public function reconstruct(
        string $tenantId,
        string $userId,
        string $targetRoleId,
        string $asOf
    ): array {
        $validated = Validator::make([
            'target_role_id' => $targetRoleId,
            'as_of' => $asOf,
        ], [
            'target_role_id' => ['required', 'uuid'],
            'as_of' => ['required', 'date'],
        ])->validate();

        $asOfDate = CarbonImmutable::parse($validated['as_of']);

        return $this->tenantContextRunner->run(
            $tenantId,
            $userId,
            'role.audit.view',
            function ($membership) use (
                $tenantId,
                $targetRoleId,
                $asOfDate
            ): array {
                $connection = DB::connection();

                $targetRole = $connection
                    ->table('tenant_roles')
                    ->where('tenant_id', $tenantId)
                    ->where('id', $targetRoleId)
                    ->first([
                        'id',
                        'role_code',
                        'is_active',
                    ]);

                abort_unless(
                    $targetRole !== null,
                    404,
                    'Target role not found.'
                );

                /*
                 * 1. Load the current permission assignments.
                 */
                $currentAssignments = $connection
                    ->table('role_permissions')
                    ->join(
                        'permissions',
                        'permissions.id',
                        '=',
                        'role_permissions.permission_id'
                    )
                    ->where('role_permissions.tenant_id', $tenantId)
                    ->where('role_permissions.role_id', $targetRoleId)
                    ->get([
                        'permissions.id',
                        'permissions.code',
                        'permissions.name',
                        'permissions.module',
                    ]);

                $permissionStates = [];

                foreach ($currentAssignments as $permission) {
                    $permissionStates[$permission->id] = [
                        'id' => $permission->id,
                        'code' => $permission->code,
                        'name' => $permission->name,
                        'module' => $permission->module,
                    ];
                }

                /*
                 * 2. Load audit events after the requested timestamp.
                 *
                 * Events are reversed in descending chronological order.
                 */
                $events = $connection
                    ->table('role_permission_audits')
                    ->where('tenant_id', $tenantId)
                    ->where('target_role_id', $targetRoleId)
                    ->where('occurred_at', '>', $asOfDate)
                    ->whereIn('event_type', [
                        RolePermissionAudit::EVENT_GRANTED,
                        RolePermissionAudit::EVENT_REVOKED,
                    ])
                    ->select([
                        'id',
                        'event_type',
                        'permission_id',
                        'permission_code',
                        'role_permission_id',
                        'occurred_at',
                    ])
                    ->orderByDesc('occurred_at')
                    ->orderByDesc('id')
                    ->get();

                /*
                 * 3. Detect events for the same permission at the
                 * same timestamp. Their exact order cannot be proven
                 * using the available audit fields.
                 */
                $eventGroups = $events->groupBy(
                    fn ($event) => $event->permission_id
                        . '|'
                        . $event->occurred_at
                );

                $ambiguousGroups = $eventGroups
                    ->filter(fn ($group) => $group->count() > 1);

                $ambiguousPermissionIds = $ambiguousGroups
                    ->map(fn ($group) => $group->first()->permission_id)
                    ->unique()
                    ->values()
                    ->all();

                /*
                 * 4. Reverse events to reconstruct the historical state.
                 */
                foreach ($events as $event) {
                    if ($event->event_type === RolePermissionAudit::EVENT_GRANTED) {
                        /*
                         * A grant after the requested timestamp means
                         * the permission did not yet exist at that time.
                         */
                        unset($permissionStates[$event->permission_id]);

                        continue;
                    }

                    if ($event->event_type === RolePermissionAudit::EVENT_REVOKED) {
                        /*
                         * A revoke after the requested timestamp means
                         * the permission was assigned at that time.
                         */
                        $permissionStates[$event->permission_id] ??= [
                            'id' => $event->permission_id,
                            'code' => $event->permission_code,
                            'name' => null,
                            'module' => null,
                        ];
                    }
                }

                /*
                 * 5. Enrich permission information from the catalog.
                 */
                $permissionIds = array_keys($permissionStates);

                if (!empty($permissionIds)) {
                    $catalog = $connection
                        ->table('permissions')
                        ->whereIn('id', $permissionIds)
                        ->get([
                            'id',
                            'code',
                            'name',
                            'module',
                        ])
                        ->keyBy('id');

                    foreach ($permissionStates as $permissionId => &$state) {
                        $permission = $catalog->get($permissionId);

                        if ($permission !== null) {
                            $state['code'] = $permission->code;
                            $state['name'] = $permission->name;
                            $state['module'] = $permission->module;
                        }
                    }

                    unset($state);
                }

                $permissions = array_values($permissionStates);

                usort(
                    $permissions,
                    fn (array $a, array $b) => strcmp(
                        $a['code'],
                        $b['code']
                    )
                );

                /*
                 * 6. Return reconstruction and reliability metadata.
                 */
                $isOrderAmbiguous = !empty($ambiguousPermissionIds);

                return [
                    'role' => [
                        'id' => $targetRole->id,
                        'role_code' => $targetRole->role_code,
                        'is_active' => (bool) $targetRole->is_active,
                    ],

                    'as_of' => $asOfDate->toIso8601String(),

                    'permissions' => $permissions,

                    'summary' => [
                        'total_permissions' => count($permissions),
                        'reversed_audit_events' => $events->count(),
                        'ambiguous_permission_count' => count(
                            $ambiguousPermissionIds
                        ),
                    ],

                    'reconstruction' => [
                        'method' => 'REVERSE_AUDIT_EVENTS_FROM_CURRENT_STATE',
                        'status' => $isOrderAmbiguous
                            ? 'AMBIGUOUS_EVENT_ORDER'
                            : 'CONDITIONALLY_RECONSTRUCTED',
                        'is_order_ambiguous' => $isOrderAmbiguous,
                        'ambiguous_permission_ids' => $ambiguousPermissionIds,
                        'audit_coverage_verified' => false,
                        'coverage_status' => 'NOT_VERIFIABLE',
                        'limitations' => [
                            'Audit history completeness has not been verified.',
                            'Changes made outside audited services may not be represented.',
                            'Events for the same permission at the same timestamp may have an ambiguous order.',
                            'Permissions deleted from the global catalog may have incomplete descriptive information.',
                        ],
                    ],

                    'generated_at' => now()->toIso8601String(),
                ];
            }
        );
    }
}
