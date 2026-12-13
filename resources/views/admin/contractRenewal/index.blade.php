@extends('layouts.master')

@section('title', __('index.contract_renewals'))

@section('button')
    @can('contract_renewal.schedule')
        <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#manualScheduleModal">
            <i class="link-icon" data-feather="calendar"></i> {{ __('index.schedule_contract_meeting') }}
        </button>
    @endcan
@endsection

@section('main-content')
    <section class="content">
        @include('admin.section.flash_message')

        <nav class="page-breadcrumb d-flex align-items-center justify-content-between">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">{{ __('index.dashboard') }}</a></li>
                <li class="breadcrumb-item active" aria-current="page">{{ __('index.contract_renewals') }}</li>
            </ol>
            @yield('button')
        </nav>

        @php
            $locale = app()->getLocale() === 'km' ? 'km' : 'en';
        @endphp

        {{-- KPI Summary Cards --}}
        <div class="row g-3 mb-4">
            <div class="col-xl col-md-4 col-6">
                <a href="{{ route('admin.contract-renewals.index', ['window' => '15']) }}" class="text-decoration-none">
                    <div class="card border-0 shadow-sm h-100" style="border-left: 4px solid #dc2626 !important; border-radius: 10px;">
                        <div class="card-body py-3 px-3">
                            <div class="text-muted small mb-1">{{ __('index.expiring_within_15_days') }}</div>
                            <div class="fs-4 fw-bold text-danger">{{ number_format($stats['urgent_15'] ?? 0) }}</div>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-xl col-md-4 col-6">
                <a href="{{ route('admin.contract-renewals.index', ['window' => '30']) }}" class="text-decoration-none">
                    <div class="card border-0 shadow-sm h-100" style="border-left: 4px solid #d97706 !important; border-radius: 10px;">
                        <div class="card-body py-3 px-3">
                            <div class="text-muted small mb-1">{{ __('index.expiring_within_30_days') }}</div>
                            <div class="fs-4 fw-bold text-warning">{{ number_format($stats['expiring_30'] ?? 0) }}</div>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-xl col-md-4 col-6">
                <a href="{{ route('admin.contract-renewals.index', ['status' => 'needs_schedule', 'window' => '60']) }}" class="text-decoration-none">
                    <div class="card border-0 shadow-sm h-100" style="border-left: 4px solid #6366f1 !important; border-radius: 10px;">
                        <div class="card-body py-3 px-3">
                            <div class="text-muted small mb-1">{{ __('index.needs_meeting_schedule') }}</div>
                            <div class="fs-4 fw-bold text-primary">{{ number_format($stats['needs_schedule'] ?? 0) }}</div>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-xl col-md-6 col-6">
                <a href="{{ route('admin.contract-renewals.index', ['status' => 'scheduled', 'window' => 'all']) }}" class="text-decoration-none">
                    <div class="card border-0 shadow-sm h-100" style="border-left: 4px solid #0284c7 !important; border-radius: 10px;">
                        <div class="card-body py-3 px-3">
                            <div class="text-muted small mb-1">{{ __('index.scheduled_meetings_count') }}</div>
                            <div class="fs-4 fw-bold text-info">{{ number_format($stats['scheduled'] ?? 0) }}</div>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-xl col-md-6 col-12">
                <a href="{{ route('admin.contract-renewals.index', ['status' => 'reschedule_requested', 'window' => 'all']) }}" class="text-decoration-none">
                    <div class="card border-0 shadow-sm h-100" style="border-left: 4px solid #e11d48 !important; border-radius: 10px;">
                        <div class="card-body py-3 px-3">
                            <div class="text-muted small mb-1">{{ __('index.employee_reschedule_requests') }}</div>
                            <div class="fs-4 fw-bold text-danger">{{ number_format($stats['reschedule_requested'] ?? 0) }}</div>
                        </div>
                    </div>
                </a>
            </div>
        </div>

        {{-- Filter Panel --}}
        @php
            $hasFilters = collect($filters ?? [])->except(['search', 'per_page', 'window'])->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty();
        @endphp
        <div class="directory-filter-panel mb-4">
            @include('admin.section.directory-filter-heading', ['directoryCollapse' => 'contractRenewalFilterCollapse', 'directoryExpanded' => $hasFilters])
            <div id="contractRenewalFilterCollapse" class="collapse{{ $hasFilters ? ' show' : '' }}">
                <form class="forms-sample directory-filter-form" action="{{ route('admin.contract-renewals.index') }}" id="contractRenewalFilterForm" method="get">
                    <input type="hidden" id="search" name="search" value="{{ $filters['search'] ?? '' }}">
                    <input type="hidden" id="renewal_per_page_hidden" name="per_page" value="{{ $filters['per_page'] ?? '15' }}">
                    <div class="row g-3 align-items-end">
                        <div class="col-xl-3 col-md-6">
                            <label for="window" class="form-label">{{ __('index.expiry_window') }}</label>
                            <select class="form-select select2-basic" id="window" name="window">
                                <option value="15" {{ ($filters['window'] ?? '60') === '15' ? 'selected' : '' }}>{{ __('index.expiring_within_15_days') }}</option>
                                <option value="30" {{ ($filters['window'] ?? '60') === '30' ? 'selected' : '' }}>{{ __('index.expiring_within_30_days') }}</option>
                                <option value="60" {{ ($filters['window'] ?? '60') === '60' ? 'selected' : '' }}>{{ __('index.expiring_within_60_days') }}</option>
                                <option value="expired" {{ ($filters['window'] ?? '60') === 'expired' ? 'selected' : '' }}>{{ __('index.already_expired') }}</option>
                                <option value="all" {{ ($filters['window'] ?? '60') === 'all' ? 'selected' : '' }}>{{ __('index.all') }}</option>
                            </select>
                        </div>
                        <div class="col-xl-3 col-md-6">
                            <label for="status" class="form-label">{{ __('index.status') }}</label>
                            <select class="form-select select2-basic" id="status" name="status">
                                <option value="">{{ __('index.all') }} {{ __('index.status') }}</option>
                                <option value="needs_schedule" {{ ($filters['status'] ?? '') === 'needs_schedule' ? 'selected' : '' }}>{{ __('index.needs_meeting_schedule') }}</option>
                                @foreach($statuses as $sKey => $sInfo)
                                    <option value="{{ $sKey }}" {{ ($filters['status'] ?? '') === $sKey ? 'selected' : '' }}>
                                        {{ $sInfo[$locale] ?? $sInfo['en'] }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-xl-3 col-md-6">
                            <label for="branch_id" class="form-label">{{ __('index.branch') }}</label>
                            <select class="form-select select2-basic" id="branch_id" name="branch_id">
                                <option value="">{{ __('index.all_branches') }}</option>
                                @foreach($branches as $b)
                                    <option value="{{ $b->id }}" {{ (string)($filters['branch_id'] ?? '') === (string)$b->id ? 'selected' : '' }}>{{ $b->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-xl-3 col-md-6">
                            <label for="department_id" class="form-label">{{ __('index.department') }}</label>
                            <select class="form-select select2-basic" id="department_id" name="department_id">
                                <option value="">{{ __('index.all_departments') }}</option>
                                @foreach($departments as $d)
                                    <option value="{{ $d->id }}" {{ (string)($filters['department_id'] ?? '') === (string)$d->id ? 'selected' : '' }}>{{ $d->dept_name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    @include('admin.section.directory-filter-actions', ['directoryResetUrl' => route('admin.contract-renewals.index')])
                </form>
            </div>
        </div>

        {{-- Directory Table --}}
        <div id="contractRenewalListSection">
            <div class="card border-0 shadow-sm" style="border-radius: 12px; overflow: hidden; border: 1px solid #e2e8f0 !important;">
                @include('admin.section.directory-toolbar', [
                    'directoryTable' => 'contractRenewalTable',
                    'directoryForm' => 'contractRenewalFilterForm',
                    'directorySearch' => 'contractRenewalSearch',
                    'directoryRecords' => $rows,
                    'directoryTitle' => __('index.contract_renewals'),
                    'directoryIcon' => 'file-text',
                    'directoryCanAdd' => false,
                    'directoryAddUrl' => '',
                    'directoryDefaultSize' => '15',
                    'directoryCurrentSize' => (string) ($filters['per_page'] ?? '15'),
                    'directoryPageSizes' => [15, 30, 50, 100, 'all'],
                    'directorySearchKey' => 'search',
                    'directoryLive' => true,
                ])

                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table id="contractRenewalTable" class="table mb-0 align-middle">
                            <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>{{ __('index.employee') }}</th>
                                <th>{{ __('index.contract_type') }}</th>
                                <th>{{ __('index.contract_end_date') }}</th>
                                <th>{{ __('index.hr_meeting_schedule') }}</th>
                                <th>{{ __('index.status') }}</th>
                                <th class="text-center" data-directory-actions>{{ __('index.action') }}</th>
                            </tr>
                            </thead>
                            <tbody>
                            @forelse($rows as $idx => $row)
                                @php
                                    $emp = $row['employee'];
                                    $apt = $row['active_appointment'];
                                    $latestApt = $row['latest_appointment'];
                                    $days = $row['days_remaining'];
                                    $endDate = $row['effective_end_date'];
                                    $canSchedule = \Illuminate\Support\Facades\Gate::allows('contract_renewal.schedule');
                                    $canManage = \Illuminate\Support\Facades\Gate::allows('contract_renewal.manage');
                                @endphp
                                <tr>
                                    <td>{{ ($rows->firstItem() ?? 1) + $idx }}</td>
                                    <td>
                                        <div class="fw-bold text-dark">
                                            <a href="{{ route('admin.employees.profile.show', $emp->id) }}" class="text-dark text-decoration-none">
                                                {{ $emp->name }}
                                            </a>
                                        </div>
                                        <div class="small text-muted">
                                            {{ $emp->employee_code ?: $emp->username }}
                                            @if($emp->branch) · {{ $emp->branch->name }} @endif
                                            @if($emp->department) · {{ $emp->department->dept_name }} @endif
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-dark border">{{ $row['contract_type_label'] }}</span>
                                        <div class="small text-muted font-monospace mt-1">{{ $row['contract_no'] }}</div>
                                    </td>
                                    <td>
                                        @if($endDate)
                                            <div class="fw-semibold text-dark">{{ $endDate->format('d/m/Y') }}</div>
                                            @if($days < 0)
                                                <span class="badge bg-danger">{{ __('index.expired_days_ago', ['days' => abs($days)]) }}</span>
                                            @elseif($days === 0)
                                                <span class="badge bg-danger">{{ __('index.expires_today') }}</span>
                                            @elseif($days <= 15)
                                                <span class="badge bg-danger">{{ __('index.days_left', ['days' => $days]) }}</span>
                                            @elseif($days <= 30)
                                                <span class="badge bg-warning text-dark">{{ __('index.days_left', ['days' => $days]) }}</span>
                                            @else
                                                <span class="badge bg-info text-dark">{{ __('index.days_left', ['days' => $days]) }}</span>
                                            @endif
                                        @else
                                            <span class="text-muted small">—</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if($apt && $apt->meeting_at)
                                            <div class="fw-bold text-primary">
                                                <i data-feather="calendar" style="width: 13px; height: 13px;"></i>
                                                {{ $apt->meeting_at->format('d/m/Y H:i') }}
                                            </div>
                                            @if($apt->reschedule_count > 0 && $apt->previous_meeting_at)
                                                <div class="small text-muted">
                                                    <s>{{ $apt->previous_meeting_at->format('d/m/Y H:i') }}</s>
                                                    <span class="badge bg-info text-dark ms-1">x{{ $apt->reschedule_count }}</span>
                                                </div>
                                            @endif
                                            <div class="small text-muted">
                                                📍 {{ $apt->meeting_location }}
                                                @if($apt->hr_contact_name) · 👤 {{ $apt->hr_contact_name }} @endif
                                            </div>
                                            @if($apt->reschedule_reason)
                                                <div class="small text-warning mt-1">{{ __('index.reason') }}: {{ Str::limit($apt->reschedule_reason, 60) }}</div>
                                            @endif
                                            @if($apt->status === 'reschedule_requested' && $apt->employee_note)
                                                <div class="small text-danger fw-semibold mt-1">
                                                    🙋 {{ __('index.employee_requested') }}: {{ $apt->employee_note }}
                                                    @if($apt->employee_preferred_at) ({{ $apt->employee_preferred_at->format('d/m/Y H:i') }}) @endif
                                                </div>
                                            @endif
                                        @else
                                            <span class="text-muted small">{{ __('index.not_scheduled_yet') }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if($latestApt)
                                            <span class="badge bg-{{ $latestApt->statusBadgeClass() }}">
                                                {{ $latestApt->statusLabel($locale) }}
                                            </span>
                                            @if($latestApt->employee_ack_at)
                                                <div class="small text-success mt-1">
                                                    ✓ {{ $latestApt->employee_ack_at->format('d/m H:i') }}
                                                </div>
                                            @endif
                                        @else
                                            <span class="badge bg-warning text-dark">{{ __('index.needs_meeting_schedule') }}</span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        <div class="d-flex justify-content-center flex-wrap gap-1">
                                            @if(!$apt && $canSchedule)
                                                <button type="button"
                                                        class="btn btn-xs btn-primary btnOpenScheduleModal"
                                                        data-action="{{ route('admin.contract-renewals.schedule', $emp->id) }}"
                                                        data-employee-name="{{ $emp->name }}"
                                                        data-contract-type="{{ $row['contract_type'] }}"
                                                        data-end-date="{{ $endDate ? $endDate->format('Y-m-d') : '' }}"
                                                        title="{{ __('index.schedule_contract_meeting') }}">
                                                    <i data-feather="calendar" style="width: 13px; height: 13px;"></i> {{ __('index.schedule_meeting') }}
                                                </button>
                                            @elseif($apt)
                                                @if($canSchedule)
                                                    <button type="button"
                                                            class="btn btn-xs btn-warning btnOpenRescheduleModal"
                                                            data-action="{{ route('admin.contract-renewals.reschedule', $apt->id) }}"
                                                            data-employee-name="{{ $emp->name }}"
                                                            data-meeting-at="{{ $apt->meeting_at ? $apt->meeting_at->format('Y-m-d\TH:i') : '' }}"
                                                            data-location="{{ $apt->meeting_location }}"
                                                            data-hr-contact="{{ $apt->hr_contact_name }}"
                                                            data-note="{{ $apt->meeting_note }}"
                                                            title="{{ __('index.reschedule_meeting') }}">
                                                        <i data-feather="refresh-cw" style="width: 13px; height: 13px;"></i> {{ __('index.reschedule') }}
                                                    </button>
                                                @endif
                                                @if($canManage)
                                                    <button type="button"
                                                            class="btn btn-xs btn-success btnOpenCompleteModal"
                                                            data-action="{{ route('admin.contract-renewals.complete', $apt->id) }}"
                                                            data-employee-name="{{ $emp->name }}"
                                                            data-new-start="{{ $endDate ? $endDate->copy()->addDay()->format('Y-m-d') : now()->format('Y-m-d') }}"
                                                            title="{{ __('index.complete_and_renew') }}">
                                                        <i data-feather="check-circle" style="width: 13px; height: 13px;"></i> {{ __('index.renew') }}
                                                    </button>
                                                @endif
                                            @endif
                                            @if($latestApt)
                                                <button type="button"
                                                        class="btn btn-xs btn-outline-secondary btnViewHistory"
                                                        data-url="{{ route('admin.contract-renewals.history', $latestApt->id) }}"
                                                        title="{{ __('index.history') }}">
                                                    <i data-feather="clock" style="width: 13px; height: 13px;"></i>
                                                </button>
                                            @endif
                                            <a href="{{ route('admin.contract-renewals.employee-preview', $emp->id) }}"
                                               target="_blank"
                                               class="btn btn-xs btn-outline-info"
                                               title="{{ __('index.preview_employee_view') }}">
                                                <i data-feather="eye" style="width: 13px; height: 13px;"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="text-center py-4 text-muted">
                                        {{ __('index.no_expiring_contracts_found') }}
                                    </td>
                                </tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div id="contractRenewalPaginationArea" class="d-flex flex-column flex-md-row justify-content-between align-items-center gap-2 mt-4">
                <div class="text-muted small">
                    @if(($filters['per_page'] ?? '') === 'all')
                        {{ __('index.showing') }} <strong>{{ __('index.all') }}</strong> ({{ number_format($rows->total()) }} {{ __('index.entries') }})
                    @elseif($rows->total() > 0)
                        {{ __('index.showing') }} {{ number_format($rows->firstItem() ?? 1) }} - {{ number_format($rows->lastItem() ?? $rows->total()) }} {{ __('index.of') }} {{ number_format($rows->total()) }} {{ __('index.entries') }}
                    @else
                        {{ __('index.no_records_found') }}
                    @endif
                </div>
                <div class="dataTables_paginate">
                    {{ $rows->appends(request()->query())->links() }}
                </div>
            </div>
        </div>
    </section>

    {{-- Manual Schedule Modal (Pick Any Employee) --}}
    <div class="modal fade" id="manualScheduleModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form id="manualScheduleForm" method="POST" class="modal-content">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">{{ __('index.schedule_contract_meeting') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">{{ __('index.employee') }} <span class="text-danger">*</span></label>
                        <select class="form-select" id="manualEmployeeSelect" required>
                            <option value="">-- {{ __('index.select_employee') }} --</option>
                            @foreach($allEmployees as $e)
                                <option value="{{ route('admin.contract-renewals.schedule', $e->id) }}">
                                    {{ $e->name }} ({{ $e->employee_code ?: $e->id }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">{{ __('index.contract_type') }}</label>
                            <select class="form-select" name="contract_type" required>
                                @foreach($contractTypes as $cKey => $cInfo)
                                    <option value="{{ $cKey }}">{{ $cInfo[$locale] ?? $cInfo['en'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">{{ __('index.contract_end_date') }}</label>
                            <input type="date" name="contract_end_date" class="form-control">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">{{ __('index.meeting_date_time') }} <span class="text-danger">*</span></label>
                        <input type="datetime-local" name="meeting_at" class="form-control" required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">{{ __('index.meeting_location') }} <span class="text-danger">*</span></label>
                            <input type="text" name="meeting_location" class="form-control" value="ការិយាល័យរដ្ឋបាល (HR Office)" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">{{ __('index.hr_contact_name') }}</label>
                            <input type="text" name="hr_contact_name" class="form-control" value="{{ auth('admin')->user()?->name ?: auth()->user()?->name }}">
                        </div>
                    </div>
                    <div class="mb-0">
                        <label class="form-label fw-semibold">{{ __('index.meeting_note') }}</label>
                        <textarea name="meeting_note" rows="2" class="form-control" placeholder="{{ __('index.meeting_note_placeholder') }}"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('index.cancel') }}</button>
                    <button type="submit" class="btn btn-primary">{{ __('index.save') }}</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Row Schedule Modal --}}
    <div class="modal fade" id="rowScheduleModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form id="rowScheduleForm" method="POST" class="modal-content">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">{{ __('index.schedule_contract_meeting') }}: <span id="scheduleEmpName"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">{{ __('index.contract_type') }}</label>
                            <select class="form-select" name="contract_type" id="scheduleContractType" required>
                                @foreach($contractTypes as $cKey => $cInfo)
                                    <option value="{{ $cKey }}">{{ $cInfo[$locale] ?? $cInfo['en'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">{{ __('index.contract_end_date') }}</label>
                            <input type="date" name="contract_end_date" id="scheduleEndDate" class="form-control">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">{{ __('index.meeting_date_time') }} <span class="text-danger">*</span></label>
                        <input type="datetime-local" name="meeting_at" class="form-control" required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">{{ __('index.meeting_location') }} <span class="text-danger">*</span></label>
                            <input type="text" name="meeting_location" class="form-control" value="ការិយាល័យរដ្ឋបាល (HR Office)" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">{{ __('index.hr_contact_name') }}</label>
                            <input type="text" name="hr_contact_name" class="form-control" value="{{ auth('admin')->user()?->name ?: auth()->user()?->name }}">
                        </div>
                    </div>
                    <div class="mb-0">
                        <label class="form-label fw-semibold">{{ __('index.meeting_note') }}</label>
                        <textarea name="meeting_note" rows="2" class="form-control" placeholder="{{ __('index.meeting_note_placeholder') }}"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('index.cancel') }}</button>
                    <button type="submit" class="btn btn-primary">{{ __('index.save') }}</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Reschedule Modal (លើកថ្ងៃជួប) --}}
    <div class="modal fade" id="rescheduleModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form id="rescheduleForm" method="POST" class="modal-content">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">{{ __('index.reschedule_meeting') }}: <span id="rescheduleEmpName"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">{{ __('index.new_meeting_date_time') }} <span class="text-danger">*</span></label>
                        <input type="datetime-local" name="meeting_at" id="rescheduleMeetingAt" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">{{ __('index.reschedule_reason') }} <span class="text-danger">*</span></label>
                        <textarea name="reschedule_reason" rows="2" class="form-control" placeholder="{{ __('index.reschedule_reason_placeholder') }}" required></textarea>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">{{ __('index.meeting_location') }}</label>
                            <input type="text" name="meeting_location" id="rescheduleLocation" class="form-control">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">{{ __('index.hr_contact_name') }}</label>
                            <input type="text" name="hr_contact_name" id="rescheduleHrContact" class="form-control">
                        </div>
                    </div>
                    <div class="mb-0">
                        <label class="form-label fw-semibold">{{ __('index.meeting_note') }}</label>
                        <textarea name="meeting_note" id="rescheduleNote" rows="2" class="form-control"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('index.cancel') }}</button>
                    <button type="submit" class="btn btn-warning">{{ __('index.confirm_reschedule') }}</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Complete & Renew Contract Modal --}}
    <div class="modal fade" id="completeRenewalModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form id="completeRenewalForm" method="POST" class="modal-content">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">{{ __('index.complete_and_renew') }}: <span id="completeEmpName"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="form-check form-switch mb-3">
                        <input type="hidden" name="renew_contract" value="0">
                        <input class="form-check-input" type="checkbox" name="renew_contract" id="renewContractToggle" value="1" checked>
                        <label class="form-check-label fw-semibold" for="renewContractToggle">{{ __('index.update_contract_record') }}</label>
                    </div>
                    <div id="newContractFields">
                        <div class="mb-3">
                            <label class="form-label fw-semibold">{{ __('index.new_contract_type') }}</label>
                            <select class="form-select" name="new_contract_type" id="newContractType">
                                @foreach($contractTypes as $cKey => $cInfo)
                                    <option value="{{ $cKey }}" {{ $cKey === 'fdc' ? 'selected' : '' }}>{{ $cInfo[$locale] ?? $cInfo['en'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">{{ __('index.contract_start_date') }}</label>
                                <input type="date" name="new_contract_start_date" id="newContractStart" class="form-control">
                            </div>
                            <div class="col-md-6" id="newContractEndWrap">
                                <label class="form-label fw-semibold">{{ __('index.contract_end_date') }}</label>
                                <input type="date" name="new_contract_end_date" id="newContractEnd" class="form-control">
                            </div>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">{{ __('index.contract_period_label') }}</label>
                                <input type="text" name="new_contract_period" class="form-control" placeholder="ឧ. ១ ឆ្នាំ (1 Year)">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">{{ __('index.new_monthly_salary') }}</label>
                                <input type="number" step="0.01" min="0" name="new_monthly_salary" class="form-control" placeholder="Optional">
                            </div>
                        </div>
                    </div>
                    <div class="mb-0">
                        <label class="form-label fw-semibold">{{ __('index.completion_note') }}</label>
                        <textarea name="completion_note" rows="2" class="form-control"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('index.cancel') }}</button>
                    <button type="submit" class="btn btn-success">{{ __('index.complete_and_renew') }}</button>
                </div>
            </form>
        </div>
    </div>

    {{-- History Timeline Modal --}}
    <div class="modal fade" id="historyModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">{{ __('index.appointment_history') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="historyModalBody">
                    <div class="text-center py-4 text-muted">{{ __('index.loading') }}</div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('scripts')
    <script>
        $(document).ready(function () {
            if ($('.select2-basic').length) {
                $('.select2-basic').select2({ width: '100%' });
            }
            const perPage = $('#per_page');
            if (perPage.length && !perPage.hasClass('select2-hidden-accessible')) {
                perPage.select2({ minimumResultsForSearch: Infinity });
            }

            $(document).on('change', '#per_page', function () {
                const hidden = document.getElementById('renewal_per_page_hidden');
                if (hidden) hidden.value = this.value;
                document.getElementById('contractRenewalFilterForm').submit();
            });

            $('#manualEmployeeSelect').on('change', function () {
                $('#manualScheduleForm').attr('action', this.value || '#');
            });

            $(document).on('click', '.btnOpenScheduleModal', function () {
                const btn = $(this);
                $('#rowScheduleForm').attr('action', btn.data('action'));
                $('#scheduleEmpName').text(btn.data('employee-name'));
                $('#scheduleContractType').val(btn.data('contract-type') || 'fdc');
                $('#scheduleEndDate').val(btn.data('end-date') || '');
                bootstrap.Modal.getOrCreateInstance(document.getElementById('rowScheduleModal')).show();
            });

            $(document).on('click', '.btnOpenRescheduleModal', function () {
                const btn = $(this);
                $('#rescheduleForm').attr('action', btn.data('action'));
                $('#rescheduleEmpName').text(btn.data('employee-name'));
                $('#rescheduleMeetingAt').val(btn.data('meeting-at') || '');
                $('#rescheduleLocation').val(btn.data('location') || '');
                $('#rescheduleHrContact').val(btn.data('hr-contact') || '');
                $('#rescheduleNote').val(btn.data('note') || '');
                bootstrap.Modal.getOrCreateInstance(document.getElementById('rescheduleModal')).show();
            });

            $(document).on('click', '.btnOpenCompleteModal', function () {
                const btn = $(this);
                $('#completeRenewalForm').attr('action', btn.data('action'));
                $('#completeEmpName').text(btn.data('employee-name'));
                $('#newContractStart').val(btn.data('new-start') || '');
                bootstrap.Modal.getOrCreateInstance(document.getElementById('completeRenewalModal')).show();
            });

            $('#renewContractToggle').on('change', function () {
                $('#newContractFields').toggle(this.checked);
            });

            $('#newContractType').on('change', function () {
                $('#newContractEndWrap').toggle(this.value !== 'udc');
            });

            $(document).on('click', '.btnViewHistory', function () {
                const url = $(this).data('url');
                const body = $('#historyModalBody');
                body.html('<div class="text-center py-4 text-muted">Loading...</div>');
                bootstrap.Modal.getOrCreateInstance(document.getElementById('historyModal')).show();

                fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                    .then(r => r.json())
                    .then(data => {
                        if (!data.status || !data.appointment) {
                            body.html('<div class="text-danger">Unable to load history.</div>');
                            return;
                        }
                        const logs = data.appointment.logs || [];
                        if (!logs.length) {
                            body.html('<div class="text-muted text-center py-3">No activity logs yet.</div>');
                            return;
                        }
                        let html = '<ul class="list-group list-group-flush">';
                        logs.forEach(log => {
                            html += `<li class="list-group-item">
                                <div class="d-flex justify-content-between">
                                    <strong class="text-uppercase small">${log.action}</strong>
                                    <span class="text-muted small">${log.created_at || ''}</span>
                                </div>
                                <div class="small mt-1">
                                    ${log.old_meeting_at ? `<span class="text-muted me-2">Old: <s>${log.old_meeting_at}</s></span>` : ''}
                                    ${log.new_meeting_at ? `<span class="text-primary fw-semibold">New: ${log.new_meeting_at}</span>` : ''}
                                </div>
                                ${log.reason ? `<div class="small text-dark mt-1">${log.reason}</div>` : ''}
                                <div class="small text-muted mt-1">By: ${log.actor_name || log.actor_type}</div>
                            </li>`;
                        });
                        html += '</ul>';
                        body.html(html);
                    })
                    .catch(() => body.html('<div class="text-danger">Error loading history.</div>'));
            });
        });
    </script>
@endsection
