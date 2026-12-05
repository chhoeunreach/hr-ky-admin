@php
    use App\Models\StaffRequest;
    $isEdit = isset($staffRequest) && $staffRequest->exists;
    $preEmp = $preselectedEmployee ?? null;

    $selectedTypes = (array) old('request_types', $staffRequest->request_types ?? ['budget_request']);
    $selectedBudgetReasons = (array) old('budget_reasons', $staffRequest->budget_reasons ?? []);
    $selectedAttachTypes = (array) old('attachment_types', $staffRequest->attachment_types ?? []);
    $selectedExecActions = (array) old('execution_actions', $staffRequest->execution_actions ?? []);

    $budgetItems = old('budget_items', $staffRequest->budget_items ?? [
        ['description' => '', 'qty' => '', 'unit_price' => '', 'total' => ''],
    ]);
    if (empty($budgetItems)) {
        $budgetItems = [['description' => '', 'qty' => '', 'unit_price' => '', 'total' => '']];
    }

    $selectedEmployeeId = old('employee_id', $staffRequest->employee_id ?? ($preEmp?->id ?? ''));
    $selectedBranchId = old('branch_id', $staffRequest->branch_id ?? ($preEmp?->branch_id ?? ''));
    $selectedDepartmentId = old('department_id', $staffRequest->department_id ?? ($preEmp?->department_id ?? ''));

    $initEmpName = old('employee_name', $staffRequest->employee_name ?? ($preEmp?->name ?? ''));
    $initEmpCode = old('employee_code', $staffRequest->employee_code ?? ($preEmp?->employee_code ?? ''));
    $initPosition = old('position_name', $staffRequest->position_name ?? ($preEmp?->post?->post_name ?? ''));
    $initDeptName = old('department_name', $staffRequest->department_name ?? ($preEmp?->department?->dept_name ?? ''));
    $initDeptHead = old('dept_head_name', $staffRequest->dept_head_name ?? ($preEmp?->department?->departmentHead?->name ?? ''));
    $initPhone = old('phone', $staffRequest->phone ?? ($preEmp?->phone ?? ''));
    $initLocation = old('location_name', $staffRequest->location_name ?? ($preEmp?->branch?->name ?? ''));

    $payrollKeys = ['salary_adjustment', 'salary_shortage', 'ot', 'commission', 'bonus', 'allowance'];
    $budgetKeys = ['budget_request', 'cash_advance', 'reimbursement', 'other_benefit'];
    $showPayrollInitially = count(array_intersect($selectedTypes, $payrollKeys)) > 0;
    $showBudgetInitially = count(array_intersect($selectedTypes, $budgetKeys)) > 0;
@endphp

@if(!empty($returnTo))
    <input type="hidden" name="return_to" value="{{ $returnTo }}">
@endif

@if(isset($errors) && $errors->any())
    <div class="alert alert-danger py-2 px-3 small mb-3">
        <ul class="mb-0 ps-3">
            @foreach($errors->all() as $err)
                <li>{{ $err }}</li>
            @endforeach
        </ul>
    </div>
@endif

<style>
    .sr-chip {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 5px 10px;
        border: 1px solid #cbd5e1;
        border-radius: 6px;
        background: #ffffff;
        font-size: 12px;
        font-weight: 500;
        cursor: pointer;
        transition: all 0.15s ease;
        user-select: none;
    }
    .sr-chip:hover { border-color: #0b5fff; background: #f8fafc; }
    .sr-chip.sr-chip-budget { border-color: #93c5fd; background: #eff6ff; color: #1e3a8a; }
    .sr-chip input:checked + span { font-weight: 700; color: #0b5fff; }
    .sr-section-title {
        font-size: 13px;
        font-weight: 700;
        color: #0f172a;
        border-left: 3px solid #0b5fff;
        padding-left: 8px;
        margin-bottom: 10px;
    }
</style>

{{-- 1. Compact Header + Employee Card --}}
<div class="card border-0 shadow-sm mb-3" style="border-radius: 10px;">
    <div class="card-header bg-white border-bottom py-2 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <span class="fw-bold text-dark">KNEAYRNG / KY STORE</span>
            <span class="text-muted mx-1">•</span>
            <span class="fw-semibold text-primary">បែបបទស្នើសុំបុគ្គលិក និងថវិកា</span>
        </div>
        <span class="badge bg-light text-dark border font-monospace">{{ old('request_number', $staffRequest->request_number ?? $nextRequestNumber) }}</span>
    </div>
    <div class="card-body py-3 px-3">
        <div class="row g-2 align-items-end">
            <div class="col-lg-3 col-md-6">
                <label class="form-label small fw-semibold mb-1">លេខសំណើ <span class="text-danger">*</span></label>
                <input type="text" name="request_number" class="form-control form-control-sm font-monospace" value="{{ old('request_number', $staffRequest->request_number ?? $nextRequestNumber) }}" required>
            </div>
            <div class="col-lg-2 col-md-6">
                <label class="form-label small fw-semibold mb-1">កាលបរិច្ឆេទ <span class="text-danger">*</span></label>
                <input type="date" name="request_date" class="form-control form-control-sm" value="{{ old('request_date', optional($staffRequest?->request_date)->format('Y-m-d') ?? now()->toDateString()) }}" required>
            </div>
            <div class="col-lg-3 col-md-6">
                <label class="form-label small fw-semibold mb-1">សាខា / ទីតាំង</label>
                <select name="branch_id" id="sr_branch_id" class="form-select form-select-sm">
                    <option value="">-- ជ្រើសរើសសាខា --</option>
                    @foreach($branches as $b)
                        <option value="{{ $b->id }}" {{ (string)$selectedBranchId === (string)$b->id ? 'selected' : '' }}>{{ $b->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-lg-4 col-md-6">
                <label class="form-label small fw-semibold mb-1">១. អ្នកស្នើសុំ (បុគ្គលិក) <span class="text-danger">*</span></label>
                <select name="employee_id" id="sr_employee_id" class="form-select form-select-sm select2-sr">
                    <option value="">-- ជ្រើសរើសបុគ្គលិក ឬបំពេញដោយដៃ --</option>
                    @foreach($employees as $emp)
                        <option value="{{ $emp->id }}"
                                data-name="{{ $emp->name }}"
                                data-code="{{ $emp->employee_code ?? '' }}"
                                data-phone="{{ $emp->phone ?? '' }}"
                                data-branch-id="{{ $emp->branch_id ?? '' }}"
                                data-branch-name="{{ $emp->branch?->name ?? '' }}"
                                data-dept-id="{{ $emp->department_id ?? '' }}"
                                data-dept-name="{{ $emp->department?->dept_name ?? '' }}"
                                data-dept-head="{{ $emp->department?->departmentHead?->name ?? '' }}"
                                data-post="{{ $emp->post?->post_name ?? '' }}"
                                {{ (string)$selectedEmployeeId === (string)$emp->id ? 'selected' : '' }}>
                            {{ $emp->name }}@if($emp->employee_code) ({{ $emp->employee_code }})@endif
                        </option>
                    @endforeach
                </select>
            </div>
        </div>

        {{-- Compact Auto-filled Employee Summary Strip --}}
        <div class="mt-2 px-3 py-2 rounded bg-light border d-flex flex-wrap justify-content-between align-items-center gap-2" id="srEmpSummaryBar">
            <div class="small text-dark d-flex flex-wrap gap-3" id="srEmpSummaryText">
                <span><b id="sum_name">{{ $initEmpName ?: 'មិនទាន់ជ្រើសរើស' }}</b></span>
                <span class="text-muted">អត្តលេខ: <b class="text-dark" id="sum_code">{{ $initEmpCode ?: '—' }}</b></span>
                <span class="text-muted">តួនាទី: <b class="text-dark" id="sum_post">{{ $initPosition ?: '—' }}</b></span>
                <span class="text-muted">ផ្នែក: <b class="text-dark" id="sum_dept">{{ $initDeptName ?: '—' }}</b></span>
                <span class="text-muted">ប្រធាន: <b class="text-dark" id="sum_head">{{ $initDeptHead ?: '—' }}</b></span>
                <span class="text-muted">ទូរស័ព្ទ: <b class="text-dark" id="sum_phone">{{ $initPhone ?: '—' }}</b></span>
            </div>
            <button type="button" class="btn btn-xs btn-outline-secondary" id="btnToggleEmpFields">
                កែព័ត៌មានបុគ្គលិក
            </button>
        </div>

        {{-- Collapsible Manual Employee Fields --}}
        <div class="row g-2 mt-2 {{ $selectedEmployeeId ? 'd-none' : '' }}" id="srEmpManualFields">
            <div class="col-md-3 col-6">
                <label class="form-label small mb-1">ឈ្មោះអ្នកស្នើសុំ <span class="text-danger">*</span></label>
                <input type="text" name="employee_name" id="sr_employee_name" class="form-control form-control-sm" value="{{ $initEmpName }}" required>
            </div>
            <div class="col-md-2 col-6">
                <label class="form-label small mb-1">អត្តលេខ</label>
                <input type="text" name="employee_code" id="sr_employee_code" class="form-control form-control-sm" value="{{ $initEmpCode }}">
            </div>
            <div class="col-md-2 col-6">
                <label class="form-label small mb-1">តួនាទី</label>
                <input type="text" name="position_name" id="sr_position_name" class="form-control form-control-sm" value="{{ $initPosition }}">
            </div>
            <div class="col-md-3 col-6">
                <label class="form-label small mb-1">ផ្នែក (Department)</label>
                <select name="department_id" id="sr_department_id" class="form-select form-select-sm">
                    <option value="">-- ជ្រើសរើសផ្នែក --</option>
                    @foreach($departments as $dept)
                        <option value="{{ $dept->id }}"
                                data-branch-id="{{ $dept->branch_id ?? '' }}"
                                data-dept-name="{{ $dept->dept_name }}"
                                data-dept-head="{{ $dept->departmentHead?->name ?? '' }}"
                                {{ (string)$selectedDepartmentId === (string)$dept->id ? 'selected' : '' }}>
                            {{ $dept->dept_name }}
                        </option>
                    @endforeach
                </select>
                <input type="hidden" name="department_name" id="sr_department_name" value="{{ $initDeptName }}">
            </div>
            <div class="col-md-2 col-6">
                <label class="form-label small mb-1">ទូរស័ព្ទ</label>
                <input type="text" name="phone" id="sr_phone" class="form-control form-control-sm" value="{{ $initPhone }}">
            </div>
            <div class="col-md-3 col-6">
                <label class="form-label small mb-1">ប្រធានផ្នែក</label>
                <input type="text" name="dept_head_name" id="sr_dept_head_name" class="form-control form-control-sm" value="{{ $initDeptHead }}">
            </div>
            <div class="col-md-3 col-6">
                <label class="form-label small mb-1">ទីតាំង/សាខា (អក្សរ)</label>
                <input type="text" name="location_name" id="sr_location_name" class="form-control form-control-sm" value="{{ $initLocation }}">
            </div>
        </div>
    </div>
</div>

{{-- 2 & 3 & 4: Request Type + Smart Details + Reason & Attachments --}}
<div class="card border-0 shadow-sm mb-3" style="border-radius: 10px;">
    <div class="card-body py-3 px-3">
        <div class="sr-section-title">២. ប្រភេទសំណើ (សូមជ្រើសរើសប្រភេទពាក់ព័ន្ធ) <span class="text-danger">*</span></div>

        <div class="d-flex flex-wrap gap-2 mb-2">
            @foreach($payrollKeys as $key)
                <label class="sr-chip">
                    <input type="checkbox" class="form-check-input mt-0 sr-type-checkbox sr-type-payroll" name="request_types[]" value="{{ $key }}" {{ in_array($key, $selectedTypes, true) ? 'checked' : '' }}>
                    <span>{{ StaffRequest::REQUEST_TYPES[$key] }}</span>
                </label>
            @endforeach
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
            @foreach($budgetKeys as $key)
                <label class="sr-chip sr-chip-budget">
                    <input type="checkbox" class="form-check-input mt-0 sr-type-checkbox sr-type-budget" name="request_types[]" value="{{ $key }}" {{ in_array($key, $selectedTypes, true) ? 'checked' : '' }}>
                    <span>{{ StaffRequest::REQUEST_TYPES[$key] }}</span>
                </label>
            @endforeach
            <input type="text" name="other_request_type" class="form-control form-control-sm" style="max-width: 240px;" value="{{ old('other_request_type', $staffRequest->other_request_type ?? '') }}" placeholder="បញ្ជាក់ផ្សេងៗ (បើមាន)...">
        </div>

        {{-- 3.1 Conditional Payroll Box --}}
        <div id="payrollDetailsBox" class="border rounded p-2 px-3 mb-3 bg-light {{ $showPayrollInitially ? '' : 'd-none' }}">
            <div class="fw-semibold small text-dark mb-2">៣.១ ព័ត៌មានប្រាក់ខែ / អត្ថប្រយោជន៍</div>
            <div class="row g-2">
                <div class="col-md-3 col-6">
                    <label class="form-label small mb-0">ខែ/រយៈពេល</label>
                    <input type="text" name="period_label" class="form-control form-control-sm" value="{{ old('period_label', $staffRequest->period_label ?? '') }}" placeholder="ឧ. ធ្នូ 2026">
                </div>
                <div class="col-md-3 col-6">
                    <label class="form-label small mb-0">បានទទួល ($)</label>
                    <input type="number" step="0.01" min="0" name="received_amount" id="sr_received_amount" class="form-control form-control-sm" value="{{ old('received_amount', $staffRequest->received_amount ?? '') }}">
                </div>
                <div class="col-md-3 col-6">
                    <label class="form-label small mb-0">ស្នើសុំ ($)</label>
                    <input type="number" step="0.01" min="0" name="requested_amount" id="sr_requested_amount" class="form-control form-control-sm" value="{{ old('requested_amount', $staffRequest->requested_amount ?? '') }}">
                </div>
                <div class="col-md-3 col-6">
                    <label class="form-label small mb-0">ខ្វះ ($)</label>
                    <input type="number" step="0.01" min="0" name="shortage_amount" id="sr_shortage_amount" class="form-control form-control-sm" value="{{ old('shortage_amount', $staffRequest->shortage_amount ?? '') }}">
                </div>
            </div>
        </div>

        {{-- 3.2 Conditional Budget Request Box --}}
        <div id="budgetDetailsBox" class="border border-primary-subtle rounded p-3 mb-3 {{ $showBudgetInitially ? '' : 'd-none' }}" style="background-color: #f8fbff;">
            <div class="d-flex flex-wrap justify-content-between align-items-center mb-2 gap-2">
                <span class="fw-bold small text-primary">៣.២ ព័ត៌មានស្នើសុំថវិកា / ចំណាយ (Budget Request)</span>
                <div class="d-flex align-items-center gap-2">
                    <span class="small fw-semibold">ថវិកាស្នើសុំសរុប ($):</span>
                    <input type="number" step="0.01" min="0" name="budget_total_amount" id="sr_budget_total_amount" class="form-control form-control-sm fw-bold text-primary" style="width: 130px;" value="{{ old('budget_total_amount', $staffRequest->budget_total_amount ?? '') }}" placeholder="0.00">
                </div>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                @foreach(StaffRequest::BUDGET_REASONS as $rKey => $rLabel)
                    <label class="sr-chip" style="padding: 3px 8px; font-size: 11.5px;">
                        <input type="checkbox" class="form-check-input mt-0" name="budget_reasons[]" value="{{ $rKey }}" {{ in_array($rKey, $selectedBudgetReasons, true) ? 'checked' : '' }}>
                        <span>{{ $rLabel }}</span>
                    </label>
                @endforeach
                <input type="text" name="other_budget_reason" class="form-control form-control-sm" style="max-width: 240px;" value="{{ old('other_budget_reason', $staffRequest->other_budget_reason ?? '') }}" placeholder="មូលហេតុផ្សេងៗ...">
            </div>

            <div class="row g-2 mb-2">
                <div class="col-md-4">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text">ថ្ងៃត្រូវការប្រើ</span>
                        <input type="date" name="budget_needed_date" class="form-control" value="{{ old('budget_needed_date', optional($staffRequest?->budget_needed_date)->format('Y-m-d') ?? '') }}">
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text">វិធីទទួល</span>
                        <select name="payout_method" class="form-select">
                            <option value="">-- ជ្រើសរើស --</option>
                            @foreach(StaffRequest::PAYOUT_METHODS as $mKey => $mLabel)
                                <option value="{{ $mKey }}" {{ old('payout_method', $staffRequest->payout_method ?? '') === $mKey ? 'selected' : '' }}>{{ $mLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="col-md-4 text-end">
                    <button type="button" id="btnAddBudgetRow" class="btn btn-sm btn-outline-primary">
                        + បន្ថែមមុខទំនិញ
                    </button>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered table-sm bg-white mb-0" id="srBudgetItemsTable">
                    <thead class="table-light">
                        <tr style="font-size: 11.5px;">
                            <th style="width:5%" class="text-center">#</th>
                            <th style="width:49%">បរិយាយមុខទំនិញ / មូលហេតុចំណាយ</th>
                            <th style="width:12%" class="text-center">ចំនួន</th>
                            <th style="width:15%" class="text-end">តម្លៃរាយ ($)</th>
                            <th style="width:14%" class="text-end">សរុប ($)</th>
                            <th style="width:5%"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($budgetItems as $bIdx => $bRow)
                            <tr>
                                <td class="text-center row-num small">{{ $bIdx + 1 }}</td>
                                <td><input type="text" name="budget_items[{{ $bIdx }}][description]" class="form-control form-control-sm border-0" value="{{ $bRow['description'] ?? '' }}" placeholder="បញ្ជាក់មុខទំនិញ ឬមូលហេតុ..."></td>
                                <td><input type="number" step="any" min="0" name="budget_items[{{ $bIdx }}][qty]" class="form-control form-control-sm border-0 text-center sr-qty" value="{{ $bRow['qty'] ?? '' }}"></td>
                                <td><input type="number" step="0.01" min="0" name="budget_items[{{ $bIdx }}][unit_price]" class="form-control form-control-sm border-0 text-end sr-price" value="{{ $bRow['unit_price'] ?? '' }}"></td>
                                <td><input type="text" class="form-control form-control-sm border-0 text-end bg-transparent fw-semibold sr-row-total" value="{{ isset($bRow['total']) && $bRow['total'] !== '' ? number_format((float)$bRow['total'], 2, '.', '') : '' }}" readonly></td>
                                <td class="text-center"><button type="button" class="btn btn-xs btn-link text-danger p-0 btn-remove-budget-row">&times;</button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Reason & Notes + Attachments in Tight 2-Col Grid --}}
        <div class="row g-2 mb-3">
            <div class="col-md-7">
                <label class="form-label small fw-semibold mb-1">៣.៣ មូលហេតុ និងការពន្យល់លម្អិត</label>
                <textarea name="reason_explanation" rows="2" class="form-control form-control-sm" placeholder="រៀបរាប់ពីមូលហេតុ និងភាពចាំបាច់នៃសំណើ...">{{ old('reason_explanation', $staffRequest->reason_explanation ?? '') }}</textarea>
            </div>
            <div class="col-md-5">
                <label class="form-label small fw-semibold mb-1">ព័ត៌មានបន្ថែម / កំណត់ចំណាំ</label>
                <textarea name="additional_info" rows="2" class="form-control form-control-sm" placeholder="ព័ត៌មានបន្ថែម (បើមាន)...">{{ old('additional_info', $staffRequest->additional_info ?? '') }}</textarea>
            </div>
        </div>

        <div class="border-top pt-3">
            <div class="sr-section-title">៤. ឯកសារភ្ជាប់ និងការបញ្ជាក់</div>
            <div class="d-flex flex-wrap gap-2 mb-2">
                @foreach(StaffRequest::ATTACHMENT_TYPES as $aKey => $aLabel)
                    <label class="sr-chip" style="padding: 3px 8px; font-size: 11.5px;">
                        <input type="checkbox" class="form-check-input mt-0" name="attachment_types[]" value="{{ $aKey }}" {{ in_array($aKey, $selectedAttachTypes, true) ? 'checked' : '' }}>
                        <span>{{ $aLabel }}</span>
                    </label>
                @endforeach
            </div>
            <div class="row g-2 align-items-center">
                <div class="col-md-4">
                    <input type="file" name="attachments[]" class="form-control form-control-sm" multiple title="ភ្ជាប់ឯកសារ/វិក្កយបត្រ">
                </div>
                <div class="col-md-3">
                    <input type="text" name="other_attachment_type" class="form-control form-control-sm" value="{{ old('other_attachment_type', $staffRequest->other_attachment_type ?? '') }}" placeholder="បញ្ជាក់ឯកសារផ្សេងៗ...">
                </div>
                <div class="col-md-3">
                    <input type="text" name="requester_signature" class="form-control form-control-sm" value="{{ old('requester_signature', $staffRequest->requester_signature ?? $initEmpName) }}" placeholder="ហត្ថលេខាអ្នកស្នើសុំ">
                </div>
                <div class="col-md-2">
                    <input type="date" name="requester_signed_at" class="form-control form-control-sm" value="{{ old('requester_signed_at', optional($staffRequest?->requester_signed_at)->format('Y-m-d') ?? now()->toDateString()) }}">
                </div>
            </div>
            <label class="form-check-label d-inline-flex align-items-center gap-2 mt-2 small text-muted" style="cursor:pointer;">
                <input type="hidden" name="requester_confirmed" value="0">
                <input type="checkbox" class="form-check-input" name="requester_confirmed" value="1" {{ old('requester_confirmed', $staffRequest->requester_confirmed ?? true) ? 'checked' : '' }}>
                <span>ខ្ញុំសូមបញ្ជាក់ថា ព័ត៌មានខាងលើពិតប្រាកដតាមការយល់ដឹងរបស់ខ្ញុំ។</span>
            </label>

            @if($isEdit && !empty($staffRequest->attachment_files))
                <div class="mt-2 d-flex flex-wrap gap-2">
                    @foreach($staffRequest->attachment_files as $fIdx => $file)
                        <div class="border rounded px-2 py-1 d-flex align-items-center gap-2 bg-light small">
                            <a href="{{ route('admin.staff-requests.attachment', [$staffRequest->id, $fIdx]) }}" target="_blank">{{ $file['original_name'] ?? 'File' }}</a>
                            <label class="text-danger mb-0" style="cursor:pointer;">
                                <input type="checkbox" name="remove_attachments[]" value="{{ $fIdx }}"> លុប
                            </label>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>

{{-- 5-8: Compact Approval & Execution Accordion --}}
<div class="card border-0 shadow-sm mb-3" style="border-radius: 10px;">
    <div class="card-header bg-white py-2 px-3 d-flex justify-content-between align-items-center">
        <span class="fw-bold small">៥–៨. ការពិនិត្យ អនុម័ត និងការបើកថវិកា (Dept Head / HR &amp; Accounting / Approver / Cashier)</span>
        <button type="button" class="btn btn-xs btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#workflowCollapse">
            បង្ហាញ / លាក់ ៥–៨
        </button>
    </div>
    <div id="workflowCollapse" class="collapse {{ $isEdit ? 'show' : '' }}">
        <div class="card-body py-2 px-3">
            <div class="row g-2">
                {{-- 5 --}}
                <div class="col-md-6">
                    <div class="border rounded p-2 h-100">
                        <div class="fw-bold small mb-1 text-primary">៥. ប្រធានផ្នែក</div>
                        <div class="row g-1">
                            <div class="col-6">
                                <select name="dept_head_status" class="form-select form-select-sm">
                                    @foreach(StaffRequest::DEPT_HEAD_STATUSES as $k => $v)
                                        <option value="{{ $k }}" {{ old('dept_head_status', $staffRequest->dept_head_status ?? 'pending') === $k ? 'selected' : '' }}>{{ $v }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-6"><input type="text" name="dept_head_reviewer_name" class="form-control form-control-sm" placeholder="ឈ្មោះប្រធានផ្នែក" value="{{ old('dept_head_reviewer_name', $staffRequest->dept_head_reviewer_name ?? '') }}"></div>
                            <div class="col-6"><input type="text" name="dept_head_signature" class="form-control form-control-sm" placeholder="ហត្ថលេខា" value="{{ old('dept_head_signature', $staffRequest->dept_head_signature ?? '') }}"></div>
                            <div class="col-6"><input type="date" name="dept_head_signed_at" class="form-control form-control-sm" value="{{ old('dept_head_signed_at', optional($staffRequest?->dept_head_signed_at)->format('Y-m-d') ?? '') }}"></div>
                            <div class="col-12"><input type="text" name="dept_head_comment" class="form-control form-control-sm" placeholder="មតិយោបល់..." value="{{ old('dept_head_comment', $staffRequest->dept_head_comment ?? '') }}"></div>
                        </div>
                    </div>
                </div>
                {{-- 6 --}}
                <div class="col-md-6">
                    <div class="border rounded p-2 h-100">
                        <div class="fw-bold small mb-1 text-primary">៦. រដ្ឋបាល / HR និងគណនេយ្យ</div>
                        <div class="row g-1">
                            <div class="col-6">
                                <select name="hr_verify_status" class="form-select form-select-sm">
                                    @foreach(StaffRequest::HR_VERIFY_STATUSES as $k => $v)
                                        <option value="{{ $k }}" {{ old('hr_verify_status', $staffRequest->hr_verify_status ?? 'pending') === $k ? 'selected' : '' }}>{{ $v }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-6"><input type="number" step="0.01" min="0" name="adjusted_amount" class="form-control form-control-sm" placeholder="ទឹកប្រាក់ផ្ទៀងផ្ទាត់ ($)" value="{{ old('adjusted_amount', $staffRequest->adjusted_amount ?? '') }}"></div>
                            <div class="col-4"><input type="text" name="hr_verifier_name" class="form-control form-control-sm" placeholder="អ្នកផ្ទៀងផ្ទាត់" value="{{ old('hr_verifier_name', $staffRequest->hr_verifier_name ?? '') }}"></div>
                            <div class="col-4"><input type="text" name="hr_verifier_signature" class="form-control form-control-sm" placeholder="ហត្ថលេខា" value="{{ old('hr_verifier_signature', $staffRequest->hr_verifier_signature ?? '') }}"></div>
                            <div class="col-4"><input type="date" name="hr_verified_at" class="form-control form-control-sm" value="{{ old('hr_verified_at', optional($staffRequest?->hr_verified_at)->format('Y-m-d') ?? '') }}"></div>
                            <div class="col-12"><input type="text" name="hr_verify_result" class="form-control form-control-sm" placeholder="លទ្ធផល / ការបកស្រាយ..." value="{{ old('hr_verify_result', $staffRequest->hr_verify_result ?? '') }}"></div>
                        </div>
                    </div>
                </div>
                {{-- 7 --}}
                <div class="col-md-6">
                    <div class="border rounded p-2 h-100">
                        <div class="fw-bold small mb-1 text-primary">៧. ការសម្រេច និងអនុម័ត</div>
                        <div class="row g-1">
                            <div class="col-6">
                                <select name="approval_status" class="form-select form-select-sm">
                                    @foreach(StaffRequest::APPROVAL_STATUSES as $k => $v)
                                        <option value="{{ $k }}" {{ old('approval_status', $staffRequest->approval_status ?? 'pending') === $k ? 'selected' : '' }}>{{ $v }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-6"><input type="number" step="0.01" min="0" name="approved_amount" class="form-control form-control-sm fw-bold" placeholder="ទឹកប្រាក់អនុម័ត ($)" value="{{ old('approved_amount', $staffRequest->approved_amount ?? '') }}"></div>
                            <div class="col-4"><input type="text" name="approver_name" class="form-control form-control-sm" placeholder="អ្នកអនុម័ត" value="{{ old('approver_name', $staffRequest->approver_name ?? '') }}"></div>
                            <div class="col-4"><input type="text" name="approver_position" class="form-control form-control-sm" placeholder="តួនាទី" value="{{ old('approver_position', $staffRequest->approver_position ?? '') }}"></div>
                            <div class="col-4"><input type="date" name="approved_at" class="form-control form-control-sm" value="{{ old('approved_at', optional($staffRequest?->approved_at)->format('Y-m-d') ?? '') }}"></div>
                            <div class="col-12"><input type="text" name="approval_reason" class="form-control form-control-sm" placeholder="មូលហេតុ / លក្ខខណ្ឌ..." value="{{ old('approval_reason', $staffRequest->approval_reason ?? '') }}"></div>
                        </div>
                    </div>
                </div>
                {{-- 8 --}}
                <div class="col-md-6">
                    <div class="border rounded p-2 h-100">
                        <div class="fw-bold small mb-1 text-primary">៨. ការអនុវត្ត និងបិទសំណើ</div>
                        <div class="d-flex flex-wrap gap-2 mb-1">
                            @foreach(StaffRequest::EXECUTION_ACTIONS as $eKey => $eLabel)
                                <label class="form-check-label small d-inline-flex align-items-center gap-1" style="cursor:pointer;">
                                    <input type="checkbox" class="form-check-input" name="execution_actions[]" value="{{ $eKey }}" {{ in_array($eKey, $selectedExecActions, true) ? 'checked' : '' }}>
                                    <span style="font-size:11px;">{{ $eLabel }}</span>
                                </label>
                            @endforeach
                        </div>
                        <div class="row g-1">
                            <div class="col-6"><input type="date" name="executed_at" class="form-control form-control-sm" value="{{ old('executed_at', optional($staffRequest?->executed_at)->format('Y-m-d') ?? '') }}"></div>
                            <div class="col-6"><input type="text" name="transaction_reference" class="form-control form-control-sm" placeholder="លេខប្រតិបត្តិការ / បង្កាន់ដៃ" value="{{ old('transaction_reference', $staffRequest->transaction_reference ?? '') }}"></div>
                            <div class="col-6"><input type="text" name="payee_name" class="form-control form-control-sm" placeholder="អ្នកទទួលប្រាក់" value="{{ old('payee_name', $staffRequest->payee_name ?? '') }}"></div>
                            <div class="col-6">
                                <select name="status" class="form-select form-select-sm fw-bold">
                                    @foreach(StaffRequest::STATUS_OPTIONS as $sKey => $sLabel)
                                        <option value="{{ $sKey }}" {{ old('status', $staffRequest->status ?? 'pending') === $sKey ? 'selected' : '' }}>{{ $sLabel }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="d-flex gap-2 mb-4">
    <button type="submit" class="btn btn-primary px-4">
        <i class="link-icon" data-feather="save"></i> {{ $isEdit ? 'រក្សាទុកការកែប្រែ' : 'រក្សាទុកសំណើ' }}
    </button>
    <a href="{{ !empty($returnTo) ? $returnTo : route('admin.staff-requests.index') }}" class="btn btn-outline-secondary px-3">បោះបង់</a>
</div>

@section('scripts')
    <script>
        $(document).ready(function () {
            if ($('.select2-sr').length && $.fn.select2) {
                $('.select2-sr').select2({ width: '100%' });
            }

            // Toggle manual employee fields
            $('#btnToggleEmpFields').on('click', function () {
                $('#srEmpManualFields').toggleClass('d-none');
            });

            // Sync employee summary pill
            function refreshEmpSummary() {
                $('#sum_name').text($('#sr_employee_name').val() || 'មិនទាន់ជ្រើសរើស');
                $('#sum_code').text($('#sr_employee_code').val() || '—');
                $('#sum_post').text($('#sr_position_name').val() || '—');
                $('#sum_dept').text($('#sr_department_name').val() || '—');
                $('#sum_head').text($('#sr_dept_head_name').val() || '—');
                $('#sum_phone').text($('#sr_phone').val() || '—');
            }
            $('#sr_employee_name, #sr_employee_code, #sr_position_name, #sr_dept_head_name, #sr_phone').on('input', refreshEmpSummary);

            // Smart toggle for Payroll vs Budget boxes
            function syncDetailPanels() {
                var showPayroll = $('.sr-type-payroll:checked').length > 0;
                var showBudget = $('.sr-type-budget:checked').length > 0;
                $('#payrollDetailsBox').toggleClass('d-none', !showPayroll);
                $('#budgetDetailsBox').toggleClass('d-none', !showBudget);
            }
            $('.sr-type-checkbox').on('change', syncDetailPanels);
            syncDetailPanels();

            // Dynamic department filter by branch
            var allDeptOpts = $('#sr_department_id option').clone();
            function filterDeptsByBranch() {
                var branchId = $('#sr_branch_id').val();
                var currentDept = $('#sr_department_id').val();
                $('#sr_department_id').empty();
                allDeptOpts.each(function () {
                    var optBranch = String($(this).data('branch-id') || '');
                    if (!$(this).val() || !branchId || optBranch === String(branchId)) {
                        $('#sr_department_id').append($(this).clone());
                    }
                });
                $('#sr_department_id').val($('#sr_department_id option[value="' + currentDept + '"]').length ? currentDept : '');
            }
            $('#sr_branch_id').on('change', function () {
                filterDeptsByBranch();
                if ($(this).val() && !$('#sr_location_name').val()) {
                    $('#sr_location_name').val($('#sr_branch_id option:selected').text().trim());
                }
            });
            filterDeptsByBranch();

            $('#sr_department_id').on('change', function () {
                var $opt = $(this).find('option:selected');
                if ($(this).val()) {
                    $('#sr_department_name').val($opt.data('dept-name') || $opt.text().trim());
                    if ($opt.data('dept-head')) {
                        $('#sr_dept_head_name').val($opt.data('dept-head'));
                    }
                }
                refreshEmpSummary();
            });

            // Employee auto-fill
            $('#sr_employee_id').on('change', function () {
                var $opt = $(this).find('option:selected');
                if (!$(this).val()) {
                    $('#srEmpManualFields').removeClass('d-none');
                    return;
                }
                $('#sr_employee_name').val($opt.data('name') || '');
                $('#sr_employee_code').val($opt.data('code') || '');
                $('#sr_phone').val($opt.data('phone') || '');
                $('#sr_position_name').val($opt.data('post') || '');
                if ($opt.data('branch-id')) {
                    $('#sr_branch_id').val(String($opt.data('branch-id')));
                    filterDeptsByBranch();
                    $('#sr_location_name').val($opt.data('branch-name') || '');
                }
                if ($opt.data('dept-id')) {
                    $('#sr_department_id').val(String($opt.data('dept-id')));
                }
                $('#sr_department_name').val($opt.data('dept-name') || '');
                $('#sr_dept_head_name').val($opt.data('dept-head') || '');
                refreshEmpSummary();
            });

            // Auto shortage calculation
            $('#sr_received_amount, #sr_requested_amount').on('input', function () {
                var rec = parseFloat($('#sr_received_amount').val());
                var req = parseFloat($('#sr_requested_amount').val());
                if (!isNaN(rec) && !isNaN(req)) {
                    $('#sr_shortage_amount').val(Math.max(req - rec, 0).toFixed(2));
                }
            });

            // Dynamic Budget Items Table
            function renumberBudgetRows() {
                $('#srBudgetItemsTable tbody tr').each(function (idx) {
                    $(this).find('.row-num').text(idx + 1);
                    $(this).find('input').each(function () {
                        var name = $(this).attr('name');
                        if (name) {
                            $(this).attr('name', name.replace(/budget_items\[\d+\]/, 'budget_items[' + idx + ']'));
                        }
                    });
                });
            }

            function recalcBudgetTotal() {
                var total = 0;
                var hasRowNums = false;
                $('#srBudgetItemsTable tbody tr').each(function () {
                    var qty = parseFloat($(this).find('.sr-qty').val());
                    var price = parseFloat($(this).find('.sr-price').val());
                    var $sub = $(this).find('.sr-row-total');
                    if (!isNaN(qty) && !isNaN(price)) {
                        var line = qty * price;
                        $sub.val(line.toFixed(2));
                        total += line;
                        hasRowNums = true;
                    } else if (!isNaN(price)) {
                        $sub.val(price.toFixed(2));
                        total += price;
                        hasRowNums = true;
                    } else {
                        $sub.val('');
                    }
                });
                if (hasRowNums) {
                    $('#sr_budget_total_amount').val(total.toFixed(2));
                }
            }

            $(document).on('input', '.sr-qty, .sr-price', recalcBudgetTotal);

            $('#btnAddBudgetRow').on('click', function () {
                var idx = $('#srBudgetItemsTable tbody tr').length;
                var rowHtml = '<tr>' +
                    '<td class="text-center row-num small">' + (idx + 1) + '</td>' +
                    '<td><input type="text" name="budget_items[' + idx + '][description]" class="form-control form-control-sm border-0" placeholder="បញ្ជាក់មុខទំនិញ ឬមូលហេតុ..."></td>' +
                    '<td><input type="number" step="any" min="0" name="budget_items[' + idx + '][qty]" class="form-control form-control-sm border-0 text-center sr-qty"></td>' +
                    '<td><input type="number" step="0.01" min="0" name="budget_items[' + idx + '][unit_price]" class="form-control form-control-sm border-0 text-end sr-price"></td>' +
                    '<td><input type="text" class="form-control form-control-sm border-0 text-end bg-transparent fw-semibold sr-row-total" readonly></td>' +
                    '<td class="text-center"><button type="button" class="btn btn-xs btn-link text-danger p-0 btn-remove-budget-row">&times;</button></td>' +
                    '</tr>';
                $('#srBudgetItemsTable tbody').append(rowHtml);
            });

            $(document).on('click', '.btn-remove-budget-row', function () {
                if ($('#srBudgetItemsTable tbody tr').length > 1) {
                    $(this).closest('tr').remove();
                    renumberBudgetRows();
                    recalcBudgetTotal();
                } else {
                    $(this).closest('tr').find('input').val('');
                    recalcBudgetTotal();
                }
            });
        });
    </script>
@endsection
