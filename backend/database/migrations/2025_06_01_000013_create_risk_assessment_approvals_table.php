
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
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

            $table->string('approval_type', 30);

            $table->string('decision', 20)->default('PENDING');

            $table->unsignedSmallInteger('approval_level')->default(1);

            $table->uuid('approver_id');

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

            // Supports multiple approvers in the same round and level.
            $table->unique(
                [
                    'tenant_id',
                    'assessment_id',
                    'approval_round',
                    'approval_type',
                    'approval_level',
                    'approver_id'
                ],
                'uq_risk_assessment_approval_assignment'
            );

            // Foreign keys
            $table->foreign('tenant_id', 'fk_risk_approvals_tenant')
                ->references('id')
                ->on('tenants')
                ->cascadeOnDelete();

            $table->foreign(
                ['tenant_id', 'assessment_id'],
                'fk_risk_approvals_assessment'
            )->references(
                ['tenant_id', 'id']
            )->on('risk_assessments')
                ->cascadeOnDelete();

            // A review is optional, but when supplied it must belong
            // to the same assessment and tenant.
            $table->foreign(
                ['tenant_id', 'review_id', 'assessment_id'],
                'fk_risk_approvals_review'
            )->references(
                ['tenant_id', 'id', 'assessment_id']
            )->on('risk_assessment_reviews')
                ->cascadeOnDelete();

            $table->foreign('approver_id', 'fk_risk_approvals_approver')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();

            // Indexes
            $table->index(
                ['tenant_id', 'assessment_id', 'decision'],
                'idx_risk_approvals_assessment_decision'
            );

            $table->index(
                ['tenant_id', 'approver_id', 'decision'],
                'idx_risk_approvals_approver_decision'
            );

            $table->index(
                ['tenant_id', 'assessment_id', 'approval_round', 'approval_level'],
                'idx_risk_approvals_round_level'
            );
        });

        DB::statement("
            ALTER TABLE risk_assessment_approvals
            ADD CONSTRAINT chk_risk_approvals_round_positive
            CHECK (approval_round > 0)
        ");

        DB::statement("
            ALTER TABLE risk_assessment_approvals
            ADD CONSTRAINT chk_risk_approvals_level_positive
            CHECK (approval_level > 0)
        ");

        DB::statement("
            ALTER TABLE risk_assessment_approvals
            ADD CONSTRAINT chk_risk_approvals_type
            CHECK (
                approval_type IN (
                    'FINAL',
                    'MANAGEMENT',
                    'RISK_OWNER',
                    'COMPLIANCE'
                )
            )
        ");

        DB::statement("
            ALTER TABLE risk_assessment_approvals
            ADD CONSTRAINT chk_risk_approvals_decision
            CHECK (
                decision IN (
                    'PENDING',
                    'APPROVED',
                    'REJECTED',
                    'REVOKED'
                )
            )
        ");

        DB::statement("
            ALTER TABLE risk_assessment_approvals
            ADD CONSTRAINT chk_risk_approvals_decision_dates
            CHECK (
                (decision = 'PENDING' OR decided_at IS NOT NULL)
                AND
                (decision <> 'REVOKED' OR revoked_at IS NOT NULL)
            )
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_assessment_approvals');
    }
};
