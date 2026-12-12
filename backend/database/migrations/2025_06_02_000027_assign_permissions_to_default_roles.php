
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            INSERT INTO role_permissions (
                id,
                tenant_id,
                role_id,
                permission_id,
                created_at,
                updated_at
            )
            SELECT
                gen_random_uuid(),
                roles.tenant_id,
                roles.id,
                permissions.id,
                CURRENT_TIMESTAMP,
                CURRENT_TIMESTAMP
            FROM (
                VALUES

                -- OWNER: all permissions
                ('OWNER', 'risk.view'),
                ('OWNER', 'risk.create'),
                ('OWNER', 'risk.update'),
                ('OWNER', 'risk.delete'),
                ('OWNER', 'risk.assess'),
                ('OWNER', 'risk.review'),
                ('OWNER', 'risk.approve'),
                ('OWNER', 'risk.export'),
                ('OWNER', 'user.view'),
                ('OWNER', 'user.invite'),
                ('OWNER', 'user.manage'),
                ('OWNER', 'role.view'),
                ('OWNER', 'role.create'),
                ('OWNER', 'role.update'),
                ('OWNER', 'role.delete'),
                ('OWNER', 'role.assign_permissions'),
                ('OWNER', 'audit.view'),
                ('OWNER', 'audit.export'),
                ('OWNER', 'tenant.view'),
                ('OWNER', 'tenant.update'),
                ('OWNER', 'report.view'),
                ('OWNER', 'report.export'),
                ('OWNER', 'risk_model.view'),
                ('OWNER', 'risk_model.manage'),

                -- ADMIN
                ('ADMIN', 'risk.view'),
                ('ADMIN', 'risk.create'),
                ('ADMIN', 'risk.update'),
                ('ADMIN', 'risk.delete'),
                ('ADMIN', 'risk.assess'),
                ('ADMIN', 'risk.review'),
                ('ADMIN', 'risk.approve'),
                ('ADMIN', 'risk.export'),
                ('ADMIN', 'user.view'),
                ('ADMIN', 'user.invite'),
                ('ADMIN', 'user.manage'),
                ('ADMIN', 'role.view'),
                ('ADMIN', 'role.create'),
                ('ADMIN', 'role.update'),
                ('ADMIN', 'role.delete'),
                ('ADMIN', 'role.assign_permissions'),
                ('ADMIN', 'audit.view'),
                ('ADMIN', 'audit.export'),
                ('ADMIN', 'tenant.view'),
                ('ADMIN', 'report.view'),
                ('ADMIN', 'report.export'),
                ('ADMIN', 'risk_model.view'),
                ('ADMIN', 'risk_model.manage'),

                -- RISK_MANAGER
                ('RISK_MANAGER', 'risk.view'),
                ('RISK_MANAGER', 'risk.create'),
                ('RISK_MANAGER', 'risk.update'),
                ('RISK_MANAGER', 'risk.assess'),
                ('RISK_MANAGER', 'risk.review'),
                ('RISK_MANAGER', 'risk.approve'),
                ('RISK_MANAGER', 'risk.export'),
                ('RISK_MANAGER', 'report.view'),
                ('RISK_MANAGER', 'report.export'),
                ('RISK_MANAGER', 'risk_model.view'),
                ('RISK_MANAGER', 'risk_model.manage'),

                -- RISK_ANALYST
                ('RISK_ANALYST', 'risk.view'),
                ('RISK_ANALYST', 'risk.create'),
                ('RISK_ANALYST', 'risk.update'),
                ('RISK_ANALYST', 'risk.assess'),
                ('RISK_ANALYST', 'risk.export'),
                ('RISK_ANALYST', 'report.view'),
                ('RISK_ANALYST', 'risk_model.view'),

                -- RISK_REVIEWER
                ('RISK_REVIEWER', 'risk.view'),
                ('RISK_REVIEWER', 'risk.review'),
                ('RISK_REVIEWER', 'report.view'),
                ('RISK_REVIEWER', 'risk_model.view'),

                -- RISK_APPROVER
                ('RISK_APPROVER', 'risk.view'),
                ('RISK_APPROVER', 'risk.approve'),
                ('RISK_APPROVER', 'report.view'),

                -- AUDITOR
                ('AUDITOR', 'risk.view'),
                ('AUDITOR', 'user.view'),
                ('AUDITOR', 'role.view'),
                ('AUDITOR', 'audit.view'),
                ('AUDITOR', 'audit.export'),
                ('AUDITOR', 'tenant.view'),
                ('AUDITOR', 'report.view'),
                ('AUDITOR', 'report.export'),
                ('AUDITOR', 'risk_model.view')

            ) AS assignments(role_code, permission_code)

            INNER JOIN tenant_roles AS roles
                ON roles.role_code = assignments.role_code
               AND roles.is_system = TRUE
               AND roles.is_active = TRUE

            INNER JOIN permissions
                ON permissions.code = assignments.permission_code

            ON CONFLICT (
                tenant_id,
                role_id,
                permission_id
            )
            DO NOTHING;
        SQL);
    }

    public function down(): void
    {
        /*
         * Intentionally preserve permission assignments.
         *
         * Assignments may have been modified or relied upon
         * after deployment. Automatic deletion could remove
         * valid organizational access rights.
         */
    }
};
