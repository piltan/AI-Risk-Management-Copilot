
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        /*
         * Step 1:
         * Create missing tenant roles for existing memberships.
         *
         * This preserves existing role assignments.
         */

        DB::statement("
            INSERT INTO tenant_roles (
                id,
                tenant_id,
                role_code,
                name,
                description,
                is_system,
                is_active,
                created_at,
                updated_at
            )
            SELECT
                gen_random_uuid(),
                memberships.tenant_id,
                memberships.role_code,
                INITCAP(
                    REPLACE(memberships.role_code, '_', ' ')
                ),
                'Automatically created to preserve an existing membership role.',
                FALSE,
                TRUE,
                CURRENT_TIMESTAMP,
                CURRENT_TIMESTAMP
            FROM (
                SELECT DISTINCT
                    tenant_id,
                    role_code
                FROM tenant_user_memberships
            ) AS memberships
            WHERE NOT EXISTS (
                SELECT 1
                FROM tenant_roles AS roles
                WHERE roles.tenant_id = memberships.tenant_id
                  AND roles.role_code = memberships.role_code
            )
        ");

        /*
         * Step 2:
         * Link memberships to tenant-specific roles.
         *
         * The composite foreign key guarantees that
         * the role belongs to the same tenant.
         */

        DB::statement("
            ALTER TABLE tenant_user_memberships
            ADD CONSTRAINT fk_memberships_tenant_role
            FOREIGN KEY (tenant_id, role_code)
            REFERENCES tenant_roles (tenant_id, role_code)
            ON UPDATE CASCADE
            ON DELETE RESTRICT
        ");
    }

    public function down(): void
    {
        DB::statement("
            ALTER TABLE tenant_user_memberships
            DROP CONSTRAINT IF EXISTS fk_memberships_tenant_role
        ");
    }
};
