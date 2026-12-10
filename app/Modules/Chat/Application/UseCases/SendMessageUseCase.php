<?php

declare(strict_types=1);

namespace App\Modules\Chat\Application\UseCases;

use App\Modules\Chat\Application\Services\ChatAccessChecker;
use App\Modules\Chat\Application\Services\ChatMessageRecorder;
use Illuminate\Auth\Access\AuthorizationException;

final class SendMessageUseCase
{
    public function __construct(
        private readonly ChatMessageRecorder $recorder,
    ) {}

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

        return $this->recorder->record($senderId, $roomId, trim($message), 'text');
    }
}
