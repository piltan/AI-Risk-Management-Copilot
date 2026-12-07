
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_formula_definitions', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->uuid('tenant_id');
            $table->uuid('model_version_id');

            $table->string('code', 100);
            $table->string('name', 200);

            $table->string('formula_type', 40);
            // QUALITATIVE, SEMI_QUANTITATIVE, QUANTITATIVE

            $table->text('expression');

            $table->jsonb('input_schema');
            $table->jsonb('output_schema')->nullable();

            $table->string('output_unit', 50)->nullable();

            $table->boolean('is_active')->default(true);

            $table->timestamps();

            $table->unique(
                ['tenant_id', 'id'],
                'uq_assessment_formulas_tenant_id'
            );

            $table->unique(
                ['tenant_id', 'model_version_id', 'code'],
                'uq_assessment_formulas_code'
            );

            $table->foreign(
                ['tenant_id', 'model_version_id']
            )->references(
                ['tenant_id', 'id']
            )->on('assessment_model_versions')
             ->cascadeOnDelete();

            $table->index(
                ['tenant_id', 'model_version_id', 'is_active'],
                'idx_assessment_formulas_active'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_formula_definitions');
    }
};
