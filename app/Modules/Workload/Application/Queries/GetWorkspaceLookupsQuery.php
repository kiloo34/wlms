<?php

declare(strict_types=1);

namespace App\Modules\Workload\Application\Queries;

use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\UserModel;
use App\Modules\Workload\Infrastructure\Config\WorkloadSettings;
use App\Modules\Workload\Infrastructure\Persistence\Eloquent\Models\IssueTypeModel;
use App\Modules\Workload\Infrastructure\Persistence\Eloquent\Models\PriorityModel;
use App\Modules\Workload\Infrastructure\Persistence\Eloquent\Models\ProjectModel;
use App\Modules\Workload\Infrastructure\Persistence\Eloquent\Models\StatusModel;
use Illuminate\Support\Facades\Cache;

final class GetWorkspaceLookupsQuery
{
    /**
     * @return array<string, mixed>
     */
    public function execute(string $workspaceId): array
    {
        $projects = ProjectModel::select('id', 'name', 'key')
            ->where('workspace_id', $workspaceId)
            ->get();

        $issueTypes = Cache::remember(
            'lookups:issue_types',
            3600,
            static fn () => IssueTypeModel::select('id', 'name', 'slug', 'icon', 'color')->get()
        );
        $priorities = Cache::remember(
            'lookups:priorities',
            3600,
            static fn () => PriorityModel::select('id', 'name', 'slug', 'level', 'icon', 'color')
                ->where('is_active', true)
                ->orderBy('level')
                ->get()
        );
        $statuses = Cache::remember(
            'lookups:statuses',
            3600,
            static fn () => StatusModel::select('id', 'name', 'category', 'slug', 'color')->get()
        );

        $users = UserModel::select('users.id', 'users.name')
            ->join('workspace_members', 'users.id', '=', 'workspace_members.user_id')
            ->where('workspace_members.workspace_id', $workspaceId)
            ->where('users.status', 'ACTIVE')
            ->distinct()
            ->get();

        return [
            'projects' => $projects,
            'issueTypes' => $issueTypes,
            'priorities' => $priorities,
            'statuses' => $statuses,
            'users' => $users,
            'settings' => [
                ...WorkloadSettings::all(),
                'enable_sprints' => WorkloadSettings::isSprintsEnabled($workspaceId),
            ],
        ];
    }
}
