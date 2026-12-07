
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('risk_assessment_values', function (Blueprint $table) {

            // Primary Key
            $table->uuid('id')->primary();

            // Tenant Ownership
            $table->uuid('tenant_id');

            // Assessment Reference
            $table->uuid('assessment_id');

            // Model Version Reference
            $table->uuid('model_version_id');

            // Dimension Reference
            $table->uuid('dimension_id');

            // Selected Scale Level
            $table->uuid('scale_level_id')->nullable();

            // Assessment Value
            $table->decimal('numeric_value', 12, 4)->nullable();

            $table->text('text_value')->nullable();

            $table->jsonb('value_metadata')->nullable();

            // Source of Value
            $table->string('value_source', 30)
                ->default('USER');
            // USER, IMPORT, AI_ACCEPTED, SYSTEM

            // Approval State
            $table->boolean('is_confirmed')->default(false);

            $table->uuid('entered_by')->nullable();

            $table->timestampTz('confirmed_at')->nullable();

            // Timestamps
            $table->timestamps();

            // Unique Constraints
            $table->unique(
                ['tenant_id', 'id'],
                'uq_risk_assessment_values_tenant_id'
            );

            $table->unique(
                ['tenant_id', 'assessment_id', 'dimension_id'],
                'uq_risk_assessment_values_dimension'
            );

            // Indexes
            $table->index(
                ['tenant_id', 'assessment_id'],
                'idx_risk_assessment_values_assessment'
            );

            $table->index(
                ['tenant_id', 'dimension_id'],
                'idx_risk_assessment_values_dimension'
            );

            $table->index(
                ['tenant_id', 'scale_level_id'],
                'idx_risk_assessment_values_scale'
            );

            // Foreign Key: Tenant
            $table->foreign('tenant_id')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();

            // Foreign Key: Assessment
            $table->foreign(
                ['tenant_id', 'assessment_id']
            )->references(
                ['tenant_id', 'id']
            )->on('risk_assessments')
             ->cascadeOnDelete();

            // Foreign Key: Dimension
            $table->foreign(
                ['tenant_id', 'dimension_id']
            )->references(
                ['tenant_id', 'id']
            )->on('assessment_dimensions')
             ->restrictOnDelete();

            // Foreign Key: Scale Level
            $table->foreign(
                ['tenant_id', 'scale_level_id']
            )->references(
                ['tenant_id', 'id']
            )->on('assessment_scale_levels')
             ->restrictOnDelete();

            // Foreign Key: Entered By
            $table->foreign('entered_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_assessment_values');
    }
};
