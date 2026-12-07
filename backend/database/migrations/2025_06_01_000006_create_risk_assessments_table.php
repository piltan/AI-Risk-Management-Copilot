
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('risk_assessments', function (Blueprint $table) {

            // Primary Key
            $table->uuid('id')->primary();

            // Tenant Ownership
            $table->uuid('tenant_id');

            // Risk Reference
            $table->uuid('risk_id');

            // Assessment Model Reference
            $table->uuid('model_version_id');

            // Baseline Assessment Reference
            $table->uuid('baseline_assessment_id')->nullable();

            // Assessment Information
            $table->string('assessment_type', 30);
            // INHERENT, RESIDUAL, TARGET

            $table->unsignedInteger('revision_number')->default(1);

            $table->string('status', 30)->default('DRAFT');
            // DRAFT, IN_PROGRESS, PENDING_REVIEW,
            // APPROVED, REJECTED, ARCHIVED

            $table->string('assessment_method', 30)
                ->default('HYBRID');

            $table->text('description')->nullable();

            // Assessment Dates
            $table->timestampTz('assessed_at')->nullable();

            $table->timestampTz('valid_until')->nullable();

            // Assessment Ownership
            $table->uuid('assessed_by')->nullable();

            $table->uuid('created_by')->nullable();

            // Workflow Dates
            $table->timestampTz('submitted_at')->nullable();

            $table->timestampTz('completed_at')->nullable();

            // Additional Metadata
            $table->jsonb('metadata')->nullable();

            // Timestamps
            $table->timestamps();

            // Unique Constraints
            $table->unique(
                ['tenant_id', 'id'],
                'uq_risk_assessments_tenant_id'
            );

            $table->unique(
                [
                    'tenant_id',
                    'risk_id',
                    'assessment_type',
                    'revision_number'
                ],
                'uq_risk_assessments_revision'
            );

            // Indexes
            $table->index(
                ['tenant_id', 'risk_id', 'assessment_type'],
                'idx_risk_assessments_risk_type'
            );

            $table->index(
                ['tenant_id', 'model_version_id'],
                'idx_risk_assessments_model_version'
            );

            $table->index(
                ['tenant_id', 'status'],
                'idx_risk_assessments_status'
            );

            $table->index(
                ['tenant_id', 'assessed_at'],
                'idx_risk_assessments_assessed_at'
            );

            // Foreign Key: Tenant
            $table->foreign('tenant_id')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();

            // Foreign Key: Risk (Tenant-aware)
            $table->foreign(
                ['tenant_id', 'risk_id'],
                'fk_risk_assessments_risk'
            )->references(
                ['tenant_id', 'id']
            )->on('risks')
             ->restrictOnDelete();

            // Foreign Key: Assessment Model Version
            $table->foreign(
                ['tenant_id', 'model_version_id'],
                'fk_risk_assessments_model_version'
            )->references(
                ['tenant_id', 'id']
            )->on('assessment_model_versions')
             ->restrictOnDelete();

            // Foreign Key: Baseline Assessment
            $table->foreign(
                ['tenant_id', 'baseline_assessment_id'],
                'fk_risk_assessments_baseline'
            )->references(
                ['tenant_id', 'id']
            )->on('risk_assessments')
             ->restrictOnDelete();

            // Foreign Key: Assessed By
            $table->foreign('assessed_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();

            // Foreign Key: Created By
            $table->foreign('created_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_assessments');
    }
};
