<?php

declare(strict_types=1);

use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Context::flush();
});

afterEach(function (): void {
    Context::flush();
});

it('attaches request context and echoes valid sanitized X-Request-Id header', function (): void {
    $user = UserModel::factory()->create();

    $response = $this->actingAs($user)
        ->withHeader('X-Request-Id', 'trace-req_123.abc')
        ->get(route('home'));

    $response->assertOk();
    $response->assertHeader('X-Request-Id', 'trace-req_123.abc');

    expect(Context::get('request_id'))->toBe('trace-req_123.abc')
        ->and(Context::get('method'))->toBe('GET')
        ->and(Context::get('path'))->toBe('/')
        ->and(Context::get('user_id'))->toBe($user->id);
});

it('truncates long X-Request-Id to 64 chars and regenerates uuid when sanitized header is empty', function (): void {
    $longHeader = str_repeat('a', 80);

    $truncatedResponse = $this->withHeader('X-Request-Id', $longHeader)->get(route('home'));
    $truncatedResponse->assertOk();

    $expectedTruncated = str_repeat('a', 64);
    $truncatedResponse->assertHeader('X-Request-Id', $expectedTruncated);
    expect(Context::get('request_id'))->toBe($expectedTruncated);

    Context::flush();

    $invalidResponse = $this->withHeader('X-Request-Id', "  !@#$%^&*()\t  ")->get(route('home'));
    $invalidResponse->assertOk();

    $generatedId = $invalidResponse->headers->get('X-Request-Id');
    expect($generatedId)->toBeString()
        ->and(Str::isUuid((string) $generatedId))->toBeTrue()
        ->and(Context::get('request_id'))->toBe($generatedId);
});

it('captures workspaceId, projectId, and Sanctum user_id into Context', function (): void {
    $user = UserModel::factory()->create();
    $token = $user->createToken('wave1-test')->plainTextToken;
    $workspaceId = (string) Str::uuid();
    $projectId = (string) Str::uuid();

    $wsResponse = $this->withToken($token)
        ->getJson("/api/workspaces/{$workspaceId}/projects");

    $wsResponse->assertHeader('X-Request-Id');
    expect(Context::get('workspace_id'))->toBe($workspaceId)
        ->and(Context::get('user_id'))->toBe($user->id)
        ->and(Context::get('method'))->toBe('GET')
        ->and(Context::get('path'))->toBe("/api/workspaces/{$workspaceId}/projects");

    Context::flush();

    $projectResponse = $this->withToken($token)
        ->getJson("/api/projects/{$projectId}/issues/similar");

    $projectResponse->assertHeader('X-Request-Id');
    expect(Context::get('project_id'))->toBe($projectId)
        ->and(Context::get('user_id'))->toBe($user->id)
        ->and(Context::get('path'))->toBe("/api/projects/{$projectId}/issues/similar");
});

it('enables full Eloquent strict mode in non-production testing environment', function (): void {
    expect(Model::preventsLazyLoading())->toBeTrue()
        ->and(Model::preventsSilentlyDiscardingAttributes())->toBeTrue()
        ->and(Model::preventsAccessingMissingAttributes())->toBeTrue();
});
