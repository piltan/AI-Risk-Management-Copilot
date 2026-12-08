
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('risk_assessment_calculation_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->uuid('tenant_id');
            $table->uuid('assessment_id');

            $table->uuid('execution_id');

            $table->string('execution_type', 50)
                ->default('FULL_ASSESSMENT');

            $table->string('status', 20)
                ->default('PENDING');

            $table->string('engine_name', 100)->nullable();
            $table->string('engine_version', 50)->nullable();

            $table->jsonb('input_summary')->nullable();
            $table->jsonb('output_summary')->nullable();

            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();

            $table->unsignedBigInteger('duration_ms')->nullable();

            $table->string('error_code', 100)->nullable();
            $table->text('error_message')->nullable();

            $table->uuid('executed_by')->nullable();

            $table->jsonb('metadata')->nullable();

            $table->timestamps();

            // Unique constraints
            $table->unique(
                ['tenant_id', 'id'],
                'uq_risk_calc_logs_tenant_id'
            );

            $table->unique(
                ['tenant_id', 'execution_id'],
                'uq_risk_calc_logs_tenant_execution'
            );

            // Required by Migration 10 and Migration 11
            $table->unique(
                ['tenant_id', 'execution_id', 'assessment_id'],
                'uq_risk_calc_logs_execution_assessment'
            );

            // Foreign keys
            $table->foreign('tenant_id', 'fk_risk_calc_logs_tenant')
                ->references('id')
                ->on('tenants')
                ->cascadeOnDelete();

            $table->foreign(
                ['tenant_id', 'assessment_id'],
                'fk_risk_calc_logs_assessment'
            )->references(
                ['tenant_id', 'id']
            )->on('risk_assessments')
                ->cascadeOnDelete();

            $table->foreign('executed_by', 'fk_risk_calc_logs_executor')
                ->references('id')
                ->on('users')
                ->nullOnDelete();

            // Indexes
            $table->index(
                ['tenant_id', 'assessment_id', 'status'],
                'idx_risk_calc_logs_assessment_status'
            );

            $table->index(
                ['tenant_id', 'started_at'],
                'idx_risk_calc_logs_started_at'
            );

            $table->index(
                ['tenant_id', 'execution_type', 'status'],
                'idx_risk_calc_logs_type_status'
            );
        });

        DB::statement("
            ALTER TABLE risk_assessment_calculation_logs
            ADD CONSTRAINT chk_risk_calc_logs_status
            CHECK (
                status IN (
                    'PENDING',
                    'RUNNING',
                    'COMPLETED',
                    'FAILED'
                )
            )
        ");

        DB::statement("
            ALTER TABLE risk_assessment_calculation_logs
            ADD CONSTRAINT chk_risk_calc_logs_execution_type
            CHECK (
                execution_type IN (
                    'FULL_ASSESSMENT'
                )
            )
        ");

        DB::statement("
            ALTER TABLE risk_assessment_calculation_logs
            ADD CONSTRAINT chk_risk_calc_logs_duration
            CHECK (
                duration_ms IS NULL OR duration_ms >= 0
            )
        ");

        DB::statement("
            ALTER TABLE risk_assessment_calculation_logs
            ADD CONSTRAINT chk_risk_calc_logs_finished
            CHECK (
                finished_at IS NULL
                OR started_at IS NULL
                OR finished_at >= started_at
            )
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_assessment_calculation_logs');
    }
};
