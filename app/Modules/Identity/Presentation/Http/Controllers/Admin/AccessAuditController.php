<?php

declare(strict_types=1);

namespace App\Modules\Identity\Presentation\Http\Controllers\Admin;

use App\Modules\Identity\Application\Queries\GetAccessAuditReportQuery;
use App\Shared\Infrastructure\Exports\TabularReportExport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class AccessAuditController
{
    public function __construct(
        private readonly GetAccessAuditReportQuery $query,
    ) {}

    public function accessLogs(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'method' => ['nullable', 'in:GET,POST,PUT,PATCH,DELETE'],
            'status_group' => ['nullable', 'in:all,forbidden,error'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return response()->json([
            'data' => $this->query->accessLogs($validated),
        ]);
    }

    public function auditLogs(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'event' => ['nullable', 'string', 'max:50'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return response()->json([
            'data' => $this->query->auditLogs($validated),
        ]);
    }

    public function exportAccessLogs(Request $request): BinaryFileResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'method' => ['nullable', 'in:GET,POST,PUT,PATCH,DELETE'],
            'status_group' => ['nullable', 'in:all,forbidden,error'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'format' => ['nullable', 'in:csv,xlsx'],
        ]);

        // shortcut: capped at 5000 rows per export, stream chunked query if audit volume grows
        $data = $this->query->accessLogs([
            ...$validated,
            'page' => 1,
            'per_page' => 5000,
        ], 5000);

        $rows = array_map(static fn (array $item): array => [
            (string) ($item['accessed_at'] ?? ''),
            (string) ($item['user']['name'] ?? 'Guest'),
            (string) ($item['user']['email'] ?? '-'),
            (string) ($item['method'] ?? ''),
            (string) ($item['url'] ?? ''),
            (string) ($item['route_name'] ?? '-'),
            $item['response_code'] ?? '-',
            $item['duration_ms'] ?? '-',
            (string) ($item['ip_address'] ?? '-'),
        ], $data['items']);

        return TabularReportExport::download(
            ['Timestamp', 'User Name', 'User Email', 'Method', 'URL', 'Route Name', 'Status Code', 'Duration (ms)', 'IP Address'],
            array_values($rows),
            'access_logs',
            $validated['format'] ?? 'xlsx',
        );
    }

    public function exportAuditLogs(Request $request): BinaryFileResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'event' => ['nullable', 'string', 'max:50'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'format' => ['nullable', 'in:csv,xlsx'],
        ]);

        // shortcut: capped at 5000 rows per export, stream chunked query if audit volume grows
        $data = $this->query->auditLogs([
            ...$validated,
            'page' => 1,
            'per_page' => 5000,
        ], 5000);

        $rows = array_map(static fn (array $item): array => [
            (string) ($item['created_at'] ?? ''),
            (string) ($item['actor']['name'] ?? 'System'),
            (string) ($item['actor']['email'] ?? '-'),
            (string) ($item['event'] ?? ''),
            (string) ($item['auditable_type'] ?? ''),
            (string) ($item['auditable_id'] ?? '-'),
            (string) ($item['ip_address'] ?? '-'),
            (string) ($item['url'] ?? '-'),
        ], $data['items']);

        return TabularReportExport::download(
            ['Timestamp', 'Actor Name', 'Actor Email', 'Event', 'Auditable Type', 'Auditable ID', 'IP Address', 'URL'],
            array_values($rows),
            'audit_logs',
            $validated['format'] ?? 'xlsx',
        );
    }
}
