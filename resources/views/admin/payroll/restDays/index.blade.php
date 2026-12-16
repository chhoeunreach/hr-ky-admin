@extends('layouts.master')
@section('title', __('rest_days.title'))
@section('main-content')
<section class="content">
    @include('admin.section.flash_message')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div><h4>{{ __('rest_days.title') }}</h4><p class="text-muted mb-0">{{ __('rest_days.help') }}</p></div>
        @can('view_monthly_payroll')<a href="{{ route('admin.monthly-payroll.index') }}" class="btn btn-outline-primary">{{ __('index.monthly_payroll') }}</a>@endcan
    </div>
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    @include('admin.payroll.restDays.conditions')

    <div class="row">
        <div class="col-lg-7 mb-3"><div class="card h-100"><div class="card-body">
            <h5 class="mb-3">{{ __('rest_days.general') }}</h5>
            <form method="post" action="{{ route('admin.monthly-rest-days.update') }}">
                @csrf @method('PUT')
                <fieldset @disabled(!$canEditGeneral)>
                    <input type="hidden" name="enabled" value="0">
                    <div class="form-check form-switch mb-1">
                        <input class="form-check-input" type="checkbox" role="switch" id="restEnabled" name="enabled" value="1" @checked(old('enabled', $settings->enabled))>
                        <label class="form-check-label" for="restEnabled">{{ __('rest_days.enabled') }}</label>
                    </div>
                    <p class="text-muted small">{{ __('rest_days.enabled_help') }}</p>
                    <div class="row">
                        <div class="col-md-4 mb-3"><label for="restDefault" class="form-label">{{ __('rest_days.default_days') }}</label>
                            <input id="restDefault" class="form-control" type="number" min="0" max="31" name="default_days" value="{{ old('default_days', $settings->default_days) }}" required></div>
                        <div class="col-md-4 mb-3"><label for="restStart" class="form-label">{{ __('rest_days.start_month') }}</label>
                            <input id="restStart" class="form-control" type="month" name="start_month" value="{{ old('start_month', $settings->start_month) }}" required></div>
                    </div>
                    <button class="btn btn-primary" type="submit">{{ __('rest_days.save') }}</button>
                </fieldset>
            </form>
        </div></div></div>
        @php $dayRate = 300 / ($conditions['divisor'] ?: 30); @endphp
        <div class="col-lg-5 mb-3"><div class="card h-100"><div class="card-body">
            <h5 class="mb-3">{{ __('rest_days.example', ['divisor' => $conditions['divisor'] ?: 30, 'rate' => number_format($dayRate, 2)]) }}</h5>
            <table class="table table-sm mb-0">
                <thead><tr><th>{{ __('rest_days.not_worked') }}</th><th class="text-end">{{ __('rest_days.result') }}</th></tr></thead>
                <tbody>@for($off = 0; $off <= ($conditions['reward'] === 'extra' || $conditions['cut_day_off'] > 0 ? $settings->default_days + 1 : -1); $off++)
                    @php
                        $amount = $conditions['reward'] === 'bonus' ? 0 : \App\Services\Payroll\PayrollRuleService::round(max(0, $settings->default_days - $off) * $dayRate * $settings->multiplier, $conditions['round_extra']);
                        $amount -= \App\Services\Payroll\PayrollRuleService::round(max(0, $off - $settings->default_days) * $dayRate * $conditions['cut_day_off'], $conditions['round_deduction']);
                    @endphp
                    <tr><td>{{ __('rest_days.day_off') }} {{ $off }}</td><td class="text-end">{{ $amount > 0 ? '+' : '' }}{{ number_format($amount, 2) }}</td></tr>
                @endfor
                @foreach(['unpaid_leave', 'absence'] as $type)
                    <tr><td>{{ __('rest_days.day_off') }} {{ $settings->default_days }} + {{ __('rest_days.types.'.$type) }} 1</td><td class="text-end">{{ number_format(-\App\Services\Payroll\PayrollRuleService::round($dayRate * $conditions['cut_'.$type], $conditions['round_deduction']), 2) }}</td></tr>
                @endforeach</tbody>
            </table>
            <p class="text-muted small mt-2 mb-0">{{ __('rest_days.rule_help') }}</p>
        </div></div></div>
    </div>

    <div class="row">
        @foreach(['months' => $monthRules, 'employees' => $employeeRules] as $type => $rules)
        <div class="col-lg-6 mb-3"><div class="card h-100"><div class="card-body">
            <h5>{{ __('rest_days.'.$type) }}</h5><p class="text-muted small">{{ __('rest_days.'.$type.'_help') }}</p>
            @if($type === 'employees' || $canEditGeneral)
            <form method="post" action="{{ route('admin.monthly-rest-days.rules.store') }}" class="row g-2 align-items-end mb-3">
                @csrf
                @if($type === 'employees')
                <div class="col-12"><label class="form-label" for="restEmployee">{{ __('rest_days.employee') }}</label>
                    <select id="restEmployee" name="employee_id" class="form-select" required><option value="">{{ __('rest_days.choose_employee') }}</option>
                        @foreach($employees as $employee)<option value="{{ $employee->id }}" @selected((string) old('employee_id') === (string) $employee->id)>{{ $employee->name }} · {{ $employee->employee_code ?: $employee->username }}</option>@endforeach
                    </select></div>
                @endif
                <div class="col-5"><label class="form-label" for="restMonth-{{ $type }}">{{ __('rest_days.month') }}</label>
                    <input id="restMonth-{{ $type }}" class="form-control" type="month" name="month" @required($type === 'months')></div>
                <div class="col-3"><label class="form-label" for="restDays-{{ $type }}">{{ __('rest_days.days') }}</label>
                    <input id="restDays-{{ $type }}" class="form-control" type="number" min="0" max="31" name="days" required></div>
                <div class="col-4"><button class="btn btn-primary w-100" type="submit">{{ __('rest_days.add') }}</button></div>
            </form>
            @endif
            <div class="table-responsive"><table class="table table-sm align-middle mb-0">
                <thead><tr>@if($type === 'employees')<th>{{ __('rest_days.employee') }}</th>@endif<th>{{ __('rest_days.month') }}</th><th>{{ __('rest_days.days') }}</th><th></th></tr></thead>
                <tbody>
                @forelse($rules as $rule)
                    <tr>
                        @if($type === 'employees')<td>{{ $employees->firstWhere('id', $rule->employee_id)?->name }}</td>@endif
                        <td>{{ $rule->month ?: __('rest_days.every_month') }}</td><td>{{ $rule->days }}</td>
                        <td class="text-end">@if($type === 'employees' || $canEditGeneral)
                            <form method="post" action="{{ route('admin.monthly-rest-days.rules.destroy', $rule->id) }}" onsubmit="return confirm(@js(__('rest_days.confirm_delete')))">
                                @csrf @method('DELETE')<button class="btn btn-outline-danger btn-sm" type="submit">{{ __('rest_days.delete') }}</button>
                            </form>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $type === 'employees' ? 4 : 3 }}" class="text-muted text-center">{{ __('rest_days.empty') }}</td></tr>
                @endforelse
                </tbody>
            </table></div>
        </div></div></div>
        @endforeach
    </div>
</section>
@endsection
