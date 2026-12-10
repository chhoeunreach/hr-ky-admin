<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeePresenceEvent extends Model
{
    protected $table = 'employee_presence_events';
    protected $guarded = ['id'];
    protected $casts = ['occurred_at' => 'datetime', 'telegram_sent_at' => 'datetime'];

    public function user() { return $this->belongsTo(User::class); }
}
