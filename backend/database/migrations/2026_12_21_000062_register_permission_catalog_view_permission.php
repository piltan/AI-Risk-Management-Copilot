
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('permissions')->insertOrIgnore([
            [
                'id' => 'a1000000-0000-4000-8000-000000000008',
                'code' => 'permission.catalog.view',
                'module' => 'permission',
                'name' => 'View Permission Catalog',
                'description' => 'View and search the system permission catalog.',
                'is_system' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }

    public function down(): void
    {
        DB::table('permissions')
            ->where('code', 'permission.catalog.view')
            ->delete();
    }
};
