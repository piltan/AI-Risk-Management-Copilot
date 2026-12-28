
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("
            CREATE POLICY tenant_memberships_user_discovery
            ON tenant_user_memberships
            FOR SELECT
            USING (
                user_id = NULLIF(
                    current_setting('app.user_id', true),
                    ''
                )::uuid
                AND status = 'ACTIVE'
                AND (
                    expires_at IS NULL
                    OR expires_at > CURRENT_TIMESTAMP
                )
            )
        ");
    }

    public function down(): void
    {
        DB::statement("
            DROP POLICY IF EXISTS
            tenant_memberships_user_discovery
            ON tenant_user_memberships
        ");
    }
};
