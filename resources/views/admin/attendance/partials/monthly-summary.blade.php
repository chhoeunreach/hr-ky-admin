<div class="monthly-report-strip">
    <div class="monthly-report-item">
        <span class="monthly-report-label">{{ __('index.report_month') }}</span>
        <span class="monthly-report-value">{{ $month->format('F Y') }}</span>
        <span class="monthly-report-note">{{ $calendarDays[0]['date'] ?? $month->startOfMonth()->toDateString() }} to {{ $calendarDays[count($calendarDays) - 1]['date'] ?? $month->endOfMonth()->toDateString() }}</span>
    </div>
    <div class="monthly-report-item">
        <span class="monthly-report-label">{{ __('index.employees_in_view') }}</span>
        <span class="monthly-report-value">{{ number_format($summary['employees']) }}</span>
        <span class="monthly-report-note">{{ __('index.after_branch_department_filters') }}</span>
    </div>
    <div class="monthly-report-item">
        <span class="monthly-report-label">{{ __('index.calendar_days') }}</span>
        <span class="monthly-report-value">{{ count($calendarDays) }}</span>
        <span class="monthly-report-note">{{ __('index.weekend_columns_highlighted', ['count' => collect($calendarDays)->where('is_weekend', true)->count()]) }}</span>
    </div>
    <div class="monthly-report-item">
        <span class="monthly-report-label">{{ __('index.attendance_signals') }}</span>
        <span class="monthly-report-value">{{ number_format($summary['present'] + $summary['late'] + $summary['leave'] + $summary['absent']) }}</span>
        <span class="monthly-report-note">{{ __('index.attendance_signals_note') }}</span>
    </div>
    <div class="monthly-report-item">
        <span class="monthly-report-label">{{ __('index.bonus') }}</span>
        <span class="monthly-report-value">${{ number_format($summary['bonus_amount'] ?? 0, 0) }}</span>
        <span class="monthly-report-note">{{ number_format($summary['bonus_employees'] ?? 0) }} {{ __('index.employees') }}</span>
    </div>
</div>

<div class="row g-2">
    <div class="col-xl-2 col-md-4 col-sm-6">
        <button type="button"
                class="monthly-stat-card stat-employees"
                data-table-filter="all">
            <span class="monthly-stat-icon"><i data-feather="users"></i></span>
            <div>
                <p class="monthly-stat-title">{{ __('index.total_employees') }}</p>
                <p class="monthly-stat-value">{{ number_format($summary['employees']) }}</p>
                <p class="monthly-stat-subtitle">{{ __('index.all_employees') }}</p>
            </div>
        </button>
    </div>
    <div class="col-xl-2 col-md-4 col-sm-6">
        <button type="button"
                class="monthly-stat-card stat-present"
                data-table-filter="present">
            <span class="monthly-stat-icon"><i data-feather="check"></i></span>
            <div>
                <p class="monthly-stat-title">{{ __('index.present') }}</p>
                <p class="monthly-stat-value">{{ number_format($summary['present_employees'] ?? 0) }}</p>
                <p class="monthly-stat-subtitle">{{ __('index.spend_cost') }} ${{ number_format($summary['present_spend_amount'] ?? 0, 0) }}</p>
            </div>
        </button>
    </div>
    <div class="col-xl-2 col-md-4 col-sm-6">
        <button type="button"
                class="monthly-stat-card stat-late"
                data-table-filter="late">
            <span class="monthly-stat-icon"><i data-feather="clock"></i></span>
            <div>
                <p class="monthly-stat-title">{{ __('index.late') }}</p>
                <p class="monthly-stat-value">{{ number_format($summary['late_employees'] ?? 0) }}</p>
                <p class="monthly-stat-subtitle">{{ __('index.employees') }}</p>
            </div>
        </button>
    </div>
    <div class="col-xl-2 col-md-4 col-sm-6">
        <button type="button"
                class="monthly-stat-card stat-absent"
                data-table-filter="absent">
            <span class="monthly-stat-icon"><i data-feather="x"></i></span>
            <div>
                <p class="monthly-stat-title">{{ __('index.absent') }}</p>
                <p class="monthly-stat-value">{{ number_format($summary['absent_employees'] ?? 0) }}</p>
                <p class="monthly-stat-subtitle">{{ __('index.employees') }}</p>
            </div>
        </button>
    </div>
    <div class="col-xl-2 col-md-4 col-sm-6">
        <button type="button"
                class="monthly-stat-card stat-leave"
                data-table-filter="leave">
            <span class="monthly-stat-icon"><i data-feather="umbrella"></i></span>
            <div>
                <p class="monthly-stat-title">{{ __('index.on_leave') }}</p>
                <p class="monthly-stat-value">{{ number_format($summary['leave_employees'] ?? 0) }}</p>
                <p class="monthly-stat-subtitle">{{ __('index.employees') }}</p>
            </div>
        </button>
    </div>
    <div class="col-xl-2 col-md-4 col-sm-6">
        <button type="button"
                class="monthly-stat-card stat-off"
                data-table-filter="off_day">
            <span class="monthly-stat-icon"><i data-feather="calendar"></i></span>
            <div>
                <p class="monthly-stat-title">{{ __('index.off_day') }}</p>
                <p class="monthly-stat-value">{{ number_format($summary['off_day_employees'] ?? 0) }}</p>
                <p class="monthly-stat-subtitle">{{ __('index.employees') }}</p>
            </div>
        </button>
    </div>
    <div class="col-xl-2 col-md-4 col-sm-6">
        <button type="button"
                class="monthly-stat-card stat-bonus"
                data-table-filter="bonus">
            <span class="monthly-stat-icon"><i data-feather="dollar-sign"></i></span>
            <div>
                <p class="monthly-stat-title">{{ __('index.bonus') }}</p>
                <p class="monthly-stat-value">${{ number_format($summary['bonus_amount'] ?? 0, 0) }}</p>
                <p class="monthly-stat-subtitle">{{ number_format($summary['bonus_employees'] ?? 0) }} {{ __('index.employees') }}</p>
            </div>
        </button>
    </div>
    <div class="col-xl-2 col-md-4 col-sm-6">
        <button type="button"
                class="monthly-stat-card stat-not-in"
                data-table-filter="not_yet_check_in">
            <span class="monthly-stat-icon"><i data-feather="log-in"></i></span>
            <div>
                <p class="monthly-stat-title">{{ __('index.not_yet_check_in') }}</p>
                <p class="monthly-stat-value">{{ number_format($summary['not_yet_check_in_employees'] ?? 0) }}</p>
                <p class="monthly-stat-subtitle">{{ __('index.employees') }}</p>
            </div>
        </button>
    </div>
    <div class="col-xl-2 col-md-4 col-sm-6">
        <button type="button"
                class="monthly-stat-card stat-not-out"
                data-table-filter="not_yet_check_out">
            <span class="monthly-stat-icon"><i data-feather="log-out"></i></span>
            <div>
                <p class="monthly-stat-title">{{ __('index.not_yet_check_out') }}</p>
                <p class="monthly-stat-value">{{ number_format($summary['not_yet_check_out_employees'] ?? 0) }}</p>
                <p class="monthly-stat-subtitle">{{ __('index.employees') }}</p>
            </div>
        </button>
    </div>
    <div class="col-xl-2 col-md-4 col-sm-6">
        <button type="button"
                class="monthly-stat-card stat-early-out"
                data-table-filter="early_check_out">
            <span class="monthly-stat-icon"><i data-feather="log-out"></i></span>
            <div>
                <p class="monthly-stat-title">{{ __('index.early_check_out') }}</p>
                <p class="monthly-stat-value">{{ number_format($summary['early_check_out_employees'] ?? 0) }}</p>
                <p class="monthly-stat-subtitle">{{ __('index.employees') }}</p>
            </div>
        </button>
    </div>
    <div class="col-xl-2 col-md-4 col-sm-6">
        <button type="button"
                class="monthly-stat-card stat-leave-request"
                data-table-filter="leave_requests">
            <span class="monthly-stat-icon"><i data-feather="file-text"></i></span>
            <div>
                <p class="monthly-stat-title">{{ __('index.leave_request') }}</p>
                <p class="monthly-stat-value">{{ number_format($summary['leave_requests'] ?? 0) }}</p>
                <p class="monthly-stat-subtitle">{{ __('index.pending') }}</p>
            </div>
        </button>
    </div>
    <div class="col-xl-2 col-md-4 col-sm-6">
        <button type="button"
                class="monthly-stat-card stat-time-leave-request"
                data-table-filter="time_leave_requests">
            <span class="monthly-stat-icon"><i data-feather="clock"></i></span>
            <div>
                <p class="monthly-stat-title">{{ __('index.time_leave_request') }}</p>
                <p class="monthly-stat-value">{{ number_format($summary['time_leave_requests'] ?? 0) }}</p>
                <p class="monthly-stat-subtitle">{{ __('index.pending') }}</p>
            </div>
        </button>
    </div>
    <div class="col-xl-2 col-md-4 col-sm-6">
        <button type="button"
                class="monthly-stat-card stat-late-more"
                data-table-filter="late_more_than_three">
            <span class="monthly-stat-icon"><i data-feather="alert-triangle"></i></span>
            <div>
                <p class="monthly-stat-title">{{ __('index.late_three_or_more') }}</p>
                <p class="monthly-stat-value">{{ number_format($summary['late_more_than_three'] ?? 0) }}</p>
                <p class="monthly-stat-subtitle">{{ __('index.employees') }}</p>
            </div>
        </button>
    </div>
    <div class="col-xl-2 col-md-4 col-sm-6">
        <button type="button"
                class="monthly-stat-card stat-off-more"
                data-table-filter="off_day_more_than_two">
            <span class="monthly-stat-icon"><i data-feather="calendar"></i></span>
            <div>
                <p class="monthly-stat-title">{{ __('index.off_day_more_than_two') }}</p>
                <p class="monthly-stat-value">{{ number_format($summary['off_day_more_than_two'] ?? 0) }}</p>
                <p class="monthly-stat-subtitle">{{ __('index.employees') }}</p>
            </div>
        </button>
    </div>
</div>
