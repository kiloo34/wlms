<?php

declare(strict_types=1);

namespace App\Modules\Collaboration\Application\Queries;

use Illuminate\Support\Facades\DB;

final class FindCommentIssueIdQuery
{
    public function execute(string $commentId): ?string
    {
        $issueId = DB::table('comments')
            ->where('id', $commentId)
            ->value('issue_id');

        return $issueId !== null ? (string) $issueId : null;
    }
}
