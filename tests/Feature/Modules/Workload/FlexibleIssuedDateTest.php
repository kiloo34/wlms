<?php

declare(strict_types=1);

use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\RoleModel;
use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\UserModel;
use App\Modules\Workload\Application\UseCases\ImportIssuesUseCase;
use App\Modules\Workload\Application\UseCases\ImportProjectsUseCase;
use App\Modules\Workload\Infrastructure\Exports\IssuesExport;
use App\Modules\Workload\Infrastructure\Persistence\Eloquent\Models\IssueModel;
use App\Modules\Workload\Infrastructure\Persistence\Eloquent\Models\ProjectModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->levelId = Str::uuid()->toString();
    DB::table('org_levels')->insert([
        'id' => $this->levelId,
        'slug' => 'group',
        'name' => 'Group',
        'depth' => 1,
        'can_own_workspace' => true,
    ]);

    $this->groupId = Str::uuid()->toString();
    DB::table('org_units')->insert([
        'id' => $this->groupId,
        'org_level_id' => $this->levelId,
        'name' => 'IT Group',
    ]);

    $this->workspaceId = Str::uuid()->toString();
    DB::table('workspaces')->insert([
        'id' => $this->workspaceId,
        'owner_group_id' => $this->groupId,
        'name' => 'Flexible Date Workspace',
        'status' => 'ACTIVE',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->workflowId = Str::uuid()->toString();
    DB::table('workflows')->insert([
        'id' => $this->workflowId,
        'name' => 'Default Workflow',
        'is_default' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->projectId = Str::uuid()->toString();
    DB::table('projects')->insert([
        'id' => $this->projectId,
        'workspace_id' => $this->workspaceId,
        'workflow_id' => $this->workflowId,
        'key' => 'FLX',
        'name' => 'Flexible Project',
        'status' => 'ACTIVE',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->issueTypeId = Str::uuid()->toString();
    DB::table('issue_types')->insert([
        'id' => $this->issueTypeId,
        'name' => 'Task',
        'slug' => 'task',
        'icon' => 'task-icon',
        'color' => '#ffffff',
        'sort_order' => 1,
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->priorityId = Str::uuid()->toString();
    DB::table('priorities')->insert([
        'id' => $this->priorityId,
        'name' => 'Medium',
        'slug' => 'medium',
        'color' => '#eab308',
        'level' => 2,
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->todoStatusId = Str::uuid()->toString();
    DB::table('statuses')->insert([
        'id' => $this->todoStatusId,
        'name' => 'To Do',
        'slug' => 'todo',
        'category' => 'TODO',
        'color' => '#94a3b8',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('workflow_transitions')->insert([
        'id' => Str::uuid()->toString(),
        'workflow_id' => $this->workflowId,
        'from_status_id' => null,
        'to_status_id' => $this->todoStatusId,
        'name' => 'Create',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->superAdminRole = RoleModel::create([
        'id' => Str::uuid()->toString(),
        'name' => 'Superadmin',
        'scope' => 'GLOBAL',
    ]);

    $this->user = UserModel::factory()->create([
        'org_unit_id' => $this->groupId,
    ]);

    DB::table('user_roles')->insert([
        'id' => Str::uuid()->toString(),
        'user_id' => $this->user->id,
        'role_id' => $this->superAdminRole->id,
    ]);
});

test('migration backfills null issued_date on issues and projects from created_at date while preserving created_at', function () {
    $legacyProjectId = Str::uuid()->toString();
    $legacyCreatedAt = '2025-03-10 14:35:00';
    DB::table('projects')->insert([
        'id' => $legacyProjectId,
        'workspace_id' => $this->workspaceId,
        'workflow_id' => $this->workflowId,
        'key' => 'LEG',
        'name' => 'Legacy Project',
        'status' => 'ACTIVE',
        'issued_date' => null,
        'created_at' => $legacyCreatedAt,
        'updated_at' => $legacyCreatedAt,
    ]);

    $legacyIssueId = Str::uuid()->toString();
    DB::table('issues')->insert([
        'id' => $legacyIssueId,
        'project_id' => $legacyProjectId,
        'status_id' => $this->todoStatusId,
        'issue_type_id' => $this->issueTypeId,
        'priority_id' => $this->priorityId,
        'number' => 1,
        'title' => 'Legacy Issue',
        'reporter_id' => (string) $this->user->id,
        'issued_date' => null,
        'created_at' => $legacyCreatedAt,
        'updated_at' => $legacyCreatedAt,
    ]);

    $migration = require base_path('database/migrations/2026_12_01_000002_add_issued_date_to_issues_and_projects_tables.php');
    $migration->up();

    $projectRow = DB::table('projects')->where('id', $legacyProjectId)->first();
    $issueRow = DB::table('issues')->where('id', $legacyIssueId)->first();

    expect($projectRow->issued_date)->toBe('2025-03-10')
        ->and((string) $projectRow->created_at)->toBe($legacyCreatedAt)
        ->and($issueRow->issued_date)->toBe('2025-03-10')
        ->and((string) $issueRow->created_at)->toBe($legacyCreatedAt);
});

test('issue defaults issued_date to today when omitted and allows backdating and post-start-date updates', function () {
    $this->actingAs($this->user);

    $defaultRes = $this->postJson('/api/issues', [
        'project_id' => $this->projectId,
        'title' => 'Default Issued Issue',
        'issue_type_id' => $this->issueTypeId,
        'priority_id' => $this->priorityId,
    ]);

    $defaultRes->assertStatus(201)
        ->assertJsonPath('data.issued_date', now()->toDateString());

    $backdated = '2024-06-15';
    $startDate = '2026-12-05';
    $dueDate = '2026-12-10';

    $backdateRes = $this->postJson('/api/issues', [
        'project_id' => $this->projectId,
        'title' => 'Backdated Issue',
        'issue_type_id' => $this->issueTypeId,
        'priority_id' => $this->priorityId,
        'issued_date' => $backdated,
        'start_date' => $startDate,
        'due_date' => $dueDate,
    ]);

    $backdateRes->assertStatus(201)
        ->assertJsonPath('data.issued_date', $backdated)
        ->assertJsonPath('data.start_date', $startDate)
        ->assertJsonPath('data.due_date', $dueDate);

    $issueId = (string) $backdateRes->json('data.id');
    $originalCreatedAt = IssueModel::query()->where('id', $issueId)->value('created_at')?->toIso8601String();

    $afterStartDate = '2026-12-20';
    $updateRes = $this->putJson("/api/issues/{$issueId}", [
        'title' => 'Updated Issued After Start',
        'issue_type_id' => $this->issueTypeId,
        'priority_id' => $this->priorityId,
        'status_id' => $this->todoStatusId,
        'issued_date' => $afterStartDate,
        'start_date' => $startDate,
        'due_date' => $dueDate,
    ]);

    $updateRes->assertStatus(200)
        ->assertJsonPath('data.issued_date', $afterStartDate)
        ->assertJsonPath('data.start_date', $startDate);

    $createdAtAfterUpdate = IssueModel::query()->where('id', $issueId)->value('created_at')?->toIso8601String();
    expect($createdAtAfterUpdate)->toBe($originalCreatedAt);
});

test('project supports default, backdated, and post-start-date issued_date across create, update, and list', function () {
    $this->actingAs($this->user);

    $createDefault = $this->postJson('/api/projects', [
        'workspace_id' => $this->workspaceId,
        'key' => 'DEF1',
        'name' => 'Default Project',
    ]);

    $createDefault->assertStatus(201)
        ->assertJsonPath('data.issued_date', now()->toDateString());

    $backdated = '2024-01-10';
    $createBackdated = $this->postJson('/api/projects', [
        'workspace_id' => $this->workspaceId,
        'key' => 'BCK1',
        'name' => 'Backdated Project',
        'issued_date' => $backdated,
        'start_date' => '2026-12-01',
        'end_date' => '2026-12-15',
    ]);

    $createBackdated->assertStatus(201)
        ->assertJsonPath('data.issued_date', $backdated);

    $projectId = (string) $createBackdated->json('data.id');
    $originalCreatedAt = ProjectModel::query()->where('id', $projectId)->value('created_at')?->toIso8601String();

    $afterStart = '2027-02-01';
    $updateRes = $this->putJson("/api/projects/{$projectId}", [
        'name' => 'Backdated Project',
        'issued_date' => $afterStart,
        'start_date' => '2026-12-01',
        'end_date' => '2026-12-15',
    ]);

    $updateRes->assertStatus(200);

    $listRes = $this->getJson("/api/workspaces/{$this->workspaceId}/projects");
    $listRes->assertStatus(200);

    $found = collect($listRes->json())->firstWhere('id', $projectId);
    expect($found)->not->toBeNull()
        ->and($found['issued_date'])->toBe($afterStart)
        ->and(ProjectModel::query()->where('id', $projectId)->value('created_at')?->toIso8601String())->toBe($originalCreatedAt);
});

test('import use cases and issues export handle issued_date properly', function () {
    $projectUseCase = new ImportProjectsUseCase;
    $projectResult = $projectUseCase->execute(collect([
        [
            'name' => 'Imported Custom Issued Project',
            'issued_date' => '2024-08-20',
            'start_date' => '2026-12-10',
        ],
        [
            'name' => 'Imported Default Issued Project',
        ],
    ]), $this->workspaceId);

    expect($projectResult['success_count'])->toBe(2);

    $customProject = ProjectModel::query()->where('name', 'Imported Custom Issued Project')->first();
    $defaultProject = ProjectModel::query()->where('name', 'Imported Default Issued Project')->first();

    expect($customProject?->issued_date?->format('Y-m-d'))->toBe('2024-08-20')
        ->and($defaultProject?->issued_date?->format('Y-m-d'))->toBe(now()->toDateString());

    $issueUseCase = new ImportIssuesUseCase;
    $issueResult = $issueUseCase->execute(collect([
        [
            'project' => 'Flexible Project',
            'title' => 'Imported Backdated Task',
            'issued_date' => '2024-05-01',
            'start_date' => '2026-12-15',
        ],
        [
            'project' => 'Flexible Project',
            'title' => 'Imported Default Issued Task',
        ],
    ]), (string) $this->user->id);

    expect($issueResult['success_count'])->toBe(2);

    $customIssue = IssueModel::query()->where('title', 'Imported Backdated Task')->first();
    $defaultIssue = IssueModel::query()->where('title', 'Imported Default Issued Task')->first();

    expect($customIssue?->issued_date?->format('Y-m-d'))->toBe('2024-05-01')
        ->and($defaultIssue?->issued_date?->format('Y-m-d'))->toBe(now()->toDateString());

    $export = new IssuesExport(IssueModel::query()->with(['project', 'type', 'priority', 'status', 'assignee', 'reporter', 'sprint'])->where('id', $customIssue->id));
    $headings = $export->headings();
    $mapped = $export->map($customIssue);

    $issuedIndex = array_search('Issued Date', $headings, true);
    expect($issuedIndex)->not->toBeFalse()
        ->and($mapped[$issuedIndex])->toBe('2024-05-01');
});
