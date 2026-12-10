<?php

declare(strict_types=1);

namespace App\Modules\Chat\Application\UseCases;

use App\Modules\Chat\Application\Services\ChatAccessChecker;
use App\Modules\Chat\Infrastructure\Broadcasting\ChatRoomRead;
use App\Modules\Chat\Infrastructure\Persistence\Eloquent\Models\ChatParticipantModel;
use Illuminate\Auth\Access\AuthorizationException;

final class MarkRoomAsReadUseCase
{
    /**
     * @throws AuthorizationException
     */
    public function execute(int $userId, string $roomId): void
    {
        if (! ChatAccessChecker::canAccessRoom($userId, $roomId)) {
            throw new AuthorizationException('Unauthorized access to this chat room.');
        }

        $now = now();

        ChatParticipantModel::query()->updateOrCreate(
            ['chat_room_id' => $roomId, 'user_id' => $userId],
            ['last_read_at' => $now]
        );

        ChatRoomRead::dispatch($roomId, $userId, $now->toIso8601String());
    }
}
