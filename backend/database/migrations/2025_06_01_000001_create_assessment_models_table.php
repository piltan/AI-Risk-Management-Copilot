
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_models', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->uuid('tenant_id');

            $table->string('code', 100);
            $table->string('name', 200);
            $table->text('description')->nullable();

            $table->string('assessment_method', 30)
                ->default('HYBRID');

            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);

            $table->uuid('created_by')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->unique(
                ['tenant_id', 'code'],
                'uq_assessment_models_tenant_code'
            );

            $table->index(
                ['tenant_id', 'is_active'],
                'idx_assessment_models_tenant_active'
            );

            $table->foreign('tenant_id')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();

            $table->foreign('created_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_models');
    }
};
