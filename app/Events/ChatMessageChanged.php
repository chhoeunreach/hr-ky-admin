<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Notify authorized chat participants to fetch the persisted conversation state. */
class ChatMessageChanged implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public static function publish(string $kind, int $threadId, int $messageId): void
    {
        if (config('broadcasting.default') === 'null'
            || (config('broadcasting.default') === 'pusher' && !class_exists(\Pusher\Pusher::class))) {
            return;
        }

        try {
            broadcast(new self($kind, $threadId, $messageId));
        } catch (\Throwable $exception) {
            // Realtime delivery is best-effort; persisted chat remains authoritative.
            report($exception);
        }
    }

    public function __construct(
        public string $kind,
        public int $threadId,
        public int $messageId,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel($this->kind === 'group'
            ? 'chat.group.' . $this->threadId
            : 'chat.conversation.' . $this->threadId);
    }

    public function broadcastAs(): string
    {
        return 'ChatMessageChanged';
    }

    public function broadcastWith(): array
    {
        return [
            'kind' => $this->kind,
            'thread_id' => $this->threadId,
            'message_id' => $this->messageId,
        ];
    }
}
