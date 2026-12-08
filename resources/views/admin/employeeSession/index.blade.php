@extends('layouts.master')

@section('title', __('employee_sessions.title'))

@section('main-content')
    <section class="content">
        @include('admin.section.flash_message')

        <nav class="page-breadcrumb d-flex align-items-center justify-content-between">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">{{ __('index.dashboard') }}</a></li>
                <li class="breadcrumb-item active" aria-current="page">{{ __('employee_sessions.title') }}</li>
            </ol>
        </nav>

        <div class="alert alert-info mt-3">{{ __('employee_sessions.policy_note') }}</div>

        <div class="card mb-4">
            <div class="card-header"><h6 class="mb-0">{{ __('employee_sessions.multi_device_heading') }}</h6></div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                        <tr>
                            <th>{{ __('employee_sessions.employee') }}</th>
                            <th>{{ __('employee_sessions.phones') }}</th>
                            <th class="text-center">{{ __('index.action') }}</th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse($employees as $employee)
                            <tr>
                                <td>
                                    <strong>{{ $employee->name }}</strong>
                                    @if($employee->employee_code)<div class="small text-muted">{{ $employee->employee_code }}</div>@endif
                                    @if($employee->branch)<div class="small text-muted">{{ $employee->branch->name }}</div>@endif
                                </td>
                                <td>
                                    <ol class="mb-0 ps-3">
                                        @foreach($employee->active_sessions as $index => $session)
                                            <li>
                                                {{ $session->device_name ?: __('employee_sessions.unknown_phone') }}
                                                @if($session->platform)<span class="text-muted">({{ $session->platform }})</span>@endif
                                                <span class="small text-muted">– {{ __('employee_sessions.signed_in_at') }} {{ $session->created_at ? \Carbon\Carbon::parse($session->created_at)->timezone(config('app.timezone'))->format('d/m/Y H:i') : '-' }}</span>
                                                @if($index === 0)<span class="badge bg-success ms-1">{{ __('employee_sessions.latest') }}</span>@endif
                                            </li>
                                        @endforeach
                                    </ol>
                                </td>
                                <td class="text-center text-nowrap">
                                    <form method="POST" action="{{ route('admin.employee-sessions.keep-latest', $employee->id) }}" class="d-inline"
                                          onsubmit="return confirm(@js(__('employee_sessions.confirm_keep_latest', ['name' => $employee->name])));">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-primary">{{ __('employee_sessions.keep_latest') }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.employee-sessions.clear-all', $employee->id) }}" class="d-inline"
                                          onsubmit="return confirm(@js(__('employee_sessions.confirm_clear_all', ['name' => $employee->name])));">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-outline-danger">{{ __('employee_sessions.clear_all') }}</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-center text-muted">{{ __('employee_sessions.no_multi_device') }}</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h6 class="mb-0">{{ __('employee_sessions.switch_heading') }}</h6></div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                        <tr>
                            <th>{{ __('employee_sessions.time') }}</th>
                            <th>{{ __('employee_sessions.employee') }}</th>
                            <th>{{ __('employee_sessions.type') }}</th>
                            <th>{{ __('employee_sessions.from_to') }}</th>
                            <th>{{ __('employee_sessions.reasons') }}</th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse($recentSwitches as $event)
                            <tr class="{{ $event->is_suspicious ? 'table-warning' : '' }}">
                                <td class="text-nowrap">{{ $event->occurred_at?->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</td>
                                <td>{{ $event->user?->name ?? '#'.$event->user_id }}</td>
                                <td>{{ __('employee_sessions.type_'.$event->event_type) }}</td>
                                <td>{{ $event->from_device_name ?: __('employee_sessions.unknown_phone') }} → {{ $event->to_device_name ?: __('employee_sessions.unknown_phone') }}</td>
                                <td>
                                    @forelse($event->reasons ?? [] as $reason)
                                        <span class="badge bg-warning text-dark">{{ __('employee_sessions.reason_'.$reason) }}</span>
                                    @empty
                                        <span class="text-muted">-</span>
                                    @endforelse
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted">{{ __('employee_sessions.no_switches') }}</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>
@endsection
