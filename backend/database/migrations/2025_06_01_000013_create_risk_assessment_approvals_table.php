
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('risk_assessment_approvals', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->uuid('tenant_id');
            $table->uuid('assessment_id');
            $table->uuid('review_id')->nullable();

            $table->unsignedInteger('approval_round')->default(1);

            $table->string('approval_type', 30)->default('FINAL');
            // FINAL, MANAGEMENT, RISK_OWNER, COMPLIANCE

            $table->string('decision', 30)->default('PENDING');
            // PENDING, APPROVED, REJECTED, REVOKED

            $table->string('approval_level', 50)->nullable();

            $table->uuid('approver_id')->nullable();

            $table->text('comments')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->text('revocation_reason')->nullable();

            $table->jsonb('approval_conditions')->nullable();
            $table->jsonb('metadata')->nullable();

            $table->timestampTz('assigned_at')->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();

            $table->timestamps();

            // Unique constraints
            $table->unique(
                ['tenant_id', 'id'],
                'uq_risk_assessment_approvals_tenant_id'
            );

            $table->unique(
                ['tenant_id', 'assessment_id', 'approval_round'],
                'uq_risk_assessment_approvals_round'
            );

            // Indexes
            $table->index(
                ['tenant_id', 'assessment_id'],
                'idx_assessment_approvals_assessment'
            );

            $table->index(
                ['tenant_id', 'decision'],
                'idx_assessment_approvals_decision'
            );

            $table->index(
                ['tenant_id', 'approver_id'],
                'idx_assessment_approvals_approver'
            );

            $table->index(
                ['tenant_id', 'approval_type'],
                'idx_assessment_approvals_type'
            );

            $table->index(
                ['tenant_id', 'decided_at'],
                'idx_assessment_approvals_decided'
            );

            // Foreign keys
            $table->foreign('tenant_id')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();

            $table->foreign(
                ['tenant_id', 'assessment_id'],
                'fk_assessment_approvals_assessment'
            )
                ->references(['tenant_id', 'id'])
                ->on('risk_assessments')
                ->restrictOnDelete();

            // Review must belong to the same assessment
            $table->foreign(
                ['tenant_id', 'review_id', 'assessment_id'],
                'fk_assessment_approvals_review_assessment'
            )
                ->references(['tenant_id', 'id', 'assessment_id'])
                ->on('risk_assessment_reviews')
                ->restrictOnDelete();

            $table->foreign('approver_id')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_assessment_approvals');
    }
};
