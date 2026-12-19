<?php

declare(strict_types=1);

use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\RoleModel;
use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\UserAccessLogModel;
use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\UserModel;
use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\UserRoleModel;
use App\Modules\Workload\Application\Jobs\ImportIssuesJob;
use App\Modules\Workload\Application\Jobs\ImportProjectsJob;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

afterEach(function (): void {
    Carbon::setTestNow();
});

test('LP-06: ImportProjectsJob and ImportIssuesJob implement ShouldBeUnique with deterministic uniqueId and WithoutOverlapping middleware', function (): void {
    $workspaceId = (string) Str::uuid();
    $importLogId = (string) Str::uuid();

    $projectsJob = new ImportProjectsJob('imports/projects.csv', $workspaceId, $importLogId);
    $projectsJobNoLog = new ImportProjectsJob('imports/projects.csv', $workspaceId);

    expect($projectsJob)->toBeInstanceOf(ShouldBeUnique::class)
        ->and($projectsJob->uniqueFor)->toBe(300)
        ->and($projectsJob->uniqueId())->toBe("import-projects:{$importLogId}")
        ->and($projectsJobNoLog->uniqueId())->toBe('import-projects:'.md5('imports/projects.csv'));

    $projectsMiddleware = $projectsJob->middleware();
    expect($projectsMiddleware)->toHaveCount(1)
        ->and($projectsMiddleware[0])->toBeInstanceOf(WithoutOverlapping::class)
        ->and($projectsMiddleware[0]->key)->toBe("import:projects:{$workspaceId}")
        ->and($projectsMiddleware[0]->expiresAfter)->toBe(180)
        ->and($projectsMiddleware[0]->releaseAfter)->toBe(15);

    $issuesJob = new ImportIssuesJob('imports/issues.csv', '42', $importLogId);
    $issuesJobNoLog = new ImportIssuesJob('imports/issues.csv', '42');

    expect($issuesJob)->toBeInstanceOf(ShouldBeUnique::class)
        ->and($issuesJob->uniqueFor)->toBe(300)
        ->and($issuesJob->uniqueId())->toBe("import-issues:{$importLogId}")
        ->and($issuesJobNoLog->uniqueId())->toBe('import-issues:'.md5('imports/issues.csv'));

    $issuesMiddleware = $issuesJob->middleware();
    expect($issuesMiddleware)->toHaveCount(1)
        ->and($issuesMiddleware[0])->toBeInstanceOf(WithoutOverlapping::class)
        ->and($issuesMiddleware[0]->key)->toBe('import:issues:42')
        ->and($issuesMiddleware[0]->expiresAfter)->toBe(180)
        ->and($issuesMiddleware[0]->releaseAfter)->toBe(15);
});

test('LP-07: ImportWorkloadController rejects concurrent submit while lock is held and releases lock afterward', function (): void {
    Storage::fake('local');
    Bus::fake();

    $user = UserModel::factory()->create();
    $adminRole = RoleModel::firstOrCreate(
        ['name' => 'Superadmin'],
        ['id' => (string) Str::uuid(), 'scope' => 'GLOBAL']
    );
    UserRoleModel::create([
        'id' => (string) Str::uuid(),
        'user_id' => $user->id,
        'role_id' => $adminRole->id,
    ]);

    $workspaceId = (string) Str::uuid();
    $lockKey = "import:submit:{$user->id}:projects";
    $heldLock = Cache::lock($lockKey, 10);
    expect($heldLock->get())->toBeTrue();

    try {
        $webFile = UploadedFile::fake()->create('projects.csv', 10, 'text/csv');
        $webResponse = $this->actingAs($user)->post('/admin/import-workload', [
            'type' => 'projects',
            'workspace_id' => $workspaceId,
            'file' => $webFile,
        ]);
        $webResponse->assertSessionHasErrors(['file']);

        $jsonFile = UploadedFile::fake()->create('projects.csv', 10, 'text/csv');
        $jsonResponse = $this->actingAs($user)->postJson('/admin/import-workload', [
            'type' => 'projects',
            'workspace_id' => $workspaceId,
            'file' => $jsonFile,
        ]);
        $jsonResponse->assertStatus(429)
            ->assertJsonPath('message', 'Impor sebelumnya masih sedang diproses, silakan tunggu beberapa detik.');

        Bus::assertNothingDispatched();
    } finally {
        $heldLock->release();
    }

    $nextFile = UploadedFile::fake()->create('projects.csv', 10, 'text/csv');
    $okResponse = $this->actingAs($user)->post('/admin/import-workload', [
        'type' => 'projects',
        'workspace_id' => $workspaceId,
        'file' => $nextFile,
    ]);
    $okResponse->assertSessionHasNoErrors()
        ->assertRedirect();

    Bus::assertDispatched(ImportProjectsJob::class);

    // Lock must be released after completion so the caller can immediately acquire it again.
    $reacquired = Cache::lock($lockKey, 10);
    expect($reacquired->get())->toBeTrue();
    $reacquired->release();
});

test('LP-08: ChatController::downloadAttachment redirects to signed URL on non-local disk and streams on local disk', function (): void {
    $sender = UserModel::factory()->create(['status' => 'ACTIVE']);
    $peer = UserModel::factory()->create(['status' => 'ACTIVE']);

    $roomRes = $this->actingAs($sender)
        ->postJson('/api/chat/rooms/direct', ['target_user_id' => $peer->id])
        ->assertStatus(201);
    $roomId = (string) $roomRes->json('data.id');

    // Non-local (s3) disk -> HTTP 302 redirect to temporary signed URL
    Storage::fake('s3');
    config(['filesystems.default' => 's3']);

    $s3File = UploadedFile::fake()->createWithContent('cloud-spec.pdf', '%PDF-1.4 cloud');
    $s3Upload = $this->actingAs($sender)
        ->post("/api/chat/rooms/{$roomId}/attachments", ['file' => $s3File])
        ->assertStatus(201);
    $s3DownloadUrl = (string) $s3Upload->json('data.attachments.0.download_url');

    $redirectResponse = $this->actingAs($peer)->get($s3DownloadUrl);
    $redirectResponse->assertStatus(302);
    expect((string) $redirectResponse->headers->get('Location'))->toContain('expiration=');

    // Local disk -> HTTP 200 streamed download fallback
    Storage::fake('local');
    config(['filesystems.default' => 'local']);

    $localFile = UploadedFile::fake()->createWithContent('local-spec.pdf', '%PDF-1.4 local');
    $localUpload = $this->actingAs($sender)
        ->post("/api/chat/rooms/{$roomId}/attachments", ['file' => $localFile])
        ->assertStatus(201);
    $localDownloadUrl = (string) $localUpload->json('data.attachments.0.download_url');

    $streamResponse = $this->actingAs($peer)->get($localDownloadUrl);
    $streamResponse->assertStatus(200);
    expect($streamResponse->streamedContent())->toBe('%PDF-1.4 local');
});

test('LP-09: model:prune prunes UserAccessLogModel records older than 365 days and preserves recent ones', function (): void {
    Carbon::setTestNow('2026-12-19 10:00:00');
    $user = UserModel::factory()->create();

    $oldLog = UserAccessLogModel::query()->create([
        'user_id' => $user->id,
        'method' => 'GET',
        'url' => '/old-page',
        'accessed_at' => now()->subDays(366),
    ]);

    $recentLog = UserAccessLogModel::query()->create([
        'user_id' => $user->id,
        'method' => 'GET',
        'url' => '/recent-page',
        'accessed_at' => now()->subDays(30),
    ]);

    Artisan::call('model:prune', ['--model' => [UserAccessLogModel::class]]);

    expect(UserAccessLogModel::query()->whereKey($oldLog->id)->exists())->toBeFalse()
        ->and(UserAccessLogModel::query()->whereKey($recentLog->id)->exists())->toBeTrue();
});
