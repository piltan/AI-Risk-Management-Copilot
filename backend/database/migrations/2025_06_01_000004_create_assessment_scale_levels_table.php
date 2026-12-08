
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_scale_levels', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->uuid('tenant_id');
            $table->uuid('dimension_id');

            $table->string('code', 100);
            $table->string('label', 200);

            $table->decimal('numeric_value', 12, 4);

            $table->jsonb('metadata')->nullable();

            $table->unsignedInteger('display_order')->default(0);

            $table->timestamps();

            // Unique constraints
            $table->unique(
                ['tenant_id', 'id'],
                'uq_assessment_scale_levels_tenant_id'
            );

            $table->unique(
                ['tenant_id', 'dimension_id', 'code'],
                'uq_assessment_scale_levels_dimension_code'
            );

            $table->unique(
                ['tenant_id', 'dimension_id', 'numeric_value'],
                'uq_assessment_scale_levels_dimension_value'
            );

            // Required for composite foreign keys
            $table->unique(
                ['tenant_id', 'id', 'dimension_id'],
                'uq_assessment_scale_levels_tenant_dimension'
            );

            // Indexes
            $table->index(
                ['tenant_id', 'dimension_id'],
                'idx_assessment_scale_levels_dimension'
            );

            $table->index(
                ['tenant_id', 'display_order'],
                'idx_assessment_scale_levels_order'
            );

            // Foreign keys
            $table->foreign('tenant_id')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();

            $table->foreign(
                ['tenant_id', 'dimension_id'],
                'fk_assessment_scale_levels_dimension'
            )
                ->references(['tenant_id', 'id'])
                ->on('assessment_dimensions')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_scale_levels');
    }
};
