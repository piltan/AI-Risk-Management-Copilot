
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

            // A user can have only one membership per tenant.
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
                ->setNullOnDelete();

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

        DB::statement("
            ALTER TABLE tenant_user_memberships
            ADD CONSTRAINT chk_tenant_memberships_role
            CHECK (
                role_code ~ '^[A-Z][A-Z0-9_]{1,49}$'
            )
        ");

        DB::statement("
            ALTER TABLE tenant_user_memberships
            ADD CONSTRAINT chk_tenant_memberships_expiration
            CHECK (
                expires_at IS NULL
                OR invited_at IS NULL
                OR expires_at >= invited_at
            )
        ");

        DB::statement("
            ALTER TABLE tenant_user_memberships
            ADD CONSTRAINT chk_tenant_memberships_joined
            CHECK (
                status <> 'ACTIVE'
                OR joined_at IS NOT NULL
            )
        ");

        DB::statement("
            ALTER TABLE tenant_user_memberships
            ADD CONSTRAINT chk_tenant_memberships_suspended
            CHECK (
                status <> 'SUSPENDED'
                OR suspended_at IS NOT NULL
            )
        ");

        DB::statement("
            ALTER TABLE tenant_user_memberships
            ADD CONSTRAINT chk_tenant_memberships_revoked
            CHECK (
                status <> 'REVOKED'
                OR revoked_at IS NOT NULL
            )
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_user_memberships');
    }
};
