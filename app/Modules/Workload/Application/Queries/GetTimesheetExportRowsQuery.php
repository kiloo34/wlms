<?php

declare(strict_types=1);

namespace App\Modules\Workload\Application\Queries;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class GetTimesheetExportRowsQuery
{
    /**
     * @return Collection<int, \stdClass>
     */
    public function execute(
        string $workspaceId,
        ?string $projectId = null,
        ?string $month = null,
        ?string $from = null,
        ?string $to = null,
    ): Collection {
        $query = DB::table('worklogs')
            ->join('issues', function ($join): void {
                $join->on('worklogs.issue_id', '=', 'issues.id')
                    ->whereNull('issues.deleted_at');
            })
            ->join('projects', function ($join) use ($workspaceId): void {
                $join->on('issues.project_id', '=', 'projects.id')
                    ->where('projects.workspace_id', '=', $workspaceId)
                    ->whereNull('projects.deleted_at');
            })
            ->join('users', 'worklogs.author_id', '=', 'users.id')
            ->leftJoin('org_units', 'users.org_unit_id', '=', 'org_units.id')
            ->leftJoin('sprints', 'issues.sprint_id', '=', 'sprints.id')
            ->leftJoin('statuses', 'issues.status_id', '=', 'statuses.id')
            ->select([
                'worklogs.id',
                'worklogs.started_at',
                'worklogs.time_spent_seconds',
                'worklogs.description',
                'users.name as user_name',
                'users.email as user_email',
                'org_units.name as org_unit_name',
                'projects.key as project_key',
                'projects.name as project_name',
                'issues.sprint_id',
                'sprints.name as sprint_name',
                'issues.number as issue_number',
                'issues.title as issue_title',
                'statuses.name as status_name',
            ]);

        if ($projectId !== null) {
            $query->where('issues.project_id', $projectId);
        }

        if ($month !== null && preg_match('/^\d{4}-\d{2}$/', $month) === 1) {
            $monthStart = CarbonImmutable::createFromFormat('!Y-m', $month);
            if ($monthStart !== null) {
                $query->whereBetween('worklogs.started_at', [
                    $monthStart->startOfMonth()->toDateTimeString(),
                    $monthStart->endOfMonth()->toDateTimeString(),
                ]);
            }
        } else {
            if ($from !== null) {
                $query->where('worklogs.started_at', '>=', CarbonImmutable::parse($from)->startOfDay()->toDateTimeString());
            }
            if ($to !== null) {
                $query->where('worklogs.started_at', '<=', CarbonImmutable::parse($to)->endOfDay()->toDateTimeString());
            }
        }

        return $query
            ->orderBy('worklogs.started_at', 'asc')
            ->orderBy('users.name', 'asc')
            ->get();
    }
}
