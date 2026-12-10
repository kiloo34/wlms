<?php

declare(strict_types=1);

namespace App\Modules\Chat\Application\Queries;

use App\Modules\Chat\Application\Services\ChatAccessChecker;
use App\Modules\Chat\Infrastructure\Persistence\Eloquent\Models\ChatAttachmentModel;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class GetChatAttachmentForDownloadQuery
{
    /**
     * @return array{file_path: string, file_name: string, mime_type: string}|null
     *
     * @throws AuthorizationException
     */
    public function execute(int $userId, string $attachmentId): ?array
    {
        if (! Str::isUuid($attachmentId)) {
            return null;
        }

        $attachment = ChatAttachmentModel::query()
            ->with('message:id,chat_room_id')
            ->find($attachmentId);

        if (! $attachment || ! $attachment->message) {
            return null;
        }

        if (! ChatAccessChecker::canAccessRoom($userId, (string) $attachment->message->chat_room_id)) {
            throw new AuthorizationException('Unauthorized access to this chat attachment.');
        }

        if (! Storage::disk()->exists($attachment->file_path)) {
            return null;
        }

        return [
            'file_path' => (string) $attachment->file_path,
            'file_name' => (string) $attachment->file_name,
            'mime_type' => (string) $attachment->mime_type,
        ];
    }
}
