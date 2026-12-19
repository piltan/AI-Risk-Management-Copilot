
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assets', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->uuid('tenant_id');

            $table->string('asset_code', 100);
            $table->string('name', 255);
            $table->text('description')->nullable();

            $table->string('asset_type', 40);
            $table->string('classification', 40)->default('INTERNAL');
            $table->string('criticality', 20)->default('MEDIUM');
            $table->string('status', 40)->default('DRAFT');

            $table->uuid('owner_user_id')->nullable();
            $table->uuid('custodian_user_id')->nullable();
            $table->uuid('created_by')->nullable();

            $table->string('location', 500)->nullable();

            $table->date('acquired_at')->nullable();
            $table->date('retired_at')->nullable();

            $table->jsonb('metadata')->nullable();

            $table->timestamps();

            $table->unique(
                ['tenant_id', 'asset_code'],
                'assets_tenant_asset_code_unique'
            );

            $table->index(
                ['tenant_id', 'status'],
                'assets_tenant_status_index'
            );

            $table->index(
                ['tenant_id', 'asset_type'],
                'assets_tenant_type_index'
            );

            $table->index(
                ['tenant_id', 'criticality'],
                'assets_tenant_criticality_index'
            );

            $table->index(
                ['tenant_id', 'classification'],
                'assets_tenant_classification_index'
            );

            $table->index('owner_user_id');
            $table->index('custodian_user_id');
        });

        DB::statement(
            'ALTER TABLE assets ENABLE ROW LEVEL SECURITY'
        );

        DB::statement(
            'ALTER TABLE assets FORCE ROW LEVEL SECURITY'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('assets');
    }
};
