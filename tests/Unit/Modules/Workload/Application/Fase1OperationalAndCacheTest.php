<?php

declare(strict_types=1);

use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\UserModel;
use App\Modules\Workload\Application\DTOs\StatusDTO;
use App\Modules\Workload\Application\Jobs\ImportIssuesJob;
use App\Modules\Workload\Application\Jobs\ImportProjectsJob;
use App\Modules\Workload\Application\Services\WorkloadAccessChecker;
use App\Modules\Workload\Application\UseCases\ManageStatusUseCase;
use App\Modules\Workload\Domain\Repositories\StatusRepositoryInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

afterEach(function () {
    Carbon::setTestNow();
    WorkloadAccessChecker::flushRequestCache();
});

test('import jobs define retry/timeout/backoff and mark import_logs FAILED on permanent failure', function () {
    $user = UserModel::factory()->create();
    $projectLogId = (string) Str::uuid();
    $issueLogId = (string) Str::uuid();

    DB::table('import_logs')->insert([
        [
            'id' => $projectLogId,
            'user_id' => $user->id,
            'filename' => 'projects.csv',
            'type' => 'projects',
            'status' => 'PROCESSING',
            'total_rows' => 0,
            'success_count' => 0,
            'skipped_count' => 0,
            'errors' => json_encode([]),
            'created_at' => now(),
            'updated_at' => now(),
        ],
        [
            'id' => $issueLogId,
            'user_id' => $user->id,
            'filename' => 'issues.csv',
            'type' => 'issues',
            'status' => 'PROCESSING',
            'total_rows' => 0,
            'success_count' => 0,
            'skipped_count' => 0,
            'errors' => json_encode([]),
            'created_at' => now(),
            'updated_at' => now(),
        ],
    ]);

    $projectJob = new ImportProjectsJob('imports/p.csv', (string) Str::uuid(), $projectLogId);
    $issueJob = new ImportIssuesJob('imports/i.csv', (string) $user->id, $issueLogId);

    expect($projectJob->tries)->toBe(3)
        ->and($projectJob->timeout)->toBe(120)
        ->and($projectJob->backoff())->toBe([30, 120])
        ->and($issueJob->tries)->toBe(3)
        ->and($issueJob->timeout)->toBe(120)
        ->and($issueJob->backoff())->toBe([30, 120]);

    $projectJob->failed(new RuntimeException('Worker crashed'));
    $issueJob->failed(new RuntimeException('Timeout exceeded'));

    $pLog = DB::table('import_logs')->where('id', $projectLogId)->first();
    $iLog = DB::table('import_logs')->where('id', $issueLogId)->first();

    expect($pLog->status)->toBe('FAILED')
        ->and(json_decode((string) $pLog->errors, true))->toBe(['Worker crashed'])
        ->and($iLog->status)->toBe('FAILED')
        ->and(json_decode((string) $iLog->errors, true))->toBe(['Timeout exceeded']);
});

test('imports:fail-stale marks stuck PENDING/PROCESSING imports as FAILED and leaves fresh ones untouched', function () {
    Carbon::setTestNow('2026-12-01 12:00:00');
    $user = UserModel::factory()->create();

    $staleId = (string) Str::uuid();
    $freshId = (string) Str::uuid();
    $completedId = (string) Str::uuid();

    DB::table('import_logs')->insert([
        [
            'id' => $staleId,
            'user_id' => $user->id,
            'filename' => 'stale.csv',
            'type' => 'issues',
            'status' => 'PROCESSING',
            'total_rows' => 0,
            'success_count' => 0,
            'skipped_count' => 0,
            'errors' => json_encode([]),
            'created_at' => now()->subMinutes(45),
            'updated_at' => now()->subMinutes(45),
        ],
        [
            'id' => $freshId,
            'user_id' => $user->id,
            'filename' => 'fresh.csv',
            'type' => 'issues',
            'status' => 'PENDING',
            'total_rows' => 0,
            'success_count' => 0,
            'skipped_count' => 0,
            'errors' => json_encode([]),
            'created_at' => now()->subMinutes(5),
            'updated_at' => now()->subMinutes(5),
        ],
        [
            'id' => $completedId,
            'user_id' => $user->id,
            'filename' => 'done.csv',
            'type' => 'issues',
            'status' => 'COMPLETED',
            'total_rows' => 1,
            'success_count' => 1,
            'skipped_count' => 0,
            'errors' => json_encode([]),
            'created_at' => now()->subHours(2),
            'updated_at' => now()->subHours(2),
        ],
    ]);

    Cache::put('imports:recent', true, now()->addHours(2));

    Artisan::call('imports:fail-stale', ['--minutes' => 30]);

    expect(DB::table('import_logs')->where('id', $staleId)->value('status'))->toBe('FAILED')
        ->and(DB::table('import_logs')->where('id', $freshId)->value('status'))->toBe('PENDING')
        ->and(DB::table('import_logs')->where('id', $completedId)->value('status'))->toBe('COMPLETED')
        ->and(Cache::has('imports:recent'))->toBeTrue();

    // Setelah tidak ada import PENDING/PROCESSING, penanda cache otomatis dibersihkan.
    DB::table('import_logs')->where('id', $freshId)->update(['status' => 'COMPLETED']);
    Artisan::call('imports:fail-stale', ['--minutes' => 30]);
    expect(Cache::has('imports:recent'))->toBeFalse();
});

test('access-logs:prune deletes logs older than retention days and preserves recent logs', function () {
    Carbon::setTestNow('2026-12-01 12:00:00');
    $user = UserModel::factory()->create();

    $oldId = DB::table('user_access_logs')->insertGetId([
        'user_id' => $user->id,
        'method' => 'GET',
        'url' => '/dashboard',
        'accessed_at' => now()->subDays(366),
    ]);

    $recentId = DB::table('user_access_logs')->insertGetId([
        'user_id' => $user->id,
        'method' => 'GET',
        'url' => '/dashboard',
        'accessed_at' => now()->subDays(30),
    ]);

    Artisan::call('access-logs:prune', ['--days' => 365]);

    expect(DB::table('user_access_logs')->where('id', $oldId)->exists())->toBeFalse()
        ->and(DB::table('user_access_logs')->where('id', $recentId)->exists())->toBeTrue();
});

test('ManageStatusUseCase invalidates lookups:statuses cache on create and delete', function () {
    Cache::put('lookups:statuses', ['cached'], 3600);

    $repo = Mockery::mock(StatusRepositoryInterface::class);
    $repo->shouldReceive('save')->once();
    $repo->shouldReceive('delete')->once();

    $useCase = new ManageStatusUseCase($repo);
    $status = $useCase->create(new StatusDTO('Blocked', 'blocked', 'TODO', '#ff0000'));

    expect(Cache::has('lookups:statuses'))->toBeFalse();

    Cache::put('lookups:statuses', ['cached-again'], 3600);
    $useCase->delete($status->getId()->value);

    expect(Cache::has('lookups:statuses'))->toBeFalse();
});

test('WorkloadAccessChecker::isSuperAdmin memoizes per request and clears on flushRequestCache', function () {
    $user = UserModel::factory()->create(['email' => 'normal@bankjatim.co.id']);

    $queries = 0;
    DB::listen(function () use (&$queries): void {
        $queries++;
    });

    expect(WorkloadAccessChecker::isSuperAdmin($user->id))->toBeFalse();
    $afterFirst = $queries;
    expect(WorkloadAccessChecker::isSuperAdmin($user->id))->toBeFalse();
    expect($queries)->toBe($afterFirst);

    WorkloadAccessChecker::flushRequestCache();
    expect(WorkloadAccessChecker::isSuperAdmin($user->id))->toBeFalse();
    expect($queries)->toBeGreaterThan($afterFirst);
});
