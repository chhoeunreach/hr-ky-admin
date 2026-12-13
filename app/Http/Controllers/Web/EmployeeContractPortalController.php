<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\ContractRenewalAppointment;
use App\Models\User;
use App\Services\ContractRenewalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class EmployeeContractPortalController extends Controller
{
    public function __construct(private readonly ContractRenewalService $renewalService)
    {
    }

    /**
     * Employee self-service view (logged-in employee web user).
     */
    public function myContract(Request $request): View
    {
        $user = Auth::guard('web')->user();
        abort_unless($user instanceof User, 403);

        $snapshot = $this->renewalService->resolveEmployeeContractSnapshot($user);
        $isAdminPreview = false;

        return view('employee.contract.index', compact('snapshot', 'isAdminPreview'));
    }

    /**
     * Public signed URL view sent to employees via Telegram / Push Notification.
     */
    public function signedView(Request $request, User $employee): View
    {
        $snapshot = $this->renewalService->resolveEmployeeContractSnapshot($employee);
        $isAdminPreview = false;

        return view('employee.contract.index', compact('snapshot', 'isAdminPreview'));
    }

    public function acknowledge(Request $request, ?User $employee = null): RedirectResponse
    {
        $targetEmployee = $this->resolveTargetEmployee($request, $employee);

        $validated = $request->validate([
            'appointment_id' => ['required', 'integer'],
            'employee_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $appointment = ContractRenewalAppointment::query()
            ->whereKey((int) $validated['appointment_id'])
            ->where('employee_id', $targetEmployee->id)
            ->firstOrFail();

        $this->renewalService->acknowledgeByEmployee(
            $appointment,
            $targetEmployee,
            $validated['employee_note'] ?? null
        );

        return redirect()->back()->with('success', __('index.contract_ack_success') ?: 'អ្នកបានបញ្ជាក់ការមកជួបរដ្ឋបាលដោយជោគជ័យ!');
    }

    public function requestReschedule(Request $request, ?User $employee = null): RedirectResponse
    {
        $targetEmployee = $this->resolveTargetEmployee($request, $employee);

        $validated = $request->validate([
            'appointment_id' => ['required', 'integer'],
            'preferred_at' => ['nullable', 'date'],
            'employee_note' => ['required', 'string', 'max:1000'],
        ]);

        $appointment = ContractRenewalAppointment::query()
            ->whereKey((int) $validated['appointment_id'])
            ->where('employee_id', $targetEmployee->id)
            ->firstOrFail();

        $this->renewalService->requestRescheduleByEmployee($appointment, $targetEmployee, $validated);

        return redirect()->back()->with('success', __('index.contract_reschedule_request_success') ?: 'សំណើសុំប្ដូរម៉ោងជួបរបស់អ្នកត្រូវបានបញ្ជូនទៅរដ្ឋបាលរួចរាល់!');
    }

    private function resolveTargetEmployee(Request $request, ?User $routeEmployee): User
    {
        if ($routeEmployee && $request->hasValidSignature()) {
            return $routeEmployee;
        }

        $authEmployee = Auth::guard('web')->user();
        abort_unless($authEmployee instanceof User, 403);

        return $authEmployee;
    }
}
