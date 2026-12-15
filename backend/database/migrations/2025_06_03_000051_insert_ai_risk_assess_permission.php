
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('permissions')->insertOrIgnore([
            'id' => (string) Str::uuid(),
            'code' => 'ai.risk.assess',
            'module' => 'ai',
            'name' => 'AI Risk Assessment',
            'description' => 'Allows users to assess and analyze risks using the AI service.',
            'is_system' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        $permission = DB::table('permissions')
            ->where('code', 'ai.risk.assess')
            ->first(['id']);

        if (!$permission) {
            return;
        }

        $isAssigned = DB::table('role_permissions')
            ->where('permission_id', $permission->id)
            ->exists();

        if ($isAssigned) {
            throw new RuntimeException(
                'Cannot rollback ai.risk.assess because it is assigned to one or more tenant roles.'
            );
        }

        DB::table('permissions')
            ->where('id', $permission->id)
            ->delete();
    }
};
