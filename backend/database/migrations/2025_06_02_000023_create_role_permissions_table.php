
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('role_permissions', function (Blueprint $table) {

            $table->uuid('id')->primary();

            $table->uuid('tenant_id');
            $table->uuid('role_id');
            $table->uuid('permission_id');

            $table->timestamps();

            // Prevent duplicate permission assignment.
            $table->unique(
                ['tenant_id', 'role_id', 'permission_id'],
                'uq_role_permissions_assignment'
            );

            // Composite foreign key to tenant_roles.
            $table->foreign(
                ['tenant_id', 'role_id'],
                'fk_role_permissions_tenant_role'
            )->references(['tenant_id', 'id'])
                ->on('tenant_roles')
                ->cascadeOnDelete();

            // Foreign key to global permissions catalog.
            $table->foreign(
                'permission_id',
                'fk_role_permissions_permission'
            )->references('id')
                ->on('permissions')
                ->restrictOnDelete();

            // Indexes
            $table->index(
                ['tenant_id', 'role_id'],
                'idx_role_permissions_tenant_role'
            );

            $table->index(
                'permission_id',
                'idx_role_permissions_permission'
            );
        });

        /*
         * Row Level Security
         */

        DB::statement("
            ALTER TABLE role_permissions
            ENABLE ROW LEVEL SECURITY
        ");

        DB::statement("
            ALTER TABLE role_permissions
            FORCE ROW LEVEL SECURITY
        ");

        DB::statement("
            CREATE POLICY role_permissions_tenant_isolation
            ON role_permissions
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
        Schema::dropIfExists('role_permissions');
    }
};
