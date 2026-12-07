
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_model_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->uuid('tenant_id');
            $table->uuid('assessment_model_id');

            $table->unsignedInteger('version_number');

            $table->string('status', 30)
                ->default('DRAFT');

            $table->jsonb('configuration')->nullable();

            $table->timestampTz('published_at')->nullable();

            $table->uuid('created_by')->nullable();
            $table->timestamps();

            $table->unique(
                ['tenant_id', 'id'],
                'uq_assessment_versions_tenant_id'
            );

            $table->unique(
                ['tenant_id', 'assessment_model_id', 'version_number'],
                'uq_assessment_versions_number'
            );

            $table->foreign(
                ['tenant_id', 'assessment_model_id']
            )->references(
                ['tenant_id', 'id']
            )->on('assessment_models')
             ->cascadeOnDelete();

            $table->foreign('created_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();

            $table->index(
                ['tenant_id', 'status'],
                'idx_assessment_versions_status'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_model_versions');
    }
};
