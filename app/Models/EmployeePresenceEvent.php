<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeePresenceEvent extends Model
{
    public const TYPE_LEFT_ZONE = 'left_zone';
    public const TYPE_RETURNED = 'returned';
    public const TYPE_SIGNAL_LOST = 'signal_lost';
    public const TYPE_SIGNAL_RESTORED = 'signal_restored';

    protected $fillable = [
        'user_id',
        'attendance_id',
        'event_type',
        'occurred_at',
        'latitude',
        'longitude',
        'distance_m',
        'outside_minutes',
        'exempt_reason',
        'telegram_sent_at',
    ];

    protected $casts = [
        'occurred_at' => 'datetime',
        'telegram_sent_at' => 'datetime',
        'distance_m' => 'integer',
        'outside_minutes' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
