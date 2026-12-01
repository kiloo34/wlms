<?php

declare(strict_types=1);

namespace App\Modules\Workload\Application\Queries;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class IssueAttachmentQuery
{
    public function findIssueProjectId(string $issueId): ?string
    {
        $projectId = DB::table('issues')->where('id', $issueId)->value('project_id');

        return $projectId !== null ? (string) $projectId : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listForIssue(string $issueId): array
    {
        return DB::table('issue_attachments')
            ->leftJoin('users', 'issue_attachments.uploader_id', '=', 'users.id')
            ->where('issue_attachments.issue_id', $issueId)
            ->select([
                'issue_attachments.id',
                'issue_attachments.issue_id',
                'issue_attachments.comment_id',
                'issue_attachments.filename',
                'issue_attachments.file_size',
                'issue_attachments.mime_type',
                'issue_attachments.created_at',
                'users.name as uploader_name',
                'issue_attachments.uploader_id',
            ])
            ->orderByDesc('issue_attachments.created_at')
            ->get()
            ->map(fn ($item): array => [
                'id' => (string) $item->id,
                'issue_id' => (string) $item->issue_id,
                'comment_id' => $item->comment_id ? (string) $item->comment_id : null,
                'filename' => (string) $item->filename,
                'file_size' => (int) $item->file_size,
                'mime_type' => (string) $item->mime_type,
                'created_at' => (string) $item->created_at,
                'uploader_name' => (string) ($item->uploader_name ?? 'Unknown'),
                'uploader_id' => $item->uploader_id,
                'download_url' => "/api/attachments/{$item->id}/download",
            ])
            ->all();
    }

    public function create(
        string $issueId,
        ?string $commentId,
        int $uploaderId,
        string $filename,
        string $filePath,
        int $fileSize,
        string $mimeType,
    ): string {
        $id = (string) Str::uuid();
        DB::table('issue_attachments')->insert([
            'id' => $id,
            'issue_id' => $issueId,
            'comment_id' => $commentId,
            'uploader_id' => $uploaderId,
            'filename' => $filename,
            'file_path' => $filePath,
            'file_size' => $fileSize,
            'mime_type' => $mimeType,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    public function findWithProject(string $attachmentId): ?\stdClass
    {
        return DB::table('issue_attachments')
            ->join('issues', 'issue_attachments.issue_id', '=', 'issues.id')
            ->where('issue_attachments.id', $attachmentId)
            ->first(['issue_attachments.*', 'issues.project_id']);
    }

    public function delete(string $attachmentId): void
    {
        DB::table('issue_attachments')->where('id', $attachmentId)->delete();
    }
}
