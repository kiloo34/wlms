<?php

declare(strict_types=1);

use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\PermissionModel;
use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\RoleModel;
use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\UserModel;
use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\UserRoleModel;
use App\Modules\Workload\Application\Queries\GetDashboardDataQuery;
use App\Modules\Workload\Application\Queries\GetProjectLookupsQuery;
use App\Modules\Workload\Infrastructure\Persistence\Eloquent\Models\ProjectModel;
use App\Modules\Workload\Infrastructure\Persistence\Eloquent\Models\StatusModel;
use App\Modules\Workload\Infrastructure\Persistence\Eloquent\Models\WorkspaceModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Cache::flush();
});

it('defers recent_activities on initial /dashboard visit and resolves it on Inertia partial reload', function (): void {
    $groupId = (string) Str::uuid();
    $user = UserModel::factory()->create(['org_unit_id' => $groupId]);

    $workspace = WorkspaceModel::create([
        'id' => (string) Str::uuid(),
        'name' => 'Deferred Workspace',
        'owner_group_id' => $groupId,
        'status' => 'ACTIVE',
    ]);

    $project = ProjectModel::create([
        'id' => (string) Str::uuid(),
        'workspace_id' => $workspace->id,
        'key' => 'DEF',
        'name' => 'Deferred Project',
        'status' => 'ACTIVE',
    ]);

    $todoStatus = StatusModel::create([
        'id' => (string) Str::uuid(),
        'name' => 'To Do',
        'slug' => 'to-do-def',
        'category' => 'TODO',
    ]);

    $typeId = (string) Str::uuid();
    DB::table('issue_types')->insert([
        'id' => $typeId,
        'name' => 'Task',
        'slug' => 'task-def',
        'icon' => 'check',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $priorityId = (string) Str::uuid();
    DB::table('priorities')->insert([
        'id' => $priorityId,
        'name' => 'High',
        'slug' => 'high-def',
        'level' => 1,
        'color' => '#ef4444',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $issueId = (string) Str::uuid();
    DB::table('issues')->insert([
        'id' => $issueId,
        'project_id' => $project->id,
        'issue_type_id' => $typeId,
        'status_id' => $todoStatus->id,
        'priority_id' => $priorityId,
        'number' => 7,
        'title' => 'Deferred Activity Issue',
        'reporter_id' => $user->id,
        'assignee_id' => $user->id,
        'due_date' => now()->addDay()->toDateString(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('issue_histories')->insert([
        'id' => (string) Str::uuid(),
        'issue_id' => $issueId,
        'actor_id' => $user->id,
        'field_changed' => 'status_id',
        'old_value' => 'Backlog',
        'new_value' => $todoStatus->id,
        'created_at' => now(),
    ]);

    $initialResponse = $this->actingAs($user)->get('/dashboard');
    $initialResponse->assertOk();

    $initialResponse->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('dashboard')
        ->where('stats.active_projects', 1)
        ->where('stats.total_issues', 1)
        ->where('stats.my_open_tasks', 1)
        ->has('my_tasks', 1)
        ->where('my_tasks.0.key', 'DEF-7')
        ->missing('recent_activities')
    );

    /** @var array<string, mixed> $pagePayload */
    $pagePayload = $initialResponse->viewData('page');
    /** @var array<string, array<int, string>> $deferredProps */
    $deferredProps = $pagePayload['deferredProps'] ?? [];

    expect($deferredProps)->toHaveKey('default')
        ->and($deferredProps['default'])->toContain('recent_activities');

    $version = is_string($pagePayload['version'] ?? null) ? $pagePayload['version'] : '';

    $partialResponse = $this->actingAs($user)
        ->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => $version,
            'X-Inertia-Partial-Component' => 'dashboard',
            'X-Inertia-Partial-Data' => 'recent_activities',
        ])
        ->get('/dashboard');

    $partialResponse->assertOk()
        ->assertJsonPath('component', 'dashboard')
        ->assertJsonCount(1, 'props.recent_activities')
        ->assertJsonPath('props.recent_activities.0.action_type', 'status_id')
        ->assertJsonPath('props.recent_activities.0.old_label', 'Backlog')
        ->assertJsonPath('props.recent_activities.0.new_label', 'To Do')
        ->assertJsonPath('props.recent_activities.0.issue_title', 'Deferred Activity Issue')
        ->assertJsonPath('props.recent_activities.0.issue_number', 7);

    $query = app(GetDashboardDataQuery::class);
    expect($query->executeRecentActivities([]))->toBe([]);

    $fullData = $query->execute($user->id, $groupId);
    expect($fullData)->toHaveKeys(['stats', 'my_tasks', 'recent_activities'])
        ->and($fullData['recent_activities'])->toHaveCount(1);
});

it('caches HandleInertiaRequests permissions with flexible cache and invalidates immediately when roles or permissions change', function (): void {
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
    $role = RoleModel::create([
        'id' => (string) Str::uuid(),
        'name' => 'Analyst',
        'scope' => 'GLOBAL',
    ]);
    $viewIssues = PermissionModel::create(['name' => 'issues:view']);
    $createIssues = PermissionModel::create(['name' => 'issues:create']);

    DB::table('role_permissions')->insert([
        'role_id' => $role->id,
        'permission_id' => $viewIssues->id,
    ]);

    UserRoleModel::create([
        'id' => (string) Str::uuid(),
        'user_id' => $targetUser->id,
        'role_id' => $role->id,
        'context_type' => 'GLOBAL',
    ]);

    // 1. Prime flexible cache on first request.
    $this->actingAs($targetUser)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('auth.user.permissions', ['issues:view'])
        );

    $expectedKey = "auth:perm:v2:{$targetUser->id}:g0:u0";
    expect(Cache::has($expectedKey))->toBeTrue()
        ->and(Cache::has('illuminate:cache:flexible:created:'.$expectedKey))->toBeTrue();

    // 2. Direct DB change without version bump continues serving cached permissions.
    DB::table('role_permissions')->insert([
        'role_id' => $role->id,
        'permission_id' => $createIssues->id,
    ]);

    $this->actingAs($targetUser->fresh())
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('auth.user.permissions', ['issues:view'])
        );

    // 3. Syncing role permissions via RBAC endpoint bumps global version and invalidates immediately.
    $this->actingAs($admin)
        ->putJson("/api/rbac/roles/{$role->id}/permissions", [
            'permission_ids' => [$viewIssues->id, $createIssues->id],
        ])
        ->assertOk();

    $this->actingAs($targetUser->fresh())
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('auth.user.permissions', ['issues:view', 'issues:create'])
        );

    // 4. Revoking the user's role bumps user version and invalidates immediately.
    $this->actingAs($admin)
        ->postJson('/api/rbac/user-roles/revoke', [
            'user_id' => $targetUser->id,
            'role_id' => $role->id,
        ])
        ->assertNoContent();

    $this->actingAs($targetUser->fresh())
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('auth.user.permissions', [])
        );
});

it('caches project lookups with flexible cache and auto-heals corrupted flexible entries', function (): void {
    DB::table('priorities')->insert([
        'id' => (string) Str::uuid(),
        'name' => 'Medium',
        'slug' => 'medium',
        'level' => 2,
        'icon' => 'minus',
        'color' => '#3B82F6',
        'is_active' => true,
    ]);

    // Corrupt both value and flexible timestamp so Cache::flexible returns the corrupt value first.
    Cache::put('lookups:priorities', (object) ['__PHP_Incomplete_Class_Name' => 'Collection'], 3600);
    Cache::put('illuminate:cache:flexible:created:lookups:priorities', now()->getTimestamp(), 3600);

    $priorities = GetProjectLookupsQuery::cachedPriorities();

    expect($priorities)->toBeArray()->toHaveCount(1)
        ->and($priorities[0]['slug'])->toBe('medium')
        ->and(Cache::get('lookups:priorities'))->toBeArray()->toHaveCount(1)
        ->and(Cache::has('illuminate:cache:flexible:created:lookups:priorities'))->toBeTrue();
});
