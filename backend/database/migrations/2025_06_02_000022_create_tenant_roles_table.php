
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_roles', function (Blueprint $table) {

            $table->uuid('id')->primary();

            $table->uuid('tenant_id');

            // Organization-specific role identifier
            $table->string('role_code', 50);

            // Display information
            $table->string('name', 150);
            $table->text('description')->nullable();

            // System-managed role
            $table->boolean('is_system')->default(false);

            // Role availability
            $table->boolean('is_active')->default(true);

            $table->timestamps();

            // A role code must be unique within its tenant.
            $table->unique(
                ['tenant_id', 'role_code'],
                'uq_tenant_roles_tenant_code'
            );

            // Required for composite foreign keys.
            $table->unique(
                ['tenant_id', 'id'],
                'uq_tenant_roles_tenant_id'
            );

            // Foreign key
            $table->foreign(
                'tenant_id',
                'fk_tenant_roles_tenant'
            )->references('id')
                ->on('tenants')
                ->cascadeOnDelete();

            // Indexes
            $table->index(
                ['tenant_id', 'is_active'],
                'idx_tenant_roles_tenant_active'
            );
        });

        DB::statement("
            ALTER TABLE tenant_roles
            ADD CONSTRAINT chk_tenant_roles_code
            CHECK (
                role_code ~ '^[A-Z][A-Z0-9_]{1,49}$'
            )
        ");

        DB::statement("
            ALTER TABLE tenant_roles
            ADD CONSTRAINT chk_tenant_roles_name
            CHECK (
                length(trim(name)) > 0
            )
        ");

        /*
         * Row Level Security
         *
         * Each tenant can access only its own roles.
         */

        DB::statement("
            ALTER TABLE tenant_roles
            ENABLE ROW LEVEL SECURITY
        ");

        DB::statement("
            ALTER TABLE tenant_roles
            FORCE ROW LEVEL SECURITY
        ");

        DB::statement("
            CREATE POLICY tenant_roles_tenant_isolation
            ON tenant_roles
            FOR ALL
            USING (
                tenant_id =
                NULLIF(
                    current_setting('app.tenant_id', true),
                    ''
                )::uuid
            )
            WITH CHECK (
                tenant_id =
                NULLIF(
                    current_setting('app.tenant_id', true),
                    ''
                )::uuid
            )
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_roles');
    }
};
