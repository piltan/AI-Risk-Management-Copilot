
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('security_controls', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->uuid('tenant_id');

            $table->string('control_code', 100);
            $table->string('name', 255);
            $table->text('description')->nullable();

            $table->string('control_domain', 100)->nullable();

            $table->string('control_type', 30)
                ->default('PREVENTIVE');

            $table->string('implementation_status', 30)
                ->default('NOT_IMPLEMENTED');

            $table->string('effectiveness', 30)
                ->default('NOT_ASSESSED');

            $table->text('control_objective')->nullable();
            $table->text('implementation_guidance')->nullable();
            $table->text('operating_procedure')->nullable();

            $table->string('frequency', 50)->nullable();

            $table->uuid('owner_user_id')->nullable();

            $table->jsonb('frameworks')->default(DB::raw("'[]'::jsonb"));
            $table->jsonb('evidence_requirements')->default(DB::raw("'[]'::jsonb"));
            $table->jsonb('metadata')->default(DB::raw("'{}'::jsonb"));

            $table->uuid('created_by')->nullable();

            $table->timestamps();

            $table->unique(
                ['tenant_id', 'control_code'],
                'security_controls_tenant_code_unique'
            );

            $table->index(
                ['tenant_id', 'implementation_status'],
                'security_controls_tenant_status_idx'
            );

            $table->index(
                ['tenant_id', 'control_domain'],
                'security_controls_tenant_domain_idx'
            );

            $table->index(
                ['tenant_id', 'control_type'],
                'security_controls_tenant_type_idx'
            );

            $table->index(
                ['tenant_id', 'effectiveness'],
                'security_controls_tenant_effectiveness_idx'
            );

            $table->index('owner_user_id');
        });

        DB::statement(
            'ALTER TABLE security_controls ENABLE ROW LEVEL SECURITY'
        );

        DB::statement(
            'ALTER TABLE security_controls FORCE ROW LEVEL SECURITY'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('security_controls');
    }
};
