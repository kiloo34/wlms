<?php

declare(strict_types=1);

namespace App\Modules\Identity\Presentation\Http\Controllers\Admin;

use App\Modules\Identity\Application\Queries\GetAccessAuditReportQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
}
