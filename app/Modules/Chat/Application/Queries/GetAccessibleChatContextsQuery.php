<?php

declare(strict_types=1);

namespace App\Modules\Chat\Application\Queries;

use App\Modules\Workload\Application\Services\WorkloadAccessChecker;
use Illuminate\Support\Facades\DB;

final class GetAccessibleChatContextsQuery
{
    /**
     * @return array{
     *   workspaces: array<int, array{id: string, name: string}>,
     *   projects: array<int, array{id: string, key: string, name: string, workspace_id: string}>
     * }
     */
    public function execute(int $userId): array
    {
        $workspaces = DB::table('workspaces')
            ->whereNull('deleted_at')
            ->where('status', 'ACTIVE')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->filter(fn (object $ws): bool => WorkloadAccessChecker::canViewWorkspace($userId, (string) $ws->id))
            ->map(fn (object $ws): array => [
                'id' => (string) $ws->id,
                'name' => (string) $ws->name,
            ])
            ->values()
            ->all();

        $projects = DB::table('projects')
            ->whereNull('deleted_at')
            ->where('status', 'ACTIVE')
            ->orderBy('name')
            ->get(['id', 'key', 'name', 'workspace_id', 'lead_id'])
            ->filter(fn (object $project): bool => WorkloadAccessChecker::canViewProject(
                $userId,
                (string) $project->id,
                (string) $project->workspace_id,
                $project->lead_id,
            ))
            ->map(fn (object $project): array => [
                'id' => (string) $project->id,
                'key' => (string) $project->key,
                'name' => (string) $project->name,
                'workspace_id' => (string) $project->workspace_id,
            ])
            ->values()
            ->all();

        return [
            'workspaces' => $workspaces,
            'projects' => $projects,
        ];
    }
}
