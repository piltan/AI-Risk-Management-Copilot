<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const PERMISSION_CODE = 'role.permissions.view';

    private const PERMISSION_ID = 'a1000000-0000-4000-8000-000000000009';

    public function up(): void
    {
        DB::table('permissions')->insertOrIgnore([
            'id' => self::PERMISSION_ID,
            'code' => self::PERMISSION_CODE,
            'module' => 'role',
            'name' => 'View Role Permissions',
            'description' => 'View permissions assigned to tenant roles.',
            'is_system' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('permissions')
            ->where('code', self::PERMISSION_CODE)
            ->delete();
    }
};
