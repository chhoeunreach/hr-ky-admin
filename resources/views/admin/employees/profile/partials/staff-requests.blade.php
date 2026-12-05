@php
    use App\Models\StaffRequest;
    $srCount = $staffRequests->count();
    $srBudgetCount = $staffRequests->filter(fn($r) => $r->hasBudgetRequest())->count();
    $srPendingCount = $staffRequests->where('status', StaffRequest::STATUS_PENDING)->count();
    $srTotalAmount = $staffRequests
        ->where('status', '!=', StaffRequest::STATUS_REJECTED)
        ->sum(fn($r) => $r->approved_amount !== null ? (float) $r->approved_amount : $r->effectiveRequestedAmount());
    $profileReturnUrl = route('admin.employees.profile.show', ['employee' => $employee->id, 'tab' => 'staff-requests']);
    $nextProfileReqNo = StaffRequest::generateRequestNumber();
    $payrollKeys = ['salary_adjustment', 'salary_shortage', 'ot', 'commission', 'bonus', 'allowance'];
    $budgetKeys = ['budget_request', 'cash_advance', 'reimbursement', 'other_benefit'];
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="d-flex flex-wrap gap-2">
        <span class="badge bg-light text-dark border px-3 py-2">សំណើសរុប: <b>{{ $srCount }}</b></span>
        <span class="badge bg-info-subtle text-dark border px-3 py-2">សំណើថវិកា: <b>{{ $srBudgetCount }}</b></span>
        <span class="badge bg-warning-subtle text-dark border px-3 py-2">កំពុងរង់ចាំ: <b>{{ $srPendingCount }}</b></span>
        <span class="badge bg-success-subtle text-success border px-3 py-2">ទឹកប្រាក់សរុប: <b>${{ number_format($srTotalAmount, 2) }}</b></span>
    </div>

    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('admin.staff-requests.print-blank') }}" target="_blank" class="btn btn-sm btn-outline-secondary">
            <i data-feather="printer" style="width:14px;height:14px;"></i> Print ទម្រង់ទទេ
        </a>
        @if($canManageStaffRequests)
            <a href="{{ route('admin.staff-requests.create', ['employee_id' => $employee->id, 'return_to' => $profileReturnUrl]) }}" class="btn btn-sm btn-outline-primary">
                <i data-feather="external-link" style="width:14px;height:14px;"></i> ទម្រង់ពេញ
            </a>
            <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#employeeQuickStaffRequestModal">
                <i data-feather="plus" style="width:14px;height:14px;"></i> បង្កើតសំណើថ្មី / ថវិកា
            </button>
        @endif
    </div>
</div>

<div class="table-responsive">
    <table class="table table-hover align-middle employee-360-table mb-0">
        <thead class="table-light">
            <tr>
                <th>លេខសំណើ &amp; ថ្ងៃទី</th>
                <th>ប្រភេទសំណើ &amp; មូលហេតុ</th>
                <th class="text-end">ទឹកប្រាក់ ($)</th>
                <th>ដំណាក់កាល (៥–៧)</th>
                <th class="text-center">ស្ថានភាព</th>
                <th class="text-center">សកម្មភាព</th>
            </tr>
        </thead>
        <tbody>
            @forelse($staffRequests as $item)
                @php
                    $reqAmt = $item->effectiveRequestedAmount();
                    $appAmt = $item->approved_amount !== null ? (float) $item->approved_amount : null;
                @endphp
                <tr id="emp-sr-row-{{ $item->id }}">
                    <td>
                        <a href="{{ route('admin.staff-requests.show', $item->id) }}" class="fw-bold text-primary text-decoration-none">
                            {{ $item->request_number }}
                        </a>
                        <div class="small text-muted">{{ optional($item->request_date)->format('d/m/Y') }}</div>
                    </td>
                    <td style="max-width: 260px;">
                        <div class="d-flex flex-wrap gap-1 mb-1">
                            @foreach((array) ($item->request_types ?? []) as $tKey)
                                @php $isB = in_array($tKey, ['budget_request', 'cash_advance', 'reimbursement'], true); @endphp
                                <span class="badge {{ $isB ? 'bg-info text-dark' : 'bg-light text-dark border' }}" style="font-size: 10px;">
                                    {{ StaffRequest::REQUEST_TYPES[$tKey] ?? $tKey }}
                                </span>
                            @endforeach
                        </div>
                        @if($item->reason_explanation)
                            <div class="small text-muted text-truncate">{{ $item->reason_explanation }}</div>
                        @endif
                    </td>
                    <td class="text-end">
                        <div class="fw-bold">${{ number_format($reqAmt, 2) }}</div>
                        @if($appAmt !== null)
                            <div class="small text-success">អនុម័ត: ${{ number_format($appAmt, 2) }}</div>
                        @endif
                    </td>
                    <td style="font-size: 11px;">
                        <div>៥. ប្រធាន: <b>{{ StaffRequest::DEPT_HEAD_STATUSES[$item->dept_head_status ?? 'pending'] ?? '-' }}</b></div>
                        <div>៦. HR/គណនេយ្យ: <b>{{ StaffRequest::HR_VERIFY_STATUSES[$item->hr_verify_status ?? 'pending'] ?? '-' }}</b></div>
                        <div>៧. អនុម័ត: <b>{{ StaffRequest::APPROVAL_STATUSES[$item->approval_status ?? 'pending'] ?? '-' }}</b></div>
                    </td>
                    <td class="text-center">
                        <span class="badge {{ $item->statusBadgeClass() }}">
                            {{ StaffRequest::STATUS_OPTIONS[$item->status] ?? strtoupper($item->status) }}
                        </span>
                    </td>
                    <td class="text-center">
                        <div class="d-flex justify-content-center gap-1 flex-wrap">
                            <a href="{{ route('admin.staff-requests.show', $item->id) }}" class="btn btn-xs btn-outline-primary" title="មើល &amp; អនុម័ត">
                                <i data-feather="eye" style="width:12px;height:12px;"></i>
                            </a>
                            <a href="{{ route('admin.staff-requests.print', $item->id) }}" target="_blank" class="btn btn-xs btn-outline-secondary" title="Print A4">
                                <i data-feather="printer" style="width:12px;height:12px;"></i>
                            </a>
                            <a href="{{ route('admin.staff-requests.word', $item->id) }}" class="btn btn-xs btn-outline-info" title="Word (.doc)">
                                <i data-feather="file-text" style="width:12px;height:12px;"></i>
                            </a>
                            @if($canManageStaffRequests)
                                <a href="{{ route('admin.staff-requests.edit', ['id' => $item->id, 'return_to' => $profileReturnUrl]) }}" class="btn btn-xs btn-outline-warning" title="កែប្រែ">
                                    <i data-feather="edit" style="width:12px;height:12px;"></i>
                                </a>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="text-center py-4 text-muted">
                        មិនទាន់មានសំណើបុគ្គលិក ឬសំណើសុំថវិកាសម្រាប់បុគ្គលិកនេះនៅឡើយទេ។
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

@if($canManageStaffRequests)
    {{-- Quick Create Staff / Budget Request Modal inside Employee Profile --}}
    <div class="modal fade" id="employeeQuickStaffRequestModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <form action="{{ route('admin.staff-requests.store') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="return_to" value="{{ $profileReturnUrl }}">
                    <input type="hidden" name="employee_id" value="{{ $employee->id }}">
                    <input type="hidden" name="employee_name" value="{{ $employee->name }}">
                    <input type="hidden" name="employee_code" value="{{ $employee->employee_code }}">
                    <input type="hidden" name="position_name" value="{{ $employee->post?->post_name }}">
                    <input type="hidden" name="branch_id" value="{{ $employee->branch_id }}">
                    <input type="hidden" name="location_name" value="{{ $employee->branch?->name }}">
                    <input type="hidden" name="department_id" value="{{ $employee->department_id }}">
                    <input type="hidden" name="department_name" value="{{ $employee->department?->dept_name }}">
                    <input type="hidden" name="dept_head_name" value="{{ $employee->department?->departmentHead?->name }}">
                    <input type="hidden" name="phone" value="{{ $employee->phone }}">
                    <input type="hidden" name="requester_signature" value="{{ $employee->name }}">
                    <input type="hidden" name="requester_signed_at" value="{{ now()->toDateString() }}">
                    <input type="hidden" name="requester_confirmed" value="1">

                    <div class="modal-header bg-primary text-white py-2">
                        <div>
                            <h6 class="modal-title mb-0 fw-bold">បង្កើតសំណើបុគ្គលិក / ស្នើសុំថវិកា — {{ $employee->name }}</h6>
                            <small class="opacity-75">{{ $employee->employee_code ?: '' }} • {{ $employee->department?->dept_name ?? '' }} • {{ $employee->branch?->name ?? '' }}</small>
                        </div>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>

                    <div class="modal-body p-3">
                        <div class="row g-2 mb-3">
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold mb-1">លេខសំណើ</label>
                                <input type="text" name="request_number" class="form-control form-control-sm font-monospace" value="{{ $nextProfileReqNo }}" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold mb-1">កាលបរិច្ឆេទ</label>
                                <input type="date" name="request_date" class="form-control form-control-sm" value="{{ now()->toDateString() }}" required>
                            </div>
                        </div>

                        <label class="form-label small fw-bold mb-1">ប្រភេទសំណើ <span class="text-danger">*</span></label>
                        <div class="d-flex flex-wrap gap-2 mb-2">
                            @foreach($budgetKeys as $key)
                                <label class="border border-primary-subtle bg-info-subtle rounded px-2 py-1 small fw-semibold d-inline-flex align-items-center gap-1" style="cursor:pointer;">
                                    <input type="checkbox" class="form-check-input mt-0 emp-sr-type-budget" name="request_types[]" value="{{ $key }}" {{ $key === 'budget_request' ? 'checked' : '' }}>
                                    <span>{{ StaffRequest::REQUEST_TYPES[$key] }}</span>
                                </label>
                            @endforeach
                            @foreach($payrollKeys as $key)
                                <label class="border rounded px-2 py-1 small d-inline-flex align-items-center gap-1" style="cursor:pointer;">
                                    <input type="checkbox" class="form-check-input mt-0 emp-sr-type-payroll" name="request_types[]" value="{{ $key }}">
                                    <span>{{ StaffRequest::REQUEST_TYPES[$key] }}</span>
                                </label>
                            @endforeach
                        </div>

                        {{-- Conditional Payroll Row --}}
                        <div id="empQuickPayrollBox" class="border rounded p-2 mb-2 bg-light d-none">
                            <div class="row g-2">
                                <div class="col-4"><input type="text" name="period_label" class="form-control form-control-sm" placeholder="ខែ/រយៈពេល"></div>
                                <div class="col-4"><input type="number" step="0.01" min="0" name="received_amount" class="form-control form-control-sm" placeholder="បានទទួល ($)"></div>
                                <div class="col-4"><input type="number" step="0.01" min="0" name="requested_amount" class="form-control form-control-sm" placeholder="ស្នើសុំ ($)"></div>
                            </div>
                        </div>

                        {{-- Conditional Budget Box --}}
                        <div id="empQuickBudgetBox" class="border border-primary-subtle rounded p-2 mb-2" style="background:#f8fbff;">
                            <div class="d-flex flex-wrap gap-2 mb-2">
                                @foreach(StaffRequest::BUDGET_REASONS as $rKey => $rLabel)
                                    <label class="border rounded bg-white px-2 py-1 small d-inline-flex align-items-center gap-1" style="cursor:pointer; font-size:11px;">
                                        <input type="checkbox" class="form-check-input mt-0" name="budget_reasons[]" value="{{ $rKey }}">
                                        <span>{{ $rLabel }}</span>
                                    </label>
                                @endforeach
                            </div>
                            <div class="row g-2">
                                <div class="col-md-4">
                                    <input type="number" step="0.01" min="0" name="budget_total_amount" class="form-control form-control-sm fw-bold" placeholder="ចំនួនថវិកាសរុប ($)">
                                </div>
                                <div class="col-md-4">
                                    <input type="date" name="budget_needed_date" class="form-control form-control-sm" title="ថ្ងៃត្រូវការប្រើ">
                                </div>
                                <div class="col-md-4">
                                    <select name="payout_method" class="form-select form-select-sm">
                                        <option value="">-- វិធីទទួលថវិកា --</option>
                                        @foreach(StaffRequest::PAYOUT_METHODS as $mKey => $mLabel)
                                            <option value="{{ $mKey }}">{{ $mLabel }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="row g-2 mb-2">
                            <div class="col-12">
                                <label class="form-label small fw-semibold mb-1">មូលហេតុ និងការពន្យល់លម្អិត</label>
                                <textarea name="reason_explanation" rows="2" class="form-control form-control-sm" placeholder="រៀបរាប់ពីមូលហេតុស្នើសុំ..."></textarea>
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-semibold mb-1">ឯកសារភ្ជាប់ (សម្រង់តម្លៃ / វិក្កយបត្រ / រូបភាព)</label>
                                <input type="file" name="attachments[]" class="form-control form-control-sm" multiple>
                            </div>
                        </div>
                    </div>

                    <div class="modal-footer py-2">
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">បិទ</button>
                        <button type="submit" class="btn btn-sm btn-primary px-3">រក្សាទុកសំណើ</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            function syncEmpQuickBoxes() {
                var p = document.querySelectorAll('.emp-sr-type-payroll:checked').length > 0;
                var b = document.querySelectorAll('.emp-sr-type-budget:checked').length > 0;
                var pb = document.getElementById('empQuickPayrollBox');
                var bb = document.getElementById('empQuickBudgetBox');
                if (pb) pb.classList.toggle('d-none', !p);
                if (bb) bb.classList.toggle('d-none', !b);
            }
            document.querySelectorAll('.emp-sr-type-payroll, .emp-sr-type-budget').forEach(function (el) {
                el.addEventListener('change', syncEmpQuickBoxes);
            });
            syncEmpQuickBoxes();
        });
    </script>
@endif
