<?php

declare(strict_types=1);

namespace App\Modules\Chat\Application\Queries;

use App\Modules\Chat\Domain\Enums\ChatRoomType;
use App\Modules\Chat\Infrastructure\Persistence\Eloquent\Models\ChatMessageModel;
use App\Modules\Chat\Infrastructure\Persistence\Eloquent\Models\ChatParticipantModel;
use App\Modules\Chat\Infrastructure\Persistence\Eloquent\Models\ChatRoomModel;
use Illuminate\Support\Facades\DB;

final class GetChatRoomsForUserQuery
{
    public function __construct(
        private readonly GetAccessibleChatContextsQuery $contextsQuery,
    ) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function execute(int $userId, ?string $onlyRoomId = null): array
    {
        $contexts = $this->contextsQuery->execute($userId);
        $workspaceMap = [];
        foreach ($contexts['workspaces'] as $ws) {
            $workspaceMap[$ws['id']] = $ws;
        }
        $projectMap = [];
        foreach ($contexts['projects'] as $proj) {
            $projectMap[$proj['id']] = $proj;
        }

        $directRoomIds = ChatParticipantModel::query()
            ->where('user_id', $userId)
            ->pluck('chat_room_id')
            ->all();

        $rooms = ChatRoomModel::query()
            ->when($onlyRoomId !== null, fn ($q) => $q->where('id', $onlyRoomId))
            ->where(function ($q) use ($directRoomIds, $workspaceMap, $projectMap): void {
                if ($directRoomIds !== []) {
                    $q->orWhere(function ($dq) use ($directRoomIds): void {
                        $dq->where('type', ChatRoomType::DIRECT->value)
                            ->whereIn('id', $directRoomIds);
                    });
                }
                if ($workspaceMap !== []) {
                    $q->orWhere(function ($wq) use ($workspaceMap): void {
                        $wq->where('type', ChatRoomType::WORKSPACE->value)
                            ->whereIn('context_id', array_keys($workspaceMap));
                    });
                }
                if ($projectMap !== []) {
                    $q->orWhere(function ($pq) use ($projectMap): void {
                        $pq->where('type', ChatRoomType::PROJECT->value)
                            ->whereIn('context_id', array_keys($projectMap));
                    });
                }
            })
            ->get();

        if ($rooms->isEmpty()) {
            return [];
        }

        $roomIds = $rooms->pluck('id')->all();

        $myLastReadMap = ChatParticipantModel::query()
            ->where('user_id', $userId)
            ->whereIn('chat_room_id', $roomIds)
            ->pluck('last_read_at', 'chat_room_id')
            ->all();

        // Peer names untuk room 1-on-1 (direct).
        $directIds = $rooms->where('type', ChatRoomType::DIRECT->value)->pluck('id')->all();
        $peersByRoom = [];
        if ($directIds !== []) {
            $peerRows = DB::table('chat_participants')
                ->join('users', 'users.id', '=', 'chat_participants.user_id')
                ->leftJoin('org_units', 'org_units.id', '=', 'users.org_unit_id')
                ->whereIn('chat_participants.chat_room_id', $directIds)
                ->where('chat_participants.user_id', '!=', $userId)
                ->get([
                    'chat_participants.chat_room_id',
                    'users.name as user_name',
                    'org_units.name as org_unit_name',
                ]);

            foreach ($peerRows as $peer) {
                $peersByRoom[(string) $peer->chat_room_id] = $peer;
            }
        }

        // Ambil pesan terakhir tiap room (non-deleted) dalam satu batch.
        $latestMessages = ChatMessageModel::query()
            ->with('sender:id,name')
            ->whereIn('chat_room_id', $roomIds)
            ->orderByDesc('created_at')
            ->get()
            ->unique('chat_room_id')
            ->keyBy('chat_room_id');

        // Hitung unread message per room.
        $unreadCounts = [];
        $unreadCandidates = ChatMessageModel::query()
            ->whereIn('chat_room_id', $roomIds)
            ->where('sender_id', '!=', $userId)
            ->get(['chat_room_id', 'created_at']);

        foreach ($unreadCandidates as $msg) {
            $roomId = (string) $msg->chat_room_id;
            $lastRead = $myLastReadMap[$roomId] ?? null;
            if ($lastRead === null || ($msg->created_at !== null && $msg->created_at->gt($lastRead))) {
                $unreadCounts[$roomId] = ($unreadCounts[$roomId] ?? 0) + 1;
            }
        }

        $formatted = $rooms->map(function (ChatRoomModel $room) use (
            $workspaceMap,
            $projectMap,
            $peersByRoom,
            $latestMessages,
            $unreadCounts,
        ): array {
            $roomId = (string) $room->id;
            $type = (string) $room->type;
            $contextId = $room->context_id ? (string) $room->context_id : null;

            [$name, $subtitle] = match ($type) {
                ChatRoomType::DIRECT->value => [
                    (string) ($peersByRoom[$roomId]->user_name ?? 'Direct Chat'),
                    isset($peersByRoom[$roomId]->org_unit_name) ? (string) $peersByRoom[$roomId]->org_unit_name : 'Direct',
                ],
                ChatRoomType::WORKSPACE->value => [
                    (string) ($workspaceMap[$contextId ?? '']['name'] ?? $room->name ?? 'Workspace'),
                    'Workspace',
                ],
                ChatRoomType::PROJECT->value => [
                    isset($projectMap[$contextId ?? ''])
                        ? "[{$projectMap[$contextId]['key']}] {$projectMap[$contextId]['name']}"
                        : (string) ($room->name ?? 'Project'),
                    'Project',
                ],
                default => [(string) ($room->name ?? 'Chat'), 'Chat'],
            };

            /** @var ChatMessageModel|null $last */
            $last = $latestMessages->get($roomId);
            $lastMessagePayload = $last ? [
                'id' => (string) $last->id,
                'message' => (string) $last->message,
                'sender_id' => (int) $last->sender_id,
                'sender_name' => (string) ($last->sender->name ?? 'User'),
                'created_at' => $last->created_at?->toIso8601String(),
            ] : null;

            $sortAt = $last?->created_at?->toIso8601String() ?? $room->updated_at?->toIso8601String();

            return [
                'id' => $roomId,
                'type' => $type,
                'name' => $name,
                'subtitle' => $subtitle,
                'context_id' => $contextId,
                'unread_count' => (int) ($unreadCounts[$roomId] ?? 0),
                'last_message' => $lastMessagePayload,
                'updated_at' => $sortAt,
            ];
        })->all();

        usort($formatted, fn (array $a, array $b): int => strcmp((string) ($b['updated_at'] ?? ''), (string) ($a['updated_at'] ?? '')));

        return $formatted;
    }
}
