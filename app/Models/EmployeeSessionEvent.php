<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeSessionEvent extends Model
{
    public const TYPE_DEVICE_SWITCH = 'device_switch';
    /** Login refused by "single-device-login": the account is in use on another phone. */
    public const TYPE_BLOCKED_LOGIN = 'blocked_login';

    public const REASON_DURING_SHIFT = 'during_shift';
    public const REASON_NEAR_ATTENDANCE_SCAN = 'near_attendance_scan';
    public const REASON_REPEATED_SWITCH = 'repeated_switch';

    protected $fillable = [
        'user_id',
        'event_type',
        'from_device_key',
        'from_device_name',
        'to_device_key',
        'to_device_name',
        'ip_address',
        'latitude',
        'longitude',
        'is_suspicious',
        'reasons',
        'telegram_sent_at',
        'occurred_at',
    ];

    protected $casts = [
        'is_suspicious' => 'boolean',
        'reasons' => 'array',
        'telegram_sent_at' => 'datetime',
        'occurred_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
