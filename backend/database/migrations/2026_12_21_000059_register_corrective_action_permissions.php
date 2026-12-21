
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PERMISSIONS = [
        [
            'id' => 'a1000000-0000-4000-8000-000000000001',
            'code' => 'correctiveactions.view',
            'module' => 'correctiveactions',
            'name' => 'View Corrective Actions',
            'description' => 'View and list organizational corrective actions.',
        ],
        [
            'id' => 'a1000000-0000-4000-8000-000000000002',
            'code' => 'correctiveactions.create',
            'module' => 'correctiveactions',
            'name' => 'Create Corrective Actions',
            'description' => 'Create organizational corrective actions.',
        ],
        [
            'id' => 'a1000000-0000-4000-8000-000000000003',
            'code' => 'correctiveactions.assign',
            'module' => 'correctiveactions',
            'name' => 'Assign Corrective Actions',
            'description' => 'Assign or reassign corrective action owners.',
        ],
        [
            'id' => 'a1000000-0000-4000-8000-000000000004',
            'code' => 'correctiveactions.update',
            'module' => 'correctiveactions',
            'name' => 'Update Corrective Actions',
            'description' => 'Start and complete corrective actions.',
        ],
        [
            'id' => 'a1000000-0000-4000-8000-000000000005',
            'code' => 'correctiveactions.verify',
            'module' => 'correctiveactions',
            'name' => 'Verify Corrective Actions',
            'description' => 'Verify the effectiveness of completed corrective actions.',
        ],
        [
            'id' => 'a1000000-0000-4000-8000-000000000006',
            'code' => 'correctiveactions.close',
            'module' => 'correctiveactions',
            'name' => 'Close Corrective Actions',
            'description' => 'Close verified corrective actions.',
        ],
    ];

    public function up(): void
    {
        $now = now();

        $rows = array_map(
            static fn (array $permission): array => [
                ...$permission,
                'is_system' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            self::PERMISSIONS
        );

        DB::table('permissions')->insertOrIgnore($rows);
    }

    public function down(): void
    {
        $ids = array_column(self::PERMISSIONS, 'id');

        DB::table('permissions')
            ->whereIn('id', $ids)
            ->delete();
    }
};
