@extends('layouts.master')

@section('title', __('employee_presence.title'))

@php
    $badges = [
        'inside' => ['bg-success', '🟢'],
        'outside' => ['bg-warning text-dark', '🟠'],
        'exempt' => ['bg-info text-dark', '🔵'],
        'offline' => ['bg-secondary', '⚪'],
        'not_reporting' => ['bg-light text-dark border', '⚫'],
        'paused' => ['bg-info text-dark', '⏸️'],
    ];
    $tz = config('app.timezone');
@endphp

@section('main-content')
    <section class="content">
        @include('admin.section.flash_message')

        <nav class="page-breadcrumb d-flex align-items-center justify-content-between">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">{{ __('index.dashboard') }}</a></li>
                <li class="breadcrumb-item active" aria-current="page">{{ __('employee_presence.title') }}</li>
            </ol>
            <a href="{{ route('admin.employee-sessions.index') }}" class="btn btn-sm btn-outline-primary">{{ __('employee_sessions.title') }}</a>
        </nav>

        <div class="row g-3 mt-1 mb-3">
            @foreach($badges as $status => [$class, $icon])
                <div class="col-6 col-md">
                    <div class="card h-100">
                        <div class="card-body py-3">
                            <div class="small text-muted">{{ $icon }} {{ __('employee_presence.status_'.$status) }}</div>
                            <div class="fs-4 fw-bold">{{ $summary[$status] ?? 0 }}</div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h6 class="mb-0">{{ __('employee_presence.checked_in_now') }}</h6>
                @unless($settings['enabled'])
                    <span class="badge bg-secondary">{{ __('employee_presence.tracking_off') }}</span>
                @endunless
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead>
                        <tr>
                            <th>{{ __('employee_sessions.employee') }}</th>
                            <th>{{ __('employee_presence.status') }}</th>
                            <th>{{ __('employee_presence.distance') }}</th>
                            <th>{{ __('employee_presence.last_seen') }}</th>
                            <th>{{ __('employee_presence.phones') }}</th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse($rows as $row)
                            @php([$class, $icon] = $badges[$row->status])
                            <tr>
                                <td>
                                    <strong>{{ $row->user->name }}</strong>
                                    @if($row->user->employee_code)<div class="small text-muted">{{ $row->user->employee_code }}</div>@endif
                                    @if($row->user->branch)<div class="small text-muted">{{ $row->user->branch->name }}</div>@endif
                                </td>
                                <td>
                                    <span class="badge {{ $class }}">{{ $icon }} {{ __('employee_presence.status_'.$row->status) }}</span>
                                    @if($row->state?->status === 'outside' && $row->state->outside_since)
                                        <div class="small text-muted">{{ __('employee_presence.outside_since') }} {{ $row->state->outside_since->timezone($tz)->format('H:i') }}</div>
                                    @endif
                                    @if($row->state?->exempt_reason)
                                        <div class="small text-muted">{{ __('employee_presence.exempt_'.$row->state->exempt_reason) }}</div>
                                    @endif
                                    @if($row->status === 'paused' && $row->pause_reason)
                                        <div class="small text-muted">{{ __('employee_presence.paused_'.$row->pause_reason) }}</div>
                                    @endif
                                </td>
                                <td>
                                    @if($row->state?->last_distance_m !== null)
                                        {{ number_format($row->state->last_distance_m) }}m / {{ $row->state->allowed_radius_m }}m
                                        @if($row->state->last_latitude !== null)
                                            <a class="small ms-1" target="_blank" rel="noopener"
                                               href="https://www.google.com/maps?q={{ $row->state->last_latitude }},{{ $row->state->last_longitude }}">{{ __('employee_presence.map') }}</a>
                                        @endif
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                                <td class="text-nowrap">
                                    {{ $row->state?->last_ping_at ? $row->state->last_ping_at->timezone($tz)->format('H:i') : '-' }}
                                </td>
                                <td>
                                    {{ $row->phone_count }}
                                    @if($row->phone_count > 1 || $row->switched_today)
                                        <a href="{{ route('admin.employee-sessions.index') }}" class="badge bg-danger text-decoration-none">🔴 {{ __('employee_presence.phone_alert') }}</a>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted">{{ __('employee_presence.nobody_checked_in') }}</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <p class="small text-muted mb-0">{{ __('employee_presence.not_reporting_hint') }}</p>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header"><h6 class="mb-0">{{ __('employee_presence.events_today') }}</h6></div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                        <tr>
                            <th>{{ __('employee_sessions.time') }}</th>
                            <th>{{ __('employee_sessions.employee') }}</th>
                            <th>{{ __('employee_sessions.type') }}</th>
                            <th>{{ __('employee_presence.details') }}</th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse($events as $event)
                            <tr>
                                <td class="text-nowrap">{{ $event->occurred_at?->timezone($tz)->format('H:i') }}</td>
                                <td>{{ $event->user?->name ?? '#'.$event->user_id }}</td>
                                <td>{{ __('employee_presence.event_'.$event->event_type) }}</td>
                                <td class="small">
                                    @if($event->distance_m !== null){{ number_format($event->distance_m) }}m @endif
                                    @if($event->outside_minutes !== null)• {{ __('employee_presence.outside_minutes', ['minutes' => $event->outside_minutes]) }} @endif
                                    @if($event->exempt_reason)• {{ __('employee_presence.exempt_'.$event->exempt_reason) }} @endif
                                    @if($event->telegram_sent_at)• Telegram ✓ @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted">{{ __('employee_presence.no_events') }}</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h6 class="mb-0">{{ __('employee_presence.settings') }}</h6></div>
            <div class="card-body">
                <form method="POST" action="{{ route('admin.employee-presence.settings') }}" class="row g-3 align-items-end">
                    @csrf
                    <div class="col-md-3">
                        <div class="form-check form-switch">
                            <input type="hidden" name="enabled" value="0">
                            <input class="form-check-input" type="checkbox" id="presenceEnabled" name="enabled" value="1" {{ $settings['enabled'] ? 'checked' : '' }}>
                            <label class="form-check-label" for="presenceEnabled">{{ __('employee_presence.enable') }}</label>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="graceMinutes">{{ __('employee_presence.grace_minutes') }}</label>
                        <input type="number" min="1" max="240" class="form-control" id="graceMinutes" name="grace_minutes" value="{{ $settings['grace_minutes'] }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="signalLostMinutes">{{ __('employee_presence.signal_lost_minutes') }}</label>
                        <input type="number" min="5" max="240" class="form-control" id="signalLostMinutes" name="signal_lost_minutes" value="{{ $settings['signal_lost_minutes'] }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="pingInterval">{{ __('employee_presence.ping_interval_seconds') }}</label>
                        <input type="number" min="15" max="600" class="form-control" id="pingInterval" name="ping_interval_seconds" value="{{ $settings['ping_interval_seconds'] }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="heartbeatInterval">{{ __('employee_presence.heartbeat_seconds') }}</label>
                        <input type="number" min="30" max="1800" class="form-control" id="heartbeatInterval" name="heartbeat_seconds" value="{{ $settings['heartbeat_seconds'] }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="minDistance">{{ __('employee_presence.min_distance_meters') }}</label>
                        <input type="number" min="5" max="500" class="form-control" id="minDistance" name="min_distance_meters" value="{{ $settings['min_distance_meters'] }}" required>
                    </div>
                    <div class="col-md-4">
                        <div class="form-check form-switch">
                            <input type="hidden" name="respect_approved_leave" value="0">
                            <input class="form-check-input" type="checkbox" id="respectApprovedLeave" name="respect_approved_leave" value="1" {{ $settings['respect_approved_leave'] ? 'checked' : '' }}>
                            <label class="form-check-label" for="respectApprovedLeave">{{ __('employee_presence.respect_approved_leave') }}</label>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-check form-switch">
                            <input type="hidden" name="respect_days_off" value="0">
                            <input class="form-check-input" type="checkbox" id="respectDaysOff" name="respect_days_off" value="1" {{ $settings['respect_days_off'] ? 'checked' : '' }}>
                            <label class="form-check-label" for="respectDaysOff">{{ __('employee_presence.respect_days_off') }}</label>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-check form-switch">
                            <input type="hidden" name="working_hours_only" value="0">
                            <input class="form-check-input" type="checkbox" id="workingHoursOnly" name="working_hours_only" value="1" {{ $settings['working_hours_only'] ? 'checked' : '' }}>
                            <label class="form-check-label" for="workingHoursOnly">{{ __('employee_presence.working_hours_only') }}</label>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <button type="submit" class="btn btn-primary">{{ __('employee_presence.save') }}</button>
                    </div>
                    <div class="col-12 small text-muted">{{ __('employee_presence.settings_hint') }}</div>
                </form>
            </div>
        </div>
    </section>
@endsection
