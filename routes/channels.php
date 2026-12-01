<?php

use App\Modules\Workload\Application\Services\WorkloadAccessChecker;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast Channels
|--------------------------------------------------------------------------
|
| Here you may register all of the event broadcasting channels that your
| application supports. The given channel authorization callbacks are
| used to check if an authenticated user can listen to the channel.
*/

Broadcast::channel('user.{userId}', function ($user, int $userId) {
    return (int) $user->id === $userId;
});

Broadcast::channel('project.{projectId}', function ($user, string $projectId) {
    return WorkloadAccessChecker::canViewProject($user->id, $projectId);
});

Broadcast::channel('issue.{issueId}', function ($user, string $issueId) {
    return WorkloadAccessChecker::canViewIssue($user->id, $issueId);
});

Broadcast::channel('issue.presence.{issueId}', function ($user, string $issueId) {
    if (! WorkloadAccessChecker::canViewIssue($user->id, $issueId)) {
        return false;
    }

    return [
        'id' => (int) $user->id,
        'name' => (string) $user->name,
    ];
});
