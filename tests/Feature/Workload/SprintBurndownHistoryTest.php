<?php

use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\RoleModel;
use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\UserModel;
use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\UserRoleModel;
use App\Modules\Workload\Application\Services\WorkloadAccessChecker;
use App\Modules\Workload\Infrastructure\Persistence\Eloquent\Models\ProjectModel;
use App\Modules\Workload\Infrastructure\Persistence\Eloquent\Models\WorkspaceModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\travelBack;
use function Pest\Laravel\travelTo;

uses(RefreshDatabase::class);

beforeEach(function () {
    WorkloadAccessChecker::flushRequestCache();

    $this->user = UserModel::factory()->create();
    $role = RoleModel::firstOrCreate(['name' => 'Superadmin'], ['id' => Str::uuid(), 'scope' => 'GLOBAL']);
    UserRoleModel::create(['id' => Str::uuid(), 'user_id' => $this->user->id, 'role_id' => $role->id]);
    $this->user->refresh();

    $this->todoId = (string) Str::uuid();
    $this->inProgressId = (string) Str::uuid();
    $this->doneId = (string) Str::uuid();

    DB::table('statuses')->insert([
        ['id' => $this->todoId, 'name' => 'To Do', 'slug' => 'todo', 'category' => 'TODO', 'color' => '#E2E8F0'],
        ['id' => $this->inProgressId, 'name' => 'In Progress', 'slug' => 'in-progress', 'category' => 'IN_PROGRESS', 'color' => '#3B82F6'],
        ['id' => $this->doneId, 'name' => 'Done', 'slug' => 'done', 'category' => 'DONE', 'color' => '#10B981'],
    ]);

    $this->workflowId = (string) Str::uuid();
    DB::table('workflows')->insert([
        'id' => $this->workflowId,
        'name' => 'Default',
        'description' => 'Desc',
        'is_default' => true,
    ]);

    $this->taskId = (string) Str::uuid();
    DB::table('issue_types')->insert([
        ['id' => $this->taskId, 'name' => 'Task', 'slug' => 'task', 'icon' => 'check', 'color' => '#000', 'sort_order' => 1, 'is_active' => true],
    ]);

    $this->priorityId = (string) Str::uuid();
    DB::table('priorities')->insert([
        ['id' => $this->priorityId, 'name' => 'Medium', 'slug' => 'medium', 'level' => 2, 'icon' => 'minus', 'color' => '#F59E0B', 'is_active' => true],
    ]);

    $this->workspaceId = (string) Str::uuid();
    WorkspaceModel::query()->create([
        'id' => $this->workspaceId,
        'owner_group_id' => (string) Str::uuid(),
        'name' => 'Analytics WS',
        'status' => 'ACTIVE',
    ]);

    $this->projectId = (string) Str::uuid();
    ProjectModel::query()->create([
        'id' => $this->projectId,
        'workspace_id' => $this->workspaceId,
        'workflow_id' => $this->workflowId,
        'key' => 'VEL',
        'name' => 'Velocity Project',
        'status' => 'ACTIVE',
    ]);
});

afterEach(function () {
    travelBack();
    WorkloadAccessChecker::flushRequestCache();
});

it('computes sprint burndown from actual DONE transition history instead of linear interpolation', function () {
    travelTo('2026-12-10 12:00:00');

    // Day 0 = Dec 7, Day 1 = Dec 8, Day 2 = Dec 9, Day 3 = Dec 10, Day 4 = Dec 11
    $sprintId = (string) Str::uuid();
    DB::table('sprints')->insert([
        'id' => $sprintId,
        'project_id' => $this->projectId,
        'name' => 'Sprint 10',
        'state' => 'ACTIVE',
        'start_date' => '2026-12-07 00:00:00',
        'end_date' => '2026-12-11 00:00:00',
        'committed_points' => 8,
        'completed_points' => 8,
        'created_at' => '2026-12-07 00:00:00',
        'updated_at' => '2026-12-10 12:00:00',
    ]);

    $issue1 = (string) Str::uuid();
    $issue2 = (string) Str::uuid();

    // Both issues share updated_at on Day 3 (Dec 10), but Issue 1 finished on Day 1 (Dec 8)
    DB::table('issues')->insert([
        [
            'id' => $issue1,
            'project_id' => $this->projectId,
            'sprint_id' => $sprintId,
            'status_id' => $this->doneId,
            'number' => 1,
            'title' => 'Feature A',
            'issue_type_id' => $this->taskId,
            'priority_id' => $this->priorityId,
            'reporter_id' => $this->user->id,
            'story_points' => 5,
            'created_at' => '2026-12-07 08:00:00',
            'updated_at' => '2026-12-10 11:00:00',
        ],
        [
            'id' => $issue2,
            'project_id' => $this->projectId,
            'sprint_id' => $sprintId,
            'status_id' => $this->doneId,
            'number' => 2,
            'title' => 'Feature B',
            'issue_type_id' => $this->taskId,
            'priority_id' => $this->priorityId,
            'reporter_id' => $this->user->id,
            'story_points' => 3,
            'created_at' => '2026-12-07 08:00:00',
            'updated_at' => '2026-12-10 11:00:00',
        ],
    ]);

    DB::table('issue_histories')->insert([
        [
            'id' => (string) Str::uuid(),
            'issue_id' => $issue1,
            'actor_id' => $this->user->id,
            'field_changed' => 'status_id',
            'old_value' => $this->todoId,
            'new_value' => $this->doneId,
            'created_at' => '2026-12-08 16:00:00', // Day 1
        ],
        [
            'id' => (string) Str::uuid(),
            'issue_id' => $issue2,
            'actor_id' => $this->user->id,
            'field_changed' => 'status_id',
            'old_value' => $this->inProgressId,
            'new_value' => $this->doneId,
            'created_at' => '2026-12-10 10:00:00', // Day 3
        ],
    ]);

    $response = actingAs($this->user)
        ->getJson("/api/projects/{$this->projectId}/analytics?sprint_id={$sprintId}")
        ->assertOk();

    $burndown = $response->json('sprint_metrics.burndown');

    expect($burndown)->toHaveCount(5)
        ->and($burndown[0]['actual_points'])->toEqual(8.0) // Day 0: 8 remaining
        ->and($burndown[1]['actual_points'])->toEqual(3.0) // Day 1: -5 done => 3 remaining
        ->and($burndown[2]['actual_points'])->toEqual(3.0) // Day 2: unchanged => 3 remaining
        ->and($burndown[3]['actual_points'])->toEqual(0.0) // Day 3: -3 done => 0 remaining
        ->and($burndown[4]['actual_points'])->toBeNull();  // Day 4: future day
});

it('uses DONE transition timestamp for lead time and computes average velocity and commitment accuracy', function () {
    travelTo('2026-12-10 12:00:00');

    $sprint1 = (string) Str::uuid();
    $sprint2 = (string) Str::uuid();
    DB::table('sprints')->insert([
        [
            'id' => $sprint1,
            'project_id' => $this->projectId,
            'name' => 'Sprint 1',
            'state' => 'CLOSED',
            'start_date' => '2026-11-20 00:00:00',
            'end_date' => '2026-11-30 00:00:00',
            'committed_points' => 20,
            'completed_points' => 15,
            'created_at' => '2026-11-20 00:00:00',
            'updated_at' => '2026-11-30 00:00:00',
        ],
        [
            'id' => $sprint2,
            'project_id' => $this->projectId,
            'name' => 'Sprint 2',
            'state' => 'ACTIVE',
            'start_date' => '2026-12-01 00:00:00',
            'end_date' => '2026-12-14 00:00:00',
            'committed_points' => 20,
            'completed_points' => 25,
            'created_at' => '2026-12-01 00:00:00',
            'updated_at' => '2026-12-10 00:00:00',
        ],
    ]);

    // Created Dec 1, DONE on Dec 3 (lead time = 2.0 days), even though updated_at was touched on Dec 10
    $issueId = (string) Str::uuid();
    DB::table('issues')->insert([
        'id' => $issueId,
        'project_id' => $this->projectId,
        'sprint_id' => $sprint2,
        'status_id' => $this->doneId,
        'number' => 1,
        'title' => 'Edited after done',
        'issue_type_id' => $this->taskId,
        'priority_id' => $this->priorityId,
        'reporter_id' => $this->user->id,
        'story_points' => 5,
        'created_at' => '2026-12-01 09:00:00',
        'updated_at' => '2026-12-10 09:00:00',
    ]);

    DB::table('issue_histories')->insert([
        'id' => (string) Str::uuid(),
        'issue_id' => $issueId,
        'actor_id' => $this->user->id,
        'field_changed' => 'status_id',
        'old_value' => $this->inProgressId,
        'new_value' => $this->doneId,
        'created_at' => '2026-12-03 09:00:00',
    ]);

    $response = actingAs($this->user)
        ->getJson("/api/projects/{$this->projectId}/analytics")
        ->assertOk();

    expect($response->json('lead_time.average_days'))->toEqual(2.0)
        ->and($response->json('sprint_metrics.average_velocity'))->toEqual(20.0)
        ->and($response->json('sprint_metrics.commitment_accuracy'))->toEqual(100.0);
});
