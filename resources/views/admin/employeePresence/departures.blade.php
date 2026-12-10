@extends('layouts.master')
@section('title', __('employee_presence.departures'))

@section('main-content')
<section class="content">
    @include('admin.section.flash_message')

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <h4 class="mb-0">{{ __('employee_presence.departures') }}</h4>
        <div class="d-flex flex-wrap gap-2">
            @can('list_employee')
                <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.live-map') }}">{{ __('index.live_map') }}</a>
            @endcan
            <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.employee-presence.index') }}">{{ __('employee_presence.title') }}</a>
        </div>
    </div>
    <p class="text-muted">{{ __('employee_presence.departure_review_help') }}</p>

    <div class="card mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('admin.employee-presence.departures.index') }}" class="row g-3 align-items-end">
                <div class="col-sm-6 col-lg-3">
                    <label class="form-label" for="departure-employee">{{ __('employee_presence.employee_search') }}</label>
                    <input class="form-control" id="departure-employee" name="employee" maxlength="120" value="{{ $filters['employee'] ?? '' }}">
                </div>
                <div class="col-sm-6 col-lg-3">
                    <label class="form-label" for="departure-status">{{ __('employee_presence.status') }}</label>
                    <select class="form-select" id="departure-status" name="status">
                        @foreach ($statuses as $status)
                            <option value="{{ $status }}" @selected($filters['status'] === $status)>{{ __('employee_presence.review_'.$status) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-sm-6 col-lg-2">
                    <label class="form-label" for="departure-from">{{ __('employee_presence.date_from') }}</label>
                    <input type="date" class="form-control" id="departure-from" name="from" value="{{ $filters['from'] ?? '' }}">
                </div>
                <div class="col-sm-6 col-lg-2">
                    <label class="form-label" for="departure-to">{{ __('employee_presence.date_to') }}</label>
                    <input type="date" class="form-control" id="departure-to" name="to" value="{{ $filters['to'] ?? '' }}">
                </div>
                <div class="col-lg-2">
                    <button class="btn btn-primary" type="submit">{{ __('employee_presence.filter') }}</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">{{ __('index.employee') }}</th>
                        <th scope="col">{{ __('employee_presence.detected_at') }}</th>
                        <th scope="col">{{ __('employee_presence.departure_distance') }}</th>
                        <th scope="col">{{ __('employee_presence.status') }}</th>
                        <th scope="col">{{ __('employee_presence.review') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($events as $event)
                        @php
                            $editing = (int) old('review_event') === $event->id;
                            $badge = ['pending' => 'bg-warning text-dark', 'notified' => 'bg-success', 'unnotified' => 'bg-danger'];
                        @endphp
                        <tr>
                            <td>
                                <strong>{{ $event->user?->name ?? '#'.$event->user_id }}</strong>
                                <div class="small text-muted">{{ $event->user?->employee_code }} {{ $event->user?->branch?->name }}</div>
                            </td>
                            <td class="text-nowrap">{{ $event->occurred_at->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</td>
                            <td>
                                {{ $event->distance_m === null ? '—' : $event->distance_m.' m' }}
                                @if ($event->latitude !== null && $event->longitude !== null)
                                    <a class="d-block small" href="https://maps.google.com/?q={{ $event->latitude }},{{ $event->longitude }}" target="_blank" rel="noopener noreferrer">{{ __('employee_presence.map') }}</a>
                                @endif
                            </td>
                            <td class="text-wrap" style="min-width: 12rem; max-width: 20rem; overflow-wrap: anywhere;">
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
@endsection
