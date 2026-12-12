<?php

namespace App\Models;

use App\Events\UserNotificationChanged;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserNotification extends Model
{
    use HasFactory;

    protected $table = 'user_notifications';

    protected $fillable = [
        'notification_id',
        'user_id',
        'is_seen',
    ];

    protected static function booted(): void
    {
        static::created(function (self $userNotification): void {
            UserNotificationChanged::publish(
                (int) $userNotification->user_id,
                (int) $userNotification->notification_id,
            );
        });

        static::updated(function (self $userNotification): void {
            if ($userNotification->wasChanged('is_seen')) {
                UserNotificationChanged::publish(
                    (int) $userNotification->user_id,
                    (int) $userNotification->notification_id,
                );
            }
        });
    }

    public function userDetail(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function notification(): BelongsTo
    {
        return $this->belongsTo(User::class, 'notification_id', 'id');
    }

}

