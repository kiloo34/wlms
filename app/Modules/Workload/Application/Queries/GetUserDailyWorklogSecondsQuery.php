<?php

declare(strict_types=1);

namespace App\Modules\Workload\Application\Queries;

use Illuminate\Support\Facades\DB;

final class GetUserDailyWorklogSecondsQuery
{
    public function execute(string $authorId, string $workDate, string $nextDate): int
    {
        return (int) DB::table('worklogs')
            ->where('author_id', $authorId)
            ->where('started_at', '>=', $workDate)
            ->where('started_at', '<', $nextDate)
            ->sum('time_spent_seconds');
    }
}
