<?php

namespace App\Models;

use App\Events\UserNotificationChanged;
use Illuminate\Database\Eloquent\Model;

class SocialNotification extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['data' => 'array', 'read_at' => 'datetime'];

    protected static function booted(): void
    {
        static::created(function (self $notification): void {
            UserNotificationChanged::publish(
                (int) $notification->user_id,
                (int) $notification->id,
                'social_notification',
            );
        });

        static::updated(function (self $notification): void {
            if ($notification->wasChanged('read_at')) {
                UserNotificationChanged::publish(
                    (int) $notification->user_id,
                    (int) $notification->id,
                    'social_notification',
                );
            }
        });
    }

    public function actor() { return $this->belongsTo(User::class, 'actor_id'); }
    public function post() { return $this->belongsTo(SocialPost::class, 'social_post_id'); }
    public function comment() { return $this->belongsTo(SocialComment::class, 'social_comment_id'); }
}
