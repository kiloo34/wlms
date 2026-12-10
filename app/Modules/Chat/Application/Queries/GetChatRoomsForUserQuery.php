<?php

declare(strict_types=1);

namespace App\Modules\Chat\Application\Queries;

use App\Modules\Chat\Domain\Enums\ChatRoomType;
use App\Modules\Chat\Infrastructure\Persistence\Eloquent\Models\ChatMessageModel;
use App\Modules\Chat\Infrastructure\Persistence\Eloquent\Models\ChatParticipantModel;
use App\Modules\Chat\Infrastructure\Persistence\Eloquent\Models\ChatRoomModel;
use Illuminate\Support\Carbon;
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

        if ($directRoomIds === [] && $workspaceMap === [] && $projectMap === []) {
            return [];
        }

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

        // Ambil 1 pesan terakhir non-deleted tiap room via window function agar hemat memori.
        $rankedSub = DB::table('chat_messages')
            ->select('id')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY chat_room_id ORDER BY created_at DESC, id DESC) AS rn')
            ->whereIn('chat_room_id', $roomIds)
            ->whereNull('deleted_at');

        $latestMessageIds = DB::query()
            ->fromSub($rankedSub, 'ranked_messages')
            ->where('rn', 1)
            ->pluck('id')
            ->all();

        $latestMessages = $latestMessageIds === []
            ? collect()
            : ChatMessageModel::query()
                ->with('sender:id,name')
                ->whereIn('id', $latestMessageIds)
                ->get()
                ->keyBy('chat_room_id');

        // Hitung unread message per room langsung di SQL (non-deleted).
        $unreadCounts = DB::table('chat_messages as cm')
            ->leftJoin('chat_participants as cp', function ($join) use ($userId): void {
                $join->on('cp.chat_room_id', '=', 'cm.chat_room_id')
                    ->where('cp.user_id', '=', $userId);
            })
            ->whereIn('cm.chat_room_id', $roomIds)
            ->whereNull('cm.deleted_at')
            ->where('cm.sender_id', '!=', $userId)
            ->where(function ($q): void {
                $q->whereNull('cp.last_read_at')
                    ->orWhereColumn('cm.created_at', '>', 'cp.last_read_at');
            })
            ->groupBy('cm.chat_room_id')
            ->select('cm.chat_room_id as chat_room_id', DB::raw('COUNT(*) as unread_count'))
            ->pluck('unread_count', 'chat_room_id')
            ->map(fn ($count): int => (int) $count)
            ->all();

        $peerReadMap = DB::table('chat_participants')
            ->whereIn('chat_room_id', $roomIds)
            ->where('user_id', '!=', $userId)
            ->whereNotNull('last_read_at')
            ->groupBy('chat_room_id')
            ->select('chat_room_id', DB::raw('MAX(last_read_at) as peer_last_read_at'))
            ->pluck('peer_last_read_at', 'chat_room_id')
            ->map(fn ($ts): ?string => $ts !== null ? Carbon::parse((string) $ts)->toIso8601String() : null)
            ->all();

        $formatted = $rooms->map(function (ChatRoomModel $room) use (
            $workspaceMap,
            $projectMap,
            $peersByRoom,
            $latestMessages,
            $unreadCounts,
            $peerReadMap,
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
                'peer_last_read_at' => $peerReadMap[$roomId] ?? null,
                'last_message' => $lastMessagePayload,
                'updated_at' => $sortAt,
            ];
        })->all();

        usort($formatted, fn (array $a, array $b): int => strcmp((string) ($b['updated_at'] ?? ''), (string) ($a['updated_at'] ?? '')));

        return $formatted;
    }
}
