
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('risk_assessments', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->uuid('tenant_id');
            $table->uuid('risk_id');
            $table->uuid('model_version_id');

            $table->uuid('baseline_assessment_id')->nullable();

            $table->string('assessment_type', 30);
            // INHERENT, RESIDUAL, TARGET

            $table->unsignedInteger('revision_number')->default(1);

            $table->string('status', 30)->default('DRAFT');
            // DRAFT, IN_PROGRESS, PENDING_REVIEW,
            // APPROVED, REJECTED, ARCHIVED

            $table->string('assessment_method', 30)->default('HYBRID');

            $table->text('description')->nullable();

            $table->timestampTz('assessed_at')->nullable();
            $table->timestampTz('valid_until')->nullable();

            $table->uuid('assessed_by')->nullable();
            $table->uuid('created_by')->nullable();

            $table->timestampTz('submitted_at')->nullable();
            $table->timestampTz('completed_at')->nullable();

            $table->jsonb('metadata')->nullable();

            $table->timestamps();

            // Unique constraints
            $table->unique(
                ['tenant_id', 'id'],
                'uq_risk_assessments_tenant_id'
            );

            $table->unique(
                ['tenant_id', 'risk_id', 'assessment_type', 'revision_number'],
                'uq_risk_assessments_risk_type_revision'
            );

            // Required for composite foreign keys
            $table->unique(
                ['tenant_id', 'id', 'risk_id'],
                'uq_risk_assessments_tenant_id_risk'
            );

            $table->unique(
                ['tenant_id', 'id', 'model_version_id'],
                'uq_risk_assessments_tenant_id_model_version'
            );

            // Indexes
            $table->index(
                ['tenant_id', 'risk_id'],
                'idx_risk_assessments_risk'
            );

            $table->index(
                ['tenant_id', 'model_version_id'],
                'idx_risk_assessments_model_version'
            );

            $table->index(
                ['tenant_id', 'assessment_type', 'status'],
                'idx_risk_assessments_type_status'
            );

            $table->index(
                ['tenant_id', 'assessed_by'],
                'idx_risk_assessments_assessed_by'
            );

            $table->index(
                ['tenant_id', 'created_by'],
                'idx_risk_assessments_created_by'
            );

            // Foreign keys
            $table->foreign('tenant_id')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();

            $table->foreign(
                ['tenant_id', 'risk_id'],
                'fk_risk_assessments_risk'
            )
                ->references(['tenant_id', 'id'])
                ->on('risks')
                ->restrictOnDelete();

            $table->foreign(
                ['tenant_id', 'model_version_id'],
                'fk_risk_assessments_model_version'
            )
                ->references(['tenant_id', 'id'])
                ->on('assessment_model_versions')
                ->restrictOnDelete();

            // Baseline must belong to the same tenant and risk
            $table->foreign(
                ['tenant_id', 'baseline_assessment_id', 'risk_id'],
                'fk_risk_assessments_baseline'
            )
                ->references(['tenant_id', 'id', 'risk_id'])
                ->on('risk_assessments')
                ->restrictOnDelete();

            $table->foreign('assessed_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();

            $table->foreign('created_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        // Prevent an assessment from referencing itself as baseline
        DB::statement("
            ALTER TABLE risk_assessments
            ADD CONSTRAINT chk_risk_assessments_baseline_not_self
            CHECK (
                baseline_assessment_id IS NULL
                OR baseline_assessment_id <> id
            )
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_assessments');
    }
};
