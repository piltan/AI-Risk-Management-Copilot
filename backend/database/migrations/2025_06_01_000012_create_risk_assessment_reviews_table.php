
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('risk_assessment_reviews', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->uuid('tenant_id');
            $table->uuid('assessment_id');

            $table->unsignedInteger('review_round')->default(1);

            $table->string('review_type', 30)->default('STANDARD');
            // STANDARD, TECHNICAL, MANAGEMENT, COMPLIANCE

            $table->string('status', 30)->default('PENDING');
            // PENDING, IN_PROGRESS, APPROVED,
            // CHANGES_REQUESTED, REJECTED

            $table->uuid('reviewed_by')->nullable();

            $table->text('review_comments')->nullable();
            $table->text('required_changes')->nullable();

            $table->jsonb('review_findings')->nullable();
            $table->jsonb('metadata')->nullable();

            $table->timestampTz('assigned_at')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('completed_at')->nullable();

            $table->timestamps();

            // Unique constraints
            $table->unique(
                ['tenant_id', 'id'],
                'uq_risk_assessment_reviews_tenant_id'
            );

            $table->unique(
                ['tenant_id', 'assessment_id', 'review_round'],
                'uq_risk_assessment_reviews_round'
            );

            // Required for composite approval foreign key
            $table->unique(
                ['tenant_id', 'id', 'assessment_id'],
                'uq_assessment_reviews_tenant_id_assessment'
            );

            // Indexes
            $table->index(
                ['tenant_id', 'assessment_id'],
                'idx_assessment_reviews_assessment'
            );

            $table->index(
                ['tenant_id', 'status'],
                'idx_assessment_reviews_status'
            );

            $table->index(
                ['tenant_id', 'reviewed_by'],
                'idx_assessment_reviews_reviewer'
            );

            $table->index(
                ['tenant_id', 'completed_at'],
                'idx_assessment_reviews_completed'
            );

            // Foreign keys
            $table->foreign('tenant_id')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();

            $table->foreign(
                ['tenant_id', 'assessment_id'],
                'fk_assessment_reviews_assessment'
            )
                ->references(['tenant_id', 'id'])
                ->on('risk_assessments')
                ->restrictOnDelete();

            $table->foreign('reviewed_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_assessment_reviews');
    }
};
