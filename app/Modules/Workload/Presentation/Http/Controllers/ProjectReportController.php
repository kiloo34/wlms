<?php

declare(strict_types=1);

namespace App\Modules\Workload\Presentation\Http\Controllers;

use App\Modules\Workload\Application\Queries\GetOwnerWorkQuery;
use App\Modules\Workload\Application\Queries\GetProjectReportQuery;
use App\Modules\Workload\Application\Queries\GetSlaAgingReportQuery;
use App\Shared\Infrastructure\Exports\TabularReportExport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Laporan seluruh project dalam satu layar + rekap & detail owner.
 */
final class ProjectReportController
{
    public function __construct(
        private readonly GetProjectReportQuery $reportQuery,
        private readonly GetOwnerWorkQuery $ownerQuery,
        private readonly GetSlaAgingReportQuery $slaAgingQuery,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $v = $request->validate([
            'workspace_id' => ['nullable', 'uuid'],
            'include_archived' => ['nullable', 'boolean'],
        ]);

        return response()->json([
            'data' => $this->reportQuery->execute(
                $user->id,
                $user->org_unit_id ? (string) $user->org_unit_id : null,
                $v['workspace_id'] ?? null,
                (bool) ($v['include_archived'] ?? false),
            ),
        ]);
    }

    public function owner(Request $request, int $ownerId): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $data = $this->ownerQuery->execute(
            $user->id,
            $user->org_unit_id ? (string) $user->org_unit_id : null,
            $ownerId,
        );

        if ($data === null) {
            abort(404, 'Owner not found.');
        }

        return response()->json(['data' => $data]);
    }

    public function slaAging(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $v = $request->validate([
            'workspace_id' => ['nullable', 'uuid'],
            'project_id' => ['nullable', 'uuid'],
            'include_archived' => ['nullable', 'boolean'],
            'stale_days' => ['nullable', 'integer', 'min:1', 'max:90'],
        ]);

        return response()->json([
            'data' => $this->slaAgingQuery->execute(
                $user->id,
                $user->org_unit_id ? (string) $user->org_unit_id : null,
                $v['workspace_id'] ?? null,
                $v['project_id'] ?? null,
                (bool) ($v['include_archived'] ?? false),
                (int) ($v['stale_days'] ?? 7),
            ),
        ]);
    }

    public function exportProjects(Request $request): BinaryFileResponse
    {
        $user = $request->user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $v = $request->validate([
            'workspace_id' => ['nullable', 'uuid'],
            'include_archived' => ['nullable', 'boolean'],
            'format' => ['nullable', 'in:csv,xlsx'],
        ]);

        $report = $this->reportQuery->execute(
            $user->id,
            $user->org_unit_id ? (string) $user->org_unit_id : null,
            $v['workspace_id'] ?? null,
            (bool) ($v['include_archived'] ?? false),
        );

        $rows = array_map(static fn (array $p): array => [
            (string) ($p['key'] ?? ''),
            (string) ($p['name'] ?? ''),
            (string) ($p['workspace']['name'] ?? '-'),
            (string) ($p['owner']['name'] ?? '-'),
            (string) ($p['status'] ?? ''),
            (string) ($p['health'] ?? ''),
            $p['start_date'] ?? '-',
            $p['end_date'] ?? '-',
            $p['remaining_days'] ?? '-',
            (int) ($p['total_issues'] ?? 0),
            (int) ($p['done_issues'] ?? 0),
            (int) ($p['open_issues'] ?? 0),
            (int) ($p['overdue_issues'] ?? 0),
            (int) ($p['progress'] ?? 0),
        ], $report['projects']);

        return TabularReportExport::download(
            [
                'Project Key',
                'Project Name',
                'Workspace',
                'Owner',
                'Status',
                'Health',
                'Start Date',
                'End Date',
                'Remaining Days',
                'Total Issues',
                'Done Issues',
                'Open Issues',
                'Overdue Issues',
                'Progress (%)',
            ],
            array_values($rows),
            'project_report',
            $v['format'] ?? 'xlsx',
        );
    }

    public function exportSlaAging(Request $request): BinaryFileResponse
    {
        $user = $request->user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $v = $request->validate([
            'workspace_id' => ['nullable', 'uuid'],
            'project_id' => ['nullable', 'uuid'],
            'include_archived' => ['nullable', 'boolean'],
            'stale_days' => ['nullable', 'integer', 'min:1', 'max:90'],
            'format' => ['nullable', 'in:csv,xlsx'],
        ]);

        $report = $this->slaAgingQuery->execute(
            $user->id,
            $user->org_unit_id ? (string) $user->org_unit_id : null,
            $v['workspace_id'] ?? null,
            $v['project_id'] ?? null,
            (bool) ($v['include_archived'] ?? false),
            (int) ($v['stale_days'] ?? 7),
        );

        $rows = array_map(static fn (array $item): array => [
            (string) ($item['key'] ?? ''),
            (string) ($item['title'] ?? ''),
            (string) ($item['project_key'] ?? ''),
            (string) ($item['project_name'] ?? ''),
            (string) ($item['status']['name'] ?? '-'),
            (string) ($item['priority']['name'] ?? '-'),
            (string) ($item['assignee']['name'] ?? 'Unassigned'),
            (int) ($item['days_in_status'] ?? 0),
            $item['due_date'] ?? '-',
            (int) ($item['days_overdue'] ?? 0),
            ($item['is_breached'] ?? false) ? 'Yes' : 'No',
            ($item['is_at_risk'] ?? false) ? 'Yes' : 'No',
            ($item['is_stale'] ?? false) ? 'Yes' : 'No',
        ], $report['items']);

        return TabularReportExport::download(
            [
                'Issue Key',
                'Title',
                'Project Key',
                'Project Name',
                'Status',
                'Priority',
                'Assignee',
                'Days In Status',
                'Due Date',
                'Days Overdue',
                'SLA Breached',
                'At Risk',
                'Stale',
            ],
            array_values($rows),
            'sla_aging_report',
            $v['format'] ?? 'xlsx',
        );
    }
}
