<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContractRenewalAppointment extends Model
{
    use HasFactory;

    protected $table = 'contract_renewal_appointments';

    public const CONTRACT_PROBATION = 'probation';
    public const CONTRACT_FDC = 'fdc';
    public const CONTRACT_UDC = 'udc';

    public const CONTRACT_TYPES = [
        self::CONTRACT_PROBATION => ['km' => 'សាកល្បង (Probation ១–៣ ខែ)', 'en' => 'Probation (1–3 Months)'],
        self::CONTRACT_FDC => ['km' => 'មានថិរវេលាកំណត់ (FDC)', 'en' => 'Fixed Duration Contract (FDC)'],
        self::CONTRACT_UDC => ['km' => 'មានថិរវេលាមិនកំណត់ (UDC)', 'en' => 'Undetermined Duration Contract (UDC)'],
    ];

    public const STATUS_EXPIRING_SOON = 'expiring_soon';
    public const STATUS_SCHEDULED = 'scheduled';
    public const STATUS_RESCHEDULED = 'rescheduled';
    public const STATUS_ACKNOWLEDGED = 'acknowledged';
    public const STATUS_RESCHEDULE_REQUESTED = 'reschedule_requested';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_NOT_RENEWED = 'not_renewed';

    public const STATUSES = [
        self::STATUS_EXPIRING_SOON => ['km' => 'ជិតផុតកំណត់ (រង់ចាំណាត់ជួប)', 'en' => 'Expiring Soon', 'badge' => 'warning'],
        self::STATUS_SCHEDULED => ['km' => 'បានកំណត់ថ្ងៃជួបរដ្ឋបាល', 'en' => 'Meeting Scheduled', 'badge' => 'primary'],
        self::STATUS_RESCHEDULED => ['km' => 'រដ្ឋបាលបានលើកថ្ងៃជួបថ្មី', 'en' => 'Rescheduled by HR', 'badge' => 'info'],
        self::STATUS_ACKNOWLEDGED => ['km' => 'បុគ្គលិកបានទទួលជ្រាប', 'en' => 'Employee Acknowledged', 'badge' => 'success'],
        self::STATUS_RESCHEDULE_REQUESTED => ['km' => 'បុគ្គលិកស្នើសុំប្ដូរម៉ោង', 'en' => 'Employee Requested Reschedule', 'badge' => 'danger'],
        self::STATUS_COMPLETED => ['km' => 'បានបន្តកិច្ចសន្យារួចរាល់', 'en' => 'Completed & Renewed', 'badge' => 'success'],
        self::STATUS_NOT_RENEWED => ['km' => 'មិនបន្តកិច្ចសន្យា', 'en' => 'Not Renewed', 'badge' => 'secondary'],
    ];

    protected $fillable = [
        'employee_id',
        'employee_contract_id',
        'contract_type',
        'contract_end_date',
        'status',
        'meeting_at',
        'previous_meeting_at',
        'meeting_location',
        'hr_contact_name',
        'meeting_note',
        'reschedule_reason',
        'reschedule_count',
        'employee_ack_at',
        'employee_note',
        'employee_preferred_at',
        'completed_at',
        'last_reminded_at',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'contract_end_date' => 'date',
        'meeting_at' => 'datetime',
        'previous_meeting_at' => 'datetime',
        'employee_ack_at' => 'datetime',
        'employee_preferred_at' => 'datetime',
        'completed_at' => 'datetime',
        'last_reminded_at' => 'datetime',
        'reschedule_count' => 'integer',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'employee_id', 'id');
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(EmployeeContract::class, 'employee_contract_id', 'id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(ContractRenewalAppointmentLog::class, 'appointment_id', 'id')
            ->orderByDesc('id');
    }

    public function isOpen(): bool
    {
        return !in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_NOT_RENEWED], true);
    }

    public function statusLabel(?string $locale = null): string
    {
        $loc = $locale ?? (app()->getLocale() === 'km' ? 'km' : 'en');
        return self::STATUSES[$this->status][$loc] ?? (string) $this->status;
    }

    public function statusBadgeClass(): string
    {
        return self::STATUSES[$this->status]['badge'] ?? 'secondary';
    }

    public function contractTypeLabel(?string $locale = null): string
    {
        $loc = $locale ?? (app()->getLocale() === 'km' ? 'km' : 'en');
        return self::CONTRACT_TYPES[$this->contract_type][$loc] ?? strtoupper((string) $this->contract_type);
    }

    public function daysRemaining(?Carbon $referenceDate = null): ?int
    {
        if (!$this->contract_end_date) {
            return null;
        }

        $ref = ($referenceDate ?? Carbon::today())->copy()->startOfDay();
        return (int) $ref->diffInDays($this->contract_end_date->copy()->startOfDay(), false);
    }
}
