<?php

declare(strict_types=1);

namespace App\Modules\Chat\Application\UseCases;

use App\Modules\Chat\Application\Services\ChatAccessChecker;
use App\Modules\Chat\Application\Services\ChatMessageRecorder;
use App\Modules\Workload\Infrastructure\Config\WorkloadSettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\Mime\MimeTypes;
use Throwable;

final class UploadChatAttachmentUseCase
{
    public function __construct(
        private readonly ChatMessageRecorder $recorder,
    ) {}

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

        $baseName = trim(str_replace(['/', '\\', "\0"], '_', basename($originalFilename)));
        $safeFilename = $baseName !== '' ? mb_substr($baseName, 0, 255) : "attachment.{$normalizedExt}";

        $detectedMime = is_file($localTempPath)
            ? (mime_content_type($localTempPath) ?: 'application/octet-stream')
            : ($mimeType !== '' ? $mimeType : 'application/octet-stream');
        $genericMimes = ['application/octet-stream', 'application/x-empty', 'inode/x-empty'];
        $mimeTypes = MimeTypes::getDefault();

        if (! in_array($detectedMime, $genericMimes, true)) {
            $detectedExts = $mimeTypes->getExtensions($detectedMime);
            $imageExts = ['png', 'jpg', 'jpeg', 'gif', 'webp'];
            $imageMismatch = in_array($normalizedExt, $imageExts, true) && ! str_starts_with($detectedMime, 'image/');
            $pdfMismatch = $normalizedExt === 'pdf' && $detectedMime !== 'application/pdf';

            if (
                $detectedExts === []
                || array_intersect($detectedExts, $settings['attachment_allowed_extensions']) === []
                || $imageMismatch
                || $pdfMismatch
            ) {
                throw ValidationException::withMessages([
                    'file' => 'Konten file tidak diizinkan atau tidak sesuai dengan ekstensinya.',
                ]);
            }
        }

        $safeMime = ! in_array($detectedMime, $genericMimes, true)
            ? $detectedMime
            : ($mimeTypes->getMimeTypes($normalizedExt)[0] ?? 'application/octet-stream');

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

        $messageText = ($caption !== null && trim($caption) !== '') ? trim($caption) : $safeFilename;

        try {
            return $this->recorder->record(
                senderId: $senderId,
                roomId: $roomId,
                message: $messageText,
                type: 'file',
                attachment: [
                    'file_path' => $storedPath,
                    'file_name' => $safeFilename,
                    'file_size' => $fileSize,
                    'mime_type' => $safeMime,
                ],
            );
        } catch (Throwable $e) {
            Storage::disk()->delete($storedPath);
            throw $e;
        }
    }
}
