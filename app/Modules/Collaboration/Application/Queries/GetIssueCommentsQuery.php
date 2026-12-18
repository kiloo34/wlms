<?php

declare(strict_types=1);

namespace App\Modules\Collaboration\Application\Queries;

use Illuminate\Support\Facades\DB;

final class GetIssueCommentsQuery
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function execute(string $issueId): array
    {
        $comments = DB::table('comments')
            ->where('issue_id', $issueId)
            ->whereNull('deleted_at')
            ->orderBy('created_at', 'asc')
            ->get();

        $authors = DB::table('users')
            ->whereIn('id', $comments->pluck('author_id')->unique()->filter())
            ->pluck('name', 'id');

        return $comments->map(fn (\stdClass $c): array => [
            'id' => (string) $c->id,
            'issue_id' => (string) $c->issue_id,
            'user_id' => (string) $c->author_id,
            'author_id' => (string) $c->author_id,
            'author' => [
                'id' => (string) $c->author_id,
                'name' => (string) ($authors->get($c->author_id) ?? 'Unknown User'),
            ],
            'parent_id' => $c->parent_id,
            'body' => (string) $c->body,
            'is_edited' => (bool) $c->is_edited,
            'created_at' => $c->created_at,
            'updated_at' => $c->updated_at,
        ])->values()->all();
    }
}
