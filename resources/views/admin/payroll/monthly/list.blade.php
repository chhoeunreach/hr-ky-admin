@extends('layouts.master')
@section('title', __('index.monthly_payroll_lists'))
@section('action', __('index.monthly_payroll_lists'))
@section('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/monthly-payroll.css') }}?v={{ filemtime(public_path('assets/css/monthly-payroll.css')) }}">
@endsection
@section('main-content')
<section class="content monthly-payroll-page">
    @include('admin.section.flash_message')
    <div class="monthly-payroll-heading"><h4 class="mb-1">{{ __('index.monthly_payroll_lists') }} · {{ $year }}</h4><p class="text-muted mb-0">{{ __('index.monthly_payroll_lists_help') }}</p></div>
    @include('admin.payroll.monthly.period-navigation')
    <form method="get" action="{{ route('admin.monthly-payroll.index') }}" class="d-flex flex-wrap align-items-end gap-2 mb-3">
        <input type="hidden" name="view" value="list">
        <div class="monthly-payroll-field"><label for="payrollListYear">{{ __('index.year') }}</label><input id="payrollListYear" class="form-control" type="number" name="year" value="{{ $year }}" min="2000" max="2100" required></div>
        <div class="monthly-payroll-field"><label for="yearlyPayrollBranch">{{ __('index.branch') }}</label><select id="yearlyPayrollBranch" class="form-select" name="branch_id"><option value="">{{ __('index.all_branches') }}</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected((string) $filters['branch_id'] === (string) $branch->id)>{{ $branch->name }}</option>@endforeach</select></div>
        <button class="btn btn-primary" type="submit">{{ __('index.apply') }}</button>
    </form>
    <div class="card"><div class="card-body">
        <div class="table-responsive"><table class="table align-middle monthly-payroll-year-table">
            <thead><tr>
                @foreach(['monthly_payroll_list_number', 'month', 'branch', 'monthly_payroll_records', 'salary_table_gross', 'net_salary', 'status', 'monthly_payroll_list_created', 'action'] as $label)
                    <th>{{ __('index.'.$label) }}</th>
                @endforeach
            </tr></thead>
            <tbody>
                @forelse($lists as $list)
                    @php
                        $record = $list['record'];
                        $people = $list['summary']['records'];
                        $link = ['month' => $record->month, 'branch_id' => $record->branch_id, 'per_page' => 'all'];
                        $state = $people && $list['paid'] >= $people ? 'paid' : ($list['paid'] ? 'part' : 'unpaid');
                    @endphp
                    <tr data-payroll-list-row="{{ $record->id }}">
                        <th><a href="{{ route('admin.monthly-payroll.index', $link) }}">{{ $list['number'] }}</a></th>
                        <td>{{ $record->month }}</td>
                        <td>{{ $record->branch_name }}</td>
                        <td>{{ $people }}</td>
                        <td>{{ $record->currency.number_format((float) $list['summary']['gross'], 2) }}</td>
                        <td class="fw-semibold">{{ $record->currency.number_format((float) $list['summary']['net'], 2) }}</td>
                        <td>
                            <span class="badge {{ ['paid' => 'bg-success', 'part' => 'bg-info', 'unpaid' => 'bg-light text-secondary border'][$state] }}">{{ __('index.monthly_payroll_list_'.$state, ['paid' => $list['paid'], 'count' => $people]) }}</span>
                            @if($list['warnings'])
                                <span class="badge bg-warning text-dark">{{ __('index.monthly_payroll_list_check', ['count' => $list['warnings']]) }}</span>
                            @endif
                        </td>
                        <td>{{ $record->created_at?->format('Y-m-d H:i') }}<small class="d-block text-muted">{{ $record->generated_by_name }}</small></td>
                        <td><div class="d-flex gap-2">
                            <a class="btn btn-primary btn-sm" href="{{ route('admin.monthly-payroll.index', $link) }}">{{ __('index.monthly_payroll_list_view') }}</a>
                            @can('export_monthly_payroll')
                                <a class="btn btn-outline-secondary btn-sm" target="_blank" rel="noopener" href="{{ route('admin.monthly-payroll.index', $link + ['export' => 'print']) }}">{{ __('index.print') }}</a>
                                <a class="btn btn-outline-secondary btn-sm" href="{{ route('admin.monthly-payroll.index', $link + ['export' => 'excel']) }}">Excel</a>
                            @endcan
                        </div></td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-center py-5 text-muted">{{ __('index.monthly_payroll_lists_empty') }}</td></tr>
                @endforelse
            </tbody>
        </table></div>
        {{ $lists->links() }}
    </div></div>
    @include('admin.payroll.monthly.generate-modal')
</section>
@endsection
@section('scripts')
    <script src="{{ asset('assets/js/monthly-payroll-generate.js') }}?v={{ filemtime(public_path('assets/js/monthly-payroll-generate.js')) }}"></script>
@endsection
