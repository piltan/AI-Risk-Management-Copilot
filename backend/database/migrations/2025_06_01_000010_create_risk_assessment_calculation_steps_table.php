
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('risk_assessment_calculation_steps', function (Blueprint $table) {

            // Primary Key
            $table->uuid('id')->primary();

            // Tenant Ownership
            $table->uuid('tenant_id');

            // Calculation Execution Reference
            $table->uuid('execution_id');

            // Formula Reference
            $table->uuid('formula_definition_id')->nullable();

            // Step Information
            $table->unsignedInteger('step_number');

            $table->string('step_code', 100);

            $table->string('step_name', 200);

            $table->string('step_type', 40);
            // SCORING, FINANCIAL, NORMALIZATION,
            // CLASSIFICATION, CUSTOM

            // Execution Status
            $table->string('status', 30)
                ->default('PENDING');
            // PENDING, RUNNING, COMPLETED, FAILED, SKIPPED

            // Formula Execution Data
            $table->text('expression')->nullable();

            $table->jsonb('input_values')->nullable();

            $table->jsonb('output_values')->nullable();

            // Numeric Result
            $table->decimal('numeric_result', 24, 8)->nullable();

            $table->string('result_unit', 50)->nullable();

            // Execution Metrics
            $table->timestampTz('started_at')->nullable();

            $table->timestampTz('finished_at')->nullable();

            $table->unsignedInteger('duration_ms')->nullable();

            // Error Information
            $table->string('error_code', 100)->nullable();

            $table->text('error_message')->nullable();

            // Additional Metadata
            $table->jsonb('metadata')->nullable();

            // Timestamps
            $table->timestamps();

            // Unique Constraints
            $table->unique(
                ['tenant_id', 'id'],
                'uq_risk_calc_steps_tenant_id'
            );

            $table->unique(
                ['tenant_id', 'execution_id', 'step_number'],
                'uq_risk_calc_steps_number'
            );

            $table->unique(
                ['tenant_id', 'execution_id', 'step_code'],
                'uq_risk_calc_steps_code'
            );

            // Indexes
            $table->index(
                ['tenant_id', 'execution_id', 'status'],
                'idx_risk_calc_steps_status'
            );

            $table->index(
                ['tenant_id', 'formula_definition_id'],
                'idx_risk_calc_steps_formula'
            );

            // Foreign Key: Tenant
            $table->foreign('tenant_id')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();

            // Foreign Key: Calculation Execution
            $table->foreign(
                ['tenant_id', 'execution_id']
            )->references(
                ['tenant_id', 'execution_id']
            )->on('risk_assessment_calculation_logs')
             ->cascadeOnDelete();

            // Foreign Key: Formula Definition
            $table->foreign(
                ['tenant_id', 'formula_definition_id']
            )->references(
                ['tenant_id', 'id']
            )->on('assessment_formula_definitions')
             ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_assessment_calculation_steps');
    }
};
