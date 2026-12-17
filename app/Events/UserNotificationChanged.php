<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class UserNotificationChanged implements ShouldBroadcastNow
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

        $publish = static function () use ($userId, $recordId, $kind): void {
            try {
                broadcast(new self($userId, $recordId, $kind));
            } catch (\Throwable $exception) {
                report($exception);
            }
        };

        if (DB::transactionLevel() > 0) {
            DB::afterCommit($publish);
            return;
        }

        $publish();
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
