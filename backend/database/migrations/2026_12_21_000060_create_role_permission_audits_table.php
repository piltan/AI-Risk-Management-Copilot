
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('role_permission_audits', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->uuid('tenant_id');

            // Permission change event
            $table->string('event_type', 30);

            // Actor information
            $table->uuid('actor_user_id')->nullable();
            $table->string('actor_role_code', 50)->nullable();

            // Target role snapshot
            $table->uuid('target_role_id');
            $table->string('target_role_code', 50);

            // Permission snapshot
            $table->uuid('permission_id')->nullable();
            $table->string('permission_code', 100);

            // Original role_permissions assignment ID
            $table->uuid('role_permission_id')->nullable();

            // Additional audit information
            $table->string('source', 50)->nullable();
            $table->jsonb('metadata')->default(DB::raw("'{}'::jsonb"));

            $table->timestampTz('occurred_at');

            $table->index(
                ['tenant_id', 'target_role_id', 'occurred_at'],
                'idx_rp_audits_tenant_role_time'
            );

            $table->index(
                ['tenant_id', 'permission_code', 'occurred_at'],
                'idx_rp_audits_tenant_permission_time'
            );

            $table->index(
                ['tenant_id', 'actor_user_id', 'occurred_at'],
                'idx_rp_audits_tenant_actor_time'
            );

            $table->index(
                ['tenant_id', 'event_type', 'occurred_at'],
                'idx_rp_audits_tenant_event_time'
            );
        });

        DB::statement("
            ALTER TABLE role_permission_audits
            ADD CONSTRAINT chk_rp_audits_event_type
            CHECK (
                event_type IN (
                    'PERMISSION_GRANTED',
                    'PERMISSION_REVOKED'
                )
            )
        ");

        DB::statement("
            ALTER TABLE role_permission_audits
            ADD CONSTRAINT chk_rp_audits_permission_code
            CHECK (
                permission_code ~
                '^[a-z][a-z0-9_]*(\\.[a-z][a-z0-9_]*)+$'
            )
        ");

        DB::statement("
            ALTER TABLE role_permission_audits
            ENABLE ROW LEVEL SECURITY
        ");

        DB::statement("
            ALTER TABLE role_permission_audits
            FORCE ROW LEVEL SECURITY
        ");

        DB::statement("
            CREATE POLICY role_permission_audits_tenant_isolation
            ON role_permission_audits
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
        Schema::dropIfExists('role_permission_audits');
    }
};
