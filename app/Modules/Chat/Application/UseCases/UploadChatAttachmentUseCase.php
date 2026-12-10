<?php

declare(strict_types=1);

namespace App\Modules\Chat\Application\UseCases;

use App\Modules\Chat\Application\Services\ChatAccessChecker;
use App\Modules\Chat\Infrastructure\Broadcasting\ChatMessageSent;
use App\Modules\Chat\Infrastructure\Broadcasting\ChatRoomUpdated;
use App\Modules\Chat\Infrastructure\Persistence\Eloquent\Models\ChatAttachmentModel;
use App\Modules\Chat\Infrastructure\Persistence\Eloquent\Models\ChatMessageModel;
use App\Modules\Chat\Infrastructure\Persistence\Eloquent\Models\ChatParticipantModel;
use App\Modules\Chat\Infrastructure\Persistence\Eloquent\Models\ChatRoomModel;
use App\Modules\Workload\Infrastructure\Config\WorkloadSettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

final class UploadChatAttachmentUseCase
{
    /**
     * @return array<string, mixed>
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function execute(
        int $senderId,
        string $roomId,
        string $localTempPath,
        string $originalFilename,
        string $extension,
        int $fileSize,
        string $mimeType,
        ?string $caption = null,
    ): array {
        if (! ChatAccessChecker::canAccessRoom($senderId, $roomId)) {
            throw new AuthorizationException('Unauthorized access to this chat room.');
        }

        $settings = WorkloadSettings::all();
        $maxBytes = (int) $settings['attachment_max_mb'] * 1024 * 1024;

        if ($fileSize > $maxBytes) {
            throw ValidationException::withMessages([
                'file' => "Ukuran file melebihi batas {$settings['attachment_max_mb']} MB.",
            ]);
        }

        $normalizedExt = strtolower($extension);
        if (! in_array($normalizedExt, $settings['attachment_allowed_extensions'], true)) {
            throw ValidationException::withMessages([
                'file' => 'Ekstensi file tidak diizinkan.',
            ]);
        }

        $stream = @fopen($localTempPath, 'rb');
        if ($stream === false) {
            throw new RuntimeException('Failed to read uploaded attachment stream.');
        }

        $storedPath = "chat-attachments/{$roomId}/".Str::uuid().'.'.$normalizedExt;

        try {
            $written = Storage::disk()->put($storedPath, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if (! $written) {
            throw new RuntimeException('Failed to store chat attachment.');
        }

        $safeMime = $mimeType !== '' ? $mimeType : 'application/octet-stream';
        $messageText = ($caption !== null && trim($caption) !== '') ? trim($caption) : $originalFilename;

        try {
            /** @var array{msg: ChatMessageModel, att: ChatAttachmentModel} $created */
            $created = DB::transaction(function () use (
                $senderId,
                $roomId,
                $messageText,
                $storedPath,
                $originalFilename,
                $fileSize,
                $safeMime,
            ): array {
                $now = now();

                $msg = ChatMessageModel::query()->create([
                    'chat_room_id' => $roomId,
                    'sender_id' => $senderId,
                    'message' => $messageText,
                    'type' => 'file',
                ]);

                $att = ChatAttachmentModel::query()->create([
                    'chat_message_id' => $msg->id,
                    'file_path' => $storedPath,
                    'file_name' => $originalFilename,
                    'file_size' => $fileSize,
                    'mime_type' => $safeMime,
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

                return [
                    'msg' => $msg->load('sender:id,name'),
                    'att' => $att,
                ];
            });
        } catch (Throwable $e) {
            Storage::disk()->delete($storedPath);
            throw $e;
        }

        $msg = $created['msg'];
        $att = $created['att'];

        return [
            'id' => (string) $msg->id,
            'chat_room_id' => (string) $msg->chat_room_id,
            'sender_id' => (int) $msg->sender_id,
            'sender_name' => (string) ($msg->sender->name ?? 'User'),
            'message' => (string) $msg->message,
            'type' => (string) $msg->type,
            'attachments' => [
                [
                    'id' => (string) $att->id,
                    'file_name' => (string) $att->file_name,
                    'file_size' => (int) $att->file_size,
                    'mime_type' => (string) $att->mime_type,
                    'download_url' => "/api/chat/attachments/{$att->id}/download",
                ],
            ],
            'created_at' => $msg->created_at?->toIso8601String(),
        ];
    }
}
