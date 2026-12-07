
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('risk_assessment_snapshots', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->uuid('tenant_id');
            $table->uuid('assessment_id');
            $table->uuid('execution_id')->nullable();

            $table->unsignedInteger('snapshot_version')->default(1);

            $table->string('snapshot_type', 30)->default('ASSESSMENT');
            // ASSESSMENT, CALCULATION, APPROVAL, BASELINE

            $table->string('status', 20)->default('FINAL');
            // DRAFT, FINAL, SUPERSEDED

            // Assessment context
            $table->string('assessment_type', 30);
            $table->unsignedInteger('assessment_revision');

            // Immutable assessment data
            $table->jsonb('assessment_data');

            // Model and formula configuration
            $table->jsonb('model_configuration');
            $table->jsonb('formula_configuration')->nullable();

            // Calculation inputs and outputs
            $table->jsonb('input_snapshot')->nullable();
            $table->jsonb('output_snapshot')->nullable();

            // Review and approval context
            $table->jsonb('review_snapshot')->nullable();
            $table->jsonb('approval_snapshot')->nullable();

            // Integrity verification
            $table->string('hash_algorithm', 20)->default('SHA-256');
            $table->string('content_hash', 128);

            // Snapshot metadata
            $table->timestampTz('captured_at');
            $table->uuid('captured_by')->nullable();

            $table->jsonb('metadata')->nullable();

            $table->timestamps();

            // Unique constraints
            $table->unique(
                ['tenant_id', 'id'],
                'uq_assessment_snapshots_tenant_id'
            );

            $table->unique(
                ['tenant_id', 'assessment_id', 'snapshot_version'],
                'uq_assessment_snapshots_version'
            );

            // Indexes
            $table->index(
                ['tenant_id', 'assessment_id'],
                'idx_assessment_snapshots_assessment'
            );

            $table->index(
                ['tenant_id', 'snapshot_type'],
                'idx_assessment_snapshots_type'
            );

            $table->index(
                ['tenant_id', 'status'],
                'idx_assessment_snapshots_status'
            );

            $table->index(
                ['tenant_id', 'captured_at'],
                'idx_assessment_snapshots_captured'
            );

            $table->index(
                ['tenant_id', 'content_hash'],
                'idx_assessment_snapshots_hash'
            );

            // Foreign keys
            $table->foreign('tenant_id')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();

            $table->foreign(
                ['tenant_id', 'assessment_id'],
                'fk_assessment_snapshots_assessment'
            )
                ->references(['tenant_id', 'id'])
                ->on('risk_assessments')
                ->restrictOnDelete();

            $table->foreign(
                ['tenant_id', 'execution_id', 'assessment_id'],
                'fk_assessment_snapshots_execution'
            )
                ->references(['tenant_id', 'execution_id', 'assessment_id'])
                ->on('risk_assessment_calculation_logs')
                ->restrictOnDelete();

            $table->foreign('captured_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_assessment_snapshots');
    }
};
