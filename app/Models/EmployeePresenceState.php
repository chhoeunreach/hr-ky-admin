<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeePresenceState extends Model
{
    public const STATUS_INSIDE = 'inside';
    public const STATUS_OUTSIDE = 'outside';
    public const STATUS_UNKNOWN = 'unknown';

    protected $fillable = [
        'user_id',
        'attendance_id',
        'status',
        'outside_since',
        'outside_alerted_at',
        'exempt_reason',
        'signal_lost_alerted_at',
        'last_ping_at',
        'last_latitude',
        'last_longitude',
        'last_accuracy',
        'last_distance_m',
        'allowed_radius_m',
    ];

    protected $casts = [
        'outside_since' => 'datetime',
        'outside_alerted_at' => 'datetime',
        'signal_lost_alerted_at' => 'datetime',
        'last_ping_at' => 'datetime',
        'last_accuracy' => 'float',
        'last_distance_m' => 'integer',
        'allowed_radius_m' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
