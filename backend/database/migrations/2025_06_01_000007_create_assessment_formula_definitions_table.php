
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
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
            $table->string('name', 255);

            $table->string('formula_type', 50);
            $table->text('expression');

            $table->jsonb('input_schema')->nullable();
            $table->jsonb('output_schema')->nullable();
            $table->jsonb('validation_rules')->nullable();

            $table->unsignedInteger('version_number')->default(1);

            $table->string('status', 20)->default('DRAFT');

            $table->uuid('created_by')->nullable();

            $table->timestamps();

            // Unique constraints
            $table->unique(
                ['tenant_id', 'id'],
                'uq_assessment_formula_definitions_tenant_id'
            );

            $table->unique(
                [
                    'tenant_id',
                    'model_version_id',
                    'code',
                    'version_number'
                ],
                'uq_assessment_formula_definitions_code_version'
            );

            // Required by Migration 10 composite foreign key
            $table->unique(
                ['tenant_id', 'id', 'model_version_id'],
                'uq_assessment_formula_definitions_tenant_version'
            );

            // Foreign keys
            $table->foreign('tenant_id', 'fk_assessment_formulas_tenant')
                ->references('id')
                ->on('tenants')
                ->cascadeOnDelete();

            $table->foreign(
                ['tenant_id', 'model_version_id'],
                'fk_assessment_formulas_model_version'
            )->references(
                ['tenant_id', 'id']
            )->on('assessment_model_versions')
                ->cascadeOnDelete();

            $table->foreign('created_by', 'fk_assessment_formulas_creator')
                ->references('id')
                ->on('users')
                ->nullOnDelete();

            // Indexes
            $table->index(
                ['tenant_id', 'model_version_id', 'formula_type'],
                'idx_assessment_formulas_type'
            );

            $table->index(
                ['tenant_id', 'model_version_id', 'status'],
                'idx_assessment_formulas_status'
            );
        });

        DB::statement("
            ALTER TABLE assessment_formula_definitions
            ADD CONSTRAINT chk_assessment_formula_version_positive
            CHECK (version_number > 0)
        ");

        DB::statement("
            ALTER TABLE assessment_formula_definitions
            ADD CONSTRAINT chk_assessment_formula_status
            CHECK (status IN ('DRAFT', 'ACTIVE', 'RETIRED'))
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_formula_definitions');
    }
};
