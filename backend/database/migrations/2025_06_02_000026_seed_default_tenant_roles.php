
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
            DO NOTHING;
        SQL);
    }

    public function down(): void
    {
        /*
         * Intentionally preserve seeded roles.
         *
         * Some roles may have been assigned to memberships
         * or customized after this migration.
         *
         * Removing them automatically could destroy
         * organizational access configuration.
         */
    }
};
