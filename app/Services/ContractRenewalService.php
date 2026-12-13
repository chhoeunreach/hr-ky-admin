<?php

namespace App\Services;

use App\Helpers\SMPush\SMPushHelper;
use App\Models\ContractRenewalAppointment;
use App\Models\ContractRenewalAppointmentLog;
use App\Models\EmployeeContract;
use App\Models\EmployeeContractHistory;
use App\Models\EmployeeProfile;
use App\Models\TelegramGroup;
use App\Models\User;
use App\Services\Telegram\TelegramNotificationHub;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;

class ContractRenewalService
{
    /**
     * Resolve an employee's current contract details, effective end date, and latest appointment.
     *
     * @return array<string, mixed>
     */
    public function resolveEmployeeContractSnapshot(User $employee, ?Carbon $referenceDate = null): array
    {
        $today = ($referenceDate ?? Carbon::today())->copy()->startOfDay();
        $contract = Schema::hasTable('employee_contracts') ? $employee->employeeContract : null;
        $profile = Schema::hasTable('employee_profiles') ? $employee->employee360Profile : null;
        $latestAppointment = Schema::hasTable('contract_renewal_appointments')
            ? $employee->contractRenewalAppointments()->with('logs')->first()
            : null;

        $contractType = $this->detectContractType($employee, $contract, $profile, $latestAppointment);

        $contractStartDate = $contract?->contract_start_date
            ?? $profile?->contract_start_date
            ?? $employee->joining_date;

        $contractEndDate = $contract?->contract_end_date ?? $profile?->contract_end_date;
        $probationEndDate = $profile?->probation_end_date;

        $effectiveEndDate = null;
        if ($contractType === ContractRenewalAppointment::CONTRACT_PROBATION && $probationEndDate) {
            $effectiveEndDate = $probationEndDate;
        } elseif ($contractEndDate) {
            $effectiveEndDate = $contractEndDate;
        } elseif ($probationEndDate) {
            $effectiveEndDate = $probationEndDate;
        }

        $daysRemaining = $effectiveEndDate
            ? (int) $today->diffInDays(Carbon::parse($effectiveEndDate)->startOfDay(), false)
            : null;

        $isUdc = $contractType === ContractRenewalAppointment::CONTRACT_UDC;
        $isExpired = !$isUdc && $daysRemaining !== null && $daysRemaining < 0;
        $isUrgent = !$isUdc && $daysRemaining !== null && $daysRemaining <= 15;
        $isExpiring = !$isUdc && $daysRemaining !== null && $daysRemaining <= 30;

        $activeAppointment = ($latestAppointment && $latestAppointment->isOpen())
            ? $latestAppointment
            : null;

        $signedUrl = null;
        if ($activeAppointment) {
            $signedUrl = $this->employeeSignedUrl($employee);
        }

        return [
            'employee' => $employee,
            'contract' => $contract,
            'profile' => $profile,
            'contract_no' => $contract?->contract_no ?: ('CON-' . str_pad((string) $employee->id, 5, '0', STR_PAD_LEFT)),
            'contract_type' => $contractType,
            'contract_type_label' => ContractRenewalAppointment::CONTRACT_TYPES[$contractType][app()->getLocale() === 'km' ? 'km' : 'en'] ?? strtoupper($contractType),
            'contract_period_text' => $contract?->main_contract_period ?: ($contractType === ContractRenewalAppointment::CONTRACT_PROBATION ? ($contract?->probation_period_text ?: $profile?->probation_period) : null),
            'contract_start_date' => $contractStartDate ? Carbon::parse($contractStartDate) : null,
            'contract_end_date' => $contractEndDate ? Carbon::parse($contractEndDate) : null,
            'probation_end_date' => $probationEndDate ? Carbon::parse($probationEndDate) : null,
            'effective_end_date' => $effectiveEndDate ? Carbon::parse($effectiveEndDate) : null,
            'days_remaining' => $daysRemaining,
            'is_udc' => $isUdc,
            'is_expired' => $isExpired,
            'is_urgent' => $isUrgent,
            'is_expiring' => $isExpiring,
            'latest_appointment' => $latestAppointment,
            'active_appointment' => $activeAppointment,
            'employee_portal_url' => $signedUrl,
        ];
    }

    /**
     * Build directory rows & KPI counts for the HR Contract Renewal dashboard.
     *
     * @return array{rows: Collection, stats: array<string, int>}
     */
    public function getDirectoryData(array $filters = [], ?Carbon $referenceDate = null): array
    {
        $today = ($referenceDate ?? Carbon::today())->copy()->startOfDay();
        $window = (string) ($filters['window'] ?? '60');
        $statusFilter = (string) ($filters['status'] ?? '');
        $branchId = $filters['branch_id'] ?? null;
        $departmentId = $filters['department_id'] ?? null;
        $search = trim((string) ($filters['search'] ?? ''));

        $relations = ['branch:id,name', 'department:id,dept_name', 'post:id,post_name'];
        if (Schema::hasTable('employee_contracts')) {
            $relations[] = 'employeeContract';
        }
        if (Schema::hasTable('employee_profiles')) {
            $relations[] = 'employee360Profile';
        }
        if (Schema::hasTable('contract_renewal_appointments')) {
            $relations['contractRenewalAppointments'] = fn ($q) => $q->with('logs')->orderByDesc('id');
        }

        $query = User::query()
            ->with($relations)
            ->where(function ($q) {
                $q->where('is_active', 1)->orWhereNull('is_active');
            })
            ->when($branchId, fn ($q) => $q->where('branch_id', (int) $branchId))
            ->when($departmentId, fn ($q) => $q->where('department_id', (int) $departmentId))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('english_name', 'like', "%{$search}%")
                        ->orWhere('employee_code', 'like', "%{$search}%")
                        ->orWhere('username', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->orderBy('name');

        $employees = $query->get();

        $stats = [
            'urgent_15' => 0,
            'expiring_30' => 0,
            'needs_schedule' => 0,
            'scheduled' => 0,
            'reschedule_requested' => 0,
            'completed' => 0,
        ];

        $rows = collect();

        foreach ($employees as $employee) {
            $snapshot = $this->resolveEmployeeContractSnapshot($employee, $today);
            $daysRemaining = $snapshot['days_remaining'];
            $latestAppointment = $snapshot['latest_appointment'];
            $activeAppointment = $snapshot['active_appointment'];

            $hasAppointment = $latestAppointment !== null;
            $hasOpenAppointment = $activeAppointment !== null;

            // Only track employees who either have a contract end date OR an appointment record.
            if ($daysRemaining === null && !$hasAppointment) {
                continue;
            }

            // Skip UDC employees unless they have an explicit open/past appointment.
            if ($snapshot['is_udc'] && !$hasAppointment) {
                continue;
            }

            // Compute global KPI stats before window/status filtering
            if (!$snapshot['is_udc'] && $daysRemaining !== null && $daysRemaining <= 15) {
                $stats['urgent_15']++;
            }
            if (!$snapshot['is_udc'] && $daysRemaining !== null && $daysRemaining <= 30) {
                $stats['expiring_30']++;
            }
            if (!$snapshot['is_udc'] && $daysRemaining !== null && $daysRemaining <= 45 && !$hasOpenAppointment) {
                $stats['needs_schedule']++;
            }
            if ($activeAppointment && in_array($activeAppointment->status, [
                ContractRenewalAppointment::STATUS_SCHEDULED,
                ContractRenewalAppointment::STATUS_RESCHEDULED,
                ContractRenewalAppointment::STATUS_ACKNOWLEDGED,
            ], true)) {
                $stats['scheduled']++;
            }
            if ($activeAppointment && $activeAppointment->status === ContractRenewalAppointment::STATUS_RESCHEDULE_REQUESTED) {
                $stats['reschedule_requested']++;
            }
            if ($latestAppointment && $latestAppointment->status === ContractRenewalAppointment::STATUS_COMPLETED) {
                $stats['completed']++;
            }

            // Window filter
            $matchesWindow = match ($window) {
                '15' => ($daysRemaining !== null && $daysRemaining <= 15) || $hasOpenAppointment,
                '30' => ($daysRemaining !== null && $daysRemaining <= 30) || $hasOpenAppointment,
                '60' => ($daysRemaining !== null && $daysRemaining <= 60) || $hasOpenAppointment,
                'expired' => ($daysRemaining !== null && $daysRemaining < 0),
                'all' => true,
                default => ($daysRemaining !== null && $daysRemaining <= 60) || $hasOpenAppointment,
            };

            if (!$matchesWindow) {
                continue;
            }

            $effectiveStatus = $latestAppointment?->status ?? ContractRenewalAppointment::STATUS_EXPIRING_SOON;
            if ($statusFilter !== '') {
                if ($statusFilter === 'needs_schedule') {
                    if ($hasOpenAppointment) {
                        continue;
                    }
                } elseif ($effectiveStatus !== $statusFilter) {
                    continue;
                }
            }

            $snapshot['effective_status'] = $effectiveStatus;
            $rows->push($snapshot);
        }

        // Sort urgently expiring / reschedule-requested rows to top
        $rows = $rows->sortBy(function (array $row) {
            $priority = 2;
            $apt = $row['active_appointment'];
            if ($apt && $apt->status === ContractRenewalAppointment::STATUS_RESCHEDULE_REQUESTED) {
                $priority = 0;
            } elseif ($row['days_remaining'] !== null && $row['days_remaining'] <= 30) {
                $priority = 1;
            }
            $days = $row['days_remaining'] ?? 99999;
            return sprintf('%d_%08d', $priority, $days + 10000);
        })->values();

        return [
            'rows' => $rows,
            'stats' => $stats,
        ];
    }

    /**
     * Schedule an initial HR contract renewal appointment for an employee.
     */
    public function scheduleAppointment(User $employee, array $data, $actor = null): ContractRenewalAppointment
    {
        $snapshot = $this->resolveEmployeeContractSnapshot($employee);
        $meetingAt = Carbon::parse($data['meeting_at']);

        $appointment = DB::transaction(function () use ($employee, $snapshot, $data, $meetingAt, $actor) {
            $open = $employee->contractRenewalAppointments()
                ->whereNotIn('status', [
                    ContractRenewalAppointment::STATUS_COMPLETED,
                    ContractRenewalAppointment::STATUS_NOT_RENEWED,
                ])
                ->lockForUpdate()
                ->first();

            $isExisting = $open !== null;
            $oldMeetingAt = $open?->meeting_at;

            if (!$open) {
                $open = new ContractRenewalAppointment([
                    'employee_id' => $employee->id,
                    'created_by' => $actor?->id,
                ]);
            }

            $open->fill([
                'employee_contract_id' => $snapshot['contract']?->id,
                'contract_type' => $data['contract_type'] ?? $snapshot['contract_type'],
                'contract_end_date' => !empty($data['contract_end_date'])
                    ? Carbon::parse($data['contract_end_date'])
                    : $snapshot['effective_end_date'],
                'status' => ($isExisting && $oldMeetingAt)
                    ? ContractRenewalAppointment::STATUS_RESCHEDULED
                    : ContractRenewalAppointment::STATUS_SCHEDULED,
                'previous_meeting_at' => ($isExisting && $oldMeetingAt) ? $oldMeetingAt : null,
                'meeting_at' => $meetingAt,
                'meeting_location' => $data['meeting_location'] ?? 'ការិយាល័យរដ្ឋបាល (HR Office)',
                'hr_contact_name' => $data['hr_contact_name'] ?? ($actor?->name ?: 'HR / Admin'),
                'meeting_note' => $data['meeting_note'] ?? null,
                'reschedule_reason' => ($isExisting && $oldMeetingAt) ? ($data['reschedule_reason'] ?? $data['meeting_note'] ?? null) : null,
                'reschedule_count' => ($isExisting && $oldMeetingAt) ? ($open->reschedule_count + 1) : 0,
                'employee_ack_at' => null,
                'updated_by' => $actor?->id,
            ]);
            $open->save();

            ContractRenewalAppointmentLog::create([
                'appointment_id' => $open->id,
                'action' => ($isExisting && $oldMeetingAt) ? 'rescheduled' : 'scheduled',
                'old_meeting_at' => $oldMeetingAt,
                'new_meeting_at' => $meetingAt,
                'reason' => $data['meeting_note'] ?? null,
                'actor_type' => 'admin',
                'actor_id' => $actor?->id,
                'actor_name' => $actor?->name ?: 'Admin',
            ]);

            return $open->fresh(['employee', 'contract', 'logs']);
        });

        $this->notifyEmployeeAndHr($appointment, $appointment->status === ContractRenewalAppointment::STATUS_RESCHEDULED ? 'rescheduled' : 'scheduled');

        return $appointment;
    }

    /**
     * Reschedule an existing HR contract renewal meeting to a new date/time.
     */
    public function rescheduleAppointment(ContractRenewalAppointment $appointment, array $data, $actor = null): ContractRenewalAppointment
    {
        $newMeetingAt = Carbon::parse($data['meeting_at']);

        $appointment = DB::transaction(function () use ($appointment, $data, $newMeetingAt, $actor) {
            $oldMeetingAt = $appointment->meeting_at;

            $appointment->fill([
                'previous_meeting_at' => $oldMeetingAt,
                'meeting_at' => $newMeetingAt,
                'meeting_location' => $data['meeting_location'] ?? $appointment->meeting_location,
                'hr_contact_name' => $data['hr_contact_name'] ?? $appointment->hr_contact_name,
                'meeting_note' => array_key_exists('meeting_note', $data) ? $data['meeting_note'] : $appointment->meeting_note,
                'reschedule_reason' => $data['reschedule_reason'] ?? null,
                'reschedule_count' => $appointment->reschedule_count + 1,
                'status' => ContractRenewalAppointment::STATUS_RESCHEDULED,
                'employee_ack_at' => null,
                'updated_by' => $actor?->id,
            ]);
            $appointment->save();

            ContractRenewalAppointmentLog::create([
                'appointment_id' => $appointment->id,
                'action' => 'rescheduled',
                'old_meeting_at' => $oldMeetingAt,
                'new_meeting_at' => $newMeetingAt,
                'reason' => $data['reschedule_reason'] ?? null,
                'actor_type' => 'admin',
                'actor_id' => $actor?->id,
                'actor_name' => $actor?->name ?: 'Admin',
            ]);

            return $appointment->fresh(['employee', 'contract', 'logs']);
        });

        $this->notifyEmployeeAndHr($appointment, 'rescheduled');

        return $appointment;
    }

    /**
     * Employee acknowledges seeing the expiring contract & meeting appointment.
     */
    public function acknowledgeByEmployee(ContractRenewalAppointment $appointment, User $employee, ?string $note = null): ContractRenewalAppointment
    {
        $appointment = DB::transaction(function () use ($appointment, $employee, $note) {
            $appointment->fill([
                'status' => ContractRenewalAppointment::STATUS_ACKNOWLEDGED,
                'employee_ack_at' => now(),
                'employee_note' => $note ?: $appointment->employee_note,
            ]);
            $appointment->save();

            ContractRenewalAppointmentLog::create([
                'appointment_id' => $appointment->id,
                'action' => 'acknowledged',
                'old_meeting_at' => $appointment->meeting_at,
                'new_meeting_at' => $appointment->meeting_at,
                'reason' => $note,
                'actor_type' => 'employee',
                'actor_id' => $employee->id,
                'actor_name' => $employee->name,
            ]);

            return $appointment->fresh(['employee', 'contract', 'logs']);
        });

        $this->notifyEmployeeAndHr($appointment, 'acknowledged');

        return $appointment;
    }

    /**
     * Employee requests HR to reschedule the meeting because of unavailability.
     */
    public function requestRescheduleByEmployee(ContractRenewalAppointment $appointment, User $employee, array $data): ContractRenewalAppointment
    {
        $preferredAt = !empty($data['preferred_at']) ? Carbon::parse($data['preferred_at']) : null;

        $appointment = DB::transaction(function () use ($appointment, $employee, $data, $preferredAt) {
            $appointment->fill([
                'status' => ContractRenewalAppointment::STATUS_RESCHEDULE_REQUESTED,
                'employee_preferred_at' => $preferredAt,
                'employee_note' => $data['employee_note'],
            ]);
            $appointment->save();

            ContractRenewalAppointmentLog::create([
                'appointment_id' => $appointment->id,
                'action' => 'reschedule_requested',
                'old_meeting_at' => $appointment->meeting_at,
                'new_meeting_at' => $preferredAt,
                'reason' => $data['employee_note'],
                'actor_type' => 'employee',
                'actor_id' => $employee->id,
                'actor_name' => $employee->name,
            ]);

            return $appointment->fresh(['employee', 'contract', 'logs']);
        });

        $this->notifyEmployeeAndHr($appointment, 'reschedule_requested');

        return $appointment;
    }

    /**
     * Complete the HR renewal meeting and optionally renew the EmployeeContract & EmployeeProfile dates.
     */
    public function completeAndRenewContract(ContractRenewalAppointment $appointment, array $data, $actor = null): ContractRenewalAppointment
    {
        return DB::transaction(function () use ($appointment, $data, $actor) {
            $employee = $appointment->employee;

            $appointment->fill([
                'status' => ContractRenewalAppointment::STATUS_COMPLETED,
                'completed_at' => now(),
                'meeting_note' => $data['completion_note'] ?? $appointment->meeting_note,
                'updated_by' => $actor?->id,
            ]);
            $appointment->save();

            if (!empty($data['renew_contract']) && $employee) {
                $newType = (string) ($data['new_contract_type'] ?? ContractRenewalAppointment::CONTRACT_FDC);
                $newStart = !empty($data['new_contract_start_date']) ? Carbon::parse($data['new_contract_start_date']) : Carbon::today();
                $newEnd = ($newType !== ContractRenewalAppointment::CONTRACT_UDC && !empty($data['new_contract_end_date']))
                    ? Carbon::parse($data['new_contract_end_date'])
                    : null;

                if (Schema::hasTable('employee_contracts')) {
                    $contract = EmployeeContract::where('employee_id', $employee->id)->lockForUpdate()->first()
                        ?? new EmployeeContract(['employee_id' => $employee->id, 'created_by' => $actor?->id]);

                    $contractFill = [
                        'contract_type' => $newType,
                        'contract_start_date' => $newStart,
                        'contract_end_date' => $newEnd,
                        'main_contract_period' => $data['new_contract_period'] ?? ($newType === ContractRenewalAppointment::CONTRACT_UDC ? 'អចិន្ត្រៃយ៍ (UDC)' : $contract->main_contract_period),
                        'status' => 'active',
                        'updated_by' => $actor?->id,
                    ];

                    if (isset($data['new_monthly_salary']) && $data['new_monthly_salary'] !== '' && $data['new_monthly_salary'] !== null) {
                        $contractFill['monthly_salary'] = (float) $data['new_monthly_salary'];
                    }

                    $contract->fill($contractFill)->save();
                    $appointment->update(['employee_contract_id' => $contract->id]);

                    if (Schema::hasTable('employee_contract_histories')) {
                        EmployeeContractHistory::create([
                            'employee_id' => $employee->id,
                            'employee_contract_id' => $contract->id,
                            'action' => 'renewed',
                            'snapshot' => $contract->fresh()->toArray(),
                            'created_by' => $actor?->id,
                        ]);
                    }
                }

                if (Schema::hasTable('employee_profiles')) {
                    $profile = EmployeeProfile::firstOrNew(['employee_id' => $employee->id]);
                    $profile->contract_start_date = $newStart;
                    $profile->contract_end_date = $newEnd;
                    if (isset($data['new_monthly_salary']) && $data['new_monthly_salary'] !== '' && $data['new_monthly_salary'] !== null) {
                        $profile->current_base_salary = (float) $data['new_monthly_salary'];
                    }
                    $profile->save();
                }

                if ($newType === ContractRenewalAppointment::CONTRACT_UDC) {
                    $employee->update(['employment_type' => 'permanent']);
                }
            }

            ContractRenewalAppointmentLog::create([
                'appointment_id' => $appointment->id,
                'action' => 'completed',
                'old_meeting_at' => $appointment->meeting_at,
                'new_meeting_at' => $appointment->meeting_at,
                'reason' => $data['completion_note'] ?? 'Contract renewal meeting completed',
                'actor_type' => 'admin',
                'actor_id' => $actor?->id,
                'actor_name' => $actor?->name ?: 'Admin',
            ]);

            return $appointment->fresh(['employee', 'contract', 'logs']);
        });
    }

    /**
     * Mark an appointment as not renewed / cancelled.
     */
    public function cancelAppointment(ContractRenewalAppointment $appointment, ?string $reason = null, $actor = null): ContractRenewalAppointment
    {
        return DB::transaction(function () use ($appointment, $reason, $actor) {
            $appointment->fill([
                'status' => ContractRenewalAppointment::STATUS_NOT_RENEWED,
                'meeting_note' => $reason ?: $appointment->meeting_note,
                'updated_by' => $actor?->id,
            ]);
            $appointment->save();

            ContractRenewalAppointmentLog::create([
                'appointment_id' => $appointment->id,
                'action' => 'cancelled',
                'old_meeting_at' => $appointment->meeting_at,
                'reason' => $reason,
                'actor_type' => 'admin',
                'actor_id' => $actor?->id,
                'actor_name' => $actor?->name ?: 'Admin',
            ]);

            return $appointment->fresh(['employee', 'contract', 'logs']);
        });
    }

    /**
     * Send automated reminders for expiring contracts (30 / 15 / 7 / 0 days) and upcoming meetings.
     *
     * @return array{expiring_count:int,meeting_reminders:int}
     */
    public function sendDailyReminders(?Carbon $referenceDate = null): array
    {
        $today = ($referenceDate ?? Carbon::today())->copy()->startOfDay();
        $data = $this->getDirectoryData(['window' => '30'], $today);
        $expiringLines = [];
        $meetingReminders = 0;

        foreach ($data['rows'] as $row) {
            $emp = $row['employee'];
            $days = $row['days_remaining'];
            $apt = $row['active_appointment'];

            if ($days !== null && in_array($days, [30, 15, 7, 3, 1, 0], true)) {
                $aptInfo = $apt && $apt->meeting_at
                    ? ' | ណាត់ជួប: ' . $apt->meeting_at->format('d/m/Y H:i')
                    : ' | ⚠️ មិនទាន់កំណត់ថ្ងៃជួប';
                $expiringLines[] = "• <b>{$emp->name}</b> ({$row['contract_type_label']}): នៅសល់ <code>{$days} ថ្ងៃ</code>{$aptInfo}";
            }

            if ($apt && $apt->meeting_at && in_array($apt->status, [
                ContractRenewalAppointment::STATUS_SCHEDULED,
                ContractRenewalAppointment::STATUS_RESCHEDULED,
                ContractRenewalAppointment::STATUS_ACKNOWLEDGED,
            ], true)) {
                $meetingDay = $apt->meeting_at->copy()->startOfDay();
                $diffDays = (int) $today->diffInDays($meetingDay, false);

                if (in_array($diffDays, [0, 1], true) && (!$apt->last_reminded_at || !$apt->last_reminded_at->isSameDay($today))) {
                    $whenLabel = $diffDays === 0 ? 'ថ្ងៃនេះ' : 'ថ្ងៃស្អែក';
                    $title = 'រំលឹកការណាត់ជួបបន្តកិច្ចសន្យា';
                    $body = "សូមរំលឹក៖ អ្នកមានការណាត់ជួបរដ្ឋបាលដើម្បីបន្តកិច្ចសន្យាការងារនៅ{$whenLabel} ({$apt->meeting_at->format('d/m/Y H:i')}) នៅ {$apt->meeting_location}។";
                    $this->safePush($emp->id, $title, $body, $apt->id);
                    $apt->update(['last_reminded_at' => now()]);
                    $meetingReminders++;
                }
            }
        }

        if ($expiringLines !== []) {
            $msg = "📋 <b>រំលឹកកិច្ចសន្យាការងារជិតផុតកំណត់ (Contract Renewal Reminder)</b>\n"
                . "📅 <b>កាលបរិច្ឆេទ:</b> " . $today->format('d/m/Y') . "\n"
                . "━━━━━━━━━━━━━━━━━━━\n"
                . implode("\n", array_slice($expiringLines, 0, 20));

            $this->safeTelegram(TelegramGroup::EVENT_SYSTEM_ALERT, $msg);
        }

        return [
            'expiring_count' => count($expiringLines),
            'meeting_reminders' => $meetingReminders,
        ];
    }

    public function employeeSignedUrl(User $employee): string
    {
        return URL::temporarySignedRoute(
            'employee.contract.signed',
            now()->addDays(45),
            ['employee' => $employee->id]
        );
    }

    private function detectContractType(
        User $employee,
        ?EmployeeContract $contract,
        ?EmployeeProfile $profile,
        ?ContractRenewalAppointment $latestAppointment
    ): string {
        if ($contract && !empty($contract->contract_type) && array_key_exists($contract->contract_type, ContractRenewalAppointment::CONTRACT_TYPES)) {
            return $contract->contract_type;
        }

        if ($latestAppointment && !empty($latestAppointment->contract_type) && array_key_exists($latestAppointment->contract_type, ContractRenewalAppointment::CONTRACT_TYPES)) {
            return $latestAppointment->contract_type;
        }

        if ($employee->employment_type === 'permanent' && !$contract?->contract_end_date && !$profile?->contract_end_date) {
            return ContractRenewalAppointment::CONTRACT_UDC;
        }

        if ($profile?->probation_end_date && !$contract?->contract_end_date && !$profile?->contract_end_date) {
            return ContractRenewalAppointment::CONTRACT_PROBATION;
        }

        return ContractRenewalAppointment::CONTRACT_FDC;
    }

    private function notifyEmployeeAndHr(ContractRenewalAppointment $appointment, string $event): void
    {
        $employee = $appointment->employee;
        if (!$employee) {
            return;
        }

        $meetingText = $appointment->meeting_at ? $appointment->meeting_at->format('d/m/Y H:i') : 'N/A';
        $oldText = $appointment->previous_meeting_at ? $appointment->previous_meeting_at->format('d/m/Y H:i') : null;
        $location = $appointment->meeting_location ?: 'ការិយាល័យរដ្ឋបាល (HR)';
        $branchName = $employee->branch?->name;
        $deptName = $employee->department?->dept_name;

        if ($event === 'scheduled') {
            $pushTitle = 'ការណាត់ជួបរដ្ឋបាលដើម្បីបន្តកិច្ចសន្យា';
            $pushBody = "កិច្ចសន្យារបស់អ្នកជិតផុតកំណត់។ សូមមកជួបរដ្ឋបាលនៅថ្ងៃ {$meetingText} ({$location})។";
            $this->safePush($employee->id, $pushTitle, $pushBody, $appointment->id);

            $tg = "📅 <b>កំណត់ថ្ងៃណាត់ជួបបន្តកិច្ចសន្យាការងារ</b>\n"
                . "━━━━━━━━━━━━━━━━━━━\n"
                . "👤 <b>បុគ្គលិក:</b> " . TelegramNotificationHub::escape($employee->name) . "\n"
                . ($branchName ? "🏢 <b>សាខា:</b> " . TelegramNotificationHub::escape($branchName) . "\n" : '')
                . "⏰ <b>ថ្ងៃ-ម៉ោងជួប:</b> <code>{$meetingText}</code>\n"
                . "📍 <b>ទីតាំង:</b> " . TelegramNotificationHub::escape($location) . "\n"
                . ($appointment->meeting_note ? "📝 <b>ចំណាំ:</b> " . TelegramNotificationHub::escape($appointment->meeting_note) . "\n" : '')
                . "🔗 <a href=\"" . e($this->employeeSignedUrl($employee)) . "\">មើលកិច្ចសន្យា និងបញ្ជាក់ការមកជួប</a>";
            $this->safeTelegram(TelegramGroup::EVENT_SYSTEM_ALERT, $tg, $branchName, $deptName);
        } elseif ($event === 'rescheduled') {
            $pushTitle = 'រដ្ឋបាលបានលើកថ្ងៃជួបបន្តកិច្ចសន្យា';
            $pushBody = "ថ្ងៃណាត់ជួបបន្តកិច្ចសន្យាត្រូវបានប្ដូរទៅ {$meetingText} ({$location})"
                . ($appointment->reschedule_reason ? " — មូលហេតុ៖ {$appointment->reschedule_reason}" : '') . '។';
            $this->safePush($employee->id, $pushTitle, $pushBody, $appointment->id);

            $tg = "🔄 <b>រដ្ឋបាលបានលើកថ្ងៃជួបបន្តកិច្ចសន្យាថ្មី (Rescheduled)</b>\n"
                . "━━━━━━━━━━━━━━━━━━━\n"
                . "👤 <b>បុគ្គលិក:</b> " . TelegramNotificationHub::escape($employee->name) . "\n"
                . ($oldText ? "❌ <b>ថ្ងៃចាស់:</b> <s>{$oldText}</s>\n" : '')
                . "✅ <b>ថ្ងៃ-ម៉ោងថ្មី:</b> <code>{$meetingText}</code>\n"
                . "📍 <b>ទីតាំង:</b> " . TelegramNotificationHub::escape($location) . "\n"
                . ($appointment->reschedule_reason ? "💬 <b>មូលហេតុលើកថ្ងៃ:</b> " . TelegramNotificationHub::escape($appointment->reschedule_reason) . "\n" : '')
                . "🔗 <a href=\"" . e($this->employeeSignedUrl($employee)) . "\">បើកមើលកាលវិភាគថ្មី</a>";
            $this->safeTelegram(TelegramGroup::EVENT_SYSTEM_ALERT, $tg, $branchName, $deptName);
        } elseif ($event === 'acknowledged') {
            $tg = "✅ <b>បុគ្គលិកបានទទួលជ្រាបការណាត់ជួបបន្តកិច្ចសន្យា</b>\n"
                . "👤 <b>បុគ្គលិក:</b> " . TelegramNotificationHub::escape($employee->name) . "\n"
                . "⏰ <b>ថ្ងៃ-ម៉ោងជួប:</b> <code>{$meetingText}</code>";
            $this->safeTelegram(TelegramGroup::EVENT_SYSTEM_ALERT, $tg, $branchName, $deptName);
        } elseif ($event === 'reschedule_requested') {
            $pref = $appointment->employee_preferred_at ? $appointment->employee_preferred_at->format('d/m/Y H:i') : 'មិនបានបញ្ជាក់';
            $tg = "🙋 <b>បុគ្គលិកស្នើសុំប្ដូរម៉ោងជួបបន្តកិច្ចសន្យា</b>\n"
                . "👤 <b>បុគ្គលិក:</b> " . TelegramNotificationHub::escape($employee->name) . "\n"
                . "⏰ <b>ថ្ងៃណាត់បច្ចុប្បន្ន:</b> <code>{$meetingText}</code>\n"
                . "🗓️ <b>ម៉ោងដែលបុគ្គលិកស្នើ:</b> <code>{$pref}</code>\n"
                . "💬 <b>មូលហេតុ:</b> " . TelegramNotificationHub::escape((string) $appointment->employee_note);
            $this->safeTelegram(TelegramGroup::EVENT_SYSTEM_ALERT, $tg, $branchName, $deptName);
        }
    }

    private function safePush(int $userId, string $title, string $message, int $appointmentId): void
    {
        try {
            SMPushHelper::sendNoticeNotification($title, $message, [$userId], false, $appointmentId);
        } catch (\Throwable $e) {
            Log::debug('Contract renewal push notification skipped.', ['error' => $e->getMessage()]);
        }
    }

    private function safeTelegram(string $eventKey, string $message, ?string $branchName = null, ?string $deptName = null): void
    {
        try {
            TelegramNotificationHub::dispatch($eventKey, $message, $branchName, $deptName);
        } catch (\Throwable $e) {
            Log::debug('Contract renewal Telegram notification skipped.', ['error' => $e->getMessage()]);
        }
    }
}
