<?php

declare(strict_types=1);

namespace App\Modules\Workload\Presentation\Http\Controllers;

use App\Modules\Workload\Application\Queries\GetTimesheetExportRowsQuery;
use App\Modules\Workload\Application\Services\WorkloadAccessChecker;
use App\Modules\Workload\Infrastructure\Exports\TimesheetsExport;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ExportTimesheetController extends Controller
{
    public function __construct(
        private readonly GetTimesheetExportRowsQuery $rowsQuery,
    ) {}

    public function exportWorkspace(Request $request, string $workspaceId): BinaryFileResponse
    {
        $user = $request->user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $projectId = $request->input('project_id') ? (string) $request->input('project_id') : null;

        $canAccessScope = $projectId !== null
            ? WorkloadAccessChecker::canViewProject($user->id, $projectId)
            : WorkloadAccessChecker::canViewWorkspace($user->id, $workspaceId);

        $hasPermissionOrMembership = WorkloadAccessChecker::canManageWorkspace($user->id, $workspaceId)
            || WorkloadAccessChecker::isWorkspaceMemberOrProjectLead($user->id, $workspaceId, $projectId)
            || $user->hasPermission('issues:view')
            || $user->hasPermission('issues:view', 'WORKSPACE', $workspaceId)
            || ($projectId !== null && $user->hasPermission('issues:view', 'PROJECT', $projectId));

        if (! $canAccessScope || ! $hasPermissionOrMembership) {
            abort(403, 'Unauthorized access to timesheet export.');
        }

        $month = $request->query('month') ? (string) $request->query('month') : null;
        $from = $request->query('from') ? (string) $request->query('from') : null;
        $to = $request->query('to') ? (string) $request->query('to') : null;

        $rows = $this->rowsQuery->execute($workspaceId, $projectId, $month, $from, $to);

        $format = strtolower((string) $request->query('format', 'xlsx'));
        $writerType = $format === 'csv' ? ExcelFormat::CSV : ExcelFormat::XLSX;
        $extension = $format === 'csv' ? 'csv' : 'xlsx';

        $periodSuffix = $month ?? now()->format('Y-m');
        $filename = "timesheet_{$periodSuffix}.{$extension}";

        return Excel::download(new TimesheetsExport($rows), $filename, $writerType);
    }

    public function exportProject(Request $request, string $projectId): BinaryFileResponse
    {
        $user = $request->user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        if (! WorkloadAccessChecker::canViewProject($user->id, $projectId)) {
            abort(403, 'Unauthorized access to project.');
        }

        $workspaceId = WorkloadAccessChecker::findWorkspaceIdForProject($projectId, excludeDeleted: true);

        if ($workspaceId === null) {
            abort(404, 'Project not found.');
        }

        $request->merge(['project_id' => $projectId]);

        return $this->exportWorkspace($request, $workspaceId);
    }
}
