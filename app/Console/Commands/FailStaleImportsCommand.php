<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class FailStaleImportsCommand extends Command
{
    protected $signature = 'imports:fail-stale {--minutes=30 : Mark PENDING/PROCESSING imports older than this many minutes as FAILED}';

    protected $description = 'Mark stale workload import jobs stuck in PENDING or PROCESSING as FAILED';

    public function handle(): int
    {
        $minutes = max(1, (int) $this->option('minutes'));
        $cutoff = now()->subMinutes($minutes);

        $affected = DB::table('import_logs')
            ->whereIn('status', ['PENDING', 'PROCESSING'])
            ->where('updated_at', '<', $cutoff)
            ->update([
                'status' => 'FAILED',
                'errors' => json_encode(["Import timed out after {$minutes} minutes without worker completion."]),
                'updated_at' => now(),
            ]);

        // Bersihkan penanda agar scheduler berhenti query DB begitu tidak ada import aktif.
        if (! DB::table('import_logs')->whereIn('status', ['PENDING', 'PROCESSING'])->exists()) {
            Cache::forget('imports:recent');
        }

        $this->info("Marked {$affected} stale import(s) as FAILED.");

        return self::SUCCESS;
    }
}
