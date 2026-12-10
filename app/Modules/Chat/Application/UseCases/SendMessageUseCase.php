<?php

declare(strict_types=1);

namespace App\Modules\Chat\Application\UseCases;

use App\Modules\Chat\Application\Services\ChatAccessChecker;
use App\Modules\Chat\Infrastructure\Broadcasting\ChatMessageSent;
use App\Modules\Chat\Infrastructure\Broadcasting\ChatRoomUpdated;
use App\Modules\Chat\Infrastructure\Persistence\Eloquent\Models\ChatMessageModel;
use App\Modules\Chat\Infrastructure\Persistence\Eloquent\Models\ChatParticipantModel;
use App\Modules\Chat\Infrastructure\Persistence\Eloquent\Models\ChatRoomModel;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class SendMessageUseCase
{
    /**
     * @return array<string, mixed>
     *
     * @throws AuthorizationException
     */
    public function execute(int $senderId, string $roomId, string $message): array
    {
        if (! ChatAccessChecker::canAccessRoom($senderId, $roomId)) {
            throw new AuthorizationException('Unauthorized access to this chat room.');
        }

        $trimmed = trim($message);

        /** @var ChatMessageModel $created */
        $created = DB::transaction(function () use ($senderId, $roomId, $trimmed): ChatMessageModel {
            $now = now();

            $msg = ChatMessageModel::query()->create([
                'chat_room_id' => $roomId,
                'sender_id' => $senderId,
                'message' => $trimmed,
                'type' => 'text',
            ]);

            ChatParticipantModel::query()->updateOrCreate(
                ['chat_room_id' => $roomId, 'user_id' => $senderId],
                ['last_read_at' => $now]
            );

            ChatRoomModel::query()
                ->where('id', $roomId)
                ->update(['updated_at' => $now]);

            ChatMessageSent::dispatch($roomId, (string) $msg->id, $senderId);

            $recipientIds = ChatParticipantModel::query()
                ->where('chat_room_id', $roomId)
                ->where('user_id', '!=', $senderId)
                ->pluck('user_id');

            foreach ($recipientIds as $recipientId) {
                ChatRoomUpdated::dispatch((int) $recipientId, $roomId, (string) $msg->id);
            }

            return $msg->load('sender:id,name');
        });

        return [
            'id' => (string) $created->id,
            'chat_room_id' => (string) $created->chat_room_id,
            'sender_id' => (int) $created->sender_id,
            'sender_name' => (string) ($created->sender->name ?? 'User'),
            'message' => (string) $created->message,
            'type' => (string) $created->type,
            'attachments' => [],
            'created_at' => $created->created_at?->toIso8601String(),
        ];
    }
}
