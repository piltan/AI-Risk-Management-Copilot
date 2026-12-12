
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const SCHEMA = 'public';

    private const VALIDATOR_ROLE = 'aprm_rls_validator';

    /**
     * Actor columns that must belong to an active member
     * of the same tenant.
     *
     * delete_action preserves the behavior of the original
     * user foreign key.
     */
    private function actorMappings(): array
    {
        return [
            [
                'table' => 'risks',
                'column' => 'owner_user_id',
                'old_fk' => 'risks_owner_user_id_foreign',
                'new_fk' => 'fk_risks_owner_membership',
                'trigger' => 'trg_risks_owner_membership',
                'delete_action' => 'SET NULL',
            ],
            [
                'table' => 'risks',
                'column' => 'created_by',
                'old_fk' => 'risks_created_by_foreign',
                'new_fk' => 'fk_risks_creator_membership',
                'trigger' => 'trg_risks_creator_membership',
                'delete_action' => 'SET NULL',
            ],
            [
                'table' => 'assessment_models',
                'column' => 'created_by',
                'old_fk' => 'assessment_models_created_by_foreign',
                'new_fk' => 'fk_models_creator_membership',
                'trigger' => 'trg_models_creator_membership',
                'delete_action' => 'SET NULL',
            ],
            [
                'table' => 'assessment_model_versions',
                'column' => 'created_by',
                'old_fk' => 'assessment_model_versions_created_by_foreign',
                'new_fk' => 'fk_model_versions_creator_membership',
                'trigger' => 'trg_model_versions_creator_membership',
                'delete_action' => 'SET NULL',
            ],
            [
                'table' => 'assessment_formula_definitions',
                'column' => 'created_by',
                'old_fk' => 'fk_assessment_formulas_creator',
                'new_fk' => 'fk_formulas_creator_membership',
                'trigger' => 'trg_formulas_creator_membership',
                'delete_action' => 'SET NULL',
            ],
            [
                'table' => 'risk_assessments',
                'column' => 'assessed_by',
                'old_fk' => 'risk_assessments_assessed_by_foreign',
                'new_fk' => 'fk_assessments_assessor_membership',
                'trigger' => 'trg_assessments_assessor_membership',
                'delete_action' => 'SET NULL',
            ],
            [
                'table' => 'risk_assessments',
                'column' => 'created_by',
                'old_fk' => 'risk_assessments_created_by_foreign',
                'new_fk' => 'fk_assessments_creator_membership',
                'trigger' => 'trg_assessments_creator_membership',
                'delete_action' => 'SET NULL',
            ],
            [
                'table' => 'risk_assessment_values',
                'column' => 'entered_by',
                'old_fk' => 'risk_assessment_values_entered_by_foreign',
                'new_fk' => 'fk_values_enterer_membership',
                'trigger' => 'trg_values_enterer_membership',
                'delete_action' => 'SET NULL',
            ],
            [
                'table' => 'risk_quantitative_inputs',
                'column' => 'entered_by',
                'old_fk' => 'risk_quantitative_inputs_entered_by_foreign',
                'new_fk' => 'fk_quant_inputs_enterer_membership',
                'trigger' => 'trg_quant_inputs_enterer_membership',
                'delete_action' => 'SET NULL',
            ],
            [
                'table' => 'risk_assessment_calculation_logs',
                'column' => 'executed_by',
                'old_fk' => 'fk_risk_calc_logs_executor',
                'new_fk' => 'fk_calc_logs_executor_membership',
                'trigger' => 'trg_calc_logs_executor_membership',
                'delete_action' => 'SET NULL',
            ],
            [
                'table' => 'risk_assessment_reviews',
                'column' => 'reviewed_by',
                'old_fk' => 'risk_assessment_reviews_reviewed_by_foreign',
                'new_fk' => 'fk_reviews_reviewer_membership',
                'trigger' => 'trg_reviews_reviewer_membership',
                'delete_action' => 'SET NULL',
            ],
            [
                'table' => 'risk_assessment_approvals',
                'column' => 'approver_id',
                'old_fk' => 'fk_risk_approvals_approver',
                'new_fk' => 'fk_approvals_approver_membership',
                'trigger' => 'trg_approvals_approver_membership',
                'delete_action' => 'RESTRICT',
            ],
            [
                'table' => 'risk_assessment_snapshots',
                'column' => 'captured_by',
                'old_fk' => 'fk_risk_snapshots_captured_by',
                'new_fk' => 'fk_snapshots_capturer_membership',
                'trigger' => 'trg_snapshots_capturer_membership',
                'delete_action' => 'RESTRICT',
            ],
            [
                'table' => 'risk_assessment_ai_suggestions',
                'column' => 'reviewed_by',
                'old_fk' => 'fk_risk_ai_suggestions_reviewer',
                'new_fk' => 'fk_ai_suggestions_reviewer_membership',
                'trigger' => 'trg_ai_suggestions_reviewer_membership',
                'delete_action' => 'RESTRICT',
            ],
        ];
    }

    /**
     * The inviter must also be an active member
     * of the same tenant.
     */
    private function inviterMapping(): array
    {
        return [
            'table' => 'tenant_user_memberships',
            'column' => 'invited_by',
            'old_fk' => 'fk_tenant_memberships_inviter',
            'new_fk' => 'fk_tenant_memberships_inviter_membership',
            'trigger' => 'trg_tenant_memberships_inviter_membership',
            'delete_action' => 'SET NULL',
        ];
    }

    /**
     * Validate PostgreSQL, schema, role and privileges
     * before changing any constraints.
     */
    private function validatePrerequisites(): void
    {
        $result = DB::selectOne(<<<'SQL'
            SELECT
                current_schema() AS schema_name,
                current_setting('server_version_num')::integer
                    AS server_version_num,
                EXISTS (
                    SELECT 1
                    FROM pg_roles
                    WHERE rolname = 'aprm_rls_validator'
                      AND rolbypassrls = TRUE
                      AND rolcanlogin = FALSE
                ) AS validator_role_valid,
                pg_has_role(
                    current_user,
                    'aprm_rls_validator',
                    'MEMBER'
                ) AS migration_user_is_member,
                has_schema_privilege(
                    'aprm_rls_validator',
                    'public',
                    'USAGE'
                ) AS validator_has_schema_usage,
                has_schema_privilege(
                    'aprm_rls_validator',
                    'public',
                    'CREATE'
                ) AS validator_has_schema_create,
                has_table_privilege(
                    'aprm_rls_validator',
                    'public.users',
                    'SELECT'
                ) AS validator_can_read_users,
                has_table_privilege(
                    'aprm_rls_validator',
                    'public.tenant_user_memberships',
                    'SELECT'
                ) AS validator_can_read_memberships
        SQL);

        if ($result->schema_name !== self::SCHEMA) {
            throw new RuntimeException(
                'Migration 19 requires the public schema. ' .
                'Current schema: ' . $result->schema_name
            );
        }

        if ($result->server_version_num < 150000) {
            throw new RuntimeException(
                'Migration 19 requires PostgreSQL 15 or newer.'
            );
        }

        if (!$result->validator_role_valid) {
            throw new RuntimeException(
                'Role aprm_rls_validator must exist, be NOLOGIN ' .
                'and have BYPASSRLS.'
            );
        }

        if (!$result->migration_user_is_member) {
            throw new RuntimeException(
                'The migration database role must be a member ' .
                'of aprm_rls_validator.'
            );
        }

        if (!$result->validator_has_schema_usage ||
            !$result->validator_has_schema_create) {
            throw new RuntimeException(
                'aprm_rls_validator requires USAGE and temporary ' .
                'CREATE privileges on schema public.'
            );
        }

        if (!$result->validator_can_read_users ||
            !$result->validator_can_read_memberships) {
            throw new RuntimeException(
                'aprm_rls_validator requires SELECT privileges ' .
                'on users and tenant_user_memberships.'
            );
        }

        $functionExists = DB::selectOne(
            "SELECT to_regprocedure(
                'public.enforce_active_tenant_actor_membership()'
            ) IS NOT NULL AS exists"
        );

        if ($functionExists->exists) {
            throw new RuntimeException(
                'The actor validation function already exists. ' .
                'Inspect the database before proceeding.'
            );
        }
    }

    /**
     * Ensure every referenced table and actor column exists.
     */
    private function validateActorColumns(): void
    {
        $mappings = array_merge(
            $this->actorMappings(),
            [$this->inviterMapping()]
        );

        foreach ($mappings as $mapping) {
            $exists = DB::selectOne(
                <<<'SQL'
                    SELECT EXISTS (
                        SELECT 1
                        FROM information_schema.columns
                        WHERE table_schema = 'public'
                          AND table_name = ?
                          AND column_name = ?
                    ) AS exists
                SQL,
                [
                    $mapping['table'],
                    $mapping['column'],
                ]
            );

            if (!$exists->exists) {
                throw new RuntimeException(
                    "Missing actor column: {$mapping['table']}." .
                    "{$mapping['column']}"
                );
            }
        }
    }

    public function up(): void
    {
        $this->validatePrerequisites();
        $this->validateActorColumns();

        /*
         * 1. Create a narrowly scoped validation function.
         *
         * SECURITY DEFINER allows this function to read the
         * membership and user rows despite FORCE ROW LEVEL SECURITY.
         *
         * Its owner is the dedicated NOLOGIN/BYPASSRLS role.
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
                membership_is_valid BOOLEAN;
            BEGIN
                actor_id :=
                    NULLIF(
                        to_jsonb(NEW)->>TG_ARGV[0],
                        ''
                    )::UUID;

                /*
                 * Nullable actor columns may legitimately be NULL.
                 */
                IF actor_id IS NULL THEN
                    RETURN NEW;
                END IF;

                SELECT EXISTS (
                    SELECT 1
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
                )
                INTO membership_is_valid;

                IF NOT membership_is_valid THEN
                    RAISE EXCEPTION
                        'Actor must be an active user with an active, unexpired membership in the same tenant.'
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
         * Transfer function ownership to the dedicated
         * BYPASSRLS role.
         */
        DB::statement(
            'ALTER FUNCTION public.enforce_active_tenant_actor_membership()
             OWNER TO aprm_rls_validator'
        );

        /*
         * 2. Replace actor foreign keys and create triggers.
         */

        $mappings = array_merge(
            $this->actorMappings(),
            [$this->inviterMapping()]
        );

        foreach ($mappings as $mapping) {
            $table = $mapping['table'];
            $column = $mapping['column'];
            $oldFk = $mapping['old_fk'];
            $newFk = $mapping['new_fk'];
            $trigger = $mapping['trigger'];

            $deleteAction = $mapping['delete_action'];

            /*
             * For SET NULL, null only the actor column.
             * Do not null tenant_id.
             *
             * PostgreSQL 15+ supports this column-list syntax.
             */
            if ($deleteAction === 'SET NULL') {
                $onDeleteSql = "SET NULL ({$column})";
            } else {
                $onDeleteSql = 'RESTRICT';
            }

            DB::statement("
                ALTER TABLE public.{$table}
                DROP CONSTRAINT IF EXISTS {$oldFk}
            ");

            DB::statement("
                ALTER TABLE public.{$table}
                ADD CONSTRAINT {$newFk}
                FOREIGN KEY (tenant_id, {$column})
                REFERENCES public.tenant_user_memberships
                    (tenant_id, user_id)
                ON DELETE {$onDeleteSql}
            ");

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
         * 3. The function is used by triggers only.
         * Do not expose direct execution to PUBLIC.
         */
        DB::statement(<<<'SQL'
            REVOKE ALL
            ON FUNCTION public.enforce_active_tenant_actor_membership()
            FROM PUBLIC
        SQL);

        /*
         * The validator role no longer needs CREATE on the schema.
         * It remains the function owner and retains its SELECT access.
         */
        DB::statement(<<<'SQL'
            REVOKE CREATE
            ON SCHEMA public
            FROM aprm_rls_validator
        SQL);
    }

    public function down(): void
    {
        $mappings = array_merge(
            $this->actorMappings(),
            [$this->inviterMapping()]
        );

        /*
         * 1. Remove triggers and tenant-scoped membership FKs.
         */
        foreach ($mappings as $mapping) {
            $table = $mapping['table'];
            $column = $mapping['column'];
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
        foreach ($mappings as $mapping) {
            $table = $mapping['table'];
            $column = $mapping['column'];
            $oldFk = $mapping['old_fk'];
            $deleteAction = $mapping['delete_action'];

            DB::statement("
                ALTER TABLE public.{$table}
                ADD CONSTRAINT {$oldFk}
                FOREIGN KEY ({$column})
                REFERENCES public.users(id)
                ON DELETE {$deleteAction}
            ");
        }

        /*
         * 3. Remove the validation function.
         */
        DB::statement(<<<'SQL'
            DROP FUNCTION IF EXISTS
                public.enforce_active_tenant_actor_membership()
        SQL);
    }
};
