<?php

declare(strict_types=1);

namespace App\Modules\Chat\Application\UseCases;

use App\Modules\Chat\Application\Queries\GetChatRoomsForUserQuery;
use App\Modules\Chat\Domain\Enums\ChatRoomType;
use App\Modules\Chat\Infrastructure\Persistence\Eloquent\Models\ChatParticipantModel;
use App\Modules\Chat\Infrastructure\Persistence\Eloquent\Models\ChatRoomModel;
use App\Modules\Workload\Application\Services\WorkloadAccessChecker;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class CreateOrGetContextRoomUseCase
{
    public function __construct(
        private readonly GetChatRoomsForUserQuery $roomsQuery,
    ) {}

    /**
     * @return array{room: array<string, mixed>, created: bool}
     *
     * @throws AuthorizationException
     */
    public function execute(int $actorUserId, string $type, string $contextId): array
    {
        if (! in_array($type, [ChatRoomType::WORKSPACE->value, ChatRoomType::PROJECT->value], true)) {
            throw new InvalidArgumentException('Unsupported context room type.');
        }

        $allowed = $type === ChatRoomType::WORKSPACE->value
            ? WorkloadAccessChecker::canViewWorkspace($actorUserId, $contextId)
            : WorkloadAccessChecker::canViewProject($actorUserId, $contextId);

        if (! $allowed) {
            throw new AuthorizationException('Unauthorized access to this context.');
        }

        $table = $type === ChatRoomType::WORKSPACE->value ? 'workspaces' : 'projects';
        $contextName = (string) (DB::table($table)->where('id', $contextId)->value('name') ?? ucfirst($type));

        try {
            [$roomId, $created] = DB::transaction(function () use ($actorUserId, $type, $contextId, $contextName): array {
                $existing = ChatRoomModel::query()
                    ->where('type', $type)
                    ->where('context_id', $contextId)
                    ->first();

                if ($existing) {
                    ChatParticipantModel::query()->firstOrCreate(
                        ['chat_room_id' => $existing->id, 'user_id' => $actorUserId],
                        ['role' => 'member', 'last_read_at' => now()]
                    );

                    return [(string) $existing->id, false];
                }

                $room = ChatRoomModel::query()->create([
                    'type' => $type,
                    'name' => $contextName,
                    'context_id' => $contextId,
                    'direct_pair_key' => null,
                    'created_by' => $actorUserId,
                ]);

                ChatParticipantModel::query()->create([
                    'chat_room_id' => $room->id,
                    'user_id' => $actorUserId,
                    'role' => 'owner',
                    'last_read_at' => now(),
                ]);

                return [(string) $room->id, true];
            });
        } catch (UniqueConstraintViolationException) {
            $existing = ChatRoomModel::query()
                ->where('type', $type)
                ->where('context_id', $contextId)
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
