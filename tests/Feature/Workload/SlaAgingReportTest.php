<?php

use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\RoleModel;
use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\UserModel;
use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\UserRoleModel;
use App\Modules\Workload\Application\Queries\GetSlaAgingReportQuery;
use App\Modules\Workload\Application\Services\WorkloadAccessChecker;
use App\Modules\Workload\Infrastructure\Persistence\Eloquent\Models\ProjectModel;
use App\Modules\Workload\Infrastructure\Persistence\Eloquent\Models\WorkspaceModel;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;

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

    $this->highPriorityId = (string) Str::uuid();
    DB::table('priorities')->insert([
        ['id' => $this->highPriorityId, 'name' => 'High', 'slug' => 'high', 'level' => 1, 'icon' => 'up', 'color' => '#EF4444', 'is_active' => true],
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
        'workflow_id' => $this->workflowId,
        'key' => 'WLMS',
        'name' => 'Workload System',
        'status' => 'ACTIVE',
    ]);
});

afterEach(function () {
    WorkloadAccessChecker::flushRequestCache();
});

it('calculates aging from status history and fallback created_at while excluding DONE issues', function () {
    $today = CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Jakarta');

    // Breached issue: transitioned to In Progress 4 days ago, due 2 days ago
    $breachedId = (string) Str::uuid();
    // At-risk issue: no status history, created 10 days ago (stale >= 7), due in 2 days
    $atRiskId = (string) Str::uuid();
    // Done issue: must be excluded
    $doneIssueId = (string) Str::uuid();

    DB::table('issues')->insert([
        [
            'id' => $breachedId,
            'project_id' => $this->projectId,
            'status_id' => $this->inProgressId,
            'number' => 1,
            'title' => 'Overdue API task',
            'issue_type_id' => $this->taskId,
            'priority_id' => $this->highPriorityId,
            'reporter_id' => $this->user->id,
            'assignee_id' => $this->user->id,
            'due_date' => '2026-12-08',
            'created_at' => '2026-11-20 08:00:00',
            'updated_at' => '2026-12-06 08:00:00',
        ],
        [
            'id' => $atRiskId,
            'project_id' => $this->projectId,
            'status_id' => $this->todoId,
            'number' => 2,
            'title' => 'Stale risk task',
            'issue_type_id' => $this->taskId,
            'priority_id' => $this->highPriorityId,
            'reporter_id' => $this->user->id,
            'assignee_id' => null,
            'due_date' => '2026-12-12',
            'created_at' => '2026-11-30 08:00:00',
            'updated_at' => '2026-11-30 08:00:00',
        ],
        [
            'id' => $doneIssueId,
            'project_id' => $this->projectId,
            'status_id' => $this->doneId,
            'number' => 3,
            'title' => 'Finished task',
            'issue_type_id' => $this->taskId,
            'priority_id' => $this->highPriorityId,
            'reporter_id' => $this->user->id,
            'assignee_id' => $this->user->id,
            'due_date' => '2026-12-01',
            'created_at' => '2026-11-01 08:00:00',
            'updated_at' => '2026-12-01 08:00:00',
        ],
    ]);

    DB::table('issue_histories')->insert([
        [
            'id' => (string) Str::uuid(),
            'issue_id' => $breachedId,
            'actor_id' => $this->user->id,
            'field_changed' => 'status_id',
            'old_value' => $this->todoId,
            'new_value' => $this->inProgressId,
            'created_at' => '2026-12-06 10:00:00',
        ],
    ]);

    $report = app(GetSlaAgingReportQuery::class)->execute(
        userId: $this->user->id,
        staleDays: 7,
        now: $today,
    );

    expect($report['summary']['total_open'])->toBe(2)
        ->and($report['summary']['breached_count'])->toBe(1)
        ->and($report['summary']['at_risk_count'])->toBe(1)
        ->and($report['summary']['stale_count'])->toBe(1)
        ->and($report['summary']['avg_days_in_status'])->toBe(7.0)
        ->and($report['summary']['max_days_in_status'])->toBe(10);

    // Sorted by urgency: breached item first
    expect($report['items'][0]['key'])->toBe('WLMS-1')
        ->and($report['items'][0]['days_in_status'])->toBe(4)
        ->and($report['items'][0]['days_overdue'])->toBe(2)
        ->and($report['items'][0]['is_breached'])->toBeTrue()
        ->and($report['items'][1]['key'])->toBe('WLMS-2')
        ->and($report['items'][1]['days_in_status'])->toBe(10)
        ->and($report['items'][1]['is_at_risk'])->toBeTrue()
        ->and($report['items'][1]['is_stale'])->toBeTrue();
});

it('scopes sla aging report by workspace access and validates parameters', function () {
    DB::table('issues')->insert([
        'id' => (string) Str::uuid(),
        'project_id' => $this->projectId,
        'status_id' => $this->todoId,
        'number' => 1,
        'title' => 'Private issue',
        'issue_type_id' => $this->taskId,
        'priority_id' => $this->highPriorityId,
        'reporter_id' => $this->user->id,
        'created_at' => now()->subDays(5),
        'updated_at' => now()->subDays(5),
    ]);

    $outsider = UserModel::factory()->create();

    // Tanpa permission reports:view, outsider langsung ditolak 403
    actingAs($outsider)
        ->getJson('/api/reports/sla-aging')
        ->assertForbidden();

    // Dengan permission reports:view tapi bukan anggota workspace, data tetap kosong
    $reportRoleId = (string) Str::uuid();
    $reportPermId = DB::table('permissions')->where('name', 'reports:view')->value('id') ?? (string) Str::uuid();
    DB::table('permissions')->insertOrIgnore([
        'id' => $reportPermId,
        'name' => 'reports:view',
        'description' => 'View reports',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('roles')->insert(['id' => $reportRoleId, 'name' => 'SLA Viewer Test', 'scope' => 'GLOBAL', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('role_permissions')->insert(['role_id' => $reportRoleId, 'permission_id' => $reportPermId]);
    DB::table('user_roles')->insert(['id' => (string) Str::uuid(), 'user_id' => $outsider->id, 'role_id' => $reportRoleId, 'context_type' => 'GLOBAL', 'created_at' => now(), 'updated_at' => now()]);
    $outsider->refresh();

    actingAs($outsider)
        ->getJson('/api/reports/sla-aging')
        ->assertOk()
        ->assertJsonPath('data.summary.total_open', 0)
        ->assertJsonCount(0, 'data.items');

    actingAs($this->user)
        ->getJson('/api/reports/sla-aging?workspace_id='.$this->workspaceId.'&stale_days=3')
        ->assertOk()
        ->assertJsonPath('data.summary.total_open', 1)
        ->assertJsonPath('data.summary.stale_count', 1);

    actingAs($this->user)
        ->getJson('/api/reports/sla-aging?stale_days=0')
        ->assertStatus(422);
});
