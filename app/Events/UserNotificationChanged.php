<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class UserNotificationChanged implements ShouldBroadcastNow, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public int $userId,
        public int $recordId,
        public string $kind = 'notification',
    ) {}

    public static function publish(int $userId, int $recordId, string $kind = 'notification'): void
    {
        if (config('broadcasting.default') === 'null'
            || (config('broadcasting.default') === 'pusher' && !class_exists(\Pusher\Pusher::class))) {
            return;
        }

        try {
            broadcast(new self($userId, $recordId, $kind));
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('App.Models.User.' . $this->userId);
    }

    public function broadcastAs(): string
    {
        return 'UserNotificationChanged';
    }

    public function broadcastWith(): array
    {
        return [
            'user_id' => $this->userId,
            'record_id' => $this->recordId,
            'kind' => $this->kind,
        ];
    }
}
