
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('risk_assessment_ai_suggestions', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->uuid('tenant_id');
            $table->uuid('assessment_id');
            $table->uuid('model_version_id');

            $table->string('ai_execution_id', 150);

            $table->string('suggestion_type', 50);

            $table->string('status', 20)->default('PENDING');
            $table->string('priority', 20)->default('MEDIUM');

            // AI model information
            $table->string('ai_provider', 100)->nullable();
            $table->string('ai_model', 150)->nullable();
            $table->string('ai_model_version', 100)->nullable();
            $table->string('prompt_version', 100)->nullable();

            // Suggestion content
            $table->string('title', 255);
            $table->text('description')->nullable();

            $table->jsonb('suggested_data')->nullable();
            $table->jsonb('supporting_evidence')->nullable();

            $table->decimal('confidence_score', 5, 4)->nullable();

            // Human review
            $table->uuid('reviewed_by')->nullable();
            $table->text('review_comments')->nullable();

            // Populated only after human acceptance
            $table->jsonb('accepted_data')->nullable();

            $table->timestampTz('generated_at')->useCurrent();
            $table->timestampTz('reviewed_at')->nullable();
            $table->timestampTz('expires_at')->nullable();

            $table->jsonb('metadata')->nullable();

            $table->timestamps();

            // Unique constraints
            $table->unique(
                ['tenant_id', 'id'],
                'uq_risk_ai_suggestions_tenant_id'
            );

            // Foreign keys
            $table->foreign('tenant_id', 'fk_risk_ai_suggestions_tenant')
                ->references('id')
                ->on('tenants')
                ->cascadeOnDelete();

            // Ensures that assessment and model version belong
            // to the same tenant and assessment.
            $table->foreign(
                ['tenant_id', 'assessment_id', 'model_version_id'],
                'fk_risk_ai_suggestions_assessment_version'
            )->references(
                ['tenant_id', 'id', 'model_version_id']
            )->on('risk_assessments')
                ->cascadeOnDelete();

            $table->foreign(
                'reviewed_by',
                'fk_risk_ai_suggestions_reviewer'
            )->references('id')
                ->on('users')
                ->restrictOnDelete();

            // Indexes
            $table->index(
                ['tenant_id', 'assessment_id', 'status'],
                'idx_risk_ai_suggestions_assessment_status'
            );

            $table->index(
                ['tenant_id', 'model_version_id'],
                'idx_risk_ai_suggestions_model_version'
            );

            $table->index(
                ['tenant_id', 'ai_execution_id'],
                'idx_risk_ai_suggestions_execution'
            );

            $table->index(
                ['tenant_id', 'status', 'priority'],
                'idx_risk_ai_suggestions_status_priority'
            );

            $table->index(
                ['tenant_id', 'generated_at'],
                'idx_risk_ai_suggestions_generated_at'
            );
        });

        // Confidence score must be between 0 and 1.
        DB::statement("
            ALTER TABLE risk_assessment_ai_suggestions
            ADD CONSTRAINT chk_risk_ai_suggestions_confidence
            CHECK (
                confidence_score IS NULL
                OR confidence_score BETWEEN 0 AND 1
            )
        ");

        // Allowed statuses.
        DB::statement("
            ALTER TABLE risk_assessment_ai_suggestions
            ADD CONSTRAINT chk_risk_ai_suggestions_status
            CHECK (
                status IN (
                    'PENDING',
                    'UNDER_REVIEW',
                    'ACCEPTED',
                    'REJECTED',
                    'EXPIRED'
                )
            )
        ");

        // Allowed priorities.
        DB::statement("
            ALTER TABLE risk_assessment_ai_suggestions
            ADD CONSTRAINT chk_risk_ai_suggestions_priority
            CHECK (
                priority IN (
                    'LOW',
                    'MEDIUM',
                    'HIGH',
                    'CRITICAL'
                )
            )
        ");

        // Accepted and rejected suggestions must have
        // a human reviewer and review timestamp.
        DB::statement("
            ALTER TABLE risk_assessment_ai_suggestions
            ADD CONSTRAINT chk_risk_ai_suggestions_review
            CHECK (
                (
                    status IN ('ACCEPTED', 'REJECTED')
                    AND reviewed_by IS NOT NULL
                    AND reviewed_at IS NOT NULL
                )
                OR
                (
                    status NOT IN ('ACCEPTED', 'REJECTED')
                )
            )
        ");

        // Accepted suggestions must contain explicitly
        // accepted data.
        DB::statement("
            ALTER TABLE risk_assessment_ai_suggestions
            ADD CONSTRAINT chk_risk_ai_suggestions_accepted_data
            CHECK (
                status <> 'ACCEPTED'
                OR accepted_data IS NOT NULL
            )
        ");

        // Expiration timestamp must not precede generation.
        DB::statement("
            ALTER TABLE risk_assessment_ai_suggestions
            ADD CONSTRAINT chk_risk_ai_suggestions_expiration
            CHECK (
                expires_at IS NULL
                OR expires_at >= generated_at
            )
        ");

        // Review timestamp must not precede generation.
        DB::statement("
            ALTER TABLE risk_assessment_ai_suggestions
            ADD CONSTRAINT chk_risk_ai_suggestions_review_date
            CHECK (
                reviewed_at IS NULL
                OR reviewed_at >= generated_at
            )
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_assessment_ai_suggestions');
    }
};
