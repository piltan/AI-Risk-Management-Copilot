
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('permissions')->insertOrIgnore([
            [
                'id' => 'a1000000-0000-4000-8000-000000000007',
                'code' => 'role.audit.view',
                'module' => 'role',
                'name' => 'View Role Permission Audit',
                'description' => 'View the audit history of permission grants and revocations for tenant roles.',
                'is_system' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }

    public function down(): void
    {
        DB::table('permissions')
            ->where('code', 'role.audit.view')
            ->delete();
    }
};
