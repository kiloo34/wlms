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
 * Payload minimal (ID saja): klien memanggil ulang endpoint komentar terotorisasi.
 */
final class IssueCommentUpdated implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly string $issueId,
        public readonly string $commentId,
    ) {}

    /** @return list<Channel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("issue.{$this->issueId}")];
    }

    public function broadcastAs(): string
    {
        return 'issue.comment.updated';
    }

    /** @return array{issue_id: string, comment_id: string} */
    public function broadcastWith(): array
    {
        return [
            'issue_id' => $this->issueId,
            'comment_id' => $this->commentId,
        ];
    }
}
