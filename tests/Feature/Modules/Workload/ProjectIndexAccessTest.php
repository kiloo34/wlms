<?php

use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\RoleModel;
use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function assignRoleWithPermission(UserModel $user, string $permissionName, ?string $contextType = null, ?string $contextId = null): void
{
    $permId = DB::table('permissions')->where('name', $permissionName)->value('id');
    if (! $permId) {
        $permId = Str::uuid()->toString();
        DB::table('permissions')->insert([
            'id' => $permId,
            'name' => $permissionName,
            'description' => $permissionName,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    $role = RoleModel::create([
        'id' => Str::uuid()->toString(),
        'name' => 'Role-'.Str::random(6),
        'scope' => $contextType ?? 'GLOBAL',
    ]);

    DB::table('role_permissions')->insert([
        'role_id' => $role->id,
        'permission_id' => $permId,
    ]);

    DB::table('user_roles')->insert([
        'id' => Str::uuid()->toString(),
        'user_id' => $user->id,
        'role_id' => $role->id,
        'context_type' => $contextType,
        'context_id' => $contextId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

test('user with WORKSPACE-scoped role having projects:view can access /projects and /workspaces', function () {
    $user = UserModel::factory()->create();
    $wsId = Str::uuid()->toString();
    assignRoleWithPermission($user, 'projects:view', 'WORKSPACE', $wsId);

    $this->actingAs($user)->get('/projects')->assertOk();
    $this->actingAs($user)->get('/workspaces')->assertOk();
});

test('Inertia shares WORKSPACE-scoped projects:create inside scoped_permissions without leaking globally', function () {
    $user = UserModel::factory()->create();
    $wsId = Str::uuid()->toString();
    assignRoleWithPermission($user, 'projects:create', 'WORKSPACE', $wsId);

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('auth.user.permissions', [])
            ->where("auth.user.scoped_permissions.WORKSPACE:{$wsId}", ['projects:create'])
        );
});

test('user with PROJECT-scoped role having projects:view can access /projects', function () {
    $user = UserModel::factory()->create();
    assignRoleWithPermission($user, 'projects:view', 'PROJECT', Str::uuid()->toString());

    $this->actingAs($user)->get('/projects')->assertOk();
});

test('user without any role or permissions is blocked from protected routes but can still access /chat', function () {
    $user = UserModel::factory()->create();

    $this->actingAs($user)->get('/projects')->assertForbidden();
    $this->actingAs($user)->get('/workspaces')->assertForbidden();
    $this->actingAs($user)->get('/reports/projects')->assertForbidden();
    $this->actingAs($user)->getJson('/api/reports/projects')->assertForbidden();
    $this->actingAs($user)->getJson('/api/reports/sla-aging')->assertForbidden();
    $this->actingAs($user)->get('/dashboards')->assertForbidden();

    // Chat tetap terbuka untuk semua user login
    $this->actingAs($user)->get('/chat')->assertOk();
});

test('user with reports:view and dashboards:view can access report and dashboard catalog routes', function () {
    $user = UserModel::factory()->create();
    assignRoleWithPermission($user, 'reports:view', 'GLOBAL', null);
    assignRoleWithPermission($user, 'dashboards:view', 'GLOBAL', null);

    $this->actingAs($user)->get('/reports/projects')->assertOk();
    $this->actingAs($user)->getJson('/api/reports/projects')->assertOk();
    $this->actingAs($user)->getJson('/api/reports/sla-aging')->assertOk();
    $this->actingAs($user)->get('/dashboards')->assertOk();
});
