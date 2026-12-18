<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application\UseCases\Auth;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class RevokeOtherUserSessionsCommand
{
    public function execute(int|string $userId, string $currentSessionId): void
    {
        if (! Schema::hasTable('sessions')) {
            return;
        }

        DB::table('sessions')
            ->where('user_id', $userId)
            ->where('id', '!=', $currentSessionId)
            ->delete();
    }
}
