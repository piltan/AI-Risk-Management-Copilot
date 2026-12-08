
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('risk_assessment_calculation_steps', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->uuid('tenant_id');
            $table->uuid('execution_id');
            $table->uuid('assessment_id');
            $table->uuid('model_version_id');

            $table->uuid('formula_definition_id')->nullable();

            $table->unsignedInteger('step_number');

            $table->string('step_code', 100);
            $table->string('step_name', 200);

            $table->string('step_type', 40);
            // INPUT, NORMALIZATION, FORMULA,
            // AGGREGATION, CLASSIFICATION, OUTPUT

            $table->string('status', 20)->default('PENDING');
            // PENDING, RUNNING, COMPLETED, FAILED, SKIPPED

            $table->text('expression')->nullable();

            $table->jsonb('input_values')->nullable();
            $table->jsonb('output_values')->nullable();

            $table->decimal('numeric_result', 24, 8)->nullable();

            $table->string('result_unit', 50)->nullable();

            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();

            $table->unsignedBigInteger('duration_ms')->nullable();

            $table->string('error_code', 100)->nullable();
            $table->text('error_message')->nullable();

            $table->jsonb('metadata')->nullable();

            $table->timestamps();

            // Unique constraints
            $table->unique(
                ['tenant_id', 'id'],
                'uq_calculation_steps_tenant_id'
            );

            $table->unique(
                ['tenant_id', 'execution_id', 'step_number'],
                'uq_calculation_steps_execution_number'
            );

            $table->unique(
                ['tenant_id', 'execution_id', 'step_code'],
                'uq_calculation_steps_execution_code'
            );

            // Indexes
            $table->index(
                ['tenant_id', 'assessment_id'],
                'idx_calculation_steps_assessment'
            );

            $table->index(
                ['tenant_id', 'execution_id'],
                'idx_calculation_steps_execution'
            );

            $table->index(
                ['tenant_id', 'model_version_id'],
                'idx_calculation_steps_model_version'
            );

            $table->index(
                ['tenant_id', 'formula_definition_id'],
                'idx_calculation_steps_formula'
            );

            $table->index(
                ['tenant_id', 'status'],
                'idx_calculation_steps_status'
            );

            // Foreign keys
            $table->foreign('tenant_id')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();

            // Execution must belong to the same assessment
            $table->foreign(
                ['tenant_id', 'execution_id', 'assessment_id'],
                'fk_calculation_steps_execution_assessment'
            )
                ->references(['tenant_id', 'execution_id', 'assessment_id'])
                ->on('risk_assessment_calculation_logs')
                ->restrictOnDelete();

            // Assessment must use the same model version
            $table->foreign(
                ['tenant_id', 'assessment_id', 'model_version_id'],
                'fk_calculation_steps_assessment_version'
            )
                ->references(['tenant_id', 'id', 'model_version_id'])
                ->on('risk_assessments')
                ->restrictOnDelete();

            // Formula must belong to the same model version
            $table->foreign(
                ['tenant_id', 'formula_definition_id', 'model_version_id'],
                'fk_calculation_steps_formula_version'
            )
                ->references(['tenant_id', 'id', 'model_version_id'])
                ->on('assessment_formula_definitions')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_assessment_calculation_steps');
    }
};
