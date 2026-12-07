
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
            $table->text('description')->nullable();

            $table->string('dimension_type', 30);
            // LIKELIHOOD, IMPACT, CUSTOM

            $table->string('measurement_type', 30)
                ->default('QUALITATIVE');
            // QUALITATIVE, QUANTITATIVE, SEMI_QUANTITATIVE

            $table->boolean('is_required')->default(true);
            $table->boolean('is_active')->default(true);

            $table->unsignedSmallInteger('display_order')->default(0);

            $table->timestamps();

            $table->unique(
                ['tenant_id', 'id'],
                'uq_assessment_dimensions_tenant_id'
            );

            $table->unique(
                ['tenant_id', 'model_version_id', 'code'],
                'uq_assessment_dimensions_code'
            );

            $table->foreign(
                ['tenant_id', 'model_version_id']
            )->references(
                ['tenant_id', 'id']
            )->on('assessment_model_versions')
             ->cascadeOnDelete();

            $table->index(
                ['tenant_id', 'model_version_id', 'display_order'],
                'idx_assessment_dimensions_order'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_dimensions');
    }
};
