
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('corrective_actions', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->uuid('tenant_id');

            $table->string('action_code', 100);
            $table->string('title', 255);
            $table->text('description')->nullable();

            /*
             * Generic origin reference.
             * Examples: SECURITY_CONTROL_ASSESSMENT, RISK, AUDIT_FINDING.
             */
            $table->string('source_type', 100)->nullable();
            $table->uuid('source_id')->nullable();

            /*
             * Optional direct references for security-control workflows.
             */
            $table->uuid('security_control_id')->nullable();
            $table->uuid('assessment_id')->nullable();

            $table->text('finding_description')->nullable();

            $table->string('priority', 30)->default('MEDIUM');
            $table->string('status', 30)->default('OPEN');

            $table->uuid('owner_user_id')->nullable();
            $table->uuid('assigned_by')->nullable();

            $table->timestampTz('assigned_at')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('due_at')->nullable();
            $table->timestampTz('completed_at')->nullable();

            $table->text('completion_notes')->nullable();

            /*
             * Effectiveness verification and closure.
             */
            $table->string('verification_status', 30)
                ->default('PENDING');

            $table->uuid('verified_by')->nullable();
            $table->timestampTz('verified_at')->nullable();
            $table->text('verification_notes')->nullable();

            $table->timestampTz('closed_at')->nullable();
            $table->uuid('closed_by')->nullable();

            /*
             * Evidence references can contain document IDs,
             * URLs or other evidence metadata.
             */
            $table->jsonb('evidence_references')
                ->default(DB::raw("'[]'::jsonb"));

            $table->jsonb('metadata')
                ->default(DB::raw("'{}'::jsonb"));

            $table->uuid('created_by')->nullable();

            $table->timestampsTz();

            $table->unique(
                ['tenant_id', 'action_code'],
                'corrective_actions_tenant_code_unique'
            );

            $table->foreign('security_control_id')
                ->references('id')
                ->on('security_controls')
                ->nullOnDelete();

            $table->foreign('assessment_id')
                ->references('id')
                ->on('security_control_assessments')
                ->nullOnDelete();

            $table->index(
                ['tenant_id', 'status'],
                'corrective_actions_tenant_status_idx'
            );

            $table->index(
                ['tenant_id', 'priority'],
                'corrective_actions_tenant_priority_idx'
            );

            $table->index(
                ['tenant_id', 'owner_user_id'],
                'corrective_actions_tenant_owner_idx'
            );

            $table->index(
                ['tenant_id', 'due_at'],
                'corrective_actions_tenant_due_idx'
            );

            $table->index(
                ['tenant_id', 'security_control_id'],
                'corrective_actions_tenant_control_idx'
            );

            $table->index(
                ['tenant_id', 'assessment_id'],
                'corrective_actions_tenant_assessment_idx'
            );

            $table->index(
                ['tenant_id', 'source_type', 'source_id'],
                'corrective_actions_tenant_source_idx'
            );

            $table->index(
                ['tenant_id', 'verification_status'],
                'corrective_actions_tenant_verification_idx'
            );
        });

        DB::statement(
            'ALTER TABLE corrective_actions ENABLE ROW LEVEL SECURITY'
        );

        DB::statement(
            'ALTER TABLE corrective_actions FORCE ROW LEVEL SECURITY'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('corrective_actions');
    }
};
