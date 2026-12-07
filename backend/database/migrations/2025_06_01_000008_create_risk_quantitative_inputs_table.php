
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('risk_quantitative_inputs', function (Blueprint $table) {

            // Primary Key
            $table->uuid('id')->primary();

            // Tenant Ownership
            $table->uuid('tenant_id');

            // Assessment Reference
            $table->uuid('assessment_id');

            // Input Information
            $table->string('input_code', 100);
            $table->string('input_name', 200);

            $table->string('input_type', 40);
            // ASSET_VALUE, EXPOSURE_FACTOR,
            // ARO, PROBABILITY, LOSS_AMOUNT,
            // RECOVERY_AMOUNT, CUSTOM

            // Numeric Input
            $table->decimal('numeric_value', 24, 8);

            // Measurement Unit
            $table->string('unit', 50)->nullable();

            // Currency Information
            $table->string('currency_code', 3)->nullable();

            // Valuation Information
            $table->date('valuation_date')->nullable();

            // Input Source
            $table->string('input_source', 30)
                ->default('USER');
            // USER, IMPORT, SYSTEM, AI_ACCEPTED

            $table->text('source_reference')->nullable();

            // Validation and Approval
            $table->boolean('is_confirmed')->default(false);

            $table->uuid('entered_by')->nullable();

            $table->timestampTz('confirmed_at')->nullable();

            // Additional Metadata
            $table->jsonb('metadata')->nullable();

            // Timestamps
            $table->timestamps();

            // Unique Constraints
            $table->unique(
                ['tenant_id', 'id'],
                'uq_risk_quant_inputs_tenant_id'
            );

            $table->unique(
                ['tenant_id', 'assessment_id', 'input_code'],
                'uq_risk_quant_inputs_code'
            );

            // Indexes
            $table->index(
                ['tenant_id', 'assessment_id'],
                'idx_risk_quant_inputs_assessment'
            );

            $table->index(
                ['tenant_id', 'input_type'],
                'idx_risk_quant_inputs_type'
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
             ->cascadeOnDelete();

            // Foreign Key: Entered By
            $table->foreign('entered_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_quantitative_inputs');
    }
};
