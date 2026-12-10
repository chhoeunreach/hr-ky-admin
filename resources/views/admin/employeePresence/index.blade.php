@extends('layouts.master')
@section('title', __('employee_presence.title'))
@section('main-content')
<section class="content">
    @include('admin.section.flash_message')
    @unless($settings['enabled'])
        <div class="alert alert-info">Work-hours presence tracking is currently off. Enable it below before testing with a currently checked-in employee.</div>
    @endunless
    @unless($telegramReady)
        <div class="alert alert-warning">Telegram rule for “Left Work Zone” is not active. <a class="alert-link" href="{{ route('admin.telegram-rules.create') }}">Create Telegram Rule</a> and enable “Send Location”.</div>
    @endunless
    <nav class="page-breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">{{ __('index.dashboard') }}</a></li><li class="breadcrumb-item active">{{ __('employee_presence.title') }}</li></ol></nav>
    <div class="mb-3">
        <a class="btn btn-outline-primary" href="{{ route('admin.employee-presence.departures.index') }}">{{ __('employee_presence.departures') }}</a>
    </div>
    <p class="small text-muted">{{ __('employee_presence.zone_rules', ['accuracy' => \App\Models\EmployeePresenceState::MAX_ZONE_ACCURACY_METERS]) }}</p>
    <div class="card mb-4"><div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center"><h5>{{ __('employee_presence.title') }}</h5><div class="d-flex flex-wrap gap-2"><a class="btn btn-sm btn-primary" href="{{ route('admin.live-map') }}">Live employee map</a><a class="btn btn-sm btn-outline-primary" href="{{ route('admin.employee-presence.history') }}">View location history</a></div></div><div class="card-body table-responsive">
        <table class="table align-middle"><thead><tr><th>{{ __('index.employee') }}</th><th>{{ __('employee_presence.status') }}</th><th>{{ __('employee_presence.distance') }}</th><th>{{ __('employee_presence.last_seen') }}</th></tr></thead><tbody>
        @forelse($rows as $row)
            <tr><td><strong>{{ $row->user->name }}</strong>@if($row->user->branch)<div class="small text-muted">{{ $row->user->branch->name }}</div>@endif</td>
            <td><span class="badge {{ ['outside' => 'bg-danger', 'inside' => 'bg-primary', 'unknown' => 'bg-warning text-dark'][$row->status] ?? 'bg-secondary' }}">{{ __('employee_presence.'.$row->status) }}</span>
                @if($row->status === 'outside' && $row->state?->outside_since)<div class="small text-muted">{{ $row->state->outside_since->timezone(config('app.timezone'))->format('H:i') }}</div>@endif</td>
            <td>
                @if($row->state?->last_distance_m !== null)
                    ≈ {{ $row->state->last_distance_m }} m / {{ $row->state->allowed_radius_m }} m
                    @if($row->state->last_latitude !== null && $row->state->last_longitude !== null)
                        <a target="_blank" rel="noopener" href="https://maps.google.com/?q={{ $row->state->last_latitude }},{{ $row->state->last_longitude }}">{{ __('employee_presence.map') }}</a>
                    @endif
                    <div class="small text-muted">{{ __('employee_presence.zone_accuracy') }} {{ $row->state->last_accuracy_m > 0 ? '±'.$row->state->last_accuracy_m.' m' : '—' }}</div>
                @else
                    —
                @endif
            </td>
            <td>{{ $row->state?->last_ping_at?->timezone(config('app.timezone'))->format('H:i') ?? '-' }}</td></tr>
        @empty <tr><td colspan="4" class="text-center">{{ __('employee_presence.none') }}</td></tr> @endforelse
        </tbody></table>
    </div></div>
    <div class="card mb-4"><div class="card-header"><h5>{{ __('employee_presence.settings') }}</h5></div><div class="card-body">
        <form method="POST" action="{{ route('admin.employee-presence.settings') }}" class="row g-3">@csrf
            <div class="col-md-4 form-check form-switch ms-3"><input type="hidden" name="enabled" value="0"><input class="form-check-input" type="checkbox" id="presenceEnabled" name="enabled" value="1" {{ $settings['enabled']?'checked':'' }}><label for="presenceEnabled" class="form-check-label">{{ __('employee_presence.enabled') }}</label></div>
            @foreach(['grace_minutes','signal_lost_minutes','ping_interval_seconds','heartbeat_seconds','min_distance_meters','history_retention_days'] as $key)
                <div class="col-md-4"><label class="form-label">{{ __('employee_presence.'.$key) }}</label><input class="form-control" type="number" name="{{ $key }}" value="{{ $settings[$key] }}" required min="{{ $key==='grace_minutes'?'0':'1' }}"></div>
            @endforeach
            @foreach(['respect_approved_leave','respect_days_off','working_hours_only'] as $key)
                <div class="col-md-4 form-check form-switch ms-3"><input type="hidden" name="{{ $key }}" value="0"><input class="form-check-input" type="checkbox" id="{{ $key }}" name="{{ $key }}" value="1" {{ $settings[$key]?'checked':'' }}><label for="{{ $key }}" class="form-check-label">{{ __('employee_presence.'.$key) }}</label></div>
            @endforeach
            <div class="col-12"><button class="btn btn-primary">{{ __('employee_presence.save') }}</button><p class="small text-muted mt-2">{{ __('employee_presence.hint') }}</p></div>
        </form>
    </div></div>
    <div class="card"><div class="card-header"><h5>{{ __('employee_presence.events') }}</h5></div><div class="card-body table-responsive"><table class="table"><thead><tr><th>Time</th><th>{{ __('index.employee') }}</th><th>Event</th><th>{{ __('employee_presence.distance') }}</th><th>Telegram</th></tr></thead><tbody>
        @forelse($events as $event)<tr><td>{{ $event->occurred_at->timezone(config('app.timezone'))->format('H:i') }}</td><td>{{ $event->user?->name ?? '#'.$event->user_id }}</td><td>{{ str_replace('_',' ',$event->event_type) }}</td><td>{{ $event->distance_m }}m</td><td>{{ $event->telegram_sent_at?'✓':'—' }}</td></tr>@empty<tr><td colspan="5" class="text-center">{{ __('employee_presence.none') }}</td></tr>@endforelse
    </tbody></table></div></div>
</section>
@endsection
