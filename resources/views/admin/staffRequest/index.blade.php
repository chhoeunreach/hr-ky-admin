@php use App\Models\StaffRequest; @endphp
@extends('layouts.master')

@section('title', 'បែបបទស្នើសុំបុគ្គលិក និងថវិកា (Staff & Budget Requests)')
@section('action', 'បញ្ជីសំណើបុគ្គលិក និងស្នើសុំថវិកា')

@section('button')
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('admin.staff-requests.print-blank') }}" target="_blank" class="btn btn-sm btn-outline-secondary">
            <i class="link-icon" data-feather="printer"></i> Print ទម្រង់ទទេ
        </a>
        @can('create_staff_request')
            <a href="{{ route('admin.staff-requests.create') }}" class="btn btn-sm btn-primary">
                <i class="link-icon" data-feather="plus"></i> បង្កើតសំណើថ្មី (New Request)
            </a>
        @endcan
    </div>
@endsection

@section('main-content')
    <section class="content">
        @include('admin.section.flash_message')

        <nav class="page-breadcrumb d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">{{ __('index.dashboard') }}</a></li>
                <li class="breadcrumb-item active" aria-current="page">បែបបទស្នើសុំ និងដោះស្រាយសំណើបុគ្គលិក / ថវិកា</li>
            </ol>
            @yield('button')
        </nav>

        {{-- Summary KPI Cards --}}
        <div class="row g-3 mb-4">
            <div class="col-xl-3 col-sm-6">
                <div class="card border-0 shadow-sm h-100" style="border-radius: 12px;">
                    <div class="card-body py-3">
                        <div class="text-muted small mb-1">សំណើសរុបទាំងអស់ (Total)</div>
                        <div class="d-flex align-items-center justify-content-between">
                            <h4 class="mb-0 fw-bold">{{ number_format($totalRequests) }}</h4>
                            <span class="badge bg-primary-subtle text-primary px-2 py-1">{{ number_format($budgetRequestsCount) }} សំណើថវិកា</span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xl-3 col-sm-6">
                <div class="card border-0 shadow-sm h-100" style="border-radius: 12px;">
                    <div class="card-body py-3">
                        <div class="text-muted small mb-1">កំពុងរង់ចាំដោះស្រាយ (Pending)</div>
                        <h4 class="mb-0 fw-bold text-warning">{{ number_format($pendingRequests) }}</h4>
                    </div>
                </div>
            </div>
            <div class="col-xl-3 col-sm-6">
                <div class="card border-0 shadow-sm h-100" style="border-radius: 12px;">
                    <div class="card-body py-3">
                        <div class="text-muted small mb-1">បានបញ្ចប់ (Completed)</div>
                        <h4 class="mb-0 fw-bold text-success">{{ number_format($completedRequests) }}</h4>
                    </div>
                </div>
            </div>
            <div class="col-xl-3 col-sm-6">
                <div class="card border-0 shadow-sm h-100" style="border-radius: 12px;">
                    <div class="card-body py-3">
                        <div class="text-muted small mb-1">ទឹកប្រាក់អនុម័ត / ស្នើសុំសរុប</div>
                        <h4 class="mb-0 fw-bold text-info">${{ number_format($totalApprovedAmount, 2) }}</h4>
                    </div>
                </div>
            </div>
        </div>

        {{-- Filters --}}
        <div class="card border-0 shadow-sm mb-4" style="border-radius: 12px;">
            <div class="card-header bg-white border-bottom py-2">
                <h6 class="card-title mb-0 fw-semibold">ស្វែងរក និងច្រោះទិន្នន័យ (Filter)</h6>
            </div>
            <form action="{{ route('admin.staff-requests.index') }}" method="GET" class="card-body">
                <div class="row g-3 align-items-end">
                    <div class="col-xl-3 col-md-6">
                        <label class="form-label small fw-semibold">ស្វែងរក (លេខសំណើ / ឈ្មោះ / មូលហេតុ)</label>
                        <input type="text" name="search" class="form-control form-control-sm" value="{{ $filterParameters['search'] ?? '' }}" placeholder="HR-REQ-..., ឈ្មោះបុគ្គលិក...">
                    </div>
                    <div class="col-xl-2 col-md-4">
                        <label class="form-label small fw-semibold">សាខា (Branch)</label>
                        <select name="branch_id" id="filterBranchId" class="form-select form-select-sm">
                            <option value="">-- គ្រប់សាខា --</option>
                            @foreach($branches as $b)
                                <option value="{{ $b->id }}" {{ (string)($filterParameters['branch_id'] ?? '') === (string)$b->id ? 'selected' : '' }}>{{ $b->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-xl-2 col-md-4">
                        <label class="form-label small fw-semibold">ផ្នែក (Department)</label>
                        <select name="department_id" id="filterDeptId" class="form-select form-select-sm">
                            <option value="">-- គ្រប់ផ្នែក --</option>
                            @foreach($departments as $d)
                                <option value="{{ $d->id }}" data-branch-id="{{ $d->branch_id }}" {{ (string)($filterParameters['department_id'] ?? '') === (string)$d->id ? 'selected' : '' }}>{{ $d->dept_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-xl-2 col-md-4">
                        <label class="form-label small fw-semibold">ប្រភេទសំណើ</label>
                        <select name="request_type" class="form-select form-select-sm">
                            <option value="">-- គ្រប់ប្រភេទ --</option>
                            @foreach(StaffRequest::REQUEST_TYPES as $key => $label)
                                <option value="{{ $key }}" {{ ($filterParameters['request_type'] ?? '') === $key ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-xl-1 col-md-4">
                        <label class="form-label small fw-semibold">ស្ថានភាព</label>
                        <select name="status" class="form-select form-select-sm">
                            <option value="">ទាំងអស់</option>
                            @foreach(StaffRequest::STATUS_OPTIONS as $key => $label)
                                <option value="{{ $key }}" {{ ($filterParameters['status'] ?? '') === $key ? 'selected' : '' }}>{{ ucfirst($key) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-xl-2 col-md-6 d-flex gap-2">
                        <button type="submit" class="btn btn-sm btn-success w-100">ស្វែងរក</button>
                        <a href="{{ route('admin.staff-requests.index') }}" class="btn btn-sm btn-outline-secondary w-100">កំណត់ឡើងវិញ</a>
                    </div>
                </div>
            </form>
        </div>

        {{-- Table --}}
        <div class="card border-0 shadow-sm" style="border-radius: 12px; overflow: hidden;">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">#</th>
                                <th>លេខសំណើ &amp; កាលបរិច្ឆេទ</th>
                                <th>អ្នកស្នើសុំ / ផ្នែក</th>
                                <th>ប្រភេទសំណើ &amp; មូលហេតុ</th>
                                <th class="text-end">ទឹកប្រាក់ ($)</th>
                                <th>ដំណាក់កាល (៥–៧)</th>
                                <th class="text-center">ស្ថានភាព</th>
                                <th class="text-center pe-3">សកម្មភាព</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($requests as $idx => $item)
                                @php
                                    $reqAmount = $item->effectiveRequestedAmount();
                                    $approvedAmount = $item->approved_amount !== null ? (float) $item->approved_amount : null;
                                @endphp
                                <tr id="staff-request-row-{{ $item->id }}">
                                    <td class="ps-3">{{ $requests->firstItem() + $idx }}</td>
                                    <td>
                                        <a href="{{ route('admin.staff-requests.show', $item->id) }}" class="fw-bold text-primary text-decoration-none">
                                            {{ $item->request_number }}
                                        </a>
                                        <div class="small text-muted">
                                            📅 {{ optional($item->request_date)->format('d/m/Y') }}
                                            @if($item->location_name || $item->branch?->name)
                                                • {{ $item->location_name ?: $item->branch?->name }}
                                            @endif
                                        </div>
                                    </td>
                                    <td>
                                        <div class="fw-semibold">{{ $item->employee_name }}</div>
                                        <div class="small text-muted">
                                            @if($item->employee_code) <code>{{ $item->employee_code }}</code> • @endif
                                            {{ $item->department_name ?: ($item->department?->dept_name ?? '-') }}
                                        </div>
                                    </td>
                                    <td style="max-width: 280px;">
                                        <div class="d-flex flex-wrap gap-1 mb-1">
                                            @foreach((array)($item->request_types ?? []) as $tKey)
                                                @php
                                                    $isBudget = in_array($tKey, ['budget_request', 'cash_advance', 'reimbursement'], true);
                                                @endphp
                                                <span class="badge {{ $isBudget ? 'bg-info text-dark' : 'bg-light text-dark border' }}" style="font-size: 10.5px;">
                                                    {{ StaffRequest::REQUEST_TYPES[$tKey] ?? $tKey }}
                                                </span>
                                            @endforeach
                                        </div>
                                        @if(!empty($item->budget_reasons))
                                            <div class="small text-muted text-truncate" title="{{ implode(', ', array_map(fn($r) => StaffRequest::BUDGET_REASONS[$r] ?? $r, (array)$item->budget_reasons)) }}">
                                                🎯 {{ implode(', ', array_map(fn($r) => StaffRequest::BUDGET_REASONS[$r] ?? $r, array_slice((array)$item->budget_reasons, 0, 2))) }}
                                            </div>
                                        @elseif($item->reason_explanation)
                                            <div class="small text-muted text-truncate">{{ $item->reason_explanation }}</div>
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        <div class="fw-bold">${{ number_format($reqAmount, 2) }}</div>
                                        @if($approvedAmount !== null)
                                            <div class="small text-success">អនុម័ត: ${{ number_format($approvedAmount, 2) }}</div>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="d-flex flex-column gap-1" style="font-size: 11px;">
                                            <span>៥. ប្រធាន: <b>{{ StaffRequest::DEPT_HEAD_STATUSES[$item->dept_head_status ?? 'pending'] ?? '-' }}</b></span>
                                            <span>៦. HR/គណនេយ្យ: <b>{{ StaffRequest::HR_VERIFY_STATUSES[$item->hr_verify_status ?? 'pending'] ?? '-' }}</b></span>
                                            <span>៧. អនុម័ត: <b>{{ StaffRequest::APPROVAL_STATUSES[$item->approval_status ?? 'pending'] ?? '-' }}</b></span>
                                        </div>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge {{ $item->statusBadgeClass() }}">
                                            {{ StaffRequest::STATUS_OPTIONS[$item->status] ?? strtoupper($item->status) }}
                                        </span>
                                    </td>
                                    <td class="text-center pe-3">
                                        <div class="d-flex justify-content-center align-items-center gap-1 flex-wrap">
                                            <a href="{{ route('admin.staff-requests.show', $item->id) }}" class="btn btn-xs btn-outline-primary" title="មើល &amp; អនុម័ត">
                                                <i data-feather="eye" style="width: 13px; height: 13px;"></i>
                                            </a>
                                            <a href="{{ route('admin.staff-requests.print', $item->id) }}" target="_blank" class="btn btn-xs btn-outline-secondary" title="Print A4">
                                                <i data-feather="printer" style="width: 13px; height: 13px;"></i>
                                            </a>
                                            <a href="{{ route('admin.staff-requests.word', $item->id) }}" class="btn btn-xs btn-outline-info" title="ទាញយក Word (.doc)">
                                                <i data-feather="file-text" style="width: 13px; height: 13px;"></i>
                                            </a>
                                            @can('edit_staff_request')
                                                <a href="{{ route('admin.staff-requests.edit', $item->id) }}" class="btn btn-xs btn-outline-warning" title="កែប្រែ">
                                                    <i data-feather="edit" style="width: 13px; height: 13px;"></i>
                                                </a>
                                            @endcan
                                            @can('delete_staff_request')
                                                <button type="button"
                                                        class="btn btn-xs btn-outline-danger btn-delete-staff-request"
                                                        data-id="{{ $item->id }}"
                                                        data-number="{{ $item->request_number }}"
                                                        data-href="{{ route('admin.staff-requests.delete', $item->id) }}"
                                                        title="លុប">
                                                    <i data-feather="trash-2" style="width: 13px; height: 13px;"></i>
                                                </button>
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="text-center py-5 text-muted">
                                        មិនទាន់មានទិន្នន័យបែបបទស្នើសុំនៅឡើយទេ។
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @if($requests->hasPages())
                <div class="card-footer bg-white">
                    {{ $requests->links() }}
                </div>
            @endif
        </div>
    </section>
@endsection

@section('scripts')
    <script>
        $(document).ready(function () {
            // Dynamic department filter by branch in filter bar
            var allFilterDeptOptions = $('#filterDeptId option').clone();
            function filterIndexDepts() {
                var branchId = $('#filterBranchId').val();
                var currentVal = $('#filterDeptId').val();
                $('#filterDeptId').empty();
                allFilterDeptOptions.each(function () {
                    var optBranch = String($(this).data('branch-id') || '');
                    if (!$(this).val() || !branchId || optBranch === String(branchId)) {
                        $('#filterDeptId').append($(this).clone());
                    }
                });
                $('#filterDeptId').val(currentVal);
                if ($('#filterDeptId').val() === null) {
                    $('#filterDeptId').val('');
                }
            }
            $('#filterBranchId').on('change', filterIndexDepts);
            filterIndexDepts();

            // SweetAlert2 delete
            $(document).on('click', '.btn-delete-staff-request', function () {
                var $btn = $(this);
                var href = $btn.data('href');
                var reqNo = $btn.data('number');
                var rowId = '#staff-request-row-' + $btn.data('id');

                if (typeof Swal === 'undefined') {
                    if (confirm('តើអ្នកពិតជាចង់លុបសំណើ ' + reqNo + ' មែនទេ?')) {
                        window.location.href = href;
                    }
                    return;
                }

                Swal.fire({
                    title: 'តើអ្នកប្រាកដថាចង់លុបមែនទេ?',
                    text: 'លេខសំណើ៖ ' + reqNo,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#d33',
                    cancelButtonColor: '#6c757d',
                    confirmButtonText: 'លុប',
                    cancelButtonText: 'បដិសេធ'
                }).then(function (result) {
                    if (!result.isConfirmed) return;
                    $.ajax({
                        url: href,
                        type: 'DELETE',
                        headers: {
                            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
                            'Accept': 'application/json'
                        },
                        success: function (res) {
                            $(rowId).fadeOut(250, function () { $(this).remove(); });
                            Swal.fire('ជោគជ័យ', res.message || 'បានលុបរួចរាល់', 'success');
                        },
                        error: function (xhr) {
                            var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'មិនអាចលុបបានទេ';
                            Swal.fire('បរាជ័យ', msg, 'error');
                        }
                    });
                });
            });
        });
    </script>
@endsection
