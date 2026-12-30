<?php

declare(strict_types=1);

namespace App\Modules\Workload\Presentation\Http\Controllers;

use App\Modules\Workload\Application\Jobs\ImportIssuesJob;
use App\Modules\Workload\Application\Jobs\ImportProjectsJob;
use App\Modules\Workload\Application\Queries\ImportLogQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Inertia\Response;
use InvalidArgumentException;

final class ImportWorkloadController extends Controller
{
    public function __construct(
        private readonly ImportLogQuery $importLogQuery,
    ) {}

    public function index(): Response
    {
        return inertia('Admin/Import/Index', [
            'importLogs' => $this->importLogQuery->recent(20),
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'string', 'in:projects,issues'],
            'file' => ['required', 'file', 'mimes:csv,txt,xls,xlsx'],
            'workspace_id' => ['required_if:type,projects', 'nullable', 'string', 'uuid'],
        ]);

        $file = $request->file('file');
        if (! $file) {
            throw new InvalidArgumentException('File is required');
        }

        $userId = (string) ($request->user()->id ?? '');
        $lock = Cache::lock("import:submit:{$userId}:{$validated['type']}", 10);

        if (! $lock->get()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Impor sebelumnya masih sedang diproses, silakan tunggu beberapa detik.',
                ], 429);
            }

            return back()->withErrors([
                'file' => 'Impor sebelumnya masih sedang diproses, silakan tunggu beberapa detik.',
            ]);
        }

        try {
            $originalFilename = $file->getClientOriginalName();
            $disk = (string) config('filesystems.default', 'local');
            $filePath = $file->store('imports', $disk);
            if (! is_string($filePath)) {
                throw new InvalidArgumentException('Failed to store file');
            }

            $importLogId = $this->importLogQuery->createPending(
                $request->user()?->id,
                $originalFilename,
                (string) $validated['type'],
            );

            // Tandai cache agar watchdog imports:fail-stale hanya query DB saat ada import baru.
            Cache::put('imports:recent', true, now()->addHours(2));

            if ($validated['type'] === 'projects') {
                ImportProjectsJob::dispatch($filePath, (string) $validated['workspace_id'], $importLogId, $disk);
            } elseif ($validated['type'] === 'issues') {
                ImportIssuesJob::dispatch($filePath, (string) $request->user()?->id, $importLogId, $disk);
            }
        } finally {
            $lock->release();
        }

        return back()->with('success', 'Import started successfully');
    }
}
