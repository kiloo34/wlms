<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\UserAccessLogModel;
use Illuminate\Console\Command;

final class PruneUserAccessLogsCommand extends Command
{
    protected $signature = 'access-logs:prune {--days=365 : Delete user_access_logs older than this many days}';

    protected $description = 'Prune old user_access_logs records beyond the retention period';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $cutoff = now()->subDays($days);

        $deleted = UserAccessLogModel::query()
            ->where('accessed_at', '<', $cutoff)
            ->delete();

        $this->info("Deleted {$deleted} user access log(s) older than {$days} days.");

        return self::SUCCESS;
    }
}
