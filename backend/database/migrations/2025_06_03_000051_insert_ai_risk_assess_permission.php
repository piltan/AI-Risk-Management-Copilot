
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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
        DB::table('permissions')
            ->where('code', 'ai.risk.assess')
            ->delete();
    }
};
