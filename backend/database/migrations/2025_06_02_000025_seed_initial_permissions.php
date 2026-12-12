
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            INSERT INTO permissions (
                id,
                code,
                module,
                name,
                description,
                is_system,
                created_at,
                updated_at
            )
            VALUES

            -- Risk management
            (
                gen_random_uuid(),
                'risk.view',
                'risk',
                'View Risks',
                'View organizational risks.',
                TRUE,
                CURRENT_TIMESTAMP,
                CURRENT_TIMESTAMP
            ),
            (
                gen_random_uuid(),
                'risk.create',
                'risk',
                'Create Risks',
                'Create new risk records.',
                TRUE,
                CURRENT_TIMESTAMP,
                CURRENT_TIMESTAMP
            ),
            (
                gen_random_uuid(),
                'risk.update',
                'risk',
                'Update Risks',
                'Update existing risk records.',
                TRUE,
                CURRENT_TIMESTAMP,
                CURRENT_TIMESTAMP
            ),
            (
                gen_random_uuid(),
                'risk.delete',
                'risk',
                'Delete Risks',
                'Delete risk records.',
                TRUE,
                CURRENT_TIMESTAMP,
                CURRENT_TIMESTAMP
            ),
            (
                gen_random_uuid(),
                'risk.assess',
                'risk',
                'Assess Risks',
                'Perform risk assessments.',
                TRUE,
                CURRENT_TIMESTAMP,
                CURRENT_TIMESTAMP
            ),
            (
                gen_random_uuid(),
                'risk.review',
                'risk',
                'Review Risks',
                'Review risk assessments.',
                TRUE,
                CURRENT_TIMESTAMP,
                CURRENT_TIMESTAMP
            ),
            (
                gen_random_uuid(),
                'risk.approve',
                'risk',
                'Approve Risks',
                'Approve risk assessments.',
                TRUE,
                CURRENT_TIMESTAMP,
                CURRENT_TIMESTAMP
            ),
            (
                gen_random_uuid(),
                'risk.export',
                'risk',
                'Export Risks',
                'Export risk information.',
                TRUE,
                CURRENT_TIMESTAMP,
                CURRENT_TIMESTAMP
            ),

            -- User management
            (
                gen_random_uuid(),
                'user.view',
                'user',
                'View Users',
                'View organization users.',
                TRUE,
                CURRENT_TIMESTAMP,
                CURRENT_TIMESTAMP
            ),
            (
                gen_random_uuid(),
                'user.invite',
                'user',
                'Invite Users',
                'Invite users to the organization.',
                TRUE,
                CURRENT_TIMESTAMP,
                CURRENT_TIMESTAMP
            ),
            (
                gen_random_uuid(),
                'user.manage',
                'user',
                'Manage Users',
                'Manage organization memberships.',
                TRUE,
                CURRENT_TIMESTAMP,
                CURRENT_TIMESTAMP
            ),

            -- Role management
            (
                gen_random_uuid(),
                'role.view',
                'role',
                'View Roles',
                'View organizational roles.',
                TRUE,
                CURRENT_TIMESTAMP,
                CURRENT_TIMESTAMP
            ),
            (
                gen_random_uuid(),
                'role.create',
                'role',
                'Create Roles',
                'Create organizational roles.',
                TRUE,
                CURRENT_TIMESTAMP,
                CURRENT_TIMESTAMP
            ),
            (
                gen_random_uuid(),
                'role.update',
                'role',
                'Update Roles',
                'Update organizational roles.',
                TRUE,
                CURRENT_TIMESTAMP,
                CURRENT_TIMESTAMP
            ),
            (
                gen_random_uuid(),
                'role.delete',
                'role',
                'Delete Roles',
                TRUE,
                CURRENT_TIMESTAMP,
                CURRENT_TIMESTAMP
            ),
            (
                gen_random_uuid(),
                'role.assign_permissions',
                'role',
                'Assign Permissions',
                'Assign permissions to organizational roles.',
                TRUE,
                CURRENT_TIMESTAMP,
                CURRENT_TIMESTAMP
            ),

            -- Audit
            (
                gen_random_uuid(),
                'audit.view',
                'audit',
                'View Audit Logs',
                'View audit records.',
                TRUE,
                CURRENT_TIMESTAMP,
                CURRENT_TIMESTAMP
            ),
            (
                gen_random_uuid(),
                'audit.export',
                'audit',
                'Export Audit Logs',
                'Export audit records.',
                TRUE,
                CURRENT_TIMESTAMP,
                CURRENT_TIMESTAMP
            ),

            -- Tenant management
            (
                gen_random_uuid(),
                'tenant.view',
                'tenant',
                'View Tenant',
                'View organization information.',
                TRUE,
                CURRENT_TIMESTAMP,
                CURRENT_TIMESTAMP
            ),
            (
                gen_random_uuid(),
                'tenant.update',
                'tenant',
                'Update Tenant',
                'Update organization settings.',
                TRUE,
                CURRENT_TIMESTAMP,
                CURRENT_TIMESTAMP
            ),

            -- Reporting
            (
                gen_random_uuid(),
                'report.view',
                'report',
                'View Reports',
                'View organizational reports.',
                TRUE,
                CURRENT_TIMESTAMP,
                CURRENT_TIMESTAMP
            ),
            (
                gen_random_uuid(),
                'report.export',
                'report',
                'Export Reports',
                'Export organizational reports.',
                TRUE,
                CURRENT_TIMESTAMP,
                CURRENT_TIMESTAMP
            ),

            -- Risk model configuration
            (
                gen_random_uuid(),
                'risk_model.view',
                'risk_model',
                'View Risk Models',
                'View risk assessment models.',
                TRUE,
                CURRENT_TIMESTAMP,
                CURRENT_TIMESTAMP
            ),
            (
                gen_random_uuid(),
                'risk_model.manage',
                'risk_model',
                'Manage Risk Models',
                'Configure risk models, scales and thresholds.',
                TRUE,
                CURRENT_TIMESTAMP,
                CURRENT_TIMESTAMP
            )

            ON CONFLICT (code) DO NOTHING;
        SQL);
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
            DELETE FROM permissions
            WHERE code IN (
                'risk.view',
                'risk.create',
                'risk.update',
                'risk.delete',
                'risk.assess',
                'risk.review',
                'risk.approve',
                'risk.export',
                'user.view',
                'user.invite',
                'user.manage',
                'role.view',
                'role.create',
                'role.update',
                'role.delete',
                'role.assign_permissions',
                'audit.view',
                'audit.export',
                'tenant.view',
                'tenant.update',
                'report.view',
                'report.export',
                'risk_model.view',
                'risk_model.manage'
            );
        SQL);
    }
};
