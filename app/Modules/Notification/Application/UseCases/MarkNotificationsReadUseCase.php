<?php

declare(strict_types=1);

namespace App\Modules\Notification\Application\UseCases;

use App\Modules\Notification\Infrastructure\Persistence\Eloquent\Models\NotificationModel;
use Illuminate\Support\Facades\DB;

final class MarkNotificationsReadUseCase
{
    public function execute(int $userId): int
    {
        return (int) DB::transaction(fn (): int => NotificationModel::where('user_id', $userId)
            ->whereNull('read_at')
            ->update(['read_at' => now()])
        );
    }
}
