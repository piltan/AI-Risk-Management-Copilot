
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('risk_assessment_ai_suggestions', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->uuid('tenant_id');
            $table->uuid('assessment_id');
            $table->uuid('model_version_id')->nullable();

            // AI execution identification
            $table->uuid('ai_execution_id')->nullable();

            $table->string('suggestion_type', 40);
            // RISK_IDENTIFICATION
            // LIKELIHOOD
            // IMPACT
            // RISK_SCORE
            // CONTROL_RECOMMENDATION
            // TREATMENT_RECOMMENDATION
            // ROOT_CAUSE
            // SCENARIO
            // OTHER

            $table->string('status', 30)->default('PENDING');
            // PENDING, UNDER_REVIEW, ACCEPTED, REJECTED, EXPIRED

            $table->string('priority', 20)->nullable();
            // LOW, MEDIUM, HIGH, CRITICAL

            // AI model information
            $table->string('ai_provider', 100)->nullable();
            $table->string('ai_model_name', 150)->nullable();
            $table->string('ai_model_version', 100)->nullable();

            $table->string('prompt_version', 100)->nullable();

            // AI suggestion content
            $table->string('title', 250);
            $table->text('description')->nullable();

            $table->jsonb('suggested_data')->nullable();
            $table->jsonb('supporting_evidence')->nullable();

            $table->decimal('confidence_score', 8, 6)->nullable();

            // Human review
            $table->uuid('reviewed_by')->nullable();

            $table->text('review_comments')->nullable();

            $table->jsonb('accepted_data')->nullable();

            $table->timestampTz('generated_at');
            $table->timestampTz('reviewed_at')->nullable();
            $table->timestampTz('expires_at')->nullable();

            $table->jsonb('metadata')->nullable();

            $table->timestamps();

            // Unique constraints
            $table->unique(
                ['tenant_id', 'id'],
                'uq_assessment_ai_suggestions_tenant_id'
            );

            // Indexes
            $table->index(
                ['tenant_id', 'assessment_id'],
                'idx_ai_suggestions_assessment'
            );

            $table->index(
                ['tenant_id', 'status'],
                'idx_ai_suggestions_status'
            );

            $table->index(
                ['tenant_id', 'suggestion_type'],
                'idx_ai_suggestions_type'
            );

            $table->index(
                ['tenant_id', 'priority'],
                'idx_ai_suggestions_priority'
            );

            $table->index(
                ['tenant_id', 'reviewed_by'],
                'idx_ai_suggestions_reviewer'
            );

            $table->index(
                ['tenant_id', 'generated_at'],
                'idx_ai_suggestions_generated'
            );

            // Foreign keys
            $table->foreign('tenant_id')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();

            $table->foreign(
                ['tenant_id', 'assessment_id'],
                'fk_ai_suggestions_assessment'
            )
                ->references(['tenant_id', 'id'])
                ->on('risk_assessments')
                ->restrictOnDelete();

            $table->foreign(
                ['tenant_id', 'model_version_id'],
                'fk_ai_suggestions_model_version'
            )
                ->references(['tenant_id', 'id'])
                ->on('assessment_model_versions')
                ->restrictOnDelete();

            $table->foreign('reviewed_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_assessment_ai_suggestions');
    }
};
