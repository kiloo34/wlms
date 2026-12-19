<?php

declare(strict_types=1);

namespace App\Modules\Workload\Application\Queries;

use App\Modules\Workload\Infrastructure\Persistence\Eloquent\Models\IssueModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class GetDashboardDataQuery
{
    /**
     * @return array{accessible_project_ids: array<int, string>, active_projects: int}
     */
    public function accessibleProjectIds(int|string $userId, ?string $orgUnitId = null): array
    {
        $projects = AccessibleProjectsQuery::for($userId, $orgUnitId)
            ->get(['projects.id', 'projects.status']);

        /** @var array<int, string> $accessibleProjectIds */
        $accessibleProjectIds = $projects->pluck('id')->map(fn ($id): string => (string) $id)->values()->all();
        $activeProjects = $projects->where('status', 'ACTIVE')->count();

        return [
            'accessible_project_ids' => $accessibleProjectIds,
            'active_projects' => $activeProjects,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function execute(int|string $userId, ?string $orgUnitId = null): array
    {
        [
            'accessible_project_ids' => $accessibleProjectIds,
            'active_projects' => $activeProjects,
        ] = $this->accessibleProjectIds($userId, $orgUnitId);

        return [
            ...$this->executeCore($userId, $accessibleProjectIds, $activeProjects),
            'recent_activities' => $this->executeRecentActivities($accessibleProjectIds),
        ];
    }

    /**
     * @param  array<int, string>  $accessibleProjectIds
     * @return array{
     *     stats: array{
     *         active_projects: int,
     *         total_issues: int,
     *         completed_issues: int,
     *         completion_rate: int,
     *         my_open_tasks: int,
     *         overdue_tasks: int,
     *     },
     *     my_tasks: array<int, array<string, mixed>>,
     * }
     */
    public function executeCore(int|string $userId, array $accessibleProjectIds, int $activeProjects): array
    {
        $issueStats = $accessibleProjectIds === [] ? null : DB::table('issues')
            ->leftJoin('statuses', 'issues.status_id', '=', 'statuses.id')
            ->whereIn('issues.project_id', $accessibleProjectIds)
            ->whereNull('issues.deleted_at')
            ->selectRaw("
                COUNT(*) as total_issues,
                COALESCE(SUM(CASE WHEN statuses.category = 'DONE' THEN 1 ELSE 0 END), 0) as completed_issues,
                COALESCE(SUM(CASE WHEN issues.assignee_id = ? AND statuses.category IS NOT NULL AND statuses.category != 'DONE' THEN 1 ELSE 0 END), 0) as my_open_tasks,
                COALESCE(SUM(CASE WHEN issues.assignee_id = ? AND issues.due_date IS NOT NULL AND issues.due_date < ? AND statuses.category IS NOT NULL AND statuses.category != 'DONE' THEN 1 ELSE 0 END), 0) as overdue_tasks
            ", [$userId, $userId, now()->toDateString()])
            ->first();

        $totalIssues = (int) ($issueStats->total_issues ?? 0);
        $completedIssues = (int) ($issueStats->completed_issues ?? 0);
        $completionRate = $totalIssues > 0 ? (int) round(($completedIssues / $totalIssues) * 100) : 0;
        $myOpenTasks = (int) ($issueStats->my_open_tasks ?? 0);
        $overdueTasks = (int) ($issueStats->overdue_tasks ?? 0);

        $myTasks = [];
        if ($accessibleProjectIds !== []) {
            $myTasksModels = IssueModel::with([
                'project:id,name,key,workspace_id',
                'status:id,name,category,color',
                'priority:id,name,color,level',
                'type:id,name,icon',
            ])
                ->whereIn('project_id', $accessibleProjectIds)
                ->where('assignee_id', $userId)
                ->whereHas('status', fn ($q) => $q->where('category', '!=', 'DONE'))
                ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END, due_date ASC, created_at DESC')
                ->limit(20)
                ->get();

            $myTasks = $myTasksModels->map(function (IssueModel $issue): array {
                $urgency = 'upcoming';
                if ($issue->due_date !== null) {
                    if ($issue->due_date->isBefore(now()->startOfDay())) {
                        $urgency = 'overdue';
                    } elseif ($issue->due_date->isToday()) {
                        $urgency = 'today';
                    }
                }

                return [
                    'id' => (string) $issue->id,
                    'key' => $issue->project ? $issue->project->key.'-'.$issue->number : (string) $issue->number,
                    'title' => $issue->title,
                    'issued_date' => $issue->issued_date?->format('Y-m-d') ?? $issue->created_at?->format('Y-m-d'),
                    'start_date' => $issue->start_date?->format('Y-m-d'),
                    'due_date' => $issue->due_date?->format('Y-m-d'),
                    'is_overdue' => $urgency === 'overdue',
                    'urgency' => $urgency,
                    'project' => [
                        'id' => $issue->project?->id,
                        'name' => $issue->project?->name,
                        'key' => $issue->project?->key,
                        'workspace_id' => $issue->project?->workspace_id,
                    ],
                    'status' => [
                        'name' => $issue->status?->name,
                        'category' => $issue->status?->category,
                        'color' => $issue->status?->color,
                    ],
                    'priority' => [
                        'name' => $issue->priority?->name,
                        'color' => $issue->priority?->color,
                    ],
                ];
            })->values()->all();
        }

        return [
            'stats' => [
                'active_projects' => $activeProjects,
                'total_issues' => $totalIssues,
                'completed_issues' => $completedIssues,
                'completion_rate' => $completionRate,
                'my_open_tasks' => $myOpenTasks,
                'overdue_tasks' => $overdueTasks,
            ],
            'my_tasks' => $myTasks,
        ];
    }

    /**
     * @param  array<int, string>  $accessibleProjectIds
     * @return array<int, array<string, mixed>>
     */
    public function executeRecentActivities(array $accessibleProjectIds): array
    {
        if ($accessibleProjectIds === []) {
            return [];
        }

        $recentActivitiesRows = DB::table('issue_histories')
            ->join('issues', 'issue_histories.issue_id', '=', 'issues.id')
            ->join('projects', 'issues.project_id', '=', 'projects.id')
            ->leftJoin('users', 'issue_histories.actor_id', '=', 'users.id')
            ->whereIn('issues.project_id', $accessibleProjectIds)
            ->whereNull('issues.deleted_at')
            ->orderByDesc('issue_histories.created_at')
            ->limit(10)
            ->get([
                'issue_histories.id',
                'issue_histories.field_changed as action_type',
                'issue_histories.old_value',
                'issue_histories.new_value',
                'issue_histories.created_at',
                'issues.title as issue_title',
                'issues.number as issue_number',
                'projects.id as project_id',
                'projects.key as project_key',
                'projects.name as project_name',
                'users.name as actor_name',
            ]);

        $valueLabels = $this->resolveActivityValueLabels($recentActivitiesRows->all());

        return $recentActivitiesRows->map(function ($row) use ($valueLabels): array {
            $field = (string) $row->action_type;
            $oldValue = $row->old_value !== null ? (string) $row->old_value : null;
            $newValue = $row->new_value !== null ? (string) $row->new_value : null;

            return [
                'id' => (string) $row->id,
                'action_type' => $field,
                'old_value' => $oldValue,
                'new_value' => $newValue,
                'old_label' => $oldValue !== null ? ($valueLabels[$field][$oldValue] ?? $oldValue) : null,
                'new_label' => $newValue !== null ? ($valueLabels[$field][$newValue] ?? $newValue) : null,
                'created_at' => (string) $row->created_at,
                'issue_title' => (string) $row->issue_title,
                'issue_number' => (int) $row->issue_number,
                'project_id' => (string) $row->project_id,
                'project_key' => (string) $row->project_key,
                'project_name' => (string) $row->project_name,
                'actor_name' => $row->actor_name !== null ? (string) $row->actor_name : 'System',
            ];
        })->values()->all();
    }

    /**
     * Riwayat tiket menyimpan ID mentah (status_id / assignee_id). Terjemahkan ke nama
     * yang bisa dibaca agar dashboard tidak menampilkan UUID.
     *
     * @param  array<int, object>  $rows
     * @return array<string, array<string, string>> field_changed => [raw value => label]
     */
    private function resolveActivityValueLabels(array $rows): array
    {
        $idsByField = [];
        foreach ($rows as $row) {
            $field = (string) ($row->action_type ?? '');
            foreach ([$row->old_value ?? null, $row->new_value ?? null] as $value) {
                if ($value !== null && $value !== '') {
                    $idsByField[$field][(string) $value] = true;
                }
            }
        }

        $labels = [];

        // Nilai riwayat bisa berupa label lama (mis. "Backlog") dan bukan ID.
        // PostgreSQL menolak string non-UUID/non-numerik pada kolom bertipe uuid/bigint,
        // jadi hanya nilai yang bentuknya valid yang dikirim ke query.
        $statusIds = array_values(array_filter(
            array_map('strval', array_keys($idsByField['status_id'] ?? [])),
            fn (string $id): bool => Str::isUuid($id)
        ));
        if ($statusIds !== []) {
            $labels['status_id'] = DB::table('statuses')
                ->whereIn('id', $statusIds)
                ->pluck('name', 'id')
                ->mapWithKeys(fn ($name, $id): array => [(string) $id => (string) $name])
                ->all();
        }

        $assigneeIds = array_values(array_filter(
            array_map('strval', array_keys($idsByField['assignee_id'] ?? [])),
            fn (string $id): bool => ctype_digit($id)
        ));
        if ($assigneeIds !== []) {
            $labels['assignee_id'] = DB::table('users')
                ->whereIn('id', $assigneeIds)
                ->pluck('name', 'id')
                ->mapWithKeys(fn ($name, $id): array => [(string) $id => (string) $name])
                ->all();
        }

        return $labels;
    }
}
