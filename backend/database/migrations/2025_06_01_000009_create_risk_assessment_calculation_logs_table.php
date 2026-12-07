
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('risk_assessment_calculation_logs', function (Blueprint $table) {

            // Primary Key
            $table->uuid('id')->primary();

            // Tenant Ownership
            $table->uuid('tenant_id');

            // Assessment Reference
            $table->uuid('assessment_id');

            // Execution Information
            $table->uuid('execution_id');

            $table->string('execution_type', 40)
                ->default('FULL_ASSESSMENT');
            // FULL_ASSESSMENT, PARTIAL, REASSESSMENT

            $table->string('status', 30)
                ->default('PENDING');
            // PENDING, RUNNING, COMPLETED, FAILED

            // Engine Information
            $table->string('engine_name', 100)
                ->default('RiskCalculationEngine');

            $table->string('engine_version', 50)->nullable();

            // Input and Output Summary
            $table->jsonb('input_summary')->nullable();

            $table->jsonb('output_summary')->nullable();

            // Execution Metrics
            $table->timestampTz('started_at')->nullable();

            $table->timestampTz('finished_at')->nullable();

            $table->unsignedInteger('duration_ms')->nullable();

            // Error Information
            $table->string('error_code', 100)->nullable();

            $table->text('error_message')->nullable();

            // Execution Actor
            $table->uuid('executed_by')->nullable();

            // Additional Metadata
            $table->jsonb('metadata')->nullable();

            // Timestamps
            $table->timestamps();

            // Unique Constraints
            $table->unique(
                ['tenant_id', 'id'],
                'uq_risk_calc_logs_tenant_id'
            );

            $table->unique(
                ['tenant_id', 'execution_id'],
                'uq_risk_calc_logs_execution'
            );

            // Composite Unique Key:
            // Ensures execution belongs to a specific assessment.
            $table->unique(
                ['tenant_id', 'execution_id', 'assessment_id'],
                'uq_risk_calc_logs_execution_assessment'
            );

            // Indexes
            $table->index(
                ['tenant_id', 'assessment_id'],
                'idx_risk_calc_logs_assessment'
            );

            $table->index(
                ['tenant_id', 'status'],
                'idx_risk_calc_logs_status'
            );

            $table->index(
                ['tenant_id', 'started_at'],
                'idx_risk_calc_logs_started_at'
            );

            // Foreign Key: Tenant
            $table->foreign('tenant_id')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();

            // Foreign Key: Assessment
            $table->foreign(
                ['tenant_id', 'assessment_id']
            )->references(
                ['tenant_id', 'id']
            )->on('risk_assessments')
             ->restrictOnDelete();

            // Foreign Key: Executed By
            $table->foreign('executed_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_assessment_calculation_logs');
    }
};
