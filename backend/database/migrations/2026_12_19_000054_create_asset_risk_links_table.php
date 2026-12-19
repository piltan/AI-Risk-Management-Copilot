
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_risk_links', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->uuid('tenant_id');
            $table->uuid('asset_id');
            $table->uuid('risk_id');

            $table->string('relationship_type', 40)
                ->default('AFFECTED_ASSET');

            $table->text('notes')->nullable();

            $table->uuid('created_by')->nullable();

            $table->timestamps();

            $table->unique(
                ['tenant_id', 'asset_id', 'risk_id'],
                'asset_risk_links_tenant_asset_risk_unique'
            );

            $table->index(
                ['tenant_id', 'asset_id'],
                'asset_risk_links_tenant_asset_index'
            );

            $table->index(
                ['tenant_id', 'risk_id'],
                'asset_risk_links_tenant_risk_index'
            );

            $table->index(
                ['tenant_id', 'relationship_type'],
                'asset_risk_links_tenant_type_index'
            );
        });

        DB::statement(
            'ALTER TABLE asset_risk_links ENABLE ROW LEVEL SECURITY'
        );

        DB::statement(
            'ALTER TABLE asset_risk_links FORCE ROW LEVEL SECURITY'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_risk_links');
    }
};
