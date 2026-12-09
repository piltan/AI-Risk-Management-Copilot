
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('risk_assessment_results', function (Blueprint $table) {

            // Primary Key
            $table->uuid('id')->primary();

            // Tenant Ownership
            $table->uuid('tenant_id');

            // Assessment Reference
            $table->uuid('assessment_id');

            // Calculation Execution Reference
            $table->uuid('execution_id');

            // Result Information
            $table->string('result_code', 100);

            $table->string('result_name', 200);

            $table->string('result_type', 40);
            // SCORE, CLASSIFICATION, FINANCIAL,
            // PROBABILITY, CUSTOM

            // Result Values
            $table->decimal('numeric_value', 24, 8)->nullable();

            $table->string('text_value', 500)->nullable();

            $table->string('result_unit', 50)->nullable();

            // Financial Information
            $table->string('currency_code', 3)->nullable();

            $table->date('valuation_date')->nullable();

            // Classification
            $table->string('classification_code', 100)->nullable();

            // Result Status
            $table->boolean('is_primary')->default(false);

            // Additional Result Details
            $table->jsonb('result_details')->nullable();

            // Calculation Timestamp
            $table->timestampTz('calculated_at');

            // Timestamps
            $table->timestamps();

            // Unique Constraints
            $table->unique(
                ['tenant_id', 'id'],
                'uq_risk_assessment_results_tenant_id'
            );

            $table->unique(
                [
                    'tenant_id',
                    'assessment_id',
                    'execution_id',
                    'result_code'
                ],
                'uq_risk_assessment_results_code'
            );

            // Indexes
            $table->index(
                ['tenant_id', 'assessment_id'],
                'idx_risk_assessment_results_assessment'
            );

            $table->index(
                ['tenant_id', 'execution_id'],
                'idx_risk_assessment_results_execution'
            );

            $table->index(
                ['tenant_id', 'result_type'],
                'idx_risk_assessment_results_type'
            );

            $table->index(
                ['tenant_id', 'classification_code'],
                'idx_risk_assessment_results_classification'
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

            // Composite Foreign Key:
            // Ensures execution belongs to the same assessment.
            $table->foreign(
                ['tenant_id', 'execution_id', 'assessment_id'],
                'fk_results_execution_assessment'
            )->references(
                ['tenant_id', 'execution_id', 'assessment_id']
            )->on('risk_assessment_calculation_logs')
             ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_assessment_results');
    }
};
