<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeePresenceState extends Model
{
    protected $table = 'employee_presence_states';
    protected $guarded = ['id'];
    protected $casts = [
        'outside_since' => 'datetime', 'outside_alerted_at' => 'datetime',
        'last_ping_at' => 'datetime', 'signal_lost_alerted_at' => 'datetime',
    ];

    public function user() { return $this->belongsTo(User::class); }
}
