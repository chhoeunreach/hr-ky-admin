{{-- Shared header for Payroll Center: Overview, Current Run, Yearly Summary and History. --}}
@php
    $pcView = request('view');
    $pcActive = request()->routeIs('admin.payroll-dashboard.*') ? 'overview'
        : ($pcView === 'list' ? 'history' : ($pcView === 'yearly' ? 'yearly' : 'run'));
    $pcMonth = request('month') ?: now()->format('Y-m');
    $pcYear = request('year') ?: substr($pcMonth, 0, 4);
    $pcBranch = request('branch_id');
    $pcIsAdmin = auth('admin')->check();
    $pcCanOverview = $pcIsAdmin || \Illuminate\Support\Facades\Gate::any(['view_monthly_payroll', 'view_payroll_list']);
    $pcCanMonthly = $pcIsAdmin || \Illuminate\Support\Facades\Gate::allows('view_monthly_payroll');
    $pcTabs = array_filter([
        'overview' => $pcCanOverview ? [__('index.payroll_center_overview'), 'pie-chart', route('admin.payroll-dashboard.index', array_filter(['month' => $pcMonth, 'branch_id' => $pcBranch]))] : null,
        'run' => $pcCanMonthly ? [__('index.payroll_center_current_run'), 'play-circle', route('admin.monthly-payroll.index', array_filter(['month' => $pcMonth, 'branch_id' => $pcBranch]))] : null,
        'yearly' => $pcCanMonthly ? [__('index.payroll_center_yearly'), 'bar-chart-2', route('admin.monthly-payroll.index', array_filter(['view' => 'yearly', 'year' => $pcYear, 'branch_id' => $pcBranch]))] : null,
        'history' => $pcCanMonthly ? [__('index.payroll_center_history'), 'archive', route('admin.monthly-payroll.index', array_filter(['view' => 'list', 'year' => $pcYear, 'branch_id' => $pcBranch]))] : null,
    ]);
@endphp
<style>
    .payroll-center-header { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 12px; margin-bottom: 16px; padding-bottom: 0; border-bottom: 1px solid var(--bs-border-color, #e2e8f0); }
    .payroll-center-title h4 { margin: 0 0 2px; font-weight: 700; }
    .payroll-center-title p { margin: 0 0 10px; color: #64748b; font-size: 13px; }
    .payroll-center-tabs { display: flex; flex-wrap: wrap; gap: 4px; margin: 0; padding: 0; list-style: none; }
    .payroll-center-tabs a { display: inline-flex; align-items: center; gap: 7px; padding: 9px 16px; margin-bottom: -1px; border-bottom: 2px solid transparent; color: #475569; font-size: 13px; font-weight: 600; text-decoration: none; }
    .payroll-center-tabs a:hover { color: var(--bs-primary, #0f766e); }
    .payroll-center-tabs a.active { color: var(--bs-primary, #0f766e); border-bottom-color: var(--bs-primary, #0f766e); }
    .payroll-center-tabs svg { width: 15px; height: 15px; }
    @media print { .payroll-center-header { display: none !important; } }
</style>
<div class="payroll-center-header">
    <div class="payroll-center-title">
        <h4>{{ __('index.payroll_center') }}</h4>
        <p>{{ __('index.payroll_center_subtitle') }}</p>
    </div>
    <nav aria-label="{{ __('index.payroll_center') }}">
        <ul class="payroll-center-tabs">
            @foreach($pcTabs as $key => [$label, $icon, $url])
                <li>
                    <a href="{{ $url }}" class="{{ $pcActive === $key ? 'active' : '' }}" @if($pcActive === $key) aria-current="page" @endif>
                        <i data-feather="{{ $icon }}" aria-hidden="true"></i>{{ $label }}
                    </a>
                </li>
            @endforeach
        </ul>
    </nav>
</div>
