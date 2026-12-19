<?php

declare(strict_types=1);

namespace App\Modules\Workload\Presentation\Http\Controllers;

use App\Modules\Workload\Application\Queries\IssueAttachmentQuery;
use App\Modules\Workload\Application\Services\WorkloadAccessChecker;
use App\Modules\Workload\Infrastructure\Config\WorkloadSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AttachmentController extends Controller
{
    public function __construct(
        private readonly IssueAttachmentQuery $attachments,
    ) {}

    public function index(Request $request, string $issueId): JsonResponse
    {
        $projectId = $this->attachments->findIssueProjectId($issueId);
        if ($projectId === null) {
            abort(404, 'Issue not found.');
        }

        $userId = $request->user()?->id;
        if (! $userId || ! WorkloadAccessChecker::canViewProject($userId, $projectId)) {
            abort(403, 'Unauthorized.');
        }

        return response()->json(['data' => $this->attachments->listForIssue($issueId)]);
    }

    public function store(Request $request, string $issueId): JsonResponse
    {
        $projectId = $this->attachments->findIssueProjectId($issueId);
        if ($projectId === null) {
            abort(404, 'Issue not found.');
        }

        $user = $request->user();
        if (! $user || ! WorkloadAccessChecker::canViewProject($user->id, $projectId)) {
            abort(403, 'Unauthorized.');
        }

        $settings = WorkloadSettings::all();
        $maxKb = (int) $settings['attachment_max_mb'] * 1024;

        $validated = $request->validate([
            'file' => ['required', 'file', 'max:'.$maxKb],
            'comment_id' => ['nullable', 'string', 'uuid'],
        ]);

        $file = $request->file('file');
        if (! $file) {
            abort(422, 'File is required.');
        }

        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, $settings['attachment_allowed_extensions'], true)) {
            throw ValidationException::withMessages([
                'file' => 'Ekstensi file tidak diizinkan.',
            ]);
        }

        $originalFilename = $file->getClientOriginalName();
        $fileSize = (int) $file->getSize();
        $mimeType = $file->getClientMimeType() ?: 'application/octet-stream';

        $storedPath = $file->store('attachments', 'local');
        if (! is_string($storedPath)) {
            abort(500, 'Failed to store attachment.');
        }

        $attachmentId = $this->attachments->create(
            issueId: $issueId,
            commentId: $validated['comment_id'] ?? null,
            uploaderId: (int) $user->id,
            filename: $originalFilename,
            filePath: $storedPath,
            fileSize: $fileSize,
            mimeType: $mimeType,
        );

        return response()->json([
            'message' => 'Attachment uploaded successfully.',
            'data' => [
                'id' => $attachmentId,
                'issue_id' => $issueId,
                'comment_id' => $validated['comment_id'] ?? null,
                'filename' => $originalFilename,
                'file_size' => $fileSize,
                'mime_type' => $mimeType,
                'created_at' => now()->toDateTimeString(),
                'uploader_name' => $user->name,
                'uploader_id' => $user->id,
                'download_url' => "/api/attachments/{$attachmentId}/download",
            ],
        ], 201);
    }

    public function download(Request $request, string $attachmentId): StreamedResponse
    {
        $attachment = $this->attachments->findWithProject($attachmentId);

        if (! $attachment) {
            abort(404, 'Attachment not found.');
        }

        $userId = $request->user()?->id;
        if (! $userId || ! WorkloadAccessChecker::canViewProject($userId, (string) $attachment->project_id)) {
            abort(403, 'Unauthorized.');
        }

        if (! Storage::disk('local')->exists($attachment->file_path)) {
            abort(404, 'Physical attachment file missing.');
        }

        // shortcut: issue attachments still use hardcoded 'local' disk; enable temporaryUrl offload when migrating attachments to S3/R2
        return Storage::disk('local')->download($attachment->file_path, $attachment->filename);
    }

    public function destroy(Request $request, string $attachmentId): JsonResponse
    {
        $attachment = $this->attachments->findWithProject($attachmentId);

        if (! $attachment) {
            abort(404, 'Attachment not found.');
        }

        $user = $request->user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        if (! WorkloadAccessChecker::canViewProject($user->id, (string) $attachment->project_id)) {
            abort(403, 'Unauthorized.');
        }

        $isUploader = (string) $attachment->uploader_id === (string) $user->id;
        $isSuperAdmin = WorkloadAccessChecker::isSuperAdmin($user->id);

        if (! $isUploader && ! $isSuperAdmin) {
            abort(403, 'You do not have permission to delete this attachment.');
        }

        if (Storage::disk('local')->exists($attachment->file_path)) {
            Storage::disk('local')->delete($attachment->file_path);
        }

        $this->attachments->delete($attachmentId);

        return response()->json(['message' => 'Attachment deleted successfully.']);
    }
}
