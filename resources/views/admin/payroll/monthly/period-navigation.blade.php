{{-- Page switching now lives in the Payroll Center tabs; this keeps the Generate action. --}}
@can('generate_payroll') @if(request('view') !== 'list')
    <div class="monthly-payroll-period-navigation justify-content-end">
        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#monthlyPayrollGenerateModal" data-payroll-month="{{ $filters['month'] }}"><i data-feather="plus-circle" aria-hidden="true"></i>{{ __('index.monthly_payroll_generate_preview') }}</button>
    </div>
@endif @endcan
