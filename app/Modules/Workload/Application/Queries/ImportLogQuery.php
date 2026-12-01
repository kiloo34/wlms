<?php

declare(strict_types=1);

namespace App\Modules\Workload\Application\Queries;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ImportLogQuery
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function recent(int $limit = 20): array
    {
        return DB::table('import_logs')
            ->leftJoin('users', 'import_logs.user_id', '=', 'users.id')
            ->select([
                'import_logs.id',
                'import_logs.filename',
                'import_logs.type',
                'import_logs.status',
                'import_logs.total_rows',
                'import_logs.success_count',
                'import_logs.skipped_count',
                'import_logs.errors',
                'import_logs.created_at',
                'users.name as user_name',
            ])
            ->orderByDesc('import_logs.created_at')
            ->limit($limit)
            ->get()
            ->map(fn ($log): array => [
                'id' => (string) $log->id,
                'filename' => (string) $log->filename,
                'type' => (string) $log->type,
                'status' => (string) $log->status,
                'total_rows' => (int) $log->total_rows,
                'success_count' => (int) $log->success_count,
                'skipped_count' => (int) $log->skipped_count,
                'errors' => is_string($log->errors) ? json_decode($log->errors, true) : ($log->errors ?? []),
                'created_at' => (string) $log->created_at,
                'user_name' => (string) ($log->user_name ?? 'System'),
            ])
            ->all();
    }

    public function createPending(?int $userId, string $filename, string $type): string
    {
        $id = (string) Str::uuid();
        DB::table('import_logs')->insert([
            'id' => $id,
            'user_id' => $userId,
            'filename' => $filename,
            'type' => $type,
            'status' => 'PENDING',
            'total_rows' => 0,
            'success_count' => 0,
            'skipped_count' => 0,
            'errors' => json_encode([]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }
}
