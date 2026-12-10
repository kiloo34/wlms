<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

test('worklogs has a composite index for the daily-hours check (author_id, started_at)', function () {
    expect(Schema::hasIndex('worklogs', ['author_id', 'started_at']))->toBeTrue();
});
