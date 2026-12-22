
<?php

namespace Tests\Feature;

use App\Models\RolePermissionAudit;
use App\Services\Tenant\TenantContextRunner;
use App\Services\RolePermissionHistoricalStateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class RolePermissionHistoricalStateTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_reconstructs_role_permissions_at_a_past_time(): void
    {
        config([
            'tenant_context.secret' => base64_encode(
                str_repeat('T', 32)
            ),
            'tenant_context.ttl' => 240,
        ]);

        $tenantId = (string) Str::uuid();
        $userId = (string) Str::uuid();
        $actorRoleId = (string) Str::uuid();
        $targetRoleId = (string) Str::uuid();

        $now = now();
        $asOf = now()->subDay();

        DB::table('users')->insert([
            'id' => $userId,
            'name' => 'Test Administrator',
            'email' => 'admin@example.test',
            'password' => bcrypt('test-password'),
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('tenants')->insert([
            'id' => $tenantId,
            'name' => 'Test Tenant',
            'slug' => 'test-tenant',
            'status' => 'ACTIVE',
            'timezone' => 'UTC',
            'locale' => 'en',
            'created_by' => $userId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::statement(
            "SELECT set_config('app.tenant_id', ?, true)",
            [$tenantId]
        );

        DB::table('tenant_roles')->insert([
            [
                'id' => $actorRoleId,
                'tenant_id' => $tenantId,
                'role_code' => 'SECURITY_ADMIN',
                'name' => 'Security Administrator',
                'is_system' => true,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'id' => $targetRoleId,
                'tenant_id' => $tenantId,
                'role_code' => 'RISK_MANAGER',
                'name' => 'Risk Manager',
                'is_system' => false,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        DB::table('tenant_user_memberships')->insert([
            'id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'role_code' => 'SECURITY_ADMIN',
            'status' => 'ACTIVE',
            'joined_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $permissions = [
            'role.audit.view' => (string) Str::uuid(),
            'risk.view' => (string) Str::uuid(),
            'risk.update' => (string) Str::uuid(),
        ];

        foreach ($permissions as $code => $id) {
            DB::table('permissions')->insert([
                'id' => $id,
                'code' => $code,
                'module' => explode('.', $code)[0],
                'name' => $code,
                'is_system' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        DB::table('role_permissions')->insert([
            'id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'role_id' => $actorRoleId,
            'permission_id' => $permissions['role.audit.view'],
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $grantedAssignmentId = (string) Str::uuid();

        DB::table('role_permissions')->insert([
            'id' => $grantedAssignmentId,
            'tenant_id' => $tenantId,
            'role_id' => $targetRoleId,
            'permission_id' => $permissions['risk.view'],
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $grantTime = now()->subHours(12);
        $revokeTime = now()->subHours(6);

        DB::table('role_permission_audits')->insert([
            [
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'event_type' => RolePermissionAudit::EVENT_GRANTED,
                'actor_user_id' => $userId,
                'actor_role_code' => 'SECURITY_ADMIN',
                'target_role_id' => $targetRoleId,
                'target_role_code' => 'RISK_MANAGER',
                'permission_id' => $permissions['risk.view'],
                'permission_code' => 'risk.view',
                'role_permission_id' => $grantedAssignmentId,
                'source' => 'TEST',
                'metadata' => json_encode([]),
                'occurred_at' => $grantTime,
            ],
            [
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'event_type' => RolePermissionAudit::EVENT_REVOKED,
                'actor_user_id' => $userId,
                'actor_role_code' => 'SECURITY_ADMIN',
                'target_role_id' => $targetRoleId,
                'target_role_code' => 'RISK_MANAGER',
                'permission_id' => $permissions['risk.update'],
                'permission_code' => 'risk.update',
                'role_permission_id' => (string) Str::uuid(),
                'source' => 'TEST',
                'metadata' => json_encode([]),
                'occurred_at' => $revokeTime,
            ],
        ]);

        $service = app(RolePermissionHistoricalStateService::class);

        $result = $service->reconstruct(
            $tenantId,
            $userId,
            $targetRoleId,
            $asOf->toIso8601String()
        );

        $permissionCodes = collect($result['permissions'])
            ->pluck('code')
            ->all();

        $this->assertContains('risk.update', $permissionCodes);
        $this->assertNotContains('risk.view', $permissionCodes);

        $this->assertSame(
            'CONDITIONALLY_RECONSTRUCTED',
            $result['summary']['reconstruction_status']
                ?? $result['reconstruction_status']
        );
    }
}
