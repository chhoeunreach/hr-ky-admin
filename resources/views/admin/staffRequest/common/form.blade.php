@php
    use App\Models\StaffRequest;
    $isEdit = isset($staffRequest) && $staffRequest->exists;
    $selectedTypes = (array) old('request_types', $staffRequest->request_types ?? ['budget_request']);
    $selectedBudgetReasons = (array) old('budget_reasons', $staffRequest->budget_reasons ?? []);
    $selectedAttachTypes = (array) old('attachment_types', $staffRequest->attachment_types ?? []);
    $selectedExecActions = (array) old('execution_actions', $staffRequest->execution_actions ?? []);
    $budgetItems = old('budget_items', $staffRequest->budget_items ?? [
        ['description' => '', 'qty' => '', 'unit_price' => '', 'total' => ''],
        ['description' => '', 'qty' => '', 'unit_price' => '', 'total' => ''],
    ]);
    if (empty($budgetItems)) {
        $budgetItems = [['description' => '', 'qty' => '', 'unit_price' => '', 'total' => '']];
    }
    $selectedEmployeeId = old('employee_id', $staffRequest->employee_id ?? '');
    $selectedBranchId = old('branch_id', $staffRequest->branch_id ?? '');
    $selectedDepartmentId = old('department_id', $staffRequest->department_id ?? '');
@endphp

@if(isset($errors) && $errors->any())
    <div class="alert alert-danger">
        <ul class="mb-0">
            @foreach($errors->all() as $err)
                <li>{{ $err }}</li>
            @endforeach
        </ul>
    </div>
@endif

{{-- Document Header & Metadata --}}
<div class="card border-0 shadow-sm mb-3" style="border-radius: 12px;">
    <div class="card-header bg-primary text-white py-2 d-flex justify-content-between align-items-center">
        <div>
            <div class="fw-bold">KNEAYRNG / KY STORE — បែបបទស្នើសុំ និងដោះស្រាយសំណើបុគ្គលិក / ស្នើសុំថវិកា</div>
            <small class="opacity-75">STAFF REQUEST, BUDGET REQUEST &amp; ADMINISTRATIVE APPROVAL FORM</small>
        </div>
    </div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-3">
                <label class="form-label fw-semibold">លេខសំណើ <span class="text-danger">*</span></label>
                <input type="text" name="request_number" class="form-control" value="{{ old('request_number', $staffRequest->request_number ?? $nextRequestNumber) }}" required>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-semibold">កាលបរិច្ឆេទ <span class="text-danger">*</span></label>
                <input type="date" name="request_date" class="form-control" value="{{ old('request_date', optional($staffRequest?->request_date)->format('Y-m-d') ?? now()->toDateString()) }}" required>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-semibold">សាខា (Branch)</label>
                <select name="branch_id" id="sr_branch_id" class="form-select">
                    <option value="">-- ជ្រើសរើសសាខា --</option>
                    @foreach($branches as $b)
                        <option value="{{ $b->id }}" {{ (string)$selectedBranchId === (string)$b->id ? 'selected' : '' }}>{{ $b->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-semibold">ទីតាំង / កំណត់ចំណាំទីកន្លែង</label>
                <input type="text" name="location_name" id="sr_location_name" class="form-control" value="{{ old('location_name', $staffRequest->location_name ?? '') }}" placeholder="ឧ. សាខាទួលគោក / HQ">
            </div>
        </div>
    </div>
</div>

{{-- Section 1: Employee / Requester Info --}}
<div class="card border-0 shadow-sm mb-3" style="border-radius: 12px;">
    <div class="card-header bg-light fw-bold">១. ព័ត៌មានអ្នកស្នើសុំ / បុគ្គលិក (Requester Information)</div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label fw-semibold">ជ្រើសរើសបុគ្គលិកពីប្រព័ន្ធ (ស្វ័យប្រវត្តិ)</label>
                <select name="employee_id" id="sr_employee_id" class="form-select select2-sr">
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
            <div class="col-md-4">
                <label class="form-label fw-semibold">ឈ្មោះអ្នកស្នើសុំ <span class="text-danger">*</span></label>
                <input type="text" name="employee_name" id="sr_employee_name" class="form-control" value="{{ old('employee_name', $staffRequest->employee_name ?? '') }}" required>
            </div>
            <div class="col-md-2">
                <label class="form-label fw-semibold">អត្តលេខ</label>
                <input type="text" name="employee_code" id="sr_employee_code" class="form-control" value="{{ old('employee_code', $staffRequest->employee_code ?? '') }}">
            </div>
            <div class="col-md-2">
                <label class="form-label fw-semibold">ទូរស័ព្ទ</label>
                <input type="text" name="phone" id="sr_phone" class="form-control" value="{{ old('phone', $staffRequest->phone ?? '') }}">
            </div>
            <div class="col-md-3">
                <label class="form-label fw-semibold">តួនាទី</label>
                <input type="text" name="position_name" id="sr_position_name" class="form-control" value="{{ old('position_name', $staffRequest->position_name ?? '') }}">
            </div>
            <div class="col-md-3">
                <label class="form-label fw-semibold">ផ្នែក (ជ្រើសរើសតាមសាខា)</label>
                <select name="department_id" id="sr_department_id" class="form-select">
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
            </div>
            <div class="col-md-3">
                <label class="form-label fw-semibold">ឈ្មោះផ្នែក (អក្សរ)</label>
                <input type="text" name="department_name" id="sr_department_name" class="form-control" value="{{ old('department_name', $staffRequest->department_name ?? '') }}">
            </div>
            <div class="col-md-3">
                <label class="form-label fw-semibold">ប្រធានផ្នែក</label>
                <input type="text" name="dept_head_name" id="sr_dept_head_name" class="form-control" value="{{ old('dept_head_name', $staffRequest->dept_head_name ?? '') }}">
            </div>
        </div>
    </div>
</div>

{{-- Section 2: Request Types --}}
<div class="card border-0 shadow-sm mb-3" style="border-radius: 12px;">
    <div class="card-header bg-light fw-bold">២. ប្រភេទសំណើ (សូមជ្រើសរើសប្រភេទដែលពាក់ព័ន្ធ) <span class="text-danger">*</span></div>
    <div class="card-body">
        <div class="row g-2">
            @foreach(StaffRequest::REQUEST_TYPES as $key => $label)
                @php
                    $isBudgetType = in_array($key, ['budget_request', 'cash_advance', 'reimbursement'], true);
                @endphp
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="d-flex align-items-center gap-2 p-2 rounded border {{ $isBudgetType ? 'border-info bg-info-subtle' : 'bg-white' }}" style="cursor: pointer;">
                        <input type="checkbox" class="form-check-input mt-0 sr-type-checkbox" name="request_types[]" value="{{ $key }}" {{ in_array($key, $selectedTypes, true) ? 'checked' : '' }}>
                        <span class="small fw-semibold">{{ $label }}</span>
                    </label>
                </div>
            @endforeach
            <div class="col-lg-6 col-md-8 mt-2">
                <input type="text" name="other_request_type" class="form-control form-control-sm" value="{{ old('other_request_type', $staffRequest->other_request_type ?? '') }}" placeholder="បញ្ជាក់ប្រភេទអត្ថប្រយោជន៍ ឬសំណើផ្សេងៗ (បើមាន)...">
            </div>
        </div>
    </div>
</div>

{{-- Section 3: Request Details, Reason & Budget Breakdown --}}
<div class="card border-0 shadow-sm mb-3" style="border-radius: 12px;">
    <div class="card-header bg-light fw-bold">៣. ព័ត៌មានលម្អិត និងមូលហេតុនៃសំណើ</div>
    <div class="card-body">
        {{-- 3.1 Payroll / Benefits --}}
        <div class="border rounded p-3 mb-3 bg-white">
            <div class="fw-semibold text-secondary mb-2">៣.១ សំណើពាក់ព័ន្ធប្រាក់ខែ / អត្ថប្រយោជន៍ (បើមាន)</div>
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label small">ខែ / រយៈពេល</label>
                    <input type="text" name="period_label" class="form-control form-control-sm" value="{{ old('period_label', $staffRequest->period_label ?? '') }}" placeholder="ឧ. ធ្នូ 2026">
                </div>
                <div class="col-md-3">
                    <label class="form-label small">បានទទួល ($)</label>
                    <input type="number" step="0.01" min="0" name="received_amount" id="sr_received_amount" class="form-control form-control-sm" value="{{ old('received_amount', $staffRequest->received_amount ?? '') }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label small">ស្នើសុំ ($)</label>
                    <input type="number" step="0.01" min="0" name="requested_amount" id="sr_requested_amount" class="form-control form-control-sm" value="{{ old('requested_amount', $staffRequest->requested_amount ?? '') }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label small">ចំនួនខ្វះ (បើមាន $)</label>
                    <input type="number" step="0.01" min="0" name="shortage_amount" id="sr_shortage_amount" class="form-control form-control-sm" value="{{ old('shortage_amount', $staffRequest->shortage_amount ?? '') }}">
                </div>
            </div>
        </div>

        {{-- 3.2 Budget Request Details --}}
        <div class="border border-info rounded p-3 mb-3" style="background-color: #f8fcff;">
            <div class="fw-bold text-primary mb-2">៣.២ សំណើសុំថវិកា / ចំណាយក្រោមហេតុផលផ្សេងៗ (Budget / Fund Request)</div>
            <label class="form-label small fw-semibold">ប្រភេទមូលហេតុនៃការស្នើសុំថវិកា៖</label>
            <div class="row g-2 mb-3">
                @foreach(StaffRequest::BUDGET_REASONS as $rKey => $rLabel)
                    <div class="col-lg-4 col-md-6">
                        <label class="d-flex align-items-center gap-2 p-2 rounded border bg-white" style="cursor: pointer;">
                            <input type="checkbox" class="form-check-input mt-0" name="budget_reasons[]" value="{{ $rKey }}" {{ in_array($rKey, $selectedBudgetReasons, true) ? 'checked' : '' }}>
                            <span class="small">{{ $rLabel }}</span>
                        </label>
                    </div>
                @endforeach
                <div class="col-12">
                    <input type="text" name="other_budget_reason" class="form-control form-control-sm" value="{{ old('other_budget_reason', $staffRequest->other_budget_reason ?? '') }}" placeholder="បញ្ជាក់មូលហេតុផ្សេងៗ (បើមាន)...">
                </div>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">ថ្ងៃត្រូវការប្រើប្រាស់ថវិកា</label>
                    <input type="date" name="budget_needed_date" class="form-control form-control-sm" value="{{ old('budget_needed_date', optional($staffRequest?->budget_needed_date)->format('Y-m-d') ?? '') }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">វិធីទទួលថវិកា</label>
                    <select name="payout_method" class="form-select form-select-sm">
                        <option value="">-- ជ្រើសរើស --</option>
                        @foreach(StaffRequest::PAYOUT_METHODS as $mKey => $mLabel)
                            <option value="{{ $mKey }}" {{ old('payout_method', $staffRequest->payout_method ?? '') === $mKey ? 'selected' : '' }}>{{ $mLabel }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">ចំនួនថវិកាស្នើសុំសរុប ($)</label>
                    <input type="number" step="0.01" min="0" name="budget_total_amount" id="sr_budget_total_amount" class="form-control form-control-sm fw-bold text-primary" value="{{ old('budget_total_amount', $staffRequest->budget_total_amount ?? '') }}" placeholder="0.00">
                </div>
            </div>

            {{-- Dynamic Itemized Budget Breakdown --}}
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="small fw-semibold">តារាងបរិយាយលម្អិតមុខទំនិញ / ចំណាយ (ស្វ័យប្រវត្តិគណនាសរុប)</span>
                <button type="button" id="btnAddBudgetRow" class="btn btn-xs btn-outline-primary">
                    <i data-feather="plus" style="width:12px; height:12px;"></i> បន្ថែមជួរ
                </button>
            </div>
            <div class="table-responsive">
                <table class="table table-bordered table-sm bg-white mb-0" id="srBudgetItemsTable">
                    <thead class="table-light">
                        <tr>
                            <th style="width:5%" class="text-center">#</th>
                            <th style="width:48%">បរិយាយមុខទំនិញ / សេវាកម្ម / មូលហេតុចំណាយ</th>
                            <th style="width:13%" class="text-center">ចំនួន</th>
                            <th style="width:15%" class="text-end">តម្លៃរាយ ($)</th>
                            <th style="width:14%" class="text-end">សរុប ($)</th>
                            <th style="width:5%"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($budgetItems as $bIdx => $bRow)
                            <tr>
                                <td class="text-center row-num">{{ $bIdx + 1 }}</td>
                                <td><input type="text" name="budget_items[{{ $bIdx }}][description]" class="form-control form-control-sm border-0" value="{{ $bRow['description'] ?? '' }}" placeholder="ឈ្មោះទំនិញ ឬមូលហេតុចំណាយ..."></td>
                                <td><input type="number" step="any" min="0" name="budget_items[{{ $bIdx }}][qty]" class="form-control form-control-sm border-0 text-center sr-qty" value="{{ $bRow['qty'] ?? '' }}"></td>
                                <td><input type="number" step="0.01" min="0" name="budget_items[{{ $bIdx }}][unit_price]" class="form-control form-control-sm border-0 text-end sr-price" value="{{ $bRow['unit_price'] ?? '' }}"></td>
                                <td><input type="text" class="form-control form-control-sm border-0 text-end bg-transparent fw-semibold sr-row-total" value="{{ isset($bRow['total']) && $bRow['total'] !== '' ? number_format((float)$bRow['total'], 2, '.', '') : '' }}" readonly></td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-xs btn-link text-danger p-0 btn-remove-budget-row" title="លុបជួរ">&times;</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label fw-semibold">មូលហេតុ / ការពន្យល់លម្អិត</label>
                <textarea name="reason_explanation" rows="3" class="form-control" placeholder="រៀបរាប់ពីមូលហេតុ និងភាពចាំបាច់នៃសំណើ...">{{ old('reason_explanation', $staffRequest->reason_explanation ?? '') }}</textarea>
            </div>
            <div class="col-md-6">
                <label class="form-label fw-semibold">ព័ត៌មានបន្ថែម</label>
                <textarea name="additional_info" rows="3" class="form-control" placeholder="ព័ត៌មានបន្ថែមផ្សេងទៀត...">{{ old('additional_info', $staffRequest->additional_info ?? '') }}</textarea>
            </div>
        </div>
    </div>
</div>

{{-- Section 4: Attachments & Declaration --}}
<div class="card border-0 shadow-sm mb-3" style="border-radius: 12px;">
    <div class="card-header bg-light fw-bold">៤. ឯកសារភ្ជាប់ និងការបញ្ជាក់របស់អ្នកស្នើសុំ</div>
    <div class="card-body">
        <div class="d-flex flex-wrap gap-3 mb-3">
            @foreach(StaffRequest::ATTACHMENT_TYPES as $aKey => $aLabel)
                <label class="form-check-label d-inline-flex align-items-center gap-1" style="cursor:pointer;">
                    <input type="checkbox" class="form-check-input" name="attachment_types[]" value="{{ $aKey }}" {{ in_array($aKey, $selectedAttachTypes, true) ? 'checked' : '' }}>
                    <span class="small">{{ $aLabel }}</span>
                </label>
            @endforeach
        </div>
        <div class="row g-3 mb-3">
            <div class="col-md-6">
                <label class="form-label small fw-semibold">បញ្ជាក់ឯកសារផ្សេងៗ (បើមាន)</label>
                <input type="text" name="other_attachment_type" class="form-control form-control-sm" value="{{ old('other_attachment_type', $staffRequest->other_attachment_type ?? '') }}">
            </div>
            <div class="col-md-6">
                <label class="form-label small fw-semibold">ភ្ជាប់ឯកសារ / រូបភាពសម្រង់តម្លៃ / វិក្កយបត្រ (Multiple files, max 10MB/file)</label>
                <input type="file" name="attachments[]" class="form-control form-control-sm" multiple>
            </div>
        </div>

        @if($isEdit && !empty($staffRequest->attachment_files))
            <div class="mb-3">
                <label class="form-label small fw-semibold">ឯកសារដែលបានផ្ទុកឡើងរួច (គូសធីកដើម្បីលុបចេញ)៖</label>
                <div class="d-flex flex-wrap gap-2">
                    @foreach($staffRequest->attachment_files as $fIdx => $file)
                        <div class="border rounded px-2 py-1 d-flex align-items-center gap-2 bg-light small">
                            <a href="{{ route('admin.staff-requests.attachment', [$staffRequest->id, $fIdx]) }}" target="_blank">{{ $file['original_name'] ?? 'File' }}</a>
                            <label class="text-danger mb-0" style="cursor:pointer;">
                                <input type="checkbox" name="remove_attachments[]" value="{{ $fIdx }}"> លុប
                            </label>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="row g-3 align-items-center border-top pt-3">
            <div class="col-md-6">
                <label class="form-check-label d-flex align-items-center gap-2" style="cursor:pointer;">
                    <input type="hidden" name="requester_confirmed" value="0">
                    <input type="checkbox" class="form-check-input" name="requester_confirmed" value="1" {{ old('requester_confirmed', $staffRequest->requester_confirmed ?? true) ? 'checked' : '' }}>
                    <span class="small">ខ្ញុំសូមបញ្ជាក់ថា ព័ត៌មានខាងលើពិតប្រាកដតាមការយល់ដឹងរបស់ខ្ញុំ។</span>
                </label>
            </div>
            <div class="col-md-3">
                <label class="form-label small">ហត្ថលេខា / ឈ្មោះអ្នកស្នើសុំ</label>
                <input type="text" name="requester_signature" class="form-control form-control-sm" value="{{ old('requester_signature', $staffRequest->requester_signature ?? '') }}">
            </div>
            <div class="col-md-3">
                <label class="form-label small">កាលបរិច្ឆេទចុះហត្ថលេខា</label>
                <input type="date" name="requester_signed_at" class="form-control form-control-sm" value="{{ old('requester_signed_at', optional($staffRequest?->requester_signed_at)->format('Y-m-d') ?? now()->toDateString()) }}">
            </div>
        </div>
    </div>
</div>

{{-- Sections 5-8: Approval & Execution Workflow --}}
<div class="card border-0 shadow-sm mb-3" style="border-radius: 12px;">
    <div class="card-header bg-light d-flex justify-content-between align-items-center">
        <span class="fw-bold">៥–៨. ដំណាក់កាលពិនិត្យ ផ្ទៀងផ្ទាត់ អនុម័ត និងអនុវត្ត (សម្រាប់អ្នកពិនិត្យ / HR / គណនេយ្យ / អ្នកអនុម័ត)</span>
        <button type="button" class="btn btn-xs btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#workflowCollapse">
            បង្ហាញ / លាក់ ដំណាក់កាល ៥–៨
        </button>
    </div>
    <div id="workflowCollapse" class="collapse {{ $isEdit ? 'show' : '' }}">
        <div class="card-body">
            {{-- 5. Dept Head --}}
            <div class="border rounded p-3 mb-3">
                <h6 class="fw-bold text-dark mb-2">៥. ការពិនិត្យរបស់ប្រធានផ្នែក</h6>
                <div class="row g-2">
                    <div class="col-md-3">
                        <label class="form-label small">ការសម្រេច</label>
                        <select name="dept_head_status" class="form-select form-select-sm">
                            @foreach(StaffRequest::DEPT_HEAD_STATUSES as $k => $v)
                                <option value="{{ $k }}" {{ old('dept_head_status', $staffRequest->dept_head_status ?? 'pending') === $k ? 'selected' : '' }}>{{ $v }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-9">
                        <label class="form-label small">មតិយោបល់</label>
                        <input type="text" name="dept_head_comment" class="form-control form-control-sm" value="{{ old('dept_head_comment', $staffRequest->dept_head_comment ?? '') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">ឈ្មោះប្រធានផ្នែក</label>
                        <input type="text" name="dept_head_reviewer_name" class="form-control form-control-sm" value="{{ old('dept_head_reviewer_name', $staffRequest->dept_head_reviewer_name ?? '') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">ហត្ថលេខា</label>
                        <input type="text" name="dept_head_signature" class="form-control form-control-sm" value="{{ old('dept_head_signature', $staffRequest->dept_head_signature ?? '') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">កាលបរិច្ឆេទ</label>
                        <input type="date" name="dept_head_signed_at" class="form-control form-control-sm" value="{{ old('dept_head_signed_at', optional($staffRequest?->dept_head_signed_at)->format('Y-m-d') ?? '') }}">
                    </div>
                </div>
            </div>

            {{-- 6. HR & Accounting --}}
            <div class="border rounded p-3 mb-3">
                <h6 class="fw-bold text-dark mb-2">៦. ការផ្ទៀងផ្ទាត់របស់រដ្ឋបាល / HR និងគណនេយ្យ</h6>
                <div class="row g-2">
                    <div class="col-md-4">
                        <label class="form-label small">លទ្ធផលផ្ទៀងផ្ទាត់</label>
                        <select name="hr_verify_status" class="form-select form-select-sm">
                            @foreach(StaffRequest::HR_VERIFY_STATUSES as $k => $v)
                                <option value="{{ $k }}" {{ old('hr_verify_status', $staffRequest->hr_verify_status ?? 'pending') === $k ? 'selected' : '' }}>{{ $v }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">ទឹកប្រាក់ត្រូវកែតម្រូវ ($)</label>
                        <input type="number" step="0.01" min="0" name="adjusted_amount" class="form-control form-control-sm" value="{{ old('adjusted_amount', $staffRequest->adjusted_amount ?? '') }}">
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small">លទ្ធផល / ការបកស្រាយ</label>
                        <input type="text" name="hr_verify_result" class="form-control form-control-sm" value="{{ old('hr_verify_result', $staffRequest->hr_verify_result ?? '') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">អ្នកផ្ទៀងផ្ទាត់</label>
                        <input type="text" name="hr_verifier_name" class="form-control form-control-sm" value="{{ old('hr_verifier_name', $staffRequest->hr_verifier_name ?? '') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">ហត្ថលេខា</label>
                        <input type="text" name="hr_verifier_signature" class="form-control form-control-sm" value="{{ old('hr_verifier_signature', $staffRequest->hr_verifier_signature ?? '') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">កាលបរិច្ឆេទ</label>
                        <input type="date" name="hr_verified_at" class="form-control form-control-sm" value="{{ old('hr_verified_at', optional($staffRequest?->hr_verified_at)->format('Y-m-d') ?? '') }}">
                    </div>
                </div>
            </div>

            {{-- 7. Final Approval --}}
            <div class="border rounded p-3 mb-3">
                <h6 class="fw-bold text-dark mb-2">៧. ការសម្រេច និងអនុម័ត</h6>
                <div class="row g-2">
                    <div class="col-md-4">
                        <label class="form-label small">ការសម្រេចចុងក្រោយ</label>
                        <select name="approval_status" class="form-select form-select-sm">
                            @foreach(StaffRequest::APPROVAL_STATUSES as $k => $v)
                                <option value="{{ $k }}" {{ old('approval_status', $staffRequest->approval_status ?? 'pending') === $k ? 'selected' : '' }}>{{ $v }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">ចំនួនទឹកប្រាក់អនុម័ត ($)</label>
                        <input type="number" step="0.01" min="0" name="approved_amount" class="form-control form-control-sm fw-bold" value="{{ old('approved_amount', $staffRequest->approved_amount ?? '') }}">
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small">មូលហេតុ / លក្ខខណ្ឌ</label>
                        <input type="text" name="approval_reason" class="form-control form-control-sm" value="{{ old('approval_reason', $staffRequest->approval_reason ?? '') }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">អ្នកអនុម័ត</label>
                        <input type="text" name="approver_name" class="form-control form-control-sm" value="{{ old('approver_name', $staffRequest->approver_name ?? '') }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">តួនាទី</label>
                        <input type="text" name="approver_position" class="form-control form-control-sm" value="{{ old('approver_position', $staffRequest->approver_position ?? '') }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">ហត្ថលេខា</label>
                        <input type="text" name="approver_signature" class="form-control form-control-sm" value="{{ old('approver_signature', $staffRequest->approver_signature ?? '') }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">កាលបរិច្ឆេទ</label>
                        <input type="date" name="approved_at" class="form-control form-control-sm" value="{{ old('approved_at', optional($staffRequest?->approved_at)->format('Y-m-d') ?? '') }}">
                    </div>
                </div>
            </div>

            {{-- 8. Execution & Closure --}}
            <div class="border rounded p-3">
                <h6 class="fw-bold text-dark mb-2">៨. ការអនុវត្ត ការបើកថវិកា និងបិទសំណើ</h6>
                <div class="d-flex flex-wrap gap-3 mb-2">
                    @foreach(StaffRequest::EXECUTION_ACTIONS as $eKey => $eLabel)
                        <label class="form-check-label d-inline-flex align-items-center gap-1" style="cursor:pointer;">
                            <input type="checkbox" class="form-check-input" name="execution_actions[]" value="{{ $eKey }}" {{ in_array($eKey, $selectedExecActions, true) ? 'checked' : '' }}>
                            <span class="small">{{ $eLabel }}</span>
                        </label>
                    @endforeach
                </div>
                <div class="row g-2">
                    <div class="col-md-3">
                        <label class="form-label small">ថ្ងៃអនុវត្ត</label>
                        <input type="date" name="executed_at" class="form-control form-control-sm" value="{{ old('executed_at', optional($staffRequest?->executed_at)->format('Y-m-d') ?? '') }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">លេខប្រតិបត្តិការ / បង្កាន់ដៃ</label>
                        <input type="text" name="transaction_reference" class="form-control form-control-sm" value="{{ old('transaction_reference', $staffRequest->transaction_reference ?? '') }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">អ្នកទទួលប្រាក់</label>
                        <input type="text" name="payee_name" class="form-control form-control-sm" value="{{ old('payee_name', $staffRequest->payee_name ?? '') }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">ស្ថានភាពសំណើចុងក្រោយ</label>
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

<div class="d-flex gap-2 mb-4">
    <button type="submit" class="btn btn-primary px-4">
        <i class="link-icon" data-feather="save"></i> {{ $isEdit ? 'រក្សាទុកការកែប្រែ (Update)' : 'រក្សាទុកបែបបទ (Save)' }}
    </button>
    <a href="{{ route('admin.staff-requests.index') }}" class="btn btn-secondary px-3">បោះបង់</a>
</div>

@section('scripts')
    <script>
        $(document).ready(function () {
            if ($('.select2-sr').length && $.fn.select2) {
                $('.select2-sr').select2({ width: '100%' });
            }

            // Dynamic department list filtered by branch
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
                if ($('#sr_department_id option[value="' + currentDept + '"]').length) {
                    $('#sr_department_id').val(currentDept);
                } else {
                    $('#sr_department_id').val('');
                }
            }
            $('#sr_branch_id').on('change', function () {
                filterDeptsByBranch();
                var bText = $('#sr_branch_id option:selected').text();
                if ($('#sr_branch_id').val() && !$('#sr_location_name').val()) {
                    $('#sr_location_name').val(bText.trim());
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
            });

            // Employee auto-fill
            $('#sr_employee_id').on('change', function () {
                var $opt = $(this).find('option:selected');
                if (!$(this).val()) return;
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
                if ($opt.data('dept-head')) {
                    $('#sr_dept_head_name').val($opt.data('dept-head'));
                }
            });

            // Auto shortage calculation
            $('#sr_received_amount, #sr_requested_amount').on('input', function () {
                var rec = parseFloat($('#sr_received_amount').val());
                var req = parseFloat($('#sr_requested_amount').val());
                if (!isNaN(rec) && !isNaN(req)) {
                    var diff = Math.max(req - rec, 0);
                    $('#sr_shortage_amount').val(diff.toFixed(2));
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
                    '<td class="text-center row-num">' + (idx + 1) + '</td>' +
                    '<td><input type="text" name="budget_items[' + idx + '][description]" class="form-control form-control-sm border-0" placeholder="ឈ្មោះទំនិញ ឬមូលហេតុចំណាយ..."></td>' +
                    '<td><input type="number" step="any" min="0" name="budget_items[' + idx + '][qty]" class="form-control form-control-sm border-0 text-center sr-qty"></td>' +
                    '<td><input type="number" step="0.01" min="0" name="budget_items[' + idx + '][unit_price]" class="form-control form-control-sm border-0 text-end sr-price"></td>' +
                    '<td><input type="text" class="form-control form-control-sm border-0 text-end bg-transparent fw-semibold sr-row-total" readonly></td>' +
                    '<td class="text-center"><button type="button" class="btn btn-xs btn-link text-danger p-0 btn-remove-budget-row" title="លុបជួរ">&times;</button></td>' +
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
