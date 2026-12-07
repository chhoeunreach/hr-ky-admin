<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendancePopupVideoLog extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'trigger_date' => 'date',
        'offset_minutes' => 'integer',
        'triggered_at' => 'datetime',
    ];

    public function popupVideo(): BelongsTo
    {
        return $this->belongsTo(AttendancePopupVideo::class, 'attendance_popup_video_id');
    }
}
