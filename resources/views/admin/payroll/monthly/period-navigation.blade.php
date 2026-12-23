<div class="monthly-payroll-period-navigation">
    <nav class="monthly-payroll-period-tabs" aria-label="{{ __('index.monthly_payroll_period') }}">
        <a class="{{ request('view') === 'generate' || !request('view') ? 'active' : '' }}" @if(request('view') === 'generate' || !request('view')) aria-current="page" @endif href="{{ route('admin.monthly-payroll.index', ['view' => 'generate', 'month' => $filters['month'], 'branch_id' => $filters['branch_id'], 'department_id' => $filters['department_id']]) }}">Generate Payroll</a>
        <a class="{{ request('view') === 'yearly' ? 'active' : '' }}" @if(request('view') === 'yearly') aria-current="page" @endif href="{{ route('admin.monthly-payroll.index', ['view' => 'yearly', 'year' => $year ?? substr($filters['month'], 0, 4), 'branch_id' => $filters['branch_id'], 'department_id' => $filters['department_id']]) }}">{{ __('index.monthly_payroll_yearly') }}</a>
        <a class="{{ request('view') === 'list' ? 'active' : '' }}" @if(request('view') === 'list') aria-current="page" @endif href="{{ route('admin.monthly-payroll.index', ['view' => 'list', 'year' => $year ?? substr($filters['month'], 0, 4), 'branch_id' => $filters['branch_id']]) }}">Saved Payroll Lists</a>
    </nav>
    @can('generate_payroll') @if(request('view') !== 'list')
        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#monthlyPayrollGenerateModal" data-payroll-month="{{ $filters['month'] }}"><i data-feather="plus-circle" aria-hidden="true"></i>{{ __('index.monthly_payroll_generate_preview') }}</button>
    @endif @endcan
</div>
