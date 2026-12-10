<?php

declare(strict_types=1);

use App\Modules\Collaboration\Domain\Events\CommentAdded;
use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\UserModel;
use App\Modules\Notification\Infrastructure\Broadcasting\IssueCommentUpdated;
use App\Modules\Notification\Infrastructure\Broadcasting\ProjectBoardUpdated;
use App\Modules\Workload\Domain\Events\IssueAssigned;
use App\Modules\Workload\Domain\Events\IssueTransitioned;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function seedRealtimeIssueFixture(): array
{
    $ownerUnitId = (string) Str::uuid();
    $otherUnitId = (string) Str::uuid();
    $workspaceId = (string) Str::uuid();
    $projectId = (string) Str::uuid();
    $statusId = (string) Str::uuid();
    $typeId = (string) Str::uuid();
    $priorityId = (string) Str::uuid();
    $issueId = (string) Str::uuid();

    $member = UserModel::factory()->create(['name' => 'Budi Member', 'org_unit_id' => $ownerUnitId]);
    $outsider = UserModel::factory()->create(['name' => 'Outsider User', 'org_unit_id' => $otherUnitId]);

    DB::table('workspaces')->insert([
        'id' => $workspaceId,
        'owner_group_id' => $ownerUnitId,
        'name' => 'RT WS',
        'status' => 'ACTIVE',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('workspace_members')->insert([
        'workspace_id' => $workspaceId,
        'user_id' => $member->id,
        'role' => 'member',
        'daily_capacity_hours' => 8,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('projects')->insert([
        'id' => $projectId,
        'workspace_id' => $workspaceId,
        'key' => 'RT',
        'name' => 'Realtime Project',
        'status' => 'ACTIVE',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('statuses')->insert([
        'id' => $statusId,
        'name' => 'To Do',
        'slug' => 'todo-rt',
        'category' => 'TODO',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('issue_types')->insert([
        'id' => $typeId,
        'name' => 'Task',
        'slug' => 'task-rt',
        'icon' => 'check',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('priorities')->insert([
        'id' => $priorityId,
        'name' => 'High',
        'slug' => 'high-rt',
        'level' => 3,
        'color' => '#e67e22',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('issues')->insert([
        'id' => $issueId,
        'project_id' => $projectId,
        'status_id' => $statusId,
        'number' => 1,
        'title' => 'Realtime Issue',
        'issue_type_id' => $typeId,
        'priority_id' => $priorityId,
        'reporter_id' => $member->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return [$member, $outsider, $projectId, $issueId, $statusId];
}

test('realtime broadcast events implement ShouldBroadcast, ShouldDispatchAfterCommit, and carry minimal ID-only payload', function () {
    $boardEvent = new ProjectBoardUpdated('proj-1', 'issue-1', 'transitioned');
    $commentEvent = new IssueCommentUpdated('issue-1', 'comment-1');

    expect($boardEvent)->toBeInstanceOf(ShouldBroadcast::class)
        ->and($boardEvent)->toBeInstanceOf(ShouldDispatchAfterCommit::class)
        ->and($boardEvent->broadcastAs())->toBe('project.board.updated')
        ->and($boardEvent->broadcastWith())->toBe([
            'project_id' => 'proj-1',
            'issue_id' => 'issue-1',
            'change_type' => 'transitioned',
        ])
        ->and($commentEvent)->toBeInstanceOf(ShouldBroadcast::class)
        ->and($commentEvent)->toBeInstanceOf(ShouldDispatchAfterCommit::class)
        ->and($commentEvent->broadcastAs())->toBe('issue.comment.updated')
        ->and($commentEvent->broadcastWith())->toBe([
            'issue_id' => 'issue-1',
            'comment_id' => 'comment-1',
        ]);
});

test('channel authorization allows project members and denies outsiders for project, issue, and presence channels', function () {
    [$member, $outsider, $projectId, $issueId] = seedRealtimeIssueFixture();

    $channels = Broadcast::getChannels();

    $projectCallback = $channels->get('project.{projectId}');
    $issueCallback = $channels->get('issue.{issueId}');
    $presenceCallback = $channels->get('issue.presence.{issueId}');

    expect($projectCallback($member, $projectId))->toBeTrue()
        ->and($projectCallback($outsider, $projectId))->toBeFalse()
        ->and($issueCallback($member, $issueId))->toBeTrue()
        ->and($issueCallback($outsider, $issueId))->toBeFalse()
        ->and($presenceCallback($member, $issueId))->toBe([
            'id' => (int) $member->id,
            'name' => 'Budi Member',
        ])
        ->and($presenceCallback($outsider, $issueId))->toBeFalse();
});

test('domain events dispatch minimal realtime broadcasts for board and comments', function () {
    [$member, , $projectId, $issueId, $statusId] = seedRealtimeIssueFixture();

    Event::fake([ProjectBoardUpdated::class, IssueCommentUpdated::class]);

    event(new IssueTransitioned($issueId, $member->id, null, $statusId, new DateTimeImmutable));
    event(new IssueAssigned($issueId, 'RT-1', null, $member->id, new DateTimeImmutable));
    event(new CommentAdded('comment-1', $issueId, $member->id, null, 'Hello realtime', new DateTimeImmutable));

    Event::assertDispatched(ProjectBoardUpdated::class, fn (ProjectBoardUpdated $e) => $e->projectId === $projectId && $e->issueId === $issueId && $e->changeType === 'transitioned');
    Event::assertDispatched(ProjectBoardUpdated::class, fn (ProjectBoardUpdated $e) => $e->projectId === $projectId && $e->issueId === $issueId && $e->changeType === 'assigned');
    Event::assertDispatched(IssueCommentUpdated::class, fn (IssueCommentUpdated $e) => $e->issueId === $issueId && $e->commentId === 'comment-1');
});
