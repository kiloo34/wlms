<?php

declare(strict_types=1);

namespace App\Modules\Chat\Presentation\Http\Controllers;

use App\Modules\Chat\Application\Queries\GetAccessibleChatContextsQuery;
use App\Modules\Chat\Application\Queries\GetChatAttachmentForDownloadQuery;
use App\Modules\Chat\Application\Queries\GetChatRoomsForUserQuery;
use App\Modules\Chat\Application\Queries\GetChatUsersQuery;
use App\Modules\Chat\Application\Queries\GetRoomMessagesQuery;
use App\Modules\Chat\Application\UseCases\CreateOrGetContextRoomUseCase;
use App\Modules\Chat\Application\UseCases\CreateOrGetDirectRoomUseCase;
use App\Modules\Chat\Application\UseCases\MarkRoomAsReadUseCase;
use App\Modules\Chat\Application\UseCases\SendMessageUseCase;
use App\Modules\Chat\Application\UseCases\UploadChatAttachmentUseCase;
use App\Modules\Chat\Presentation\Http\Requests\CreateContextRoomHttpRequest;
use App\Modules\Chat\Presentation\Http\Requests\CreateDirectRoomHttpRequest;
use App\Modules\Chat\Presentation\Http\Requests\SendMessageHttpRequest;
use App\Modules\Chat\Presentation\Http\Requests\UploadChatAttachmentHttpRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ChatController extends Controller
{
    public function __construct(
        private readonly GetChatUsersQuery $getChatUsersQuery,
        private readonly GetAccessibleChatContextsQuery $getAccessibleChatContextsQuery,
        private readonly GetChatRoomsForUserQuery $getChatRoomsQuery,
        private readonly GetRoomMessagesQuery $getRoomMessagesQuery,
        private readonly GetChatAttachmentForDownloadQuery $getChatAttachmentForDownloadQuery,
        private readonly CreateOrGetDirectRoomUseCase $createOrGetDirectRoomUseCase,
        private readonly CreateOrGetContextRoomUseCase $createOrGetContextRoomUseCase,
        private readonly SendMessageUseCase $sendMessageUseCase,
        private readonly MarkRoomAsReadUseCase $markRoomAsReadUseCase,
        private readonly UploadChatAttachmentUseCase $uploadChatAttachmentUseCase,
    ) {}

    public function users(Request $request): JsonResponse
    {
        $userId = (int) $request->user()->id;

        return response()->json([
            'data' => $this->getChatUsersQuery->execute($userId),
        ]);
    }

    public function contexts(Request $request): JsonResponse
    {
        $userId = (int) $request->user()->id;

        return response()->json([
            'data' => $this->getAccessibleChatContextsQuery->execute($userId),
        ]);
    }

    public function rooms(Request $request): JsonResponse
    {
        $userId = (int) $request->user()->id;

        return response()->json([
            'data' => $this->getChatRoomsQuery->execute($userId),
        ]);
    }

    public function storeDirectRoom(CreateDirectRoomHttpRequest $request): JsonResponse
    {
        $userId = (int) $request->user()->id;
        $targetUserId = (int) $request->validated('target_user_id');

        try {
            $result = $this->createOrGetDirectRoomUseCase->execute($userId, $targetUserId);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(
            ['data' => $result['room']],
            $result['created'] ? 201 : 200
        );
    }

    public function storeContextRoom(CreateContextRoomHttpRequest $request): JsonResponse
    {
        $userId = (int) $request->user()->id;
        $validated = $request->validated();

        $result = $this->createOrGetContextRoomUseCase->execute(
            $userId,
            (string) $validated['type'],
            (string) $validated['context_id']
        );

        return response()->json(
            ['data' => $result['room']],
            $result['created'] ? 201 : 200
        );
    }

    public function messages(Request $request, string $roomId): JsonResponse
    {
        $userId = (int) $request->user()->id;
        $before = $request->query('before');
        $beforeId = $request->query('before_id');
        $limit = (int) $request->query('limit', 50);

        $result = $this->getRoomMessagesQuery->execute(
            $userId,
            $roomId,
            is_string($before) && $before !== '' ? $before : null,
            $limit,
            is_string($beforeId) && $beforeId !== '' ? $beforeId : null,
        );

        return response()->json([
            'data' => $result['messages'],
            'meta' => ['has_more' => $result['has_more']],
        ]);
    }

    public function sendMessage(SendMessageHttpRequest $request, string $roomId): JsonResponse
    {
        $userId = (int) $request->user()->id;
        $message = (string) $request->validated('message');

        $created = $this->sendMessageUseCase->execute($userId, $roomId, $message);

        return response()->json(['data' => $created], 201);
    }

    public function markRead(Request $request, string $roomId): JsonResponse
    {
        $userId = (int) $request->user()->id;
        $this->markRoomAsReadUseCase->execute($userId, $roomId);

        return response()->json(['status' => 'ok']);
    }

    public function uploadAttachment(UploadChatAttachmentHttpRequest $request, string $roomId): JsonResponse
    {
        $userId = (int) $request->user()->id;
        /** @var UploadedFile $file */
        $file = $request->file('file');
        $caption = $request->validated('message');

        $created = $this->uploadChatAttachmentUseCase->execute(
            senderId: $userId,
            roomId: $roomId,
            localTempPath: (string) $file->getRealPath(),
            originalFilename: basename($file->getClientOriginalName()),
            extension: $file->getClientOriginalExtension(),
            fileSize: (int) $file->getSize(),
            mimeType: (string) ($file->getMimeType() ?: 'application/octet-stream'),
            caption: is_string($caption) ? $caption : null,
        );

        return response()->json(['data' => $created], 201);
    }

    public function downloadAttachment(Request $request, string $attachmentId): StreamedResponse|RedirectResponse
    {
        $userId = (int) $request->user()->id;
        $attachment = $this->getChatAttachmentForDownloadQuery->execute($userId, $attachmentId);

        if ($attachment === null) {
            abort(404, 'Attachment not found.');
        }

        $diskName = (string) config('filesystems.default', 'local');
        $driver = (string) config("filesystems.disks.{$diskName}.driver", 'local');
        $disk = Storage::disk($diskName);

        if ($driver !== 'local' && $disk->providesTemporaryUrls()) {
            return redirect()->away(
                $disk->temporaryUrl($attachment['file_path'], now()->addMinutes(5), [
                    'ResponseContentDisposition' => 'attachment; filename="'.addslashes($attachment['file_name']).'"',
                ])
            );
        }

        return $disk->download($attachment['file_path'], $attachment['file_name']);
    }
}
