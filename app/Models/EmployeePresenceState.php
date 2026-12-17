<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeePresenceState extends Model
{
    public const MAX_ZONE_ACCURACY_METERS = 100;

    protected $table = 'employee_presence_states';
    protected $guarded = ['id'];
    protected $casts = [
        'outside_since' => 'datetime', 'outside_alerted_at' => 'datetime',
        'last_ping_at' => 'datetime', 'signal_lost_alerted_at' => 'datetime',
        'last_location_captured_at' => 'datetime',
        'last_accuracy_m' => 'integer',
    ];

    public function zoneStatus(): string
    {
        return $this->last_accuracy_m > 0 && $this->last_accuracy_m <= self::MAX_ZONE_ACCURACY_METERS
            && in_array($this->status, ['inside', 'outside'], true)
            ? $this->status : 'unknown';
    }

    public function user() { return $this->belongsTo(User::class); }
}
