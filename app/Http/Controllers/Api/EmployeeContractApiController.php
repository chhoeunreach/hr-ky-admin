<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ContractRenewalAppointment;
use App\Models\User;
use App\Services\ContractRenewalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmployeeContractApiController extends Controller
{
    public function __construct(private readonly ContractRenewalService $renewalService)
    {
    }

    public function show(Request $request): JsonResponse
    {
        $employee = $request->user();
        if (!$employee instanceof User) {
            return response()->json(['status' => false, 'message' => 'Unauthorized'], 401);
        }

        $snapshot = $this->renewalService->resolveEmployeeContractSnapshot($employee);
        $apt = $snapshot['active_appointment'] ?? $snapshot['latest_appointment'];

        return response()->json([
            'status' => true,
            'data' => [
                'contract' => [
                    'contract_no' => $snapshot['contract_no'],
                    'contract_type' => $snapshot['contract_type'],
                    'contract_type_label' => $snapshot['contract_type_label'],
                    'contract_period_text' => $snapshot['contract_period_text'],
                    'contract_start_date' => $snapshot['contract_start_date']?->format('Y-m-d'),
                    'contract_end_date' => $snapshot['effective_end_date']?->format('Y-m-d'),
                    'days_remaining' => $snapshot['days_remaining'],
                    'is_expiring' => $snapshot['is_expiring'],
                    'is_urgent' => $snapshot['is_urgent'],
                    'is_expired' => $snapshot['is_expired'],
                    'is_udc' => $snapshot['is_udc'],
                    'web_portal_url' => $snapshot['employee_portal_url'],
                ],
                'appointment' => $apt ? [
                    'id' => $apt->id,
                    'status' => $apt->status,
                    'status_label' => $apt->statusLabel(),
                    'meeting_at' => $apt->meeting_at?->toIso8601String(),
                    'meeting_at_formatted' => $apt->meeting_at?->format('d/m/Y H:i'),
                    'previous_meeting_at' => $apt->previous_meeting_at?->toIso8601String(),
                    'previous_meeting_at_formatted' => $apt->previous_meeting_at?->format('d/m/Y H:i'),
                    'meeting_location' => $apt->meeting_location,
                    'hr_contact_name' => $apt->hr_contact_name,
                    'meeting_note' => $apt->meeting_note,
                    'reschedule_reason' => $apt->reschedule_reason,
                    'reschedule_count' => $apt->reschedule_count,
                    'employee_ack_at' => $apt->employee_ack_at?->toIso8601String(),
                    'employee_note' => $apt->employee_note,
                    'employee_preferred_at' => $apt->employee_preferred_at?->toIso8601String(),
                    'logs' => $apt->logs->map(fn ($log) => [
                        'action' => $log->action,
                        'old_meeting_at' => $log->old_meeting_at?->format('d/m/Y H:i'),
                        'new_meeting_at' => $log->new_meeting_at?->format('d/m/Y H:i'),
                        'reason' => $log->reason,
                        'actor_type' => $log->actor_type,
                        'actor_name' => $log->actor_name,
                        'created_at' => $log->created_at?->format('d/m/Y H:i'),
                    ])->values(),
                ] : null,
            ],
        ]);
    }

    public function acknowledge(Request $request): JsonResponse
    {
        $employee = $request->user();
        if (!$employee instanceof User) {
            return response()->json(['status' => false, 'message' => 'Unauthorized'], 401);
        }

        $validated = $request->validate([
            'appointment_id' => ['required', 'integer'],
            'employee_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $appointment = ContractRenewalAppointment::query()
            ->whereKey((int) $validated['appointment_id'])
            ->where('employee_id', $employee->id)
            ->firstOrFail();

        $updated = $this->renewalService->acknowledgeByEmployee(
            $appointment,
            $employee,
            $validated['employee_note'] ?? null
        );

        return response()->json([
            'status' => true,
            'message' => __('index.contract_ack_success') ?: 'Appointment acknowledged successfully.',
            'appointment_status' => $updated->status,
            'employee_ack_at' => $updated->employee_ack_at?->toIso8601String(),
        ]);
    }

    public function requestReschedule(Request $request): JsonResponse
    {
        $employee = $request->user();
        if (!$employee instanceof User) {
            return response()->json(['status' => false, 'message' => 'Unauthorized'], 401);
        }

        $validated = $request->validate([
            'appointment_id' => ['required', 'integer'],
            'preferred_at' => ['nullable', 'date'],
            'employee_note' => ['required', 'string', 'max:1000'],
        ]);

        $appointment = ContractRenewalAppointment::query()
            ->whereKey((int) $validated['appointment_id'])
            ->where('employee_id', $employee->id)
            ->firstOrFail();

        $updated = $this->renewalService->requestRescheduleByEmployee($appointment, $employee, $validated);

        return response()->json([
            'status' => true,
            'message' => __('index.contract_reschedule_request_success') ?: 'Reschedule request submitted to HR.',
            'appointment_status' => $updated->status,
        ]);
    }
}
