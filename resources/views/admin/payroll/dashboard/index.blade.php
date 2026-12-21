@extends('layouts.master')
@section('title', __('payroll_dashboard.title'))
@section('action', __('payroll_dashboard.title'))
@section('styles')
<style>
    .pd-kpi { border: 0; border-radius: 12px; height: 100%; }
    .pd-kpi .card-body { display: flex; gap: 14px; align-items: center; }
    .pd-kpi-icon { width: 46px; height: 46px; border-radius: 12px; display: grid; place-items: center; flex-shrink: 0; }
    .pd-kpi-icon svg { width: 22px; height: 22px; }
    .pd-kpi-label { font-size: .8rem; color: var(--bs-secondary-color, #6c757d); margin-bottom: 2px; }
    .pd-kpi-value { font-size: 1.35rem; font-weight: 700; line-height: 1.2; }
    .pd-kpi-sub { font-size: .75rem; color: var(--bs-secondary-color, #6c757d); }
    .pd-card { border-radius: 12px; height: 100%; }
    .pd-card .card-title { font-weight: 600; margin-bottom: 0; }
    .pd-status-row + .pd-status-row { margin-top: 14px; }
    .pd-progress { height: 8px; border-radius: 8px; }
    .pd-avatar { width: 34px; height: 34px; border-radius: 50%; object-fit: cover; }
    .pd-chart-wrap { position: relative; height: 290px; }
    .pd-table td, .pd-table th { vertical-align: middle; white-space: nowrap; }
    .pd-mini { border-radius: 10px; padding: 12px 14px; background: rgba(101, 113, 255, .06); }
</style>
@endsection
@section('main-content')
@php
    $money = fn ($v) => $currency.number_format((float) $v, 2);
    $coverage = $activeEmployees > 0 ? min(100, round($employeesWithSlip / $activeEmployees * 100)) : 0;
    $statusMeta = ['generated' => ['secondary', 'file-plus'], 'review' => ['warning', 'eye'], 'locked' => ['info', 'lock'], 'paid' => ['success', 'check-circle']];
    $records = max(1, (int) $totals->records);
    $maxBranch = max(1, (float) ($branchBreakdown->max('net') ?? 0));
@endphp
<section class="content payroll-dashboard-page">
    @include('admin.section.flash_message')

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h4 class="mb-1">{{ __('payroll_dashboard.title') }}</h4>
            <p class="text-muted small mb-0">{{ __('payroll_dashboard.subtitle', ['month' => \Carbon\Carbon::parse($month.'-01')->translatedFormat('F Y')]) }}</p>
        </div>
        <form method="get" action="{{ route('admin.payroll-dashboard.index') }}" class="d-flex flex-wrap gap-2 align-items-center">
            <input type="month" name="month" class="form-control form-control-sm" style="width:auto" value="{{ $month }}" onchange="this.form.submit()" aria-label="{{ __('index.month') }}">
            @if($branches->count() > 1)
                <select name="branch_id" class="form-select form-select-sm" style="width:auto" onchange="this.form.submit()" aria-label="{{ __('index.branch') }}">
                    <option value="">{{ __('index.all_branches') }}</option>
                    @foreach($branches as $branch)
                        <option value="{{ $branch->id }}" @selected((string) $branch->id === (string) $branchId)>{{ $branch->name }}</option>
                    @endforeach
                </select>
            @endif
            @can('view_monthly_payroll')
                <a class="btn btn-primary btn-sm" href="{{ route('admin.monthly-payroll.index', ['month' => $month, 'branch_id' => $branchId]) }}"><i data-feather="list" class="me-1" style="width:14px;height:14px"></i>{{ __('index.monthly_payroll') }}</a>
            @endcan
        </form>
    </div>

    {{-- KPI cards --}}
    <div class="row g-3 mb-3">
        @foreach([
            ['net', __('payroll_dashboard.total_net'), $money($totals->net), __('payroll_dashboard.records', ['count' => (int) $totals->records]), 'dollar-sign', 'primary'],
            ['gross', __('payroll_dashboard.total_gross'), $money($totals->gross), __('payroll_dashboard.bonus_overtime', ['amount' => $money((float) $totals->bonus + (float) $totals->overtime)]), 'trending-up', 'success'],
            ['deductions', __('payroll_dashboard.total_deductions'), $money($totals->deductions), __('payroll_dashboard.deductions_hint'), 'minus-circle', 'danger'],
            ['coverage', __('payroll_dashboard.coverage'), $employeesWithSlip.' / '.$activeEmployees, __('payroll_dashboard.coverage_hint', ['percent' => $coverage]), 'users', 'info'],
        ] as [$key, $label, $value, $sub, $icon, $color])
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card pd-kpi shadow-sm">
                    <div class="card-body">
                        <div class="pd-kpi-icon bg-{{ $color }} bg-opacity-10 text-{{ $color }}"><i data-feather="{{ $icon }}"></i></div>
                        <div class="min-w-0">
                            <div class="pd-kpi-label">{{ $label }}</div>
                            <div class="pd-kpi-value text-truncate">{{ $value }}</div>
                            <div class="pd-kpi-sub">{{ $sub }}</div>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- Trend + status --}}
    <div class="row g-3 mb-3">
        <div class="col-12 col-xl-8">
            <div class="card pd-card shadow-sm">
                <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
                    <h6 class="card-title">{{ __('payroll_dashboard.trend') }}</h6>
                    <span class="text-muted small">{{ __('payroll_dashboard.last_6_months') }}</span>
                </div>
                <div class="card-body"><div class="pd-chart-wrap"><canvas id="payrollTrendChart"></canvas></div></div>
            </div>
        </div>
        <div class="col-12 col-xl-4">
            <div class="card pd-card shadow-sm">
                <div class="card-header bg-transparent"><h6 class="card-title">{{ __('payroll_dashboard.status') }}</h6></div>
                <div class="card-body">
                    @foreach($statuses as $status => $row)
                        @php([$color, $icon] = $statusMeta[$status])
                        <div class="pd-status-row">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="d-flex align-items-center gap-2"><i data-feather="{{ $icon }}" class="text-{{ $color }}" style="width:16px;height:16px"></i>{{ __('index.'.$status) }}</span>
                                <span class="small"><strong>{{ $row['count'] }}</strong> <span class="text-muted">· {{ $money($row['amount']) }}</span></span>
                            </div>
                            <div class="progress pd-progress"><div class="progress-bar bg-{{ $color }}" role="progressbar" style="width: {{ round($row['count'] / $records * 100) }}%"></div></div>
                        </div>
                    @endforeach
                    <hr>
                    <div class="row g-2">
                        <div class="col-6"><div class="pd-mini"><div class="pd-kpi-label">{{ __('payroll_dashboard.disbursed') }}</div><strong class="text-success">{{ $money($disbursedTotal) }}</strong></div></div>
                        <div class="col-6"><div class="pd-mini"><div class="pd-kpi-label">{{ __('payroll_dashboard.remaining') }}</div><strong class="text-danger">{{ $money(max(0, (float) $totals->net - $disbursedTotal)) }}</strong></div></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Branch breakdown + advance salary --}}
    <div class="row g-3 mb-3">
        <div class="col-12 col-xl-7">
            <div class="card pd-card shadow-sm">
                <div class="card-header bg-transparent"><h6 class="card-title">{{ __('payroll_dashboard.by_branch') }}</h6></div>
                <div class="card-body">
                    @forelse($branchBreakdown as $row)
                        <div class="mb-3">
                            <div class="d-flex justify-content-between small mb-1">
                                <span class="fw-semibold">{{ $row->branch_name }} <span class="text-muted fw-normal">({{ $row->records }})</span></span>
                                <span>{{ $money($row->net) }}</span>
                            </div>
                            <div class="progress pd-progress"><div class="progress-bar bg-primary" style="width: {{ round((float) $row->net / $maxBranch * 100) }}%"></div></div>
                        </div>
                    @empty
                        <p class="text-muted text-center my-4">{{ __('payroll_dashboard.no_payslips') }}</p>
                    @endforelse
                </div>
            </div>
        </div>
        <div class="col-12 col-xl-5">
            <div class="card pd-card shadow-sm">
                <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
                    <h6 class="card-title">{{ __('index.advance_salary') }}</h6>
                    @can('view_advance_salary_list')<a class="small" href="{{ route('admin.advance-salaries.index') }}">{{ __('index.view_all') }}</a>@endcan
                </div>
                <div class="card-body">
                    <div class="row g-2">
                        <div class="col-6"><div class="pd-mini"><div class="pd-kpi-label">{{ __('payroll_dashboard.advance_pending') }}</div><strong class="fs-5">{{ (int) ($advance->pending_count ?? 0) }}</strong><div class="pd-kpi-sub">{{ $money($advance->pending_amount ?? 0) }}</div></div></div>
                        <div class="col-6"><div class="pd-mini"><div class="pd-kpi-label">{{ __('payroll_dashboard.advance_outstanding') }}</div><strong class="fs-5">{{ $money($advance->outstanding ?? 0) }}</strong><div class="pd-kpi-sub">{{ __('payroll_dashboard.advance_outstanding_hint') }}</div></div></div>
                    </div>
                    <h6 class="mt-4 mb-2 small text-uppercase text-muted">{{ __('payroll_dashboard.quick_links') }}</h6>
                    <div class="d-flex flex-wrap gap-2">
                        @can('view_payroll_list')<a class="btn btn-outline-primary btn-sm" href="{{ route('admin.employee-salary.payroll') }}">{{ __('index.payroll') }}</a>@endcan
                        @can('view_salary_list')<a class="btn btn-outline-primary btn-sm" href="{{ route('admin.employee-salaries.index') }}">{{ __('index.employee_salary') }}</a>@endcan
                        @can('view_tax_report')<a class="btn btn-outline-primary btn-sm" href="{{ route('admin.payroll.tax-report.index') }}">{{ __('index.tax_report') }}</a>@endcan
                        <a class="btn btn-outline-primary btn-sm" href="{{ route('admin.payroll-queue.index', ['month' => $month]) }}">{{ __('index.payroll_queue_system') }}</a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Top earners + recent disbursements --}}
    <div class="row g-3">
        <div class="col-12 col-xl-6">
            <div class="card pd-card shadow-sm">
                <div class="card-header bg-transparent"><h6 class="card-title">{{ __('payroll_dashboard.top_earners') }}</h6></div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0 pd-table">
                            <thead><tr><th>{{ __('index.employee') }}</th><th class="text-end">{{ __('index.net_salary') }}</th><th>{{ __('index.status') }}</th></tr></thead>
                            <tbody>
                            @forelse($topEarners as $slip)
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <img class="pd-avatar" src="{{ $slip->employee?->avatar_url }}" alt="" loading="lazy">
                                            <div><div class="fw-semibold">{{ $slip->employee?->name ?? '-' }}</div><div class="small text-muted">{{ $slip->employee?->department?->dept_name }}</div></div>
                                        </div>
                                    </td>
                                    <td class="text-end fw-semibold">{{ $money($slip->net_salary) }}</td>
                                    <td><span class="badge bg-{{ $statusMeta[$slip->status][0] ?? 'secondary' }}">{{ __('index.'.$slip->status) }}</span></td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="text-center text-muted py-4">{{ __('payroll_dashboard.no_payslips') }}</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-xl-6">
            <div class="card pd-card shadow-sm">
                <div class="card-header bg-transparent"><h6 class="card-title">{{ __('payroll_dashboard.recent_disbursements') }}</h6></div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0 pd-table">
                            <thead><tr><th>{{ __('index.employee') }}</th><th class="text-end">{{ __('payroll_dashboard.amount') }}</th><th>{{ __('payroll_dashboard.method') }}</th><th>{{ __('payroll_dashboard.time') }}</th></tr></thead>
                            <tbody>
                            @forelse($recentDisbursements as $item)
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <img class="pd-avatar" src="{{ $item->user?->avatar_url }}" alt="" loading="lazy">
                                            <span class="fw-semibold">{{ $item->user?->name ?? '-' }}</span>
                                        </div>
                                    </td>
                                    <td class="text-end fw-semibold {{ $item->status === 'reversed' ? 'text-decoration-line-through text-muted' : '' }}">{{ $money($item->net_received_salary) }}</td>
                                    <td class="text-capitalize">{{ $item->payment_method ?: '-' }}</td>
                                    <td class="small text-muted">{{ $item->disbursed_at?->format('d M, H:i') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-muted py-4">{{ __('payroll_dashboard.no_disbursements') }}</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
@endsection
@section('scripts')
<script src="{{ asset('assets/vendors/chartjs/Chart.min.js') }}"></script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const el = document.getElementById('payrollTrendChart');
        if (!el || typeof Chart === 'undefined') return;
        const trend = @json($trend);
        const currency = @json($currency);
        const fmt = v => currency + Number(v).toLocaleString(undefined, {minimumFractionDigits: 0, maximumFractionDigits: 2});
        new Chart(el, {
            type: 'bar',
            data: {
                labels: trend.labels,
                datasets: [
                    {type: 'line', label: @json(__('index.net_salary')), data: trend.net, borderColor: '#10b759', backgroundColor: '#10b759', tension: .35, pointRadius: 4, order: 0},
                    {label: @json(__('payroll_dashboard.total_gross')), data: trend.gross, backgroundColor: 'rgba(101,113,255,.75)', borderRadius: 6, maxBarThickness: 34, order: 1},
                    {label: @json(__('payroll_dashboard.total_deductions')), data: trend.deductions, backgroundColor: 'rgba(255,51,102,.6)', borderRadius: 6, maxBarThickness: 34, order: 2}
                ]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                interaction: {mode: 'index', intersect: false},
                plugins: {
                    legend: {position: 'bottom', labels: {usePointStyle: true, boxWidth: 8}},
                    tooltip: {callbacks: {label: c => c.dataset.label + ': ' + fmt(c.parsed.y)}}
                },
                scales: {
                    x: {grid: {display: false}},
                    y: {beginAtZero: true, ticks: {callback: v => fmt(v)}, grid: {color: 'rgba(128,128,128,.12)'}}
                }
            }
        });
    });
</script>
@endsection
