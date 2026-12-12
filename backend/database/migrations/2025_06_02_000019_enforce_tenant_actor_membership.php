
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const SCHEMA = 'public';

    private const VALIDATOR_ROLE = 'aprm_rls_validator';

    private function mappings(): array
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
                'delete' => 'RESTRICT',
            ],
            [
                'table' => 'risk_assessment_ai_suggestions',
                'column' => 'reviewed_by',
                'old_fk' => 'fk_risk_ai_suggestions_reviewer',
                'new_fk' => 'fk_ai_suggestions_reviewer_membership',
                'trigger' => 'trg_ai_suggestions_reviewer_membership',
                'delete' => 'RESTRICT',
            ],
            [
                'table' => 'tenant_user_memberships',
                'column' => 'invited_by',
                'old_fk' => 'fk_tenant_memberships_inviter',
                'new_fk' => 'fk_tenant_memberships_inviter_membership',
                'trigger' => 'trg_tenant_memberships_inviter_membership',
                'delete' => 'SET NULL',
            ],
        ];
    }

    /**
     * Validate the database environment.
     */
    private function validatePrerequisites(): void
    {
        $result = DB::selectOne(<<<'SQL'
            SELECT
                current_schema() AS schema_name,

                current_setting(
                    'server_version_num'
                )::integer AS server_version_num,

                (
                    SELECT rolsuper
                    FROM pg_roles
                    WHERE rolname = current_user
                ) AS migration_user_is_superuser,

                EXISTS (
                    SELECT 1
                    FROM pg_roles
                    WHERE rolname = 'aprm_rls_validator'
                      AND rolcanlogin = FALSE
                      AND rolsuper = FALSE
                      AND rolbypassrls = TRUE
                ) AS validator_role_valid,

                EXISTS (
                    SELECT 1
                    FROM pg_constraint
                    WHERE conrelid =
                        'public.tenant_user_memberships'::regclass
                      AND conname =
                        'uq_tenant_memberships_tenant_user'
                      AND contype = 'u'
                ) AS membership_unique_valid,

                to_regprocedure(
                    'public.enforce_active_tenant_actor_membership()'
                ) IS NULL AS function_not_exists
        SQL);

        if ($result->schema_name !== self::SCHEMA) {
            throw new RuntimeException(
                'Migration 19 requires the public schema.'
            );
        }

        if ($result->server_version_num < 150000) {
            throw new RuntimeException(
                'Migration 19 requires PostgreSQL 15 or newer.'
            );
        }

        if (!$result->migration_user_is_superuser) {
            throw new RuntimeException(
                'Migration 19 must be executed by a PostgreSQL SUPERUSER.'
            );
        }

        if (!$result->validator_role_valid) {
            throw new RuntimeException(
                'aprm_rls_validator must exist as NOLOGIN, ' .
                'NOSUPERUSER and BYPASSRLS.'
            );
        }

        if (!$result->membership_unique_valid) {
            throw new RuntimeException(
                'Required unique constraint ' .
                'uq_tenant_memberships_tenant_user is missing.'
            );
        }

        if (!$result->function_not_exists) {
            throw new RuntimeException(
                'Actor validation function already exists.'
            );
        }
    }

    /**
     * Verify every source column and original FK.
     */
    private function validateMappings(): void
    {
        foreach ($this->mappings() as $mapping) {
            $table = $mapping['table'];
            $column = $mapping['column'];
            $oldFk = $mapping['old_fk'];

            $columnExists = DB::selectOne(
                <<<'SQL'
                    SELECT EXISTS (
                        SELECT 1
                        FROM information_schema.columns
                        WHERE table_schema = 'public'
                          AND table_name = ?
                          AND column_name = ?
                    ) AS exists
                SQL,
                [$table, $column]
            );

            if (!$columnExists->exists) {
                throw new RuntimeException(
                    "Missing column: {$table}.{$column}"
                );
            }

            $fkExists = DB::selectOne(
                <<<'SQL'
                    SELECT EXISTS (
                        SELECT 1
                        FROM pg_constraint
                        WHERE conrelid = to_regclass(?)
                          AND conname = ?
                          AND contype = 'f'
                    ) AS exists
                SQL,
                [
                    'public.' . $table,
                    $oldFk,
                ]
            );

            if (!$fkExists->exists) {
                throw new RuntimeException(
                    "Original foreign key {$oldFk} is missing."
                );
            }
        }
    }

    public function up(): void
    {
        $this->validatePrerequisites();
        $this->validateMappings();

        /*
         * 1. Give the validator temporary privileges.
         *
         * The migration runner is a SUPERUSER.
         * The application account raymand receives none
         * of these privileges.
         */

        DB::statement(
            'GRANT USAGE, CREATE ON SCHEMA public
             TO aprm_rls_validator'
        );

        DB::statement(
            'GRANT SELECT ON
                public.users,
                public.tenant_user_memberships
             TO aprm_rls_validator'
        );

        /*
         * 2. Create the validation function.
         *
         * FOR SHARE locks the matching membership and user
         * rows until the transaction completes.
         *
         * SECURITY DEFINER executes the function using
         * the dedicated validator role.
         */

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION public.enforce_active_tenant_actor_membership()
            RETURNS TRIGGER
            LANGUAGE plpgsql
            SECURITY DEFINER
            SET search_path = pg_catalog, public
            AS $function$
            DECLARE
                actor_id UUID;
            BEGIN

                actor_id :=
                    NULLIF(
                        to_jsonb(NEW)->>TG_ARGV[0],
                        ''
                    )::UUID;

                /*
                 * Nullable actor columns are allowed.
                 */
                IF actor_id IS NULL THEN
                    RETURN NEW;
                END IF;

                /*
                 * Validate same-tenant active membership
                 * and active global user status.
                 */
                PERFORM 1
                FROM public.tenant_user_memberships AS m
                INNER JOIN public.users AS u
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
                        'Actor must be an active user with an active and unexpired membership in the same tenant.'
                        USING
                            ERRCODE = '23514',
                            CONSTRAINT =
                                'chk_active_tenant_actor_membership';
                END IF;

                RETURN NEW;
            END;
            $function$;
        SQL);

        /*
         * 3. Transfer function ownership.
         *
         * The dedicated role has BYPASSRLS, but is not
         * a SUPERUSER and cannot log in.
         */
        DB::statement(
            'ALTER FUNCTION
                public.enforce_active_tenant_actor_membership()
             OWNER TO aprm_rls_validator'
        );

        /*
         * 4. Remove public direct execution permission.
         */
        DB::statement(
            'REVOKE ALL ON FUNCTION
                public.enforce_active_tenant_actor_membership()
             FROM PUBLIC'
        );

        /*
         * 5. Replace the original user FKs with
         * tenant-scoped membership FKs.
         */

        foreach ($this->mappings() as $mapping) {
            $table = $mapping['table'];
            $column = $mapping['column'];
            $oldFk = $mapping['old_fk'];
            $newFk = $mapping['new_fk'];
            $trigger = $mapping['trigger'];

            $deleteAction = $mapping['delete'];

            if ($deleteAction === 'SET NULL') {
                $onDelete = "SET NULL ({$column})";
            } else {
                $onDelete = 'RESTRICT';
            }

            DB::statement("
                ALTER TABLE public.{$table}
                DROP CONSTRAINT {$oldFk}
            ");

            DB::statement("
                ALTER TABLE public.{$table}
                ADD CONSTRAINT {$newFk}
                FOREIGN KEY (tenant_id, {$column})
                REFERENCES public.tenant_user_memberships
                    (tenant_id, user_id)
                ON DELETE {$onDelete}
            ");

            /*
             * Validate both actor changes and tenant changes.
             */
            DB::statement("
                CREATE TRIGGER {$trigger}
                BEFORE INSERT OR UPDATE OF tenant_id, {$column}
                ON public.{$table}
                FOR EACH ROW
                EXECUTE FUNCTION
                    public.enforce_active_tenant_actor_membership(
                        '{$column}'
                    )
            ");
        }

        /*
         * 6. Remove temporary CREATE privilege.
         *
         * Keep USAGE and SELECT for function execution.
         */
        DB::statement(
            'REVOKE CREATE ON SCHEMA public
             FROM aprm_rls_validator'
        );
    }

    public function down(): void
    {
        /*
         * 1. Remove all membership triggers and FKs.
         */
        foreach ($this->mappings() as $mapping) {
            $table = $mapping['table'];
            $trigger = $mapping['trigger'];
            $newFk = $mapping['new_fk'];

            DB::statement("
                DROP TRIGGER IF EXISTS {$trigger}
                ON public.{$table}
            ");

            DB::statement("
                ALTER TABLE public.{$table}
                DROP CONSTRAINT IF EXISTS {$newFk}
            ");
        }

        /*
         * 2. Restore the original user foreign keys.
         */
        foreach ($this->mappings() as $mapping) {
            $table = $mapping['table'];
            $column = $mapping['column'];
            $oldFk = $mapping['old_fk'];
            $deleteAction = $mapping['delete'];

            DB::statement("
                ALTER TABLE public.{$table}
                ADD CONSTRAINT {$oldFk}
                FOREIGN KEY ({$column})
                REFERENCES public.users(id)
                ON DELETE {$deleteAction}
            ");
        }

        /*
         * 3. Drop the validation function.
         */
        DB::statement(
            'DROP FUNCTION IF EXISTS
                public.enforce_active_tenant_actor_membership()'
        );

        /*
         * The validator role retains its basic SELECT and
         * USAGE grants. CREATE was already revoked in up().
         */
    }
};
