@php
    use App\Models\StaffRequest;
    $reqTypes = (array) ($staffRequest->request_types ?? []);
    $budgetReasons = (array) ($staffRequest->budget_reasons ?? []);
    $budgetItems = (array) ($staffRequest->budget_items ?? []);
    $attachTypes = (array) ($staffRequest->attachment_types ?? []);
    $attachFiles = (array) ($staffRequest->attachment_files ?? []);
    $execActions = (array) ($staffRequest->execution_actions ?? []);
@endphp
@extends('layouts.master')

@section('title', 'ព័ត៌មានលម្អិតសំណើ ' . $staffRequest->request_number)
@section('action', $staffRequest->request_number)

@section('button')
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('admin.staff-requests.print', $staffRequest->id) }}" target="_blank" class="btn btn-sm btn-outline-secondary">
            <i class="link-icon" data-feather="printer"></i> Print A4
        </a>
        <a href="{{ route('admin.staff-requests.word', $staffRequest->id) }}" class="btn btn-sm btn-outline-info">
            <i class="link-icon" data-feather="file-text"></i> ទាញយក Word (.doc)
        </a>
        @can('edit_staff_request')
            <a href="{{ route('admin.staff-requests.edit', $staffRequest->id) }}" class="btn btn-sm btn-warning text-dark">
                <i class="link-icon" data-feather="edit"></i> កែប្រែពេញលេញ
            </a>
        @endcan
        <a href="{{ route('admin.staff-requests.index') }}" class="btn btn-sm btn-outline-secondary">
            <i class="link-icon" data-feather="arrow-left"></i> ត្រឡប់ទៅបញ្ជី
        </a>
    </div>
@endsection

@section('main-content')
    <section class="content">
        @include('admin.section.flash_message')

        <nav class="page-breadcrumb d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">{{ __('index.dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="{{ route('admin.staff-requests.index') }}">បែបបទស្នើសុំបុគ្គលិក និងថវិកា</a></li>
                <li class="breadcrumb-item active" aria-current="page">{{ $staffRequest->request_number }}</li>
            </ol>
            @yield('button')
        </nav>

        <div class="row g-4">
            {{-- Left Column: Full Document Summary (Sections 1-4 + Current 5-8 Status) --}}
            <div class="col-xl-7">
                <div class="card border-0 shadow-sm mb-3" style="border-radius: 12px;">
                    <div class="card-header bg-white border-bottom d-flex justify-content-between align-items-center py-3">
                        <div>
                            <h5 class="mb-0 fw-bold">{{ $staffRequest->request_number }}</h5>
                            <small class="text-muted">📅 {{ optional($staffRequest->request_date)->format('d/m/Y') }} • {{ $staffRequest->location_name ?: ($staffRequest->branch?->name ?? '-') }}</small>
                        </div>
                        <span class="badge {{ $staffRequest->statusBadgeClass() }} fs-6 px-3 py-2">
                            {{ StaffRequest::STATUS_OPTIONS[$staffRequest->status] ?? strtoupper($staffRequest->status) }}
                        </span>
                    </div>

                    <div class="card-body">
                        {{-- 1. Employee --}}
                        <h6 class="fw-bold border-bottom pb-1 mb-2">១. ព័ត៌មានអ្នកស្នើសុំ / បុគ្គលិក</h6>
                        <div class="row g-2 mb-3 small">
                            <div class="col-md-4"><span class="text-muted">ឈ្មោះ៖</span> <b>{{ $staffRequest->employee_name }}</b></div>
                            <div class="col-md-4"><span class="text-muted">អត្តលេខ៖</span> <b>{{ $staffRequest->employee_code ?: '-' }}</b></div>
                            <div class="col-md-4"><span class="text-muted">តួនាទី៖</span> <b>{{ $staffRequest->position_name ?: '-' }}</b></div>
                            <div class="col-md-4"><span class="text-muted">ផ្នែក៖</span> <b>{{ $staffRequest->department_name ?: ($staffRequest->department?->dept_name ?? '-') }}</b></div>
                            <div class="col-md-4"><span class="text-muted">ប្រធានផ្នែក៖</span> <b>{{ $staffRequest->dept_head_name ?: '-' }}</b></div>
                            <div class="col-md-4"><span class="text-muted">ទូរស័ព្ទ៖</span> <b>{{ $staffRequest->phone ?: '-' }}</b></div>
                        </div>

                        {{-- 2. Request Types --}}
                        <h6 class="fw-bold border-bottom pb-1 mb-2">២. ប្រភេទសំណើ</h6>
                        <div class="d-flex flex-wrap gap-1 mb-3">
                            @foreach($reqTypes as $tKey)
                                <span class="badge {{ in_array($tKey, ['budget_request', 'cash_advance', 'reimbursement'], true) ? 'bg-info text-dark' : 'bg-secondary' }}">
                                    ✓ {{ StaffRequest::REQUEST_TYPES[$tKey] ?? $tKey }}
                                </span>
                            @endforeach
                            @if($staffRequest->other_request_type)
                                <span class="badge bg-light text-dark border">{{ $staffRequest->other_request_type }}</span>
                            @endif
                        </div>

                        {{-- 3. Details & Budget Breakdown --}}
                        <h6 class="fw-bold border-bottom pb-1 mb-2">៣. ព័ត៌មានលម្អិត និងមូលហេតុនៃសំណើ</h6>
                        @if($staffRequest->period_label || $staffRequest->received_amount || $staffRequest->requested_amount || $staffRequest->shortage_amount)
                            <div class="row g-2 small bg-light rounded p-2 mb-2">
                                <div class="col-md-3"><span class="text-muted">ខែ/រយៈពេល៖</span> <b>{{ $staffRequest->period_label ?: '-' }}</b></div>
                                <div class="col-md-3"><span class="text-muted">បានទទួល៖</span> <b>${{ number_format((float)($staffRequest->received_amount ?? 0), 2) }}</b></div>
                                <div class="col-md-3"><span class="text-muted">ស្នើសុំ៖</span> <b>${{ number_format((float)($staffRequest->requested_amount ?? 0), 2) }}</b></div>
                                <div class="col-md-3"><span class="text-muted">ខ្វះ៖</span> <b class="text-danger">${{ number_format((float)($staffRequest->shortage_amount ?? 0), 2) }}</b></div>
                            </div>
                        @endif

                        @if($staffRequest->hasBudgetRequest())
                            <div class="border border-info rounded p-3 mb-2" style="background-color:#f8fcff;">
                                <div class="fw-bold text-primary small mb-2">ព័ត៌មានស្នើសុំថវិកា (Budget Request)</div>
                                @if(!empty($budgetReasons) || $staffRequest->other_budget_reason)
                                    <div class="mb-2 d-flex flex-wrap gap-1">
                                        @foreach($budgetReasons as $br)
                                            <span class="badge bg-white text-dark border">🎯 {{ StaffRequest::BUDGET_REASONS[$br] ?? $br }}</span>
                                        @endforeach
                                        @if($staffRequest->other_budget_reason)
                                            <span class="badge bg-white text-dark border">{{ $staffRequest->other_budget_reason }}</span>
                                        @endif
                                    </div>
                                @endif
                                <div class="row g-2 small mb-2">
                                    <div class="col-md-4"><span class="text-muted">ថ្ងៃត្រូវការប្រើ៖</span> <b>{{ optional($staffRequest->budget_needed_date)->format('d/m/Y') ?: '-' }}</b></div>
                                    <div class="col-md-4"><span class="text-muted">វិធីទទួល៖</span> <b>{{ StaffRequest::PAYOUT_METHODS[$staffRequest->payout_method] ?? '-' }}</b></div>
                                    <div class="col-md-4"><span class="text-muted">ថវិកាស្នើសុំសរុប៖</span> <b class="text-primary">${{ number_format((float)($staffRequest->budget_total_amount ?? 0), 2) }}</b></div>
                                </div>
                                @if(!empty($budgetItems))
                                    <div class="table-responsive">
                                        <table class="table table-bordered table-sm bg-white mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>#</th>
                                                    <th>បរិយាយមុខទំនិញ / មូលហេតុ</th>
                                                    <th class="text-center">ចំនួន</th>
                                                    <th class="text-end">តម្លៃរាយ ($)</th>
                                                    <th class="text-end">សរុប ($)</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach($budgetItems as $idx => $bRow)
                                                    <tr>
                                                        <td>{{ $idx + 1 }}</td>
                                                        <td>{{ $bRow['description'] ?? '-' }}</td>
                                                        <td class="text-center">{{ $bRow['qty'] ?? '-' }}</td>
                                                        <td class="text-end">${{ number_format((float)($bRow['unit_price'] ?? 0), 2) }}</td>
                                                        <td class="text-end fw-semibold">${{ number_format((float)($bRow['total'] ?? 0), 2) }}</td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                @endif
                            </div>
                        @endif

                        <div class="small mb-2">
                            <span class="text-muted">មូលហេតុ / ការពន្យល់៖</span>
                            <div class="p-2 bg-light rounded mt-1">{{ $staffRequest->reason_explanation ?: '-' }}</div>
                        </div>
                        @if($staffRequest->additional_info)
                            <div class="small mb-3">
                                <span class="text-muted">ព័ត៌មានបន្ថែម៖</span>
                                <div class="p-2 bg-light rounded mt-1">{{ $staffRequest->additional_info }}</div>
                            </div>
                        @endif

                        {{-- 4. Attachments --}}
                        <h6 class="fw-bold border-bottom pb-1 mb-2">៤. ឯកសារភ្ជាប់ និងការបញ្ជាក់</h6>
                        <div class="small mb-2">
                            @foreach($attachTypes as $at)
                                <span class="badge bg-light text-dark border me-1">📎 {{ StaffRequest::ATTACHMENT_TYPES[$at] ?? $at }}</span>
                            @endforeach
                            @if($staffRequest->other_attachment_type)
                                <span class="badge bg-light text-dark border">{{ $staffRequest->other_attachment_type }}</span>
                            @endif
                        </div>
                        @if(!empty($attachFiles))
                            <div class="d-flex flex-wrap gap-2 mb-2">
                                @foreach($attachFiles as $fIdx => $file)
                                    <a href="{{ route('admin.staff-requests.attachment', [$staffRequest->id, $fIdx]) }}" target="_blank" class="btn btn-xs btn-outline-primary">
                                        📥 {{ $file['original_name'] ?? ('File #' . ($fIdx + 1)) }}
                                    </a>
                                @endforeach
                            </div>
                        @endif
                        <div class="small text-muted">
                            ហត្ថលេខាអ្នកស្នើសុំ៖ <b>{{ $staffRequest->requester_signature ?: '-' }}</b> • កាលបរិច្ឆេទ៖ <b>{{ optional($staffRequest->requester_signed_at)->format('d/m/Y') ?: '-' }}</b>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Right Column: Quick Workflow Stage Update (Sections 5-8) --}}
            <div class="col-xl-5">
                <div class="card border-0 shadow-sm" style="border-radius: 12px;">
                    <div class="card-header bg-dark text-white py-2 fw-bold">
                        ដំណាក់កាលពិនិត្យ និងអនុម័ត (៥–៨)
                    </div>
                    <form action="{{ route('admin.staff-requests.workflow', $staffRequest->id) }}" method="POST" class="card-body">
                        @csrf
                        {{-- Stage 5 --}}
                        <div class="border rounded p-2 mb-3">
                            <div class="fw-bold small text-primary mb-2">៥. ការពិនិត្យរបស់ប្រធានផ្នែក</div>
                            <div class="row g-2">
                                <div class="col-6">
                                    <select name="dept_head_status" class="form-select form-select-sm">
                                        @foreach(StaffRequest::DEPT_HEAD_STATUSES as $k => $v)
                                            <option value="{{ $k }}" {{ ($staffRequest->dept_head_status ?? 'pending') === $k ? 'selected' : '' }}>{{ $v }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-6">
                                    <input type="date" name="dept_head_signed_at" class="form-control form-control-sm" value="{{ optional($staffRequest->dept_head_signed_at)->format('Y-m-d') }}">
                                </div>
                                <div class="col-6">
                                    <input type="text" name="dept_head_reviewer_name" class="form-control form-control-sm" placeholder="ឈ្មោះប្រធានផ្នែក" value="{{ $staffRequest->dept_head_reviewer_name }}">
                                </div>
                                <div class="col-6">
                                    <input type="text" name="dept_head_signature" class="form-control form-control-sm" placeholder="ហត្ថលេខា" value="{{ $staffRequest->dept_head_signature }}">
                                </div>
                                <div class="col-12">
                                    <input type="text" name="dept_head_comment" class="form-control form-control-sm" placeholder="មតិយោបល់ប្រធានផ្នែក..." value="{{ $staffRequest->dept_head_comment }}">
                                </div>
                            </div>
                        </div>

                        {{-- Stage 6 --}}
                        <div class="border rounded p-2 mb-3">
                            <div class="fw-bold small text-primary mb-2">៦. ការផ្ទៀងផ្ទាត់ HR / រដ្ឋបាល និងគណនេយ្យ</div>
                            <div class="row g-2">
                                <div class="col-6">
                                    <select name="hr_verify_status" class="form-select form-select-sm">
                                        @foreach(StaffRequest::HR_VERIFY_STATUSES as $k => $v)
                                            <option value="{{ $k }}" {{ ($staffRequest->hr_verify_status ?? 'pending') === $k ? 'selected' : '' }}>{{ $v }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-6">
                                    <input type="number" step="0.01" min="0" name="adjusted_amount" class="form-control form-control-sm" placeholder="ទឹកប្រាក់ផ្ទៀងផ្ទាត់ ($)" value="{{ $staffRequest->adjusted_amount }}">
                                </div>
                                <div class="col-4">
                                    <input type="text" name="hr_verifier_name" class="form-control form-control-sm" placeholder="អ្នកផ្ទៀងផ្ទាត់" value="{{ $staffRequest->hr_verifier_name }}">
                                </div>
                                <div class="col-4">
                                    <input type="text" name="hr_verifier_signature" class="form-control form-control-sm" placeholder="ហត្ថលេខា" value="{{ $staffRequest->hr_verifier_signature }}">
                                </div>
                                <div class="col-4">
                                    <input type="date" name="hr_verified_at" class="form-control form-control-sm" value="{{ optional($staffRequest->hr_verified_at)->format('Y-m-d') }}">
                                </div>
                                <div class="col-12">
                                    <input type="text" name="hr_verify_result" class="form-control form-control-sm" placeholder="លទ្ធផល / ការបកស្រាយ..." value="{{ $staffRequest->hr_verify_result }}">
                                </div>
                            </div>
                        </div>

                        {{-- Stage 7 --}}
                        <div class="border rounded p-2 mb-3">
                            <div class="fw-bold small text-primary mb-2">៧. ការសម្រេច និងអនុម័ត</div>
                            <div class="row g-2">
                                <div class="col-6">
                                    <select name="approval_status" class="form-select form-select-sm">
                                        @foreach(StaffRequest::APPROVAL_STATUSES as $k => $v)
                                            <option value="{{ $k }}" {{ ($staffRequest->approval_status ?? 'pending') === $k ? 'selected' : '' }}>{{ $v }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-6">
                                    <input type="number" step="0.01" min="0" name="approved_amount" class="form-control form-control-sm fw-bold" placeholder="ចំនួនទឹកប្រាក់អនុម័ត ($)" value="{{ $staffRequest->approved_amount }}">
                                </div>
                                <div class="col-4">
                                    <input type="text" name="approver_name" class="form-control form-control-sm" placeholder="អ្នកអនុម័ត" value="{{ $staffRequest->approver_name }}">
                                </div>
                                <div class="col-4">
                                    <input type="text" name="approver_position" class="form-control form-control-sm" placeholder="តួនាទី" value="{{ $staffRequest->approver_position }}">
                                </div>
                                <div class="col-4">
                                    <input type="date" name="approved_at" class="form-control form-control-sm" value="{{ optional($staffRequest->approved_at)->format('Y-m-d') }}">
                                </div>
                                <div class="col-12">
                                    <input type="text" name="approval_reason" class="form-control form-control-sm" placeholder="មូលហេតុ / លក្ខខណ្ឌ..." value="{{ $staffRequest->approval_reason }}">
                                </div>
                            </div>
                        </div>

                        {{-- Stage 8 --}}
                        <div class="border rounded p-2 mb-3">
                            <div class="fw-bold small text-primary mb-2">៨. ការអនុវត្ត ការបើកថវិកា និងបិទសំណើ</div>
                            <div class="d-flex flex-wrap gap-2 mb-2">
                                @foreach(StaffRequest::EXECUTION_ACTIONS as $eKey => $eLabel)
                                    <label class="form-check-label small d-inline-flex align-items-center gap-1" style="cursor:pointer;">
                                        <input type="checkbox" class="form-check-input" name="execution_actions[]" value="{{ $eKey }}" {{ in_array($eKey, $execActions, true) ? 'checked' : '' }}>
                                        <span>{{ $eLabel }}</span>
                                    </label>
                                @endforeach
                            </div>
                            <div class="row g-2">
                                <div class="col-6">
                                    <input type="date" name="executed_at" class="form-control form-control-sm" value="{{ optional($staffRequest->executed_at)->format('Y-m-d') }}">
                                </div>
                                <div class="col-6">
                                    <input type="text" name="transaction_reference" class="form-control form-control-sm" placeholder="លេខប្រតិបត្តិការ / បង្កាន់ដៃ" value="{{ $staffRequest->transaction_reference }}">
                                </div>
                                <div class="col-6">
                                    <input type="text" name="payee_name" class="form-control form-control-sm" placeholder="អ្នកទទួលប្រាក់" value="{{ $staffRequest->payee_name }}">
                                </div>
                                <div class="col-6">
                                    <select name="status" class="form-select form-select-sm fw-bold">
                                        @foreach(StaffRequest::STATUS_OPTIONS as $sKey => $sLabel)
                                            <option value="{{ $sKey }}" {{ $staffRequest->status === $sKey ? 'selected' : '' }}>{{ $sLabel }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        </div>

                        @can('edit_staff_request')
                            <button type="submit" class="btn btn-primary w-100">
                                <i class="link-icon" data-feather="check-circle"></i> រក្សាទុកដំណាក់កាលអនុម័ត
                            </button>
                        @endcan
                    </form>
                </div>
            </div>
        </div>
    </section>
@endsection
