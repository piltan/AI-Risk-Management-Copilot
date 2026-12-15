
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
                'code' => 'risk.view',
                'module' => 'risk',
                'name' => 'View Risks',
                'description' => 'View risks within the active tenant.',
            ],
            [
                'code' => 'risk.create',
                'module' => 'risk',
                'name' => 'Create Risks',
                'description' => 'Create new risks within the active tenant.',
            ],
            [
                'code' => 'risk.update',
                'module' => 'risk',
                'name' => 'Update Risks',
                'description' => 'Update existing risks within the active tenant.',
            ],
            [
                'code' => 'risk.delete',
                'module' => 'risk',
                'name' => 'Delete Risks',
                'description' => 'Delete risks within the active tenant.',
            ],
            [
                'code' => 'risk.assign',
                'module' => 'risk',
                'name' => 'Assign Risk Owners',
                'description' => 'Assign risk ownership within the active tenant.',
            ],
        ];

        $rows = [];

        foreach ($permissions as $permission) {
            $rows[] = [
                'id' => (string) Str::uuid(),
                'code' => $permission['code'],
                'module' => $permission['module'],
                'name' => $permission['name'],
                'description' => $permission['description'],
                'is_system' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::table('permissions')->insertOrIgnore($rows);
    }

    public function down(): void
    {
        $permissionIds = DB::table('permissions')
            ->whereIn('code', [
                'risk.view',
                'risk.create',
                'risk.update',
                'risk.delete',
                'risk.assign',
            ])
            ->pluck('id')
            ->all();

        if (empty($permissionIds)) {
            return;
        }

        // Remove tenant-role assignments before deleting
        // the global permission catalog entries.
        DB::table('role_permissions')
            ->whereIn('permission_id', $permissionIds)
            ->delete();

        DB::table('permissions')
            ->whereIn('id', $permissionIds)
            ->delete();
    }
};
