<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class CompanyNotificationChanged implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public int $companyId, public int $notificationId) {}

    public static function publish(int $companyId, int $notificationId): void
    {
        if (config('broadcasting.default') === 'null'
            || (config('broadcasting.default') === 'pusher' && !class_exists(\Pusher\Pusher::class))) {
            return;
        }

        $publish = static function () use ($companyId, $notificationId): void {
            try {
                broadcast(new self($companyId, $notificationId));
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
        return new PrivateChannel('notifications.company.' . $this->companyId);
    }

    public function broadcastAs(): string
    {
        return 'CompanyNotificationChanged';
    }

    public function broadcastWith(): array
    {
        return ['company_id' => $this->companyId, 'record_id' => $this->notificationId];
    }
}
