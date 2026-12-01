<?php

declare(strict_types=1);

use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\PermissionModel;
use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\RoleModel;
use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\UserModel;
use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\UserRoleModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

test('imports rate limiter returns 429 on 4th request within a minute', function () {
    Bus::fake();
    Storage::fake('local');

    $admin = UserModel::factory()->create();
    $adminRole = RoleModel::firstOrCreate(
        ['name' => 'Superadmin'],
        ['id' => (string) Str::uuid(), 'scope' => 'GLOBAL']
    );
    UserRoleModel::create([
        'id' => (string) Str::uuid(),
        'user_id' => $admin->id,
        'role_id' => $adminRole->id,
    ]);

    RateLimiter::clear('imports');

    for ($i = 0; $i < 3; $i++) {
        $this->actingAs($admin)->post('/admin/import-workload', [
            'type' => 'issues',
            'file' => UploadedFile::fake()->create("batch{$i}.csv", 10, 'text/csv'),
        ])->assertRedirect();
    }

    $this->actingAs($admin)->post('/admin/import-workload', [
        'type' => 'issues',
        'file' => UploadedFile::fake()->create('batch3.csv', 10, 'text/csv'),
    ])->assertStatus(429);
});

test('revoking a role immediately invalidates cached permissions in HandleInertiaRequests', function () {
    $admin = UserModel::factory()->create(['email' => 'superadmin@wlms.com']);
    $adminRole = RoleModel::firstOrCreate(
        ['name' => 'Superadmin'],
        ['id' => (string) Str::uuid(), 'scope' => 'GLOBAL']
    );
    UserRoleModel::create([
        'id' => (string) Str::uuid(),
        'user_id' => $admin->id,
        'role_id' => $adminRole->id,
    ]);

    $targetUser = UserModel::factory()->create();
    $role = RoleModel::create(['id' => (string) Str::uuid(), 'name' => 'Viewer', 'scope' => 'GLOBAL']);
    $perm = PermissionModel::create(['id' => (string) Str::uuid(), 'name' => 'issues:view', 'module' => 'workload']);
    DB::table('role_permissions')->insert(['role_id' => $role->id, 'permission_id' => $perm->id]);
    UserRoleModel::create([
        'id' => (string) Str::uuid(),
        'user_id' => $targetUser->id,
        'role_id' => $role->id,
        'context_type' => 'GLOBAL',
    ]);

    // 1. Prime Inertia permission cache for targetUser
    $this->actingAs($targetUser)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('auth.user.permissions', ['issues:view']));

    // 2. Superadmin revokes the role via RBAC endpoint
    $this->actingAs($admin)
        ->postJson('/api/rbac/user-roles/revoke', [
            'user_id' => $targetUser->id,
            'role_id' => $role->id,
        ])
        ->assertStatus(204);

    // 3. Next request for targetUser must immediately reflect revoked permission
    $this->actingAs($targetUser->fresh())
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('auth.user.permissions', []));
});

test('deleting a role immediately invalidates cached permissions for users who held it', function () {
    $admin = UserModel::factory()->create(['email' => 'superadmin@wlms.com']);
    $adminRole = RoleModel::firstOrCreate(
        ['name' => 'Superadmin'],
        ['id' => (string) Str::uuid(), 'scope' => 'GLOBAL']
    );
    UserRoleModel::create([
        'id' => (string) Str::uuid(),
        'user_id' => $admin->id,
        'role_id' => $adminRole->id,
    ]);

    $targetUser = UserModel::factory()->create();
    $role = RoleModel::create(['id' => (string) Str::uuid(), 'name' => 'TempRole', 'scope' => 'GLOBAL']);
    $perm = PermissionModel::create(['id' => (string) Str::uuid(), 'name' => 'projects:view', 'module' => 'workload']);
    DB::table('role_permissions')->insert(['role_id' => $role->id, 'permission_id' => $perm->id]);
    UserRoleModel::create([
        'id' => (string) Str::uuid(),
        'user_id' => $targetUser->id,
        'role_id' => $role->id,
        'context_type' => 'GLOBAL',
    ]);

    $this->actingAs($targetUser)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('auth.user.permissions', ['projects:view']));

    $this->actingAs($admin)
        ->deleteJson("/api/rbac/roles/{$role->id}")
        ->assertStatus(204);

    $this->actingAs($targetUser->fresh())
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('auth.user.permissions', []));
});
