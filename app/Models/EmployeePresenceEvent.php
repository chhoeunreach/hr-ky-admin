<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeePresenceEvent extends Model
{
    public const REVIEW_PENDING = 'pending';
    public const REVIEW_OUTCOMES = ['notified', 'unnotified'];

    protected $table = 'employee_presence_events';
    protected $guarded = ['id'];
    protected $casts = ['occurred_at' => 'datetime', 'telegram_sent_at' => 'datetime', 'reviewed_at' => 'datetime'];

    public function user() { return $this->belongsTo(User::class); }
}
