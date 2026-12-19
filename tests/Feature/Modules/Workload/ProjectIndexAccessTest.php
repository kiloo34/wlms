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

test('user with WORKSPACE-scoped role having projects:view can access /projects', function () {
    $user = UserModel::factory()->create();
    assignRoleWithPermission($user, 'projects:view', 'WORKSPACE', Str::uuid()->toString());

    $this->actingAs($user)
        ->get('/projects')
        ->assertOk();
});

test('user with PROJECT-scoped role having projects:view can access /projects', function () {
    $user = UserModel::factory()->create();
    assignRoleWithPermission($user, 'projects:view', 'PROJECT', Str::uuid()->toString());

    $this->actingAs($user)
        ->get('/projects')
        ->assertOk();
});

test('user with role lacking project or workspace permissions and no membership gets 403 on /projects', function () {
    $user = UserModel::factory()->create();
    assignRoleWithPermission($user, 'audit:view', 'GLOBAL', null);

    $this->actingAs($user)
        ->get('/projects')
        ->assertForbidden();
});
