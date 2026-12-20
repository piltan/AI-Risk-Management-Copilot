
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('security_control_assessments', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->uuid('tenant_id');
            $table->uuid('security_control_id');

            $table->string('assessment_reference', 100)->nullable();

            $table->string('assessment_status', 30)
                ->default('COMPLETED');

            $table->string('effectiveness', 30)
                ->default('NOT_ASSESSED');

            $table->string('assessment_method', 50)->nullable();

            $table->text('assessment_scope')->nullable();

            $table->text('summary')->nullable();

            $table->text('findings')->nullable();

            $table->text('recommendations')->nullable();

            $table->jsonb('evidence_references')
                ->default(DB::raw("'[]'::jsonb"));

            $table->jsonb('metadata')
                ->default(DB::raw("'{}'::jsonb"));

            $table->uuid('assessed_by')->nullable();

            $table->timestampTz('assessed_at')->nullable();

            $table->timestampTz('next_assessment_at')->nullable();

            $table->timestampsTz();

            $table->foreign('security_control_id')
                ->references('id')
                ->on('security_controls')
                ->cascadeOnDelete();

            $table->unique(
                ['tenant_id', 'assessment_reference'],
                'sca_tenant_reference_unique'
            );

            $table->index(
                ['tenant_id', 'security_control_id'],
                'sca_tenant_control_index'
            );

            $table->index(
                ['tenant_id', 'effectiveness'],
                'sca_tenant_effectiveness_index'
            );

            $table->index(
                ['tenant_id', 'assessment_status'],
                'sca_tenant_status_index'
            );

            $table->index(
                ['tenant_id', 'assessed_at'],
                'sca_tenant_assessed_at_index'
            );

            $table->index(
                ['tenant_id', 'next_assessment_at'],
                'sca_tenant_next_assessment_index'
            );

            $table->index('assessed_by');
        });

        DB::statement(
            'ALTER TABLE security_control_assessments ENABLE ROW LEVEL SECURITY'
        );

        DB::statement(
            'ALTER TABLE security_control_assessments FORCE ROW LEVEL SECURITY'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('security_control_assessments');
    }
};
