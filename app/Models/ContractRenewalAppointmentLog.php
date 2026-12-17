<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContractRenewalAppointmentLog extends Model
{
    use HasFactory;

    protected $table = 'contract_renewal_appointment_logs';

    protected $fillable = [
        'appointment_id',
        'action',
        'old_meeting_at',
        'new_meeting_at',
        'reason',
        'actor_type',
        'actor_id',
        'actor_name',
    ];

    protected $casts = [
        'old_meeting_at' => 'datetime',
        'new_meeting_at' => 'datetime',
    ];

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(ContractRenewalAppointment::class, 'appointment_id', 'id');
    }
}
