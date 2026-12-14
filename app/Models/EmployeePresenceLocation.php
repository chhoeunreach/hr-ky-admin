<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeePresenceLocation extends Model
{
    protected $table = 'employee_presence_locations';
    protected $guarded = ['id'];
    protected $casts = [
        'recorded_at' => 'datetime',
        'captured_at' => 'datetime',
    ];

    public function user() { return $this->belongsTo(User::class); }
}
