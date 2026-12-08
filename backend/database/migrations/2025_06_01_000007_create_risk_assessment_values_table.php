
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('risk_assessment_values', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->uuid('tenant_id');
            $table->uuid('assessment_id');
            $table->uuid('model_version_id');
            $table->uuid('dimension_id');

            $table->uuid('scale_level_id')->nullable();

            $table->decimal('numeric_value', 12, 4)->nullable();

            $table->text('text_value')->nullable();

            $table->jsonb('value_metadata')->nullable();

            $table->string('value_source', 30)->default('USER');
            // USER, IMPORT, AI_ACCEPTED, SYSTEM

            $table->boolean('is_confirmed')->default(false);

            $table->uuid('entered_by')->nullable();

            $table->timestampTz('confirmed_at')->nullable();

            $table->timestamps();

            // Unique constraints
            $table->unique(
                ['tenant_id', 'id'],
                'uq_risk_assessment_values_tenant_id'
            );

            $table->unique(
                ['tenant_id', 'assessment_id', 'dimension_id'],
                'uq_risk_assessment_values_assessment_dimension'
            );

            // Indexes
            $table->index(
                ['tenant_id', 'assessment_id'],
                'idx_assessment_values_assessment'
            );

            $table->index(
                ['tenant_id', 'dimension_id'],
                'idx_assessment_values_dimension'
            );

            $table->index(
                ['tenant_id', 'scale_level_id'],
                'idx_assessment_values_scale_level'
            );

            $table->index(
                ['tenant_id', 'value_source'],
                'idx_assessment_values_source'
            );

            $table->index(
                ['tenant_id', 'is_confirmed'],
                'idx_assessment_values_confirmed'
            );

            // Foreign keys

            $table->foreign('tenant_id')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();

            // Assessment and model version must match
            $table->foreign(
                ['tenant_id', 'assessment_id', 'model_version_id'],
                'fk_assessment_values_assessment_version'
            )
                ->references(['tenant_id', 'id', 'model_version_id'])
                ->on('risk_assessments')
                ->restrictOnDelete();

            // Dimension must belong to the same model version
            $table->foreign(
                ['tenant_id', 'dimension_id', 'model_version_id'],
                'fk_assessment_values_dimension_version'
            )
                ->references(['tenant_id', 'id', 'model_version_id'])
                ->on('assessment_dimensions')
                ->restrictOnDelete();

            // Scale level must belong to the selected dimension
            $table->foreign(
                ['tenant_id', 'scale_level_id', 'dimension_id'],
                'fk_assessment_values_scale_dimension'
            )
                ->references(['tenant_id', 'id', 'dimension_id'])
                ->on('assessment_scale_levels')
                ->restrictOnDelete();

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
