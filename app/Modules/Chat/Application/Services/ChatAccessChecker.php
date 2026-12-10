<?php

declare(strict_types=1);

namespace App\Modules\Chat\Application\Services;

use App\Modules\Chat\Domain\Enums\ChatRoomType;
use App\Modules\Workload\Application\Services\WorkloadAccessChecker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ChatAccessChecker
{
    public static function canAccessRoom(int|string $userId, string $roomId): bool
    {
        if (! Str::isUuid($roomId)) {
            return false;
        }

        $isActive = DB::table('users')
            ->where('id', $userId)
            ->where('status', 'ACTIVE')
            ->exists();

        if (! $isActive) {
            return false;
        }

        $room = DB::table('chat_rooms')
            ->where('id', $roomId)
            ->first(['id', 'type', 'context_id']);

        if (! $room) {
            return false;
        }

        return match ((string) $room->type) {
            ChatRoomType::DIRECT->value => DB::table('chat_participants')
                ->where('chat_room_id', $roomId)
                ->where('user_id', $userId)
                ->exists(),
            ChatRoomType::WORKSPACE->value => ! empty($room->context_id)
                && WorkloadAccessChecker::canViewWorkspace($userId, (string) $room->context_id),
            ChatRoomType::PROJECT->value => ! empty($room->context_id)
                && WorkloadAccessChecker::canViewProject($userId, (string) $room->context_id),
            default => false,
        };
    }

    public static function directPairKey(int $userA, int $userB): string
    {
        return min($userA, $userB).':'.max($userA, $userB);
    }
}
