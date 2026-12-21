<?php

namespace App\Services\Rbac;

use App\Services\Tenant\TenantContextRunner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class PermissionCatalogService
{
    public function __construct(
        private readonly TenantContextRunner $tenantContextRunner
    ) {
    }

    /**
     * List and filter the global permission catalog
     * within an authorized tenant context.
     */
    public function index(
        string $tenantId,
        string $userId,
        array $filters = []
    ): array {
        return $this->tenantContextRunner->run(
            $tenantId,
            $userId,
            'permission.catalog.view',
            function () use ($filters): array {
                $validated = Validator::make($filters, [
                    'module' => ['nullable', 'string', 'max:50'],
                    'search' => ['nullable', 'string', 'max:255'],
                    'is_system' => ['nullable', 'boolean'],
                    'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
                    'page' => ['nullable', 'integer', 'min:1'],
                ])->validate();

                $query = DB::table('permissions')
                    ->select([
                        'id',
                        'code',
                        'module',
                        'name',
                        'description',
                        'is_system',
                        'created_at',
                        'updated_at',
                    ]);

                if (!empty($validated['module'])) {
                    $query->where(
                        'module',
                        $validated['module']
                    );
                }

                if (array_key_exists('is_system', $validated)) {
                    $query->where(
                        'is_system',
                        (bool) $validated['is_system']
                    );
                }

                if (!empty($validated['search'])) {
                    $search = trim($validated['search']);

                    $query->where(function ($subQuery) use ($search) {
                        $pattern = '%' . $search . '%';

                        $subQuery
                            ->where('code', 'ILIKE', $pattern)
                            ->orWhere('name', 'ILIKE', $pattern)
                            ->orWhere('description', 'ILIKE', $pattern)
                            ->orWhere('module', 'ILIKE', $pattern);
                    });
                }

                $perPage = (int) ($validated['per_page'] ?? 25);

                $paginator = $query
                    ->orderBy('module')
                    ->orderBy('code')
                    ->paginate(
                        $perPage,
                        ['*'],
                        'page',
                        (int) ($validated['page'] ?? 1)
                    );

                $moduleCounts = DB::table('permissions')
                    ->select('module')
                    ->selectRaw('COUNT(*) AS permission_count')
                    ->groupBy('module')
                    ->orderBy('module')
                    ->get();

                return [
                    'items' => $paginator->items(),

                    'pagination' => [
                        'current_page' => $paginator->currentPage(),
                        'per_page' => $paginator->perPage(),
                        'total' => $paginator->total(),
                        'last_page' => $paginator->lastPage(),
                        'has_more_pages' => $paginator->hasMorePages(),
                    ],

                    'modules' => $moduleCounts,

                    'filters' => [
                        'module' => $validated['module'] ?? null,
                        'search' => $validated['search'] ?? null,
                        'is_system' => $validated['is_system'] ?? null,
                    ],
                ];
            }
        );
    }
}
