<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\ContractRenewalAppointment;
use App\Models\Department;
use App\Models\User;
use App\Services\ContractRenewalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ContractRenewalController extends Controller
{
    public function __construct(private readonly ContractRenewalService $renewalService)
    {
    }

    public function index(Request $request): View
    {
        abort_unless(Gate::any(['employee.profile.view', 'list_employee', 'employee.document.view']), 403);

        $filters = [
            'search' => trim((string) $request->input('search', '')),
            'branch_id' => $request->input('branch_id'),
            'department_id' => $request->input('department_id'),
            'status' => $request->input('status', ''),
            'window' => $request->input('window', '60'),
            'per_page' => (string) $request->input('per_page', '15'),
        ];

        $directory = $this->renewalService->getDirectoryData($filters);
        $allRows = $directory['rows'];
        $stats = $directory['stats'];

        $perPageInput = $filters['per_page'];
        if ($perPageInput === 'all') {
            $perPage = max($allRows->count(), 1);
            $currentPage = 1;
        } else {
            $perPage = max((int) $perPageInput, 1);
            $currentPage = max((int) $request->input('page', 1), 1);
        }

        $pagedItems = $allRows->slice(($currentPage - 1) * $perPage, $perPage)->values();
        $rows = new LengthAwarePaginator(
            $pagedItems,
            $allRows->count(),
            $perPage,
            $currentPage,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );

        $branches = Schema::hasTable('branches') ? Branch::orderBy('name')->get(['id', 'name']) : collect();
        $departments = Schema::hasTable('departments') ? Department::orderBy('dept_name')->get(['id', 'dept_name', 'branch_id']) : collect();
        $allEmployees = User::query()
            ->where(function ($q) {
                $q->where('is_active', 1)->orWhereNull('is_active');
            })
            ->orderBy('name')
            ->get(['id', 'name', 'employee_code']);

        $contractTypes = ContractRenewalAppointment::CONTRACT_TYPES;
        $statuses = ContractRenewalAppointment::STATUSES;

        return view('admin.contractRenewal.index', compact(
            'rows',
            'stats',
            'filters',
            'branches',
            'departments',
            'allEmployees',
            'contractTypes',
            'statuses'
        ));
    }

    public function storeSchedule(Request $request, User $employee)
    {
        abort_unless(Gate::any(['employee.document.manage', 'edit_employee']), 403);

        $validated = $request->validate([
            'contract_type' => ['required', Rule::in(array_keys(ContractRenewalAppointment::CONTRACT_TYPES))],
            'contract_end_date' => ['nullable', 'date'],
            'meeting_at' => ['required', 'date'],
            'meeting_location' => ['required', 'string', 'max:255'],
            'hr_contact_name' => ['nullable', 'string', 'max:191'],
            'meeting_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $actor = auth('admin')->user() ?: auth()->user();
        $appointment = $this->renewalService->scheduleAppointment($employee, $validated, $actor);

        $message = __('index.contract_meeting_scheduled') ?: 'បានកំណត់ថ្ងៃណាត់ជួបរដ្ឋបាលដើម្បីបន្តកិច្ចសន្យាដោយជោគជ័យ។';

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'status' => true,
                'message' => $message,
                'appointment' => $appointment,
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    public function reschedule(Request $request, ContractRenewalAppointment $appointment)
    {
        abort_unless(Gate::any(['employee.document.manage', 'edit_employee']), 403);

        $validated = $request->validate([
            'meeting_at' => ['required', 'date'],
            'meeting_location' => ['nullable', 'string', 'max:255'],
            'hr_contact_name' => ['nullable', 'string', 'max:191'],
            'reschedule_reason' => ['required', 'string', 'max:1000'],
            'meeting_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $actor = auth('admin')->user() ?: auth()->user();
        $updated = $this->renewalService->rescheduleAppointment($appointment, $validated, $actor);

        $message = __('index.contract_meeting_rescheduled') ?: 'បានលើកថ្ងៃណាត់ជួប និងជូនដំណឹងទៅបុគ្គលិករួចរាល់។';

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'status' => true,
                'message' => $message,
                'appointment' => $updated,
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    public function complete(Request $request, ContractRenewalAppointment $appointment)
    {
        abort_unless(Gate::any(['employee.document.manage', 'edit_employee']), 403);

        $validated = $request->validate([
            'renew_contract' => ['nullable', 'boolean'],
            'new_contract_type' => ['nullable', Rule::in(array_keys(ContractRenewalAppointment::CONTRACT_TYPES))],
            'new_contract_start_date' => ['nullable', 'date'],
            'new_contract_end_date' => ['nullable', 'date', 'after_or_equal:new_contract_start_date'],
            'new_contract_period' => ['nullable', 'string', 'max:255'],
            'new_monthly_salary' => ['nullable', 'numeric', 'min:0'],
            'completion_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $validated['renew_contract'] = $request->boolean('renew_contract', true);
        $actor = auth('admin')->user() ?: auth()->user();
        $completed = $this->renewalService->completeAndRenewContract($appointment, $validated, $actor);

        $message = __('index.contract_renewal_completed') ?: 'ការបន្តកិច្ចសន្យាការងារត្រូវបានបញ្ចប់ដោយជោគជ័យ។';

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'status' => true,
                'message' => $message,
                'appointment' => $completed,
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    public function cancel(Request $request, ContractRenewalAppointment $appointment)
    {
        abort_unless(Gate::any(['employee.document.manage', 'edit_employee']), 403);

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $actor = auth('admin')->user() ?: auth()->user();
        $cancelled = $this->renewalService->cancelAppointment($appointment, $validated['reason'] ?? null, $actor);

        $message = __('index.contract_renewal_cancelled') ?: 'បានកត់ត្រាថា មិនបន្តកិច្ចសន្យា។';

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'status' => true,
                'message' => $message,
                'appointment' => $cancelled,
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    public function history(ContractRenewalAppointment $appointment): JsonResponse
    {
        abort_unless(Gate::any(['employee.profile.view', 'list_employee', 'employee.document.view']), 403);

        $appointment->load(['employee:id,name,employee_code', 'logs']);

        return response()->json([
            'status' => true,
            'appointment' => [
                'id' => $appointment->id,
                'employee_name' => $appointment->employee?->name,
                'status_label' => $appointment->statusLabel(),
                'meeting_at' => $appointment->meeting_at?->format('d/m/Y H:i'),
                'previous_meeting_at' => $appointment->previous_meeting_at?->format('d/m/Y H:i'),
                'reschedule_reason' => $appointment->reschedule_reason,
                'reschedule_count' => $appointment->reschedule_count,
                'logs' => $appointment->logs->map(fn ($log) => [
                    'id' => $log->id,
                    'action' => $log->action,
                    'old_meeting_at' => $log->old_meeting_at?->format('d/m/Y H:i'),
                    'new_meeting_at' => $log->new_meeting_at?->format('d/m/Y H:i'),
                    'reason' => $log->reason,
                    'actor_type' => $log->actor_type,
                    'actor_name' => $log->actor_name,
                    'created_at' => $log->created_at?->format('d/m/Y H:i'),
                ])->values(),
            ],
        ]);
    }

    public function employeePreview(User $employee): View
    {
        abort_unless(Gate::any(['employee.profile.view', 'list_employee', 'employee.document.view']), 403);

        $snapshot = $this->renewalService->resolveEmployeeContractSnapshot($employee);
        $isAdminPreview = true;

        return view('employee.contract.index', compact('snapshot', 'isAdminPreview'));
    }
}
