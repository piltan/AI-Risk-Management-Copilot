
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('risk_assessment_snapshots', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->uuid('tenant_id');
            $table->uuid('assessment_id');
            $table->uuid('model_version_id');

            $table->uuid('execution_id')->nullable();

            $table->unsignedInteger('snapshot_version');

            $table->string('snapshot_type', 30);
            $table->string('status', 20)->default('DRAFT');

            $table->string('assessment_type', 20);
            $table->unsignedInteger('assessment_revision');

            // Immutable assessment data
            $table->jsonb('assessment_data');

            // Configuration used during assessment
            $table->jsonb('model_configuration');
            $table->jsonb('formula_configuration');

            // Inputs and outputs
            $table->jsonb('input_snapshot');
            $table->jsonb('output_snapshot');

            // Workflow records
            $table->jsonb('review_snapshot')->nullable();
            $table->jsonb('approval_snapshot')->nullable();

            // Integrity verification
            $table->string('hash_algorithm', 20)->default('SHA-256');
            $table->string('content_hash', 64);

            $table->timestampTz('captured_at')->useCurrent();
            $table->uuid('captured_by')->nullable();

            $table->jsonb('metadata')->nullable();

            $table->timestamps();

            // Unique constraints
            $table->unique(
                ['tenant_id', 'id'],
                'uq_risk_snapshots_tenant_id'
            );

            $table->unique(
                ['tenant_id', 'assessment_id', 'snapshot_version'],
                'uq_risk_snapshots_assessment_version'
            );

            // Tenant relationship
            $table->foreign(
                'tenant_id',
                'fk_risk_snapshots_tenant'
            )->references('id')
                ->on('tenants')
                ->restrictOnDelete();

            // Assessment and model version relationship
            $table->foreign(
                ['tenant_id', 'assessment_id', 'model_version_id'],
                'fk_risk_snapshots_assessment_version'
            )->references(
                ['tenant_id', 'id', 'model_version_id']
            )->on('risk_assessments')
                ->restrictOnDelete();

            // Calculation execution relationship
            $table->foreign(
                ['tenant_id', 'execution_id', 'assessment_id'],
                'fk_risk_snapshots_execution'
            )->references(
                ['tenant_id', 'execution_id', 'assessment_id']
            )->on('risk_assessment_calculation_logs')
                ->restrictOnDelete();

            // Snapshot creator relationship
            $table->foreign(
                'captured_by',
                'fk_risk_snapshots_captured_by'
            )->references('id')
                ->on('users')
                ->restrictOnDelete();

            // Indexes
            $table->index(
                ['tenant_id', 'assessment_id', 'snapshot_type'],
                'idx_risk_snapshots_assessment_type'
            );

            $table->index(
                ['tenant_id', 'assessment_id', 'status'],
                'idx_risk_snapshots_assessment_status'
            );

            $table->index(
                ['tenant_id', 'model_version_id'],
                'idx_risk_snapshots_model_version'
            );

            $table->index(
                ['tenant_id', 'captured_at'],
                'idx_risk_snapshots_captured_at'
            );

            $table->index(
                ['tenant_id', 'content_hash'],
                'idx_risk_snapshots_content_hash'
            );
        });

        // Snapshot version must be positive.
        DB::statement("
            ALTER TABLE risk_assessment_snapshots
            ADD CONSTRAINT chk_risk_snapshots_version
            CHECK (snapshot_version > 0)
        ");

        // Assessment revision must be positive.
        DB::statement("
            ALTER TABLE risk_assessment_snapshots
            ADD CONSTRAINT chk_risk_snapshots_revision
            CHECK (assessment_revision > 0)
        ");

        // Allowed snapshot types.
        DB::statement("
            ALTER TABLE risk_assessment_snapshots
            ADD CONSTRAINT chk_risk_snapshots_type
            CHECK (
                snapshot_type IN (
                    'ASSESSMENT',
                    'CALCULATION',
                    'APPROVAL',
                    'BASELINE'
                )
            )
        ");

        // Allowed snapshot statuses.
        DB::statement("
            ALTER TABLE risk_assessment_snapshots
            ADD CONSTRAINT chk_risk_snapshots_status
            CHECK (
                status IN (
                    'DRAFT',
                    'FINAL',
                    'SUPERSEDED'
                )
            )
        ");

        // Allowed assessment types.
        DB::statement("
            ALTER TABLE risk_assessment_snapshots
            ADD CONSTRAINT chk_risk_snapshots_assessment_type
            CHECK (
                assessment_type IN (
                    'INHERENT',
                    'RESIDUAL',
                    'TARGET'
                )
            )
        ");

        // Calculation snapshots must reference an execution.
        DB::statement("
            ALTER TABLE risk_assessment_snapshots
            ADD CONSTRAINT chk_risk_snapshots_calculation_execution
            CHECK (
                snapshot_type <> 'CALCULATION'
                OR execution_id IS NOT NULL
            )
        ");

        // Supported hash algorithm.
        DB::statement("
            ALTER TABLE risk_assessment_snapshots
            ADD CONSTRAINT chk_risk_snapshots_hash_algorithm
            CHECK (
                hash_algorithm = 'SHA-256'
            )
        ");

        // SHA-256 hexadecimal hash must contain 64 characters.
        DB::statement("
            ALTER TABLE risk_assessment_snapshots
            ADD CONSTRAINT chk_risk_snapshots_content_hash
            CHECK (
                content_hash ~ '^[0-9a-fA-F]{64}$'
            )
        ");

        /*
         * Snapshot row immutability.
         *
         * DRAFT:
         * - UPDATE allowed.
         * - DELETE allowed.
         * - Can transition to FINAL.
         *
         * FINAL:
         * - Content cannot be changed.
         * - Can transition to SUPERSEDED only.
         * - DELETE forbidden.
         *
         * SUPERSEDED:
         * - UPDATE forbidden.
         * - DELETE forbidden.
         */

        DB::unprepared(<<<'SQL'
        CREATE OR REPLACE FUNCTION
            prevent_final_risk_snapshot_mutation()
        RETURNS TRIGGER AS $$
        BEGIN

            IF TG_OP = 'INSERT' THEN

                IF NEW.status <> 'DRAFT' THEN
                    RAISE EXCEPTION
                        'New snapshots must be created in DRAFT status.'
                        USING ERRCODE = '55000';
                END IF;

                RETURN NEW;
            END IF;

            IF TG_OP = 'DELETE' THEN

                IF OLD.status IN ('FINAL', 'SUPERSEDED') THEN
                    RAISE EXCEPTION
                        'Finalized risk assessment snapshots cannot be deleted.'
                        USING ERRCODE = '55000';
                END IF;

                RETURN OLD;
            END IF;

            IF TG_OP = 'UPDATE' THEN

                IF OLD.status = 'SUPERSEDED' THEN
                    RAISE EXCEPTION
                        'Superseded snapshots are immutable.'
                        USING ERRCODE = '55000';
                END IF;

                IF OLD.status = 'FINAL' THEN

                    IF NEW.status <> 'SUPERSEDED' THEN
                        RAISE EXCEPTION
                            'Final snapshots can only transition to SUPERSEDED.'
                            USING ERRCODE = '55000';
                    END IF;

                    IF (
                        to_jsonb(NEW) - ARRAY['status', 'updated_at']
                    ) IS DISTINCT FROM (
                        to_jsonb(OLD) - ARRAY['status', 'updated_at']
                    ) THEN
                        RAISE EXCEPTION
                            'Snapshot content cannot be modified after finalization.'
                            USING ERRCODE = '55000';
                    END IF;

                    RETURN NEW;
                END IF;

                IF OLD.status = 'DRAFT'
                   AND NEW.status NOT IN ('DRAFT', 'FINAL') THEN

                    RAISE EXCEPTION
                        'Invalid snapshot status transition.'
                        USING ERRCODE = '55000';

                END IF;

                RETURN NEW;
            END IF;

            RETURN NULL;

        END;
        $$ LANGUAGE plpgsql;
        SQL);

        DB::unprepared("
            CREATE TRIGGER trg_risk_snapshot_immutability
            BEFORE INSERT OR UPDATE OR DELETE
            ON risk_assessment_snapshots
            FOR EACH ROW
            EXECUTE FUNCTION
                prevent_final_risk_snapshot_mutation();
        ");

        /*
         * Prevent TRUNCATE from bypassing row-level triggers.
         */

        DB::unprepared(<<<'SQL'
        CREATE OR REPLACE FUNCTION
            prevent_risk_snapshot_truncate()
        RETURNS TRIGGER AS $$
        BEGIN

            RAISE EXCEPTION
                'TRUNCATE is forbidden on risk assessment snapshots.'
                USING ERRCODE = '55000';

        END;
        $$ LANGUAGE plpgsql;
        SQL);

        DB::unprepared("
            CREATE TRIGGER trg_risk_snapshot_no_truncate
            BEFORE TRUNCATE
            ON risk_assessment_snapshots
            FOR EACH STATEMENT
            EXECUTE FUNCTION
                prevent_risk_snapshot_truncate();
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_assessment_snapshots');

        DB::unprepared("
            DROP FUNCTION IF EXISTS
                prevent_final_risk_snapshot_mutation();
        ");

        DB::unprepared("
            DROP FUNCTION IF EXISTS
                prevent_risk_snapshot_truncate();
        ");
    }
};
