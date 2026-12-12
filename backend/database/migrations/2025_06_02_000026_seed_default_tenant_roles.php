
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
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
                tenants.id,
                defaults.role_code,
                defaults.name,
                defaults.description,
                TRUE,
                TRUE,
                CURRENT_TIMESTAMP,
                CURRENT_TIMESTAMP
            FROM tenants
            CROSS JOIN (
                VALUES
                    (
                        'OWNER',
                        'Organization Owner',
                        'Full organizational ownership.'
                    ),
                    (
                        'ADMIN',
                        'Organization Administrator',
                        'Administrative management of the organization.'
                    ),
                    (
                        'RISK_MANAGER',
                        'Risk Manager',
                        'Management of organizational risk activities.'
                    ),
                    (
                        'RISK_ANALYST',
                        'Risk Analyst',
                        'Risk identification and assessment.'
                    ),
                    (
                        'RISK_REVIEWER',
                        'Risk Reviewer',
                        'Review of risk assessments.'
                    ),
                    (
                        'RISK_APPROVER',
                        'Risk Approver',
                        'Approval of risk assessments.'
                    ),
                    (
                        'AUDITOR',
                        'Auditor',
                        'Read-only audit and compliance activities.'
                    )
            ) AS defaults(role_code, name, description)

            ON CONFLICT (tenant_id, role_code)
            DO UPDATE SET
                is_system = TRUE,
                updated_at = CURRENT_TIMESTAMP;
        SQL);
    }

    public function down(): void
    {
        /*
         * Remove only default roles that are not referenced
         * by memberships or role-permission assignments.
         *
         * Referenced roles are preserved.
         */

        DB::statement(<<<'SQL'
            DELETE FROM tenant_roles AS roles
            WHERE roles.is_system = TRUE
              AND roles.role_code IN (
                  'OWNER',
                  'ADMIN',
                  'RISK_MANAGER',
                  'RISK_ANALYST',
                  'RISK_REVIEWER',
                  'RISK_APPROVER',
                  'AUDITOR'
              )
              AND NOT EXISTS (
                  SELECT 1
                  FROM tenant_user_memberships AS memberships
                  WHERE memberships.tenant_id = roles.tenant_id
                    AND memberships.role_code = roles.role_code
              )
              AND NOT EXISTS (
                  SELECT 1
                  FROM role_permissions AS assignments
                  WHERE assignments.tenant_id = roles.tenant_id
                    AND assignments.role_id = roles.id
              );
        SQL);
    }
};
