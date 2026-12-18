<?php

use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\RoleModel;
use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\UserModel;
use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\UserRoleModel;
use App\Modules\Workload\Application\Services\WorkloadAccessChecker;
use App\Shared\Infrastructure\Exports\TabularReportExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    WorkloadAccessChecker::flushRequestCache();

    $this->regularUser = UserModel::factory()->create(['name' => 'Regular User']);
    $this->reporter = grantPermissionRole('Report Exporter', 'reports:export');
    $this->auditor = grantPermissionRole('Audit Exporter', 'audit:export');
});

afterEach(function () {
    WorkloadAccessChecker::flushRequestCache();
});

function grantPermissionRole(string $roleName, string $permissionName): UserModel
{
    $user = UserModel::factory()->create(['name' => $roleName.' User']);
    $role = RoleModel::query()->create([
        'name' => $roleName,
        'scope' => 'GLOBAL',
    ]);
    $permId = (string) Str::uuid();

    DB::table('permissions')->insert([
        'id' => $permId,
        'name' => $permissionName,
        'description' => $permissionName,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('role_permissions')->insert([
        'role_id' => $role->id,
        'permission_id' => $permId,
    ]);

    UserRoleModel::query()->create([
        'id' => Str::uuid(),
        'user_id' => $user->id,
        'role_id' => $role->id,
    ]);

    return $user->fresh();
}

it('enforces RBAC on report and audit export endpoints', function () {
    actingAs($this->regularUser)->get('/api/reports/projects/export')->assertForbidden();
    actingAs($this->regularUser)->get('/api/reports/sla-aging/export')->assertForbidden();
    actingAs($this->regularUser)->get('/api/admin/access-logs/export')->assertForbidden();
    actingAs($this->regularUser)->get('/api/admin/audit-logs/export')->assertForbidden();

    $projectsCsv = actingAs($this->reporter)
        ->get('/api/reports/projects/export?format=csv')
        ->assertOk();
    expect((string) $projectsCsv->headers->get('content-disposition'))->toContain('.csv');

    actingAs($this->reporter)
        ->get('/api/reports/sla-aging/export?format=xlsx')
        ->assertOk();

    actingAs($this->reporter)->get('/api/admin/access-logs/export')->assertForbidden();
    actingAs($this->reporter)->get('/api/admin/audit-logs/export')->assertForbidden();

    $accessCsv = actingAs($this->auditor)
        ->get('/api/admin/access-logs/export?format=csv')
        ->assertOk();
    expect((string) $accessCsv->headers->get('content-disposition'))->toContain('.csv');

    actingAs($this->auditor)
        ->get('/api/admin/audit-logs/export?format=xlsx')
        ->assertOk();

    actingAs($this->auditor)->get('/api/reports/projects/export')->assertForbidden();
    actingAs($this->auditor)->get('/api/reports/sla-aging/export')->assertForbidden();
});

it('throttles export endpoints after 6 requests per minute', function () {
    for ($i = 0; $i < 6; $i++) {
        actingAs($this->reporter)
            ->get('/api/reports/projects/export?format=csv')
            ->assertOk();
    }

    actingAs($this->reporter)
        ->get('/api/reports/projects/export?format=csv')
        ->assertStatus(429);
});

it('sanitizes formula injection strings while preserving numeric values', function () {
    $export = new TabularReportExport(
        ['Title', 'Remaining'],
        [
            ['=CMD|calc', -4],
            ['+SUM(A1:A2)', 10],
            ['Normal title', 0],
        ],
    );

    expect($export->array())->toBe([
        ["'=CMD|calc", -4],
        ["'+SUM(A1:A2)", 10],
        ['Normal title', 0],
    ]);
});
