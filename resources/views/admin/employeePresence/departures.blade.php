@extends('layouts.master')
@section('title', __('employee_presence.departures'))

@section('main-content')
<section class="content">
    @include('admin.section.flash_message')

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <h4 class="mb-0">{{ __('employee_presence.departures') }}</h4>
        <div class="d-flex flex-wrap gap-2">
            @can('view_employee_presence')
                <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.live-map') }}">{{ __('index.live_map') }}</a>
            @endcan
            <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.employee-presence.index') }}">{{ __('employee_presence.title') }}</a>
        </div>
    </div>
    <p class="text-muted">{{ __('employee_presence.departure_review_help') }}</p>

    @php
        $hasDepartureFilters = filled($filters['search'] ?? '')
            || filled($filters['branch_id'] ?? null)
            || filled($filters['department_id'] ?? null)
            || filled($filters['from'] ?? null)
            || filled($filters['to'] ?? null)
            || ($filters['status'] ?? 'pending') !== 'pending';
    @endphp
    <div class="directory-filter-panel mb-4">
        @include('admin.section.directory-filter-heading', ['directoryCollapse' => 'departureFilterCollapse', 'directoryExpanded' => $hasDepartureFilters])
        <div id="departureFilterCollapse" class="collapse{{ $hasDepartureFilters ? ' show' : '' }}">
            <form method="GET" action="{{ route('admin.employee-presence.departures.index') }}" class="directory-filter-form" id="departureFilterForm">
                <input type="hidden" name="search" value="{{ $filters['search'] }}">
                <div class="row g-3 align-items-end">
                    @if ($branchOptions->count() > 1)
                        <div class="col-xl-3 col-md-6">
                            <label class="form-label" for="departure-branch">{{ __('index.branch') }}</label>
                            <select class="form-select" id="departure-branch" name="branch_id">
                                <option value="">{{ __('index.all_branches') }}</option>
                                @foreach ($branchOptions as $branch)
                                    <option value="{{ $branch->id }}" @selected((string) ($filters['branch_id'] ?? '') === (string) $branch->id)>{{ $branch->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    <div class="col-xl-3 col-md-6">
                        <label class="form-label" for="departure-department">{{ __('index.department') }}</label>
                        <select class="form-select" id="departure-department" name="department_id">
                            <option value="">{{ __('index.all_departments') }}</option>
                            @foreach ($departmentOptions as $department)
                                <option value="{{ $department->id }}" data-branch-id="{{ $department->branch_id }}" @selected((string) ($filters['department_id'] ?? '') === (string) $department->id)>
                                    {{ $branchOptions->count() > 1 ? $department->branch?->name.' · ' : '' }}{{ $department->dept_name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-xl-3 col-md-6">
                        <label class="form-label" for="departure-status">{{ __('employee_presence.status') }}</label>
                        <select class="form-select" id="departure-status" name="status">
                            @foreach ($statuses as $status)
                                <option value="{{ $status }}" @selected($filters['status'] === $status)>{{ __('employee_presence.review_'.$status) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-xl-3 col-md-6">
                        <label class="form-label" for="departure-from">{{ __('employee_presence.date_from') }}</label>
                        <input type="date" class="form-control" id="departure-from" name="from" value="{{ $filters['from'] ?? '' }}">
                    </div>
                    <div class="col-xl-3 col-md-6">
                        <label class="form-label" for="departure-to">{{ __('employee_presence.date_to') }}</label>
                        <input type="date" class="form-control" id="departure-to" name="to" value="{{ $filters['to'] ?? '' }}">
                    </div>
                </div>
                @include('admin.section.directory-filter-actions', ['directoryResetUrl' => route('admin.employee-presence.departures.index')])
            </form>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        @include('admin.section.directory-toolbar', [
            'directoryTable' => 'departureTable',
            'directoryForm' => 'departureFilterForm',
            'directorySearch' => 'departureListSearch',
            'directoryRecords' => $events,
            'directoryTitle' => __('employee_presence.departures'),
            'directoryIcon' => 'map-pin',
            'directoryPermission' => 'attendance_setting',
            'directoryCanAdd' => false,
            'directoryDefaultSize' => '25',
            'directoryCurrentSize' => $filters['per_page'],
            'directoryPageSizes' => [25, 50, 100, 200, 500, 'all'],
            'directorySearchKey' => 'search',
            'directorySearchPlaceholder' => __('employee_presence.employee_search'),
            'directoryLive' => false,
        ])
        <div class="table-responsive">
            <table class="table align-middle mb-0" id="departureTable">
                <thead>
                    <tr>
                        <th scope="col">{{ __('index.employee') }}</th>
                        <th scope="col">{{ __('employee_presence.detected_at') }}</th>
                        <th scope="col">{{ __('employee_presence.departure_distance') }}</th>
                        <th scope="col">{{ __('employee_presence.status') }}</th>
                        <th scope="col" class="no-sort">{{ __('employee_presence.review') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($events as $event)
                        @php
                            $editing = (int) old('review_event') === $event->id;
                            $badge = ['pending' => 'bg-warning text-dark', 'notified' => 'bg-success', 'unnotified' => 'bg-danger'];
                        @endphp
                        <tr>
                            <td data-sort-value="{{ strtolower($event->user?->name ?? '#'.$event->user_id) }}">
                                <strong>{{ $event->user?->name ?? '#'.$event->user_id }}</strong>
                                <div class="small text-muted">{{ $event->user?->employee_code }} {{ $event->user?->branch?->name }}</div>
                            </td>
                            <td class="text-nowrap" data-sort-value="{{ $event->occurred_at->toIso8601String() }}">{{ $event->occurred_at->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</td>
                            <td data-sort-value="{{ $event->distance_m ?? '' }}">
                                {{ $event->distance_m === null ? '—' : $event->distance_m.' m' }}
                                @if ($event->latitude !== null && $event->longitude !== null)
                                    <a class="d-block small" href="https://maps.google.com/?q={{ $event->latitude }},{{ $event->longitude }}" target="_blank" rel="noopener noreferrer">{{ __('employee_presence.map') }}</a>
                                @endif
                            </td>
                            <td class="text-wrap" data-sort-value="{{ $event->review_status }}" style="min-width: 12rem; max-width: 20rem; overflow-wrap: anywhere;">
                                <span class="badge {{ $badge[$event->review_status] }}">{{ __('employee_presence.review_'.$event->review_status) }}</span>
                                @if ($event->reviewed_at)
                                    <div class="small text-muted mt-1">{{ $event->reviewer_name }} · {{ $event->reviewed_at->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</div>
                                @endif
                                @if ($event->review_note)
                                    <div class="small mt-1">{{ $event->review_note }}</div>
                                @endif
                            </td>
                            <td>
                                <details @if ($editing) open @endif>
                                    <summary class="text-primary">{{ __('employee_presence.review') }}</summary>
                                    <form method="POST" action="{{ route('admin.employee-presence.departures.update', $event) }}" class="mt-2" style="min-width: 12rem;">
                                        @csrf
                                        @method('PUT')
                                        <input type="hidden" name="review_event" value="{{ $event->id }}">
                                        <label class="form-label" for="outcome-{{ $event->id }}">{{ __('employee_presence.review_outcome') }}</label>
                                        <select id="outcome-{{ $event->id }}" name="review_status" class="form-select form-select-sm mb-2" required>
                                            <option value="">{{ __('employee_presence.select_outcome') }}</option>
                                            @foreach ($outcomes as $outcome)
                                                <option value="{{ $outcome }}" @selected(($editing ? old('review_status') : $event->review_status) === $outcome)>{{ __('employee_presence.review_'.$outcome) }}</option>
                                            @endforeach
                                        </select>
                                        <label class="form-label" for="note-{{ $event->id }}">{{ __('employee_presence.review_note') }}</label>
                                        <textarea id="note-{{ $event->id }}" name="review_note" class="form-control form-control-sm mb-2" rows="2" maxlength="1000">{{ $editing ? old('review_note') : $event->review_note }}</textarea>
                                        <button class="btn btn-sm btn-primary" type="submit">{{ __('employee_presence.save') }}</button>
                                    </form>
                                </details>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">{{ __('employee_presence.no_departures') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($events->hasPages())
            <div class="card-footer">{{ $events->links() }}</div>
        @endif
    </div>
</section>
<script>
    (() => {
        const branch = document.getElementById('departure-branch');
        const department = document.getElementById('departure-department');
        if (!branch || !department) return;

        const filterDepartments = () => {
            const branchId = branch.value;
            [...department.options].forEach(option => {
                if (!option.dataset.branchId) return;
                option.hidden = Boolean(branchId) && option.dataset.branchId !== branchId;
            });
            const selected = department.selectedOptions[0];
            if (selected?.hidden) department.value = '';
        };

        branch.addEventListener('change', filterDepartments);
        filterDepartments();
    })();
</script>
@endsection
