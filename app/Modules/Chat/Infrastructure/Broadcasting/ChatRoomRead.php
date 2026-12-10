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

final class ChatRoomRead implements ShouldBroadcastNow, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly string $roomId,
        public readonly int $readerId,
        public readonly string $readAt,
    ) {}

    /** @return list<Channel> */
    public function broadcastOn(): array
    {
        return [new PresenceChannel("chat.room.{$this->roomId}")];
    }

    public function broadcastAs(): string
    {
        return 'chat.room.read';
    }

    /** @return array{room_id: string, reader_id: int, read_at: string} */
    public function broadcastWith(): array
    {
        return [
            'room_id' => $this->roomId,
            'reader_id' => $this->readerId,
            'read_at' => $this->readAt,
        ];
    }
}
