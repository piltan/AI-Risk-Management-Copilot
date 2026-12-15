
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_user_memberships', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->uuid('tenant_id');
            $table->uuid('user_id');

            // Organization-specific role
            $table->string('role_code', 50);

            // Membership lifecycle
            $table->string('status', 20)->default('INVITED');

            $table->uuid('invited_by')->nullable();

            $table->timestampTz('invited_at')->nullable();
            $table->timestampTz('joined_at')->nullable();
            $table->timestampTz('expires_at')->nullable();

            $table->timestampTz('suspended_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();

            $table->jsonb('metadata')->nullable();

            $table->timestamps();

            // Unique constraints
            $table->unique(
                ['tenant_id', 'id'],
                'uq_tenant_memberships_tenant_id'
            );

            // One membership per user in each tenant
            $table->unique(
                ['tenant_id', 'user_id'],
                'uq_tenant_memberships_tenant_user'
            );

            // Foreign keys
            $table->foreign(
                'tenant_id',
                'fk_tenant_memberships_tenant'
            )->references('id')
                ->on('tenants')
                ->cascadeOnDelete();

            $table->foreign(
                'user_id',
                'fk_tenant_memberships_user'
            )->references('id')
                ->on('users')
                ->restrictOnDelete();

            $table->foreign(
                'invited_by',
                'fk_tenant_memberships_inviter'
            )->references('id')
                ->on('users')
                ->nullOnDelete();

            // Membership role must exist in the same tenant
            $table->foreign(
                ['tenant_id', 'role_code'],
                'fk_tenant_memberships_role'
            )->references(['tenant_id', 'role_code'])
                ->on('tenant_roles')
                ->restrictOnDelete();

            // Indexes
            $table->index(
                ['user_id', 'status'],
                'idx_tenant_memberships_user_status'
            );

            $table->index(
                ['tenant_id', 'status'],
                'idx_tenant_memberships_tenant_status'
            );

            $table->index(
                ['tenant_id', 'role_code', 'status'],
                'idx_tenant_memberships_role_status'
            );
        });

        // Status validation
        DB::statement("
            ALTER TABLE tenant_user_memberships
            ADD CONSTRAINT chk_tenant_memberships_status
            CHECK (
                status IN (
                    'INVITED',
                    'ACTIVE',
                    'SUSPENDED',
                    'REVOKED'
                )
            )
        ");

        // Role code validation
        DB::statement("
            ALTER TABLE tenant_user_memberships
            ADD CONSTRAINT chk_tenant_memberships_role
            CHECK (
                role_code ~ '^[A-Z][A-Z0-9_]{1,49}$'
            )
        ");

        // Expiration validation
        DB::statement("
            ALTER TABLE tenant_user_memberships
            ADD CONSTRAINT chk_tenant_memberships_expiration
            CHECK (
                expires_at IS NULL
                OR invited_at IS NULL
                OR expires_at >= invited_at
            )
        ");

        // Active memberships must have a joined timestamp
        DB::statement("
            ALTER TABLE tenant_user_memberships
            ADD CONSTRAINT chk_tenant_memberships_joined
            CHECK (
                status <> 'ACTIVE'
                OR joined_at IS NOT NULL
            )
        ");

        // Suspended memberships must have a suspended timestamp
        DB::statement("
            ALTER TABLE tenant_user_memberships
            ADD CONSTRAINT chk_tenant_memberships_suspended
            CHECK (
                status <> 'SUSPENDED'
                OR suspended_at IS NOT NULL
            )
        ");

        // Revoked memberships must have a revoked timestamp
        DB::statement("
            ALTER TABLE tenant_user_memberships
            ADD CONSTRAINT chk_tenant_memberships_revoked
            CHECK (
                status <> 'REVOKED'
                OR revoked_at IS NOT NULL
            )
        ");

        // Enable Row Level Security
        DB::statement("
            ALTER TABLE tenant_user_memberships
            ENABLE ROW LEVEL SECURITY
        ");

        // Force Row Level Security for table owner as well
        DB::statement("
            ALTER TABLE tenant_user_memberships
            FORCE ROW LEVEL SECURITY
        ");

        // Tenant isolation policy
        DB::statement("
            CREATE POLICY tenant_memberships_isolation
            ON tenant_user_memberships
            USING (
                tenant_id = NULLIF(
                    current_setting('app.tenant_id', true),
                    ''
                )::uuid
            )
            WITH CHECK (
                tenant_id = NULLIF(
                    current_setting('app.tenant_id', true),
                    ''
                )::uuid
            )
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_user_memberships');
    }
};
