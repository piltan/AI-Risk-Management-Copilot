
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_dimensions', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->uuid('tenant_id');
            $table->uuid('model_version_id');

            $table->string('code', 100);
            $table->string('name', 200);

            $table->string('dimension_type', 50);
            $table->string('measurement_type', 30);

            $table->boolean('is_required')->default(true);
            $table->boolean('is_active')->default(true);

            $table->unsignedInteger('display_order')->default(0);

            $table->timestamps();

            // Unique constraints
            $table->unique(
                ['tenant_id', 'id'],
                'uq_assessment_dimensions_tenant_id'
            );

            $table->unique(
                ['tenant_id', 'model_version_id', 'code'],
                'uq_assessment_dimensions_version_code'
            );

            // Required for composite foreign keys
            $table->unique(
                ['tenant_id', 'id', 'model_version_id'],
                'uq_assessment_dimensions_tenant_id_version'
            );

            // Indexes
            $table->index(
                ['tenant_id', 'model_version_id'],
                'idx_assessment_dimensions_model_version'
            );

            $table->index(
                ['tenant_id', 'dimension_type'],
                'idx_assessment_dimensions_type'
            );

            $table->index(
                ['tenant_id', 'is_active'],
                'idx_assessment_dimensions_active'
            );

            // Foreign keys
            $table->foreign('tenant_id')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();

            $table->foreign(
                ['tenant_id', 'model_version_id'],
                'fk_assessment_dimensions_model_version'
            )
                ->references(['tenant_id', 'id'])
                ->on('assessment_model_versions')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_dimensions');
    }
};
