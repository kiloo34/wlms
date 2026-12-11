<?php

declare(strict_types=1);

namespace App\Modules\Workload\Application\Queries;

use App\Modules\Workload\Application\Services\WorkSchedule;
use App\Modules\Workload\Infrastructure\Config\ReminderSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Laporan Issue Aging (lama di status saat ini) & SLA Breach (lewat due date).
 *
 * Seluruh data dibatasi ke project yang boleh dilihat user via AccessibleProjectsQuery.
 */
final class GetSlaAgingReportQuery
{
    /**
     * @return array<string, mixed>
     */
    public function execute(
        int|string $userId,
        ?string $orgUnitId = null,
        ?string $workspaceId = null,
        ?string $projectId = null,
        bool $includeArchived = false,
        int $staleDays = 7,
        ?CarbonImmutable $now = null,
    ): array {
        $tz = ReminderSettings::timezone();
        $today = ($now ?? CarbonImmutable::now($tz))->setTimezone($tz)->startOfDay();
        $todayStr = $today->toDateString();

        $projectsQuery = AccessibleProjectsQuery::for($userId, $orgUnitId);
        if (! $includeArchived) {
            $projectsQuery->where('projects.status', '!=', 'ARCHIVED');
        }
        if ($workspaceId !== null && $workspaceId !== '') {
            $projectsQuery->where('projects.workspace_id', $workspaceId);
        }
        if ($projectId !== null && $projectId !== '') {
            $projectsQuery->where('projects.id', $projectId);
        }

        /** @var list<string> $projectIds */
        $projectIds = array_values(array_map(
            'strval',
            $projectsQuery->toBase()->pluck('projects.id')->all(),
        ));

        $buckets = [
            '0-2d' => 0,
            '3-7d' => 0,
            '8-14d' => 0,
            '>14d' => 0,
        ];

        if ($projectIds === []) {
            return $this->emptyPayload($todayStr, $staleDays, $buckets, $tz);
        }

        $issues = DB::table('issues')
            ->join('statuses', 'statuses.id', '=', 'issues.status_id')
            ->join('projects', 'projects.id', '=', 'issues.project_id')
            ->leftJoin('priorities', 'priorities.id', '=', 'issues.priority_id')
            ->leftJoin('users as assignees', 'assignees.id', '=', 'issues.assignee_id')
            ->whereIn('issues.project_id', $projectIds)
            ->whereNull('issues.deleted_at')
            ->where('statuses.category', '!=', 'DONE')
            ->select([
                'issues.id',
                'issues.number',
                'issues.title',
                'issues.project_id',
                'projects.key as project_key',
                'projects.name as project_name',
                'issues.status_id',
                'statuses.name as status_name',
                'statuses.category as status_category',
                'statuses.color as status_color',
                'priorities.name as priority_name',
                'priorities.level as priority_level',
                'priorities.color as priority_color',
                'issues.assignee_id',
                'assignees.name as assignee_name',
                'issues.due_date',
                'issues.created_at',
            ])
            ->get();

        if ($issues->isEmpty()) {
            return $this->emptyPayload($todayStr, $staleDays, $buckets, $tz);
        }

        $issueIds = $issues->pluck('id')->map(fn ($id): string => (string) $id)->values()->all();

        $lastStatusChanges = DB::table('issue_histories')
            ->whereIn('issue_id', $issueIds)
            ->where('field_changed', 'status_id')
            ->groupBy('issue_id')
            ->selectRaw('issue_id, MAX(created_at) as entered_at')
            ->pluck('entered_at', 'issue_id');

        $breachedCount = 0;
        $atRiskCount = 0;
        $staleCount = 0;
        $totalDays = 0;
        $maxDays = 0;
        $statusGroups = [];
        $items = [];

        foreach ($issues as $row) {
            $id = (string) $row->id;
            $enteredAt = $lastStatusChanges->get($id) ?? $row->created_at;
            $daysInStatus = $enteredAt !== null
                ? max(0, (int) CarbonImmutable::parse((string) $enteredAt, $tz)->setTimezone($tz)->startOfDay()->diffInDays($today, false))
                : 0;

            $dueDate = WorkSchedule::toDateString($row->due_date !== null ? (string) $row->due_date : null);
            $daysOverdue = ($dueDate !== null && $dueDate < $todayStr)
                ? max(1, (int) CarbonImmutable::parse($dueDate, $tz)->startOfDay()->diffInDays($today, false))
                : 0;
            $isBreached = $daysOverdue > 0;
            $daysUntilDue = ($dueDate !== null && ! $isBreached)
                ? (int) $today->diffInDays(CarbonImmutable::parse($dueDate, $tz)->startOfDay(), false)
                : null;
            $isAtRisk = ! $isBreached && $daysUntilDue !== null && $daysUntilDue <= 3;
            $isStale = $daysInStatus >= $staleDays;

            if ($isBreached) {
                $breachedCount++;
            }
            if ($isAtRisk) {
                $atRiskCount++;
            }
            if ($isStale) {
                $staleCount++;
            }

            $totalDays += $daysInStatus;
            if ($daysInStatus > $maxDays) {
                $maxDays = $daysInStatus;
            }

            if ($daysInStatus <= 2) {
                $buckets['0-2d']++;
            } elseif ($daysInStatus <= 7) {
                $buckets['3-7d']++;
            } elseif ($daysInStatus <= 14) {
                $buckets['8-14d']++;
            } else {
                $buckets['>14d']++;
            }

            $statusId = (string) $row->status_id;
            if (! isset($statusGroups[$statusId])) {
                $statusGroups[$statusId] = [
                    'status_id' => $statusId,
                    'status_name' => (string) $row->status_name,
                    'status_category' => (string) $row->status_category,
                    'status_color' => $row->status_color !== null ? (string) $row->status_color : '#64748B',
                    'count' => 0,
                    'total_days' => 0,
                    'max_days' => 0,
                    'breached_count' => 0,
                ];
            }

            $statusGroups[$statusId]['count']++;
            $statusGroups[$statusId]['total_days'] += $daysInStatus;
            if ($daysInStatus > $statusGroups[$statusId]['max_days']) {
                $statusGroups[$statusId]['max_days'] = $daysInStatus;
            }
            if ($isBreached) {
                $statusGroups[$statusId]['breached_count']++;
            }

            $items[] = [
                'id' => $id,
                'key' => (string) $row->project_key.'-'.(string) $row->number,
                'title' => (string) $row->title,
                'project_id' => (string) $row->project_id,
                'project_key' => (string) $row->project_key,
                'project_name' => (string) $row->project_name,
                'status' => [
                    'id' => $statusId,
                    'name' => (string) $row->status_name,
                    'category' => (string) $row->status_category,
                    'color' => $row->status_color !== null ? (string) $row->status_color : '#64748B',
                ],
                'priority' => $row->priority_name !== null ? [
                    'name' => (string) $row->priority_name,
                    'level' => (int) ($row->priority_level ?? 0),
                    'color' => $row->priority_color !== null ? (string) $row->priority_color : '#64748B',
                ] : null,
                'assignee' => $row->assignee_id !== null ? [
                    'id' => (int) $row->assignee_id,
                    'name' => $row->assignee_name !== null ? (string) $row->assignee_name : null,
                ] : null,
                'due_date' => $dueDate,
                'entered_status_at' => WorkSchedule::toDateString($enteredAt !== null ? (string) $enteredAt : null),
                'days_in_status' => $daysInStatus,
                'days_overdue' => $daysOverdue,
                'days_until_due' => $daysUntilDue,
                'is_breached' => $isBreached,
                'is_at_risk' => $isAtRisk,
                'is_stale' => $isStale,
            ];
        }

        $totalOpen = count($items);

        $byStatus = array_map(static function (array $group): array {
            return [
                'status_id' => $group['status_id'],
                'status_name' => $group['status_name'],
                'status_category' => $group['status_category'],
                'status_color' => $group['status_color'],
                'count' => $group['count'],
                'avg_days' => round($group['total_days'] / max(1, $group['count']), 1),
                'max_days' => $group['max_days'],
                'breached_count' => $group['breached_count'],
            ];
        }, array_values($statusGroups));

        usort($byStatus, static fn (array $a, array $b): int => [$b['avg_days'], $b['count']] <=> [$a['avg_days'], $a['count']]);

        usort($items, static function (array $a, array $b): int {
            return [
                $b['is_breached'] ? 1 : 0,
                $b['days_overdue'],
                $b['is_at_risk'] ? 1 : 0,
                $b['days_in_status'],
            ] <=> [
                $a['is_breached'] ? 1 : 0,
                $a['days_overdue'],
                $a['is_at_risk'] ? 1 : 0,
                $a['days_in_status'],
            ];
        });

        // shortcut: capped at 200 rows, paginate if org exceeds 200 open breaches
        $cappedItems = array_slice($items, 0, 200);

        return [
            'generated_at' => CarbonImmutable::now($tz)->toIso8601String(),
            'today' => $todayStr,
            'stale_threshold_days' => $staleDays,
            'summary' => [
                'total_open' => $totalOpen,
                'breached_count' => $breachedCount,
                'at_risk_count' => $atRiskCount,
                'stale_count' => $staleCount,
                'avg_days_in_status' => round($totalDays / max(1, $totalOpen), 1),
                'max_days_in_status' => $maxDays,
            ],
            'aging_buckets' => $this->formatBuckets($buckets),
            'by_status' => $byStatus,
            'total_items' => $totalOpen,
            'items' => $cappedItems,
        ];
    }

    /**
     * @param  array<string, int>  $buckets
     * @return array<string, mixed>
     */
    private function emptyPayload(string $todayStr, int $staleDays, array $buckets, string $tz): array
    {
        return [
            'generated_at' => CarbonImmutable::now($tz)->toIso8601String(),
            'today' => $todayStr,
            'stale_threshold_days' => $staleDays,
            'summary' => [
                'total_open' => 0,
                'breached_count' => 0,
                'at_risk_count' => 0,
                'stale_count' => 0,
                'avg_days_in_status' => 0.0,
                'max_days_in_status' => 0,
            ],
            'aging_buckets' => $this->formatBuckets($buckets),
            'by_status' => [],
            'total_items' => 0,
            'items' => [],
        ];
    }

    /**
     * @param  array<string, int>  $buckets
     * @return list<array{bucket: string, count: int}>
     */
    private function formatBuckets(array $buckets): array
    {
        $formatted = [];
        foreach ($buckets as $bucket => $count) {
            $formatted[] = [
                'bucket' => $bucket,
                'count' => $count,
            ];
        }

        return $formatted;
    }
}
