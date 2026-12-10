<?php

declare(strict_types=1);

namespace App\Modules\Chat\Application\Services;

use App\Modules\Chat\Domain\Enums\ChatRoomType;
use App\Modules\Chat\Infrastructure\Broadcasting\ChatMessageSent;
use App\Modules\Chat\Infrastructure\Broadcasting\ChatRoomUpdated;
use App\Modules\Chat\Infrastructure\Persistence\Eloquent\Models\ChatAttachmentModel;
use App\Modules\Chat\Infrastructure\Persistence\Eloquent\Models\ChatMessageModel;
use App\Modules\Chat\Infrastructure\Persistence\Eloquent\Models\ChatParticipantModel;
use App\Modules\Chat\Infrastructure\Persistence\Eloquent\Models\ChatRoomModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ChatMessageRecorder
{
    /**
     * @param  array{file_path: string, file_name: string, file_size: int, mime_type: string}|null  $attachment
     * @return array<string, mixed>
     */
    public function record(
        int $senderId,
        string $roomId,
        string $message,
        string $type = 'text',
        ?array $attachment = null,
    ): array {
        /** @var array{msg: ChatMessageModel, att: ChatAttachmentModel|null, recipientIds: list<int>} $created */
        $created = DB::transaction(function () use ($senderId, $roomId, $message, $type, $attachment): array {
            $now = now();

            $msg = ChatMessageModel::query()->create([
                'chat_room_id' => $roomId,
                'sender_id' => $senderId,
                'message' => $message,
                'type' => $type,
            ]);

            $att = null;
            if ($attachment !== null) {
                $att = ChatAttachmentModel::query()->create([
                    'chat_message_id' => $msg->id,
                    'file_path' => $attachment['file_path'],
                    'file_name' => $attachment['file_name'],
                    'file_size' => $attachment['file_size'],
                    'mime_type' => $attachment['mime_type'],
                ]);
            }

            ChatParticipantModel::query()->updateOrCreate(
                ['chat_room_id' => $roomId, 'user_id' => $senderId],
                ['last_read_at' => $now]
            );

            ChatRoomModel::query()
                ->where('id', $roomId)
                ->update(['updated_at' => $now]);

            $room = ChatRoomModel::query()->find($roomId, ['id', 'type', 'context_id']);

            return [
                'msg' => $msg->load('sender:id,name'),
                'att' => $att,
                'recipientIds' => $this->resolveActiveRecipientIds($room, $senderId),
            ];
        });

        $msg = $created['msg'];
        $att = $created['att'];

        try {
            ChatMessageSent::dispatch($roomId, (string) $msg->id, $senderId);
            foreach ($created['recipientIds'] as $recipientId) {
                ChatRoomUpdated::dispatch($recipientId, $roomId, (string) $msg->id);
            }
        } catch (Throwable $e) {
            Log::warning('Chat broadcast failed.', [
                'room_id' => $roomId,
                'error' => $e->getMessage(),
            ]);
        }

        return [
            'id' => (string) $msg->id,
            'chat_room_id' => (string) $msg->chat_room_id,
            'sender_id' => (int) $msg->sender_id,
            'sender_name' => (string) ($msg->sender->name ?? 'User'),
            'message' => (string) $msg->message,
            'type' => (string) $msg->type,
            'attachments' => $att !== null ? [
                [
                    'id' => (string) $att->id,
                    'file_name' => (string) $att->file_name,
                    'file_size' => (int) $att->file_size,
                    'mime_type' => (string) $att->mime_type,
                    'download_url' => "/api/chat/attachments/{$att->id}/download",
                ],
            ] : [],
            'created_at' => $msg->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return list<int>
     */
    private function resolveActiveRecipientIds(?ChatRoomModel $room, int $senderId): array
    {
        if (! $room) {
            return [];
        }

        $candidateIds = ChatParticipantModel::query()
            ->where('chat_room_id', $room->id)
            ->where('user_id', '!=', $senderId)
            ->pluck('user_id')
            ->all();

        $contextId = $room->context_id ? (string) $room->context_id : null;

        if ($room->type === ChatRoomType::WORKSPACE->value && $contextId !== null) {
            $memberIds = DB::table('workspace_members')
                ->where('workspace_id', $contextId)
                ->pluck('user_id')
                ->all();
            $candidateIds = [...$candidateIds, ...$memberIds];
        } elseif ($room->type === ChatRoomType::PROJECT->value && $contextId !== null) {
            $project = DB::table('projects')
                ->where('id', $contextId)
                ->whereNull('deleted_at')
                ->first(['workspace_id', 'lead_id']);

            if ($project) {
                $wsMemberIds = DB::table('workspace_members')
                    ->where('workspace_id', $project->workspace_id)
                    ->pluck('user_id')
                    ->all();
                $assigneeIds = DB::table('issues')
                    ->where('project_id', $contextId)
                    ->whereNull('deleted_at')
                    ->whereNotNull('assignee_id')
                    ->pluck('assignee_id')
                    ->all();

                $candidateIds = [
                    ...$candidateIds,
                    ...$wsMemberIds,
                    ...$assigneeIds,
                    ...($project->lead_id !== null ? [$project->lead_id] : []),
                ];
            }
        }

        $uniqueIds = array_values(array_filter(
            array_unique(array_map('intval', $candidateIds)),
            fn (int $id): bool => $id > 0 && $id !== $senderId,
        ));

        if ($uniqueIds === []) {
            return [];
        }

        return array_values(array_map(
            'intval',
            DB::table('users')
                ->whereIn('id', $uniqueIds)
                ->where('status', 'ACTIVE')
                ->pluck('id')
                ->all(),
        ));
    }
}
