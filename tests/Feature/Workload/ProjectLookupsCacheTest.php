<?php

use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\RoleModel;
use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\UserModel;
use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\UserRoleModel;
use App\Modules\Workload\Application\Queries\GetProjectLookupsQuery;
use App\Modules\Workload\Application\Queries\GetWorkspaceLookupsQuery;
use App\Modules\Workload\Application\Services\WorkloadAccessChecker;
use App\Modules\Workload\Infrastructure\Persistence\Eloquent\Models\ProjectModel;
use App\Modules\Workload\Infrastructure\Persistence\Eloquent\Models\WorkspaceModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    WorkloadAccessChecker::flushRequestCache();
    Cache::forget('lookups:priorities');
    Cache::forget('lookups:issue_types');
    Cache::forget('lookups:statuses');

    $this->user = UserModel::factory()->create();
    $role = RoleModel::firstOrCreate(['name' => 'Superadmin'], ['id' => Str::uuid(), 'scope' => 'GLOBAL']);
    UserRoleModel::create(['id' => Str::uuid(), 'user_id' => $this->user->id, 'role_id' => $role->id]);
    $this->user->refresh();

    DB::table('priorities')->insert([
        'id' => (string) Str::uuid(),
        'name' => 'High',
        'slug' => 'high',
        'level' => 1,
        'icon' => 'chevron-up',
        'color' => '#E67E22',
        'is_active' => true,
    ]);

    DB::table('issue_types')->insert([
        'id' => (string) Str::uuid(),
        'name' => 'Task',
        'slug' => 'task',
        'icon' => 'check',
        'color' => '#3B82F6',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    DB::table('statuses')->insert([
        'id' => (string) Str::uuid(),
        'name' => 'To Do',
        'slug' => 'todo',
        'category' => 'TODO',
        'color' => '#64748B',
    ]);

    $this->workspaceId = (string) Str::uuid();
    WorkspaceModel::query()->create([
        'id' => $this->workspaceId,
        'owner_group_id' => (string) Str::uuid(),
        'name' => 'Main Workspace',
        'status' => 'ACTIVE',
    ]);

    $this->projectId = (string) Str::uuid();
    ProjectModel::query()->create([
        'id' => $this->projectId,
        'workspace_id' => $this->workspaceId,
        'key' => 'WLMS',
        'name' => 'Workload System',
        'status' => 'ACTIVE',
    ]);
});

afterEach(function () {
    WorkloadAccessChecker::flushRequestCache();
});

it('caches lookups as plain indexed arrays and heals corrupted non-array cache entries', function () {
    // Simulate __PHP_Incomplete_Class / non-array cache entry from serializable_classes => false.
    Cache::put('lookups:priorities', (object) ['__PHP_Incomplete_Class_Name' => 'Collection'], 3600);
    Cache::put('lookups:issue_types', (object) ['__PHP_Incomplete_Class_Name' => 'Collection'], 3600);
    Cache::put('lookups:statuses', (object) ['__PHP_Incomplete_Class_Name' => 'Collection'], 3600);

    $projectLookups = app(GetProjectLookupsQuery::class)->getLookupsForProject($this->workspaceId, null, $this->projectId);
    $workspaceLookups = app(GetWorkspaceLookupsQuery::class)->execute($this->workspaceId);

    expect($projectLookups['priorities'])->toBeArray()->toHaveCount(1)
        ->and($projectLookups['priorities'][0]['slug'])->toBe('high')
        ->and(array_is_list($projectLookups['priorities']))->toBeTrue()
        ->and($workspaceLookups['priorities'])->toBeArray()->toHaveCount(1)
        ->and(array_is_list($workspaceLookups['issueTypes']))->toBeTrue()
        ->and(array_is_list($workspaceLookups['statuses']))->toBeTrue();

    // Subsequent project page visit returns valid JSON list for lookups.priorities.
    actingAs($this->user)
        ->getJson("/api/projects/{$this->projectId}/lookups")
        ->assertOk()
        ->assertJsonPath('data.priorities.0.slug', 'high');
});
