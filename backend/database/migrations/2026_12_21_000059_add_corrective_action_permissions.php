
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        $permissions = [
            [
                'code' => 'correctiveactions.view',
                'module' => 'correctiveactions',
                'name' => 'View Corrective Actions',
                'description' => 'View corrective actions and their history.',
            ],
            [
                'code' => 'correctiveactions.create',
                'module' => 'correctiveactions',
                'name' => 'Create Corrective Actions',
                'description' => 'Create new corrective actions.',
            ],
            [
                'code' => 'correctiveactions.assign',
                'module' => 'correctiveactions',
                'name' => 'Assign Corrective Actions',
                'description' => 'Assign corrective actions and change their owners.',
            ],
            [
                'code' => 'correctiveactions.update',
                'module' => 'correctiveactions',
                'name' => 'Update Corrective Actions',
                'description' => 'Start, complete, and cancel corrective actions.',
            ],
            [
                'code' => 'correctiveactions.verify',
                'module' => 'correctiveactions',
                'name' => 'Verify Corrective Actions',
                'description' => 'Verify the effectiveness of completed corrective actions.',
            ],
            [
                'code' => 'correctiveactions.close',
                'module' => 'correctiveactions',
                'name' => 'Close Corrective Actions',
                'description' => 'Close verified corrective actions.',
            ],
        ];

        foreach ($permissions as $permission) {
            DB::table('permissions')->insertOrIgnore([
                'id' => (string) Str::uuid(),
                'code' => $permission['code'],
                'module' => $permission['module'],
                'name' => $permission['name'],
                'description' => $permission['description'],
                'is_system' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('permissions')
            ->whereIn('code', [
                'correctiveactions.view',
                'correctiveactions.create',
                'correctiveactions.assign',
                'correctiveactions.update',
                'correctiveactions.verify',
                'correctiveactions.close',
            ])
            ->delete();
    }
};
