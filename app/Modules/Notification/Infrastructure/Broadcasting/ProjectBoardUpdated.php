<?php

declare(strict_types=1);

namespace App\Modules\Notification\Infrastructure\Broadcasting;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Payload minimal (ID saja): klien memanggil ulang API terotorisasi untuk data terbaru.
 */
final class ProjectBoardUpdated implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly string $projectId,
        public readonly string $issueId,
        public readonly string $changeType,
    ) {}

    /** @return list<Channel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("project.{$this->projectId}")];
    }

    public function broadcastAs(): string
    {
        return 'project.board.updated';
    }

    /** @return array{project_id: string, issue_id: string, change_type: string} */
    public function broadcastWith(): array
    {
        return [
            'project_id' => $this->projectId,
            'issue_id' => $this->issueId,
            'change_type' => $this->changeType,
        ];
    }
}
