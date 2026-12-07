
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

            $table->string('code', 50);
            $table->string('label', 100);
            $table->text('description')->nullable();

            $table->decimal('numeric_value', 12, 4);

            $table->jsonb('metadata')->nullable();

            $table->unsignedSmallInteger('display_order')->default(0);

            $table->timestamps();

            $table->unique(
                ['tenant_id', 'id'],
                'uq_assessment_scale_levels_tenant_id'
            );

            $table->unique(
                ['tenant_id', 'dimension_id', 'code'],
                'uq_assessment_scale_levels_code'
            );

            $table->unique(
                ['tenant_id', 'dimension_id', 'numeric_value'],
                'uq_assessment_scale_levels_value'
            );

            $table->foreign(
                ['tenant_id', 'dimension_id']
            )->references(
                ['tenant_id', 'id']
            )->on('assessment_dimensions')
             ->cascadeOnDelete();

            $table->index(
                ['tenant_id', 'dimension_id', 'display_order'],
                'idx_assessment_scale_levels_order'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_scale_levels');
    }
};
