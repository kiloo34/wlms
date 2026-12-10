<?php

declare(strict_types=1);

namespace App\Modules\Chat\Application\Queries;

use App\Modules\Chat\Application\Services\ChatAccessChecker;
use App\Modules\Chat\Infrastructure\Persistence\Eloquent\Models\ChatAttachmentModel;
use App\Modules\Chat\Infrastructure\Persistence\Eloquent\Models\ChatMessageModel;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Throwable;

final class GetRoomMessagesQuery
{
    /**
     * @return array{
     *   messages: array<int, array<string, mixed>>,
     *   has_more: bool
     * }
     *
     * @throws AuthorizationException
     */
    public function execute(int $userId, string $roomId, ?string $before = null, int $limit = 50, ?string $beforeId = null): array
    {
        if (! ChatAccessChecker::canAccessRoom($userId, $roomId)) {
            throw new AuthorizationException('Unauthorized access to this chat room.');
        }

        $safeLimit = min(100, max(1, $limit));
        $anchor = null;
        if ($beforeId !== null && Str::isUuid($beforeId)) {
            $anchor = ChatMessageModel::query()
                ->where('chat_room_id', $roomId)
                ->where('id', $beforeId)
                ->first(['id', 'created_at']);
        }

        $beforeTimestamp = null;
        if ($anchor === null && $before !== null && $before !== '') {
            try {
                $beforeTimestamp = Carbon::parse($before)->timezone((string) config('app.timezone', 'UTC'));
            } catch (Throwable) {
                $beforeTimestamp = null;
            }
        }

        $query = ChatMessageModel::query()
            ->with(['sender:id,name', 'attachments'])
            ->where('chat_room_id', $roomId)
            ->when($anchor !== null && $anchor->created_at !== null, function ($q) use ($anchor): void {
                $anchorCreatedAt = $anchor->created_at;
                $anchorId = (string) $anchor->id;
                $q->where(function ($sub) use ($anchorCreatedAt, $anchorId): void {
                    $sub->where('created_at', '<', $anchorCreatedAt)
                        ->orWhere(function ($tie) use ($anchorCreatedAt, $anchorId): void {
                            $tie->where('created_at', '=', $anchorCreatedAt)
                                ->where('id', '<', $anchorId);
                        });
                });
            })
            ->when($anchor === null && $beforeTimestamp !== null, fn ($q) => $q->where('created_at', '<', $beforeTimestamp))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($safeLimit + 1)
            ->get();

        $hasMore = $query->count() > $safeLimit;
        $sliced = $query->take($safeLimit)->reverse()->values();

        $messages = $sliced->map(fn (ChatMessageModel $msg): array => [
            'id' => (string) $msg->id,
            'chat_room_id' => (string) $msg->chat_room_id,
            'sender_id' => (int) $msg->sender_id,
            'sender_name' => (string) ($msg->sender->name ?? 'User'),
            'message' => (string) $msg->message,
            'type' => (string) $msg->type,
            'attachments' => $msg->attachments->map(fn (ChatAttachmentModel $att): array => [
                'id' => (string) $att->id,
                'file_name' => (string) $att->file_name,
                'file_size' => (int) $att->file_size,
                'mime_type' => (string) $att->mime_type,
                'download_url' => "/api/chat/attachments/{$att->id}/download",
            ])->values()->all(),
            'created_at' => $msg->created_at?->toIso8601String(),
        ])->all();

        return [
            'messages' => $messages,
            'has_more' => $hasMore,
        ];
    }
}
