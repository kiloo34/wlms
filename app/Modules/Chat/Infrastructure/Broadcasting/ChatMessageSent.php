<?php

declare(strict_types=1);

namespace App\Modules\Chat\Infrastructure\Broadcasting;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Payload minimal (ID saja): klien mengambil isi pesan terbaru lewat API terotorisasi.
 */
final class ChatMessageSent implements ShouldBroadcastNow, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly string $roomId,
        public readonly string $messageId,
        public readonly int $senderId,
    ) {}

    /** @return list<Channel> */
    public function broadcastOn(): array
    {
        return [new PresenceChannel("chat.room.{$this->roomId}")];
    }

    public function broadcastAs(): string
    {
        return 'chat.message.sent';
    }

    /** @return array{room_id: string, message_id: string, sender_id: int} */
    public function broadcastWith(): array
    {
        return [
            'room_id' => $this->roomId,
            'message_id' => $this->messageId,
            'sender_id' => $this->senderId,
        ];
    }
}
