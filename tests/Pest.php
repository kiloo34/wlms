<?php

use App\Modules\Workload\Application\Services\WorkloadAccessChecker;
use Tests\TestCase;

uses(
    TestCase::class,
    // Illuminate\Foundation\Testing\RefreshDatabase::class,
)->in('Feature');

pest()->afterEach(function (): void {
    WorkloadAccessChecker::flushRequestCache();
})->in('Feature', 'Unit');
