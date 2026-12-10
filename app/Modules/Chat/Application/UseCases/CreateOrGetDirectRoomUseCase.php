<?php

declare(strict_types=1);

namespace App\Modules\Chat\Application\UseCases;

use App\Modules\Chat\Application\Queries\GetChatRoomsForUserQuery;
use App\Modules\Chat\Application\Services\ChatAccessChecker;
use App\Modules\Chat\Domain\Enums\ChatRoomType;
use App\Modules\Chat\Infrastructure\Persistence\Eloquent\Models\ChatParticipantModel;
use App\Modules\Chat\Infrastructure\Persistence\Eloquent\Models\ChatRoomModel;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class CreateOrGetDirectRoomUseCase
{
    public function __construct(
        private readonly GetChatRoomsForUserQuery $roomsQuery,
    ) {}

    /**
     * @return array{room: array<string, mixed>, created: bool}
     */
    public function execute(int $actorUserId, int $targetUserId): array
    {
        if ($actorUserId === $targetUserId) {
            throw new InvalidArgumentException('Cannot start a direct chat with yourself.');
        }

        $targetActive = DB::table('users')
            ->where('id', $targetUserId)
            ->where('status', 'ACTIVE')
            ->exists();

        if (! $targetActive) {
            throw new InvalidArgumentException('Target user is not active.');
        }

        $pairKey = ChatAccessChecker::directPairKey($actorUserId, $targetUserId);

        try {
            [$roomId, $created] = DB::transaction(function () use ($actorUserId, $targetUserId, $pairKey): array {
                $existing = ChatRoomModel::query()
                    ->where('direct_pair_key', $pairKey)
                    ->first();

                if ($existing) {
                    ChatParticipantModel::query()->firstOrCreate(
                        ['chat_room_id' => $existing->id, 'user_id' => $actorUserId],
                        ['role' => 'member', 'last_read_at' => now()]
                    );

                    return [(string) $existing->id, false];
                }

                $room = ChatRoomModel::query()->create([
                    'type' => ChatRoomType::DIRECT->value,
                    'name' => null,
                    'context_id' => null,
                    'direct_pair_key' => $pairKey,
                    'created_by' => $actorUserId,
                ]);

                $now = now();
                foreach ([$actorUserId, $targetUserId] as $uid) {
                    ChatParticipantModel::query()->create([
                        'chat_room_id' => $room->id,
                        'user_id' => $uid,
                        'role' => $uid === $actorUserId ? 'owner' : 'member',
                        'last_read_at' => $uid === $actorUserId ? $now : null,
                    ]);
                }

                return [(string) $room->id, true];
            });
        } catch (UniqueConstraintViolationException) {
            $existing = ChatRoomModel::query()
                ->where('direct_pair_key', $pairKey)
                ->firstOrFail();

            try {
                ChatParticipantModel::query()->firstOrCreate(
                    ['chat_room_id' => $existing->id, 'user_id' => $actorUserId],
                    ['role' => 'member', 'last_read_at' => now()]
                );
            } catch (UniqueConstraintViolationException) {
            }

            $roomId = (string) $existing->id;
            $created = false;
        }

        $rooms = $this->roomsQuery->execute($actorUserId, $roomId);

        return [
            'room' => $rooms[0],
            'created' => $created,
        ];
    }
}
