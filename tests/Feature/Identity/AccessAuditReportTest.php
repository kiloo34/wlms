<?php

use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\RoleModel;
use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\UserModel;
use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\UserRoleModel;
use App\Modules\Workload\Application\Services\WorkloadAccessChecker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    WorkloadAccessChecker::flushRequestCache();

    $this->superadmin = UserModel::factory()->create(['name' => 'Super Admin']);
    $role = RoleModel::firstOrCreate(['name' => 'Superadmin'], ['id' => Str::uuid(), 'scope' => 'GLOBAL']);
    UserRoleModel::create(['id' => Str::uuid(), 'user_id' => $this->superadmin->id, 'role_id' => $role->id]);
    $this->superadmin->refresh();

    $this->regularUser = UserModel::factory()->create(['name' => 'Regular Member']);
    $memberRole = RoleModel::firstOrCreate(['name' => 'Audit Regular Member'], ['id' => Str::uuid(), 'scope' => 'GLOBAL']);
    $wsViewPermId = DB::table('permissions')->where('name', 'workspaces:view')->value('id');
    if (! $wsViewPermId) {
        $wsViewPermId = Str::uuid()->toString();
        DB::table('permissions')->insert([
            'id' => $wsViewPermId,
            'name' => 'workspaces:view',
            'description' => 'View workspaces',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
    DB::table('role_permissions')->insertOrIgnore(['role_id' => $memberRole->id, 'permission_id' => $wsViewPermId]);
    UserRoleModel::create(['id' => Str::uuid(), 'user_id' => $this->regularUser->id, 'role_id' => $memberRole->id]);
});

afterEach(function () {
    WorkloadAccessChecker::flushRequestCache();
});

it('records authenticated web navigation and 403 attempts without query secrets while skipping routine API reads', function () {
    actingAs($this->regularUser)
        ->get('/workspaces?token=secret-value')
        ->assertOk();

    // Non-superadmin attempt to admin endpoint returns 403 and must be logged.
    actingAs($this->regularUser)
        ->getJson('/api/admin/access-logs')
        ->assertForbidden();

    // Routine 200 GET API read must NOT insert noise rows.
    actingAs($this->regularUser)
        ->getJson('/api/workspaces')
        ->assertOk();

    $webLog = DB::table('user_access_logs')->where('url', '/workspaces')->first();
    $forbiddenLog = DB::table('user_access_logs')->where('response_code', 403)->first();
    $routineApiLog = DB::table('user_access_logs')->where('url', '/api/workspaces')->first();

    expect($webLog)->not->toBeNull()
        ->and((int) $webLog->user_id)->toBe($this->regularUser->id)
        ->and($webLog->url)->not->toContain('secret-value')
        ->and($forbiddenLog)->not->toBeNull()
        ->and($forbiddenLog->url)->toBe('/api/admin/access-logs')
        ->and($routineApiLog)->toBeNull();
});

it('restricts access and audit log endpoints and settings page to authorized roles', function () {
    actingAs($this->regularUser)->get('/settings/audit-logs')->assertForbidden();
    actingAs($this->regularUser)->getJson('/api/admin/access-logs')->assertForbidden();
    actingAs($this->regularUser)->getJson('/api/admin/audit-logs')->assertForbidden();

    // Non-superadmin user granted explicit audit:view permission via RBAC role can access.
    $auditor = UserModel::factory()->create(['name' => 'Compliance Auditor']);
    $auditorRoleId = (string) Str::uuid();
    $auditPermId = (string) Str::uuid();

    DB::table('roles')->insert([
        'id' => $auditorRoleId,
        'name' => 'Auditor',
        'scope' => 'GLOBAL',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('permissions')->insert([
        'id' => $auditPermId,
        'name' => 'audit:view',
        'description' => 'View audit logs',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('role_permissions')->insert([
        'role_id' => $auditorRoleId,
        'permission_id' => $auditPermId,
    ]);
    UserRoleModel::create([
        'id' => Str::uuid(),
        'user_id' => $auditor->id,
        'role_id' => $auditorRoleId,
    ]);
    $auditor->refresh();

    actingAs($auditor)->get('/settings/audit-logs')->assertOk();
    actingAs($auditor)->getJson('/api/admin/access-logs')->assertOk();
    actingAs($auditor)->getJson('/api/admin/audit-logs')->assertOk();
});

it('lets superadmin filter access logs and query business audit logs', function () {
    DB::table('user_access_logs')->insert([
        [
            'user_id' => $this->regularUser->id,
            'method' => 'GET',
            'url' => '/projects',
            'route_name' => 'projects.index',
            'response_code' => 200,
            'duration_ms' => 45,
            'ip_address' => '10.10.0.5',
            'accessed_at' => now()->subMinutes(10),
        ],
        [
            'user_id' => $this->regularUser->id,
            'method' => 'POST',
            'url' => '/api/workspaces',
            'route_name' => null,
            'response_code' => 403,
            'duration_ms' => 15,
            'ip_address' => '10.10.0.9',
            'accessed_at' => now()->subMinutes(5),
        ],
    ]);

    DB::table('audit_logs')->insert([
        'id' => (string) Str::uuid(),
        'actor_id' => $this->superadmin->id,
        'auditable_type' => 'workspace',
        'auditable_id' => (string) Str::uuid(),
        'event' => 'created',
        'new_values' => json_encode(['name' => 'Bank Jatim Core']),
        'ip_address' => '10.10.0.1',
        'url' => '/api/workspaces',
        'created_at' => now(),
    ]);

    actingAs($this->superadmin)
        ->getJson('/api/admin/access-logs?status_group=forbidden&search=10.10.0.9')
        ->assertOk()
        ->assertJsonPath('data.summary.total_24h', 2)
        ->assertJsonPath('data.summary.forbidden_24h', 1)
        ->assertJsonCount(1, 'data.items')
        ->assertJsonPath('data.items.0.response_code', 403);

    actingAs($this->superadmin)
        ->getJson('/api/admin/audit-logs?search=workspace')
        ->assertOk()
        ->assertJsonCount(1, 'data.items')
        ->assertJsonPath('data.items.0.event', 'created')
        ->assertJsonPath('data.items.0.actor.name', 'Super Admin');
});
