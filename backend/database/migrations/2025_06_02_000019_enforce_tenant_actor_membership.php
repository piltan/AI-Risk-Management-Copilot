
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private function actorMappings(): array
    {
        return [
            [
                'table' => 'risks',
                'column' => 'owner_user_id',
                'old_fk' => 'risks_owner_user_id_foreign',
                'new_fk' => 'fk_risks_owner_membership',
                'trigger' => 'trg_risks_owner_membership',
                'delete' => 'SET NULL',
            ],
            [
                'table' => 'risks',
                'column' => 'created_by',
                'old_fk' => 'risks_created_by_foreign',
                'new_fk' => 'fk_risks_creator_membership',
                'trigger' => 'trg_risks_creator_membership',
                'delete' => 'SET NULL',
            ],
            [
                'table' => 'assessment_models',
                'column' => 'created_by',
                'old_fk' => 'assessment_models_created_by_foreign',
                'new_fk' => 'fk_models_creator_membership',
                'trigger' => 'trg_models_creator_membership',
                'delete' => 'SET NULL',
            ],
            [
                'table' => 'assessment_model_versions',
                'column' => 'created_by',
                'old_fk' => 'assessment_model_versions_created_by_foreign',
                'new_fk' => 'fk_model_versions_creator_membership',
                'trigger' => 'trg_model_versions_creator_membership',
                'delete' => 'SET NULL',
            ],
            [
                'table' => 'assessment_formula_definitions',
                'column' => 'created_by',
                'old_fk' => 'fk_assessment_formulas_creator',
                'new_fk' => 'fk_formulas_creator_membership',
                'trigger' => 'trg_formulas_creator_membership',
                'delete' => 'SET NULL',
            ],
            [
                'table' => 'risk_assessments',
                'column' => 'assessed_by',
                'old_fk' => 'risk_assessments_assessed_by_foreign',
                'new_fk' => 'fk_assessments_assessor_membership',
                'trigger' => 'trg_assessments_assessor_membership',
                'delete' => 'SET NULL',
            ],
            [
                'table' => 'risk_assessments',
                'column' => 'created_by',
                'old_fk' => 'risk_assessments_created_by_foreign',
                'new_fk' => 'fk_assessments_creator_membership',
                'trigger' => 'trg_assessments_creator_membership',
                'delete' => 'SET NULL',
            ],
            [
                'table' => 'risk_assessment_values',
                'column' => 'entered_by',
                'old_fk' => 'risk_assessment_values_entered_by_foreign',
                'new_fk' => 'fk_values_enterer_membership',
                'trigger' => 'trg_values_enterer_membership',
                'delete' => 'SET NULL',
            ],
            [
                'table' => 'risk_quantitative_inputs',
                'column' => 'entered_by',
                'old_fk' => 'risk_quantitative_inputs_entered_by_foreign',
                'new_fk' => 'fk_quant_inputs_enterer_membership',
                'trigger' => 'trg_quant_inputs_enterer_membership',
                'delete' => 'SET NULL',
            ],
            [
                'table' => 'risk_assessment_calculation_logs',
                'column' => 'executed_by',
                'old_fk' => 'fk_risk_calc_logs_executor',
                'new_fk' => 'fk_calc_logs_executor_membership',
                'trigger' => 'trg_calc_logs_executor_membership',
                'delete' => 'SET NULL',
            ],
            [
                'table' => 'risk_assessment_reviews',
                'column' => 'reviewed_by',
                'old_fk' => 'risk_assessment_reviews_reviewed_by_foreign',
                'new_fk' => 'fk_reviews_reviewer_membership',
                'trigger' => 'trg_reviews_reviewer_membership',
                'delete' => 'SET NULL',
            ],
            [
                'table' => 'risk_assessment_approvals',
                'column' => 'approver_id',
                'old_fk' => 'fk_risk_approvals_approver',
                'new_fk' => 'fk_approvals_approver_membership',
                'trigger' => 'trg_approvals_approver_membership',
                'delete' => 'RESTRICT',
            ],
            [
                'table' => 'risk_assessment_snapshots',
                'column' => 'captured_by',
                'old_fk' => 'fk_risk_snapshots_captured_by',
                'new_fk' => 'fk_snapshots_capturer_membership',
                'trigger' => 'trg_snapshots_capturer_membership',
                'delete' => 'SET NULL',
            ],
            [
                'table' => 'risk_assessment_ai_suggestions',
                'column' => 'reviewed_by',
                'old_fk' => 'fk_risk_ai_suggestions_reviewer',
                'new_fk' => 'fk_ai_suggestions_reviewer_membership',
                'trigger' => 'trg_ai_suggestions_reviewer_membership',
                'delete' => 'RESTRICT',
            ],
        ];
    }

    public function up(): void
    {
        /*
         * Validate prerequisite table and membership key.
         */

        DB::statement("
            DO $$
            BEGIN
                IF to_regclass('tenant_user_memberships') IS NULL THEN
                    RAISE EXCEPTION
                        'tenant_user_memberships table is required';
                END IF;
            END
            $$;
        ");

        /*
         * Check that the referenced membership key exists.
         */

        DB::statement("
            DO $$
            BEGIN
                IF NOT EXISTS (
                    SELECT 1
                    FROM pg_constraint
                    WHERE conname =
                        'uq_tenant_memberships_tenant_user'
                      AND conrelid =
                        'tenant_user_memberships'::regclass
                ) THEN
                    RAISE EXCEPTION
                        'Required membership unique constraint is missing';
                END IF;
            END
            $$;
        ");

        /*
         * Generic active-membership validation function.
         */

        DB::unprepared(<<<'SQL'
        CREATE OR REPLACE FUNCTION
            enforce_active_tenant_actor_membership()
        RETURNS TRIGGER AS $$
        DECLARE
            actor_id UUID;
        BEGIN

            actor_id :=
                NULLIF(
                    to_jsonb(NEW)->>TG_ARGV[0],
                    ''
                )::UUID;

            IF actor_id IS NULL THEN
                RETURN NEW;
            END IF;

            PERFORM 1
            FROM tenant_user_memberships m
            JOIN users u
              ON u.id = m.user_id
            WHERE m.tenant_id = NEW.tenant_id
              AND m.user_id = actor_id
              AND m.status = 'ACTIVE'
              AND (
                    m.expires_at IS NULL
                    OR m.expires_at > CURRENT_TIMESTAMP
              )
              AND u.is_active = TRUE
            FOR SHARE OF m, u;

            IF NOT FOUND THEN
                RAISE EXCEPTION
                    'Actor must have an active membership in this tenant and an active user account.'
                    USING ERRCODE = '23514';
            END IF;

            RETURN NEW;
        END;
        $$ LANGUAGE plpgsql;
        SQL);

        /*
         * Replace global user foreign keys with
         * tenant-scoped membership foreign keys.
         */

        foreach ($this->actorMappings() as $mapping) {

            $table = $mapping['table'];
            $column = $mapping['column'];

            $oldFk = $mapping['old_fk'];
            $newFk = $mapping['new_fk'];

            $trigger = $mapping['trigger'];

            DB::statement("
                ALTER TABLE {$table}
                DROP CONSTRAINT IF EXISTS {$oldFk}
            ");

            DB::statement("
                ALTER TABLE {$table}
                ADD CONSTRAINT {$newFk}
                FOREIGN KEY (tenant_id, {$column})
                REFERENCES tenant_user_memberships
                    (tenant_id, user_id)
                ON DELETE RESTRICT
            ");

            DB::statement("
                CREATE TRIGGER {$trigger}
                BEFORE INSERT OR UPDATE OF {$column}
                ON {$table}
                FOR EACH ROW
                EXECUTE FUNCTION
                    enforce_active_tenant_actor_membership('{$column}')
            ");
        }
    }

    public function down(): void
    {
        foreach ($this->actorMappings() as $mapping) {

            $table = $mapping['table'];
            $column = $mapping['column'];

            $oldFk = $mapping['old_fk'];
            $newFk = $mapping['new_fk'];

            $trigger = $mapping['trigger'];
            $deleteAction = $mapping['delete'];

            DB::statement("
                DROP TRIGGER IF EXISTS {$trigger}
                ON {$table}
            ");

            DB::statement("
                ALTER TABLE {$table}
                DROP CONSTRAINT IF EXISTS {$newFk}
            ");

            DB::statement("
                ALTER TABLE {$table}
                ADD CONSTRAINT {$oldFk}
                FOREIGN KEY ({$column})
                REFERENCES users(id)
                ON DELETE {$deleteAction}
            ");
        }

        DB::unprepared("
            DROP FUNCTION IF EXISTS
                enforce_active_tenant_actor_membership();
        ");
    }
};
