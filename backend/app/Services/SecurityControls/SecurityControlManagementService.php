
<?php

namespace App\Services\SecurityControls;

use App\Models\SecurityControl;
use App\Services\Tenant\TenantContextRunner;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class SecurityControlManagementService
{
    private const EDITABLE_FIELDS = [
        'control_code',
        'name',
        'description',
        'control_domain',
        'control_type',
        'control_objective',
        'implementation_guidance',
        'operating_procedure',
        'frequency',
        'owner_user_id',
        'frameworks',
        'evidence_requirements',
        'metadata',
    ];

    private const FRAMEWORK_MAX_LENGTH = 100;

    public function __construct(
        private readonly TenantContextRunner $tenantContextRunner
    ) {
    }

    /**
     * List organization-wide controls with filters and pagination.
     */
    public function index(
        string $tenantId,
        string $userId,
        array $filters = []
    ): LengthAwarePaginator {
        return $this->tenantContextRunner->run(
            $tenantId,
            $userId,
            'securitycontrols.view',
            function () use ($tenantId, $filters) {
                $query = SecurityControl::query()
                    ->where('tenant_id', $tenantId);

                $this->applyFilters($query, $filters);

                $sortBy = $filters['sort_by'] ?? 'created_at';
                $sortDirection = $filters['sort_direction'] ?? 'desc';

                $allowedSortFields = [
                    'control_code',
                    'name',
                    'control_domain',
                    'control_type',
                    'implementation_status',
                    'effectiveness',
                    'created_at',
                    'updated_at',
                ];

                if (!in_array($sortBy, $allowedSortFields, true)) {
                    $sortBy = 'created_at';
                }

                if (!in_array($sortDirection, ['asc', 'desc'], true)) {
                    $sortDirection = 'desc';
                }

                return $query
                    ->with(['owner', 'creator'])
                    ->orderBy($sortBy, $sortDirection)
                    ->paginate(
                        min(
                            max((int) ($filters['per_page'] ?? 20), 1),
                            100
                        )
                    );
            }
        );
    }

    /**
     * Show an organization-wide control.
     */
    public function show(
        string $tenantId,
        string $userId,
        string $controlId
    ): SecurityControl {
        return $this->tenantContextRunner->run(
            $tenantId,
            $userId,
            'securitycontrols.view',
            function () use ($tenantId, $controlId) {
                return SecurityControl::query()
                    ->where('tenant_id', $tenantId)
                    ->whereKey($controlId)
                    ->with(['owner', 'creator'])
                    ->firstOrFail();
            }
        );
    }

    /**
     * Create an organization-wide control.
     */
    public function create(
        string $tenantId,
        string $userId,
        array $data
    ): SecurityControl {
        $this->validateControlData($data, false);

        return $this->tenantContextRunner->run(
            $tenantId,
            $userId,
            'securitycontrols.create',
            function () use ($tenantId, $userId, $data) {
                $this->ensureUniqueControlCode(
                    $tenantId,
                    $data['control_code']
                );

                $control = new SecurityControl();

                $control->fill($this->editableData($data));

                $control->tenant_id = $tenantId;
                $control->created_by = $userId;

                $control->implementation_status =
                    SecurityControl::STATUS_NOT_IMPLEMENTED;

                $control->effectiveness =
                    SecurityControl::EFFECTIVENESS_NOT_ASSESSED;

                $control->save();

                return $control->load(['owner', 'creator']);
            }
        );
    }

    /**
     * Update an organization-wide control.
     */
    public function update(
        string $tenantId,
        string $userId,
        string $controlId,
        array $data
    ): SecurityControl {
        $this->validateControlData($data, true);

        return $this->tenantContextRunner->run(
            $tenantId,
            $userId,
            'securitycontrols.update',
            function () use ($tenantId, $controlId, $data) {
                $control = SecurityControl::query()
                    ->where('tenant_id', $tenantId)
                    ->whereKey($controlId)
                    ->firstOrFail();

                if (
                    isset($data['control_code']) &&
                    $data['control_code'] !== $control->control_code
                ) {
                    $this->ensureUniqueControlCode(
                        $tenantId,
                        $data['control_code'],
                        $control->id
                    );
                }

                $control->fill($this->editableData($data));
                $control->save();

                return $control->load(['owner', 'creator']);
            }
        );
    }

    /**
     * Change implementation status.
     */
    public function changeStatus(
        string $tenantId,
        string $userId,
        string $controlId,
        string $status
    ): SecurityControl {
        if (!in_array(
            $status,
            SecurityControl::IMPLEMENTATION_STATUSES,
            true
        )) {
            throw ValidationException::withMessages([
                'implementation_status' => [
                    'The selected implementation status is invalid.',
                ],
            ]);
        }

        return $this->tenantContextRunner->run(
            $tenantId,
            $userId,
            'securitycontrols.update',
            function () use ($tenantId, $controlId, $status) {
                $control = SecurityControl::query()
                    ->where('tenant_id', $tenantId)
                    ->whereKey($controlId)
                    ->firstOrFail();

                $control->implementation_status = $status;

                if ($status === SecurityControl::STATUS_NOT_APPLICABLE) {
                    $control->effectiveness =
                        SecurityControl::EFFECTIVENESS_NOT_ASSESSED;
                }

                $control->save();

                return $control->load(['owner', 'creator']);
            }
        );
    }

    /**
     * Apply search, organizational and framework filters.
     */
    private function applyFilters(
        Builder $query,
        array $filters
    ): void {
        if (!empty($filters['search'])) {
            $search = trim($filters['search']);

            $query->where(function (Builder $builder) use ($search) {
                $builder
                    ->where('control_code', 'ILIKE', "%{$search}%")
                    ->orWhere('name', 'ILIKE', "%{$search}%")
                    ->orWhere('description', 'ILIKE', "%{$search}%")
                    ->orWhere('control_domain', 'ILIKE', "%{$search}%");
            });
        }

        $filterFields = [
            'control_type',
            'control_domain',
            'implementation_status',
            'effectiveness',
            'owner_user_id',
        ];

        foreach ($filterFields as $field) {
            if (
                array_key_exists($field, $filters) &&
                $filters[$field] !== null &&
                $filters[$field] !== ''
            ) {
                $query->where($field, $filters[$field]);
            }
        }

        if (!empty($filters['framework'])) {
            $framework = $filters['framework'];

            $query->whereJsonContains(
                'frameworks',
                $framework
            );
        }
    }

    /**
     * Validate control fields and framework structures.
     */
    private function validateControlData(
        array $data,
        bool $partial
    ): void {
        $requiredFields = [
            'control_code',
            'name',
            'control_type',
        ];

        if (!$partial) {
            foreach ($requiredFields as $field) {
                if (
                    !array_key_exists($field, $data) ||
                    $data[$field] === null ||
                    $data[$field] === ''
                ) {
                    throw ValidationException::withMessages([
                        $field => [
                            "The {$field} field is required.",
                        ],
                    ]);
                }
            }
        }

        if (
            isset($data['control_type']) &&
            !in_array(
                $data['control_type'],
                SecurityControl::TYPES,
                true
            )
        ) {
            throw ValidationException::withMessages([
                'control_type' => [
                    'The selected control type is invalid.',
                ],
            ]);
        }

        if (
            isset($data['frameworks'])
        ) {
            $this->validateFrameworks($data['frameworks']);
        }

        if (
            isset($data['implementation_status']) &&
            !in_array(
                $data['implementation_status'],
                SecurityControl::IMPLEMENTATION_STATUSES,
                true
            )
        ) {
            throw ValidationException::withMessages([
                'implementation_status' => [
                    'The selected implementation status is invalid.',
                ],
            ]);
        }

        if (
            isset($data['effectiveness']) &&
            !in_array(
                $data['effectiveness'],
                SecurityControl::EFFECTIVENESS_LEVELS,
                true
            )
        ) {
            throw ValidationException::withMessages([
                'effectiveness' => [
                    'The selected effectiveness value is invalid.',
                ],
            ]);
        }

        if (
            array_key_exists('evidence_requirements', $data) &&
            !is_array($data['evidence_requirements'])
        ) {
            throw ValidationException::withMessages([
                'evidence_requirements' => [
                    'Evidence requirements must be an array.',
                ],
            ]);
        }

        if (
            array_key_exists('metadata', $data) &&
            !is_array($data['metadata'])
        ) {
            throw ValidationException::withMessages([
                'metadata' => [
                    'Metadata must be an object or array.',
                ],
            ]);
        }
    }

    /**
     * Validate frameworks as a normalized array of strings.
     */
    private function validateFrameworks(mixed $frameworks): void
    {
        if (!is_array($frameworks)) {
            throw ValidationException::withMessages([
                'frameworks' => [
                    'Frameworks must be an array of strings.',
                ],
            ]);
        }

        if (count($frameworks) > 50) {
            throw ValidationException::withMessages([
                'frameworks' => [
                    'A maximum of 50 frameworks is allowed.',
                ],
            ]);
        }

        foreach ($frameworks as $index => $framework) {
            if (
                !is_string($framework) ||
                trim($framework) === '' ||
                mb_strlen(trim($framework)) > self::FRAMEWORK_MAX_LENGTH
            ) {
                throw ValidationException::withMessages([
                    "frameworks.{$index}" => [
                        'Each framework must be a non-empty string with a maximum length of 100 characters.',
                    ],
                ]);
            }
        }

        $normalized = array_map(
            static fn (string $framework) => mb_strtolower(
                trim($framework)
            ),
            $frameworks
        );

        if (count($normalized) !== count(array_unique($normalized))) {
            throw ValidationException::withMessages([
                'frameworks' => [
                    'Duplicate frameworks are not allowed.',
                ],
            ]);
        }
    }

    /**
     * Ensure control code is unique inside the tenant.
     */
    private function ensureUniqueControlCode(
        string $tenantId,
        string $controlCode,
        ?string $ignoreId = null
    ): void {
        $query = SecurityControl::query()
            ->where('tenant_id', $tenantId)
            ->where('control_code', $controlCode);

        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'control_code' => [
                    'This control code is already used in this tenant.',
                ],
            ]);
        }
    }

    /**
     * Return only editable fields.
     */
    private function editableData(array $data): array
    {
        return array_intersect_key(
            $data,
            array_flip(self::EDITABLE_FIELDS)
        );
    }
}
