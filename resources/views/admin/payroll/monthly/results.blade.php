<div id="monthlyPayrollResults" aria-busy="false">
    <div class="card"><div class="card-body">
        <div class="monthly-payroll-record-state mb-2">
            <span class="badge {{ $isSavedReport ? 'bg-success' : 'bg-light text-secondary border' }}">{{ !empty($isPreview) ? __('index.monthly_payroll_preview') : __($isSavedReport ? 'index.monthly_payroll_saved_record' : 'index.monthly_payroll_not_saved') }}</span>
            @if($isSavedReport)<small class="text-muted">{{ $savedRecords->pluck('branch_name')->join(' · ') }} · {{ $savedRecords->max('created_at')->format('Y-m-d H:i') }}</small>@endif
            <span class="small text-muted ms-auto" title="{{ __('index.monthly_payroll_loan_help') }}">{{ __('index.monthly_payroll_loan_total') }}: <strong>{{ $currency.number_format((float) $summary['advance_salary'], 2) }}</strong></span>
        </div>
        @if($isSavedReport && empty($isPreview) && (auth('admin')->check() || (auth()->user()?->can('generate_payroll') && auth()->user()?->can('delete_payroll'))))
            <div class="d-flex flex-wrap gap-2 mb-2">
                @foreach($savedRecords as $savedRecord)
                    <form method="post" action="{{ route('admin.monthly-payroll.regenerate', $savedRecord->id) }}">
                        @csrf
                        <button type="submit" class="btn btn-outline-danger btn-sm" title="{{ __('index.monthly_payroll_regenerate_help') }}">{{ __('index.monthly_payroll_regenerate') }}{{ $savedRecords->count() > 1 ? ' · '.$savedRecord->branch_name : '' }}</button>
                    </form>
                @endforeach
            </div>
        @endif
        <h6 class="mb-2">{{ __('index.monthly_payroll') }} · {{ $month->format('Y-m') }}</h6>
        <p class="text-muted small">{{ __('index.monthly_payroll_commission_help') }}</p>
        @include('admin.payroll.monthly.alerts')
        <div class="table-responsive monthly-payroll-scroll">
            <table class="table monthly-payroll-table align-middle mb-0">
                @php $sheetColumns = $service->sheetColumns(); @endphp
                <thead><tr>
                    @foreach($sheetColumns as $key => $column)
                        @php
                            $help = ['cut' => __('index.monthly_payroll_deduction_help'), 'loan' => __('index.monthly_payroll_loan_help'),
                                'leave' => __('index.monthly_payroll_unpaid_help', [], 'km'), 'never_off' => __('index.monthly_payroll_attendance_bonus_help', [], 'km')][$key] ?? null;
                        @endphp
                        <th scope="col" class="{{ $column['class'] }}" @if($column['second']) colspan="2" @endif @if($help) title="{{ $help }}" @endif>{{ $column['label'] }}</th>
                    @endforeach
                </tr></thead>
                <tbody>
                    @php
                        $offset = method_exists($payslips, 'firstItem') ? ($payslips->firstItem() ?? 1) : 1;
                    @endphp
                    @forelse($payslips as $index => $payslip)
                        @php
                            $employee = $payslip->employee;
                            $values = $service->rowValues($payslip, $commissions[$payslip->employee_id] ?? [], $offset + $index);
                            $sheet = $service->sheetRow($values, $payslip, $currency);
                        @endphp
                        <tr>
                            @foreach($sheetColumns as $key => $column)
                                <td class="{{ $column['class'] }}">
                                    @if($key === 'photo')
                                        <img class="monthly-payroll-avatar" src="{{ $values['photo'] ?: asset('assets/images/img.png') }}" alt="" width="46" height="46" loading="lazy" style="--employee-avatar-ring: {{ \App\Support\EmployeeAvatar::borderColor($payslip->employee_id) }};" onerror="this.onerror=null;this.src='{{ asset('assets/images/img.png') }}';">
                                    @elseif($key === 'employee')
                                        <strong>{{ $sheet[$key]['text'] ?: '—' }}</strong>
                                        @if($values['department'] ?? null)<small class="d-block text-muted">{{ $values['department'] }}</small>@endif
                                        <small class="d-block text-muted">{{ $employee?->username }}</small>
                                        <span class="badge {{ $payslip->status === 'paid' ? 'bg-success' : 'bg-light text-secondary border' }}" title="{{ $payslip->remark }}">{{ __('index.'.$payslip->status) }}</span>
                                        @if(in_array((int) $payslip->employee_id, $importedIds ?? [], true))<span class="badge bg-info">{{ __('index.monthly_payroll_import_badge') }}</span>@endif
                                        <div class="d-flex gap-1 mt-1">
                                            @if(!$isSavedReport && empty($isPreview))
                                            @can('show_payroll_detail')<a class="btn btn-outline-primary btn-sm" data-open-employee-form data-employee-form-title="{{ __('index.employee_payslip') }} · {{ $employee?->name }}" href="{{ route('admin.employee-salary.payroll-detail', $payslip->id) }}">{{ __('index.view') }}</a>@endcan
                                            @can('edit_payroll')
                                                @if($payslip->status !== 'paid')<a class="btn btn-outline-secondary btn-sm" data-open-employee-form data-employee-form-title="{{ __('index.edit') }} · {{ $employee?->name }}" href="{{ route('admin.employee-salary.payroll-edit', $payslip->id) }}">{{ __('index.edit') }}</a>@endif
                                            @endcan
                                            @endif
                                        </div>
                                    @elseif($key === 'incentive')
                                        {{ $sheet[$key]['text'] }}
                                        @if(!$isSavedReport && empty($isPreview) && in_array($payslip->status, ['generated', 'review'], true))
                                            @can('edit_payroll')
                                                <details class="monthly-incentive-editor">
                                                    <summary>{{ __('index.monthly_payroll_incentive_edit', [], 'km') }}</summary>
                                                    <form method="post" action="{{ route('admin.monthly-payroll.incentive', $payslip->id) }}">
                                                        @csrf
                                                        <strong>{{ $values['employee'] }} · {{ $month->format('Y-m') }}</strong>
                                                        <label for="incentive-{{ $payslip->id }}">{{ __('index.monthly_payroll_incentive_amount', [], 'km') }} ({{ $currency }})</label>
                                                        <input id="incentive-{{ $payslip->id }}" class="form-control form-control-sm" type="number" name="bonus" min="0" max="999999999" step="0.01" value="{{ number_format((float) $values['bonus'], 2, '.', '') }}" required>
                                                        <input type="hidden" name="expected_bonus" value="{{ number_format((float) $values['bonus'], 2, '.', '') }}">
                                                        <input type="hidden" name="expected_net" value="{{ number_format((float) $values['net_salary'], 2, '.', '') }}">
                                                        <small>{{ __('index.monthly_payroll_incentive_help', [], 'km') }}</small>
                                                        <button class="btn btn-primary btn-sm mt-2" type="submit">{{ __('index.save', [], 'km') }}</button>
                                                    </form>
                                                </details>
                                            @endcan
                                        @endif
                                    @elseif($key === 'cut' && is_array($values['deduction_breakdown'] ?? null))
                                        <details class="monthly-deduction-details">
                                            <summary>{{ $sheet[$key]['text'] ?: $currency.'0.00' }}<small>{{ __('index.monthly_payroll_deduction_details', [], 'km') }}</small></summary>
                                            <dl>
                                                <div><dt>{{ __('index.monthly_payroll_deduction_total', [], 'km') }}</dt><dd>{{ $currency.number_format((float) $values['deduction'], 2) }}</dd></div>
                                                @foreach($values['deduction_breakdown'] as $category => $amount)
                                                    @if($category === 'unpaid_absence' && !empty($values['absence_types']))
                                                        @foreach($values['absence_types'] as $type => $part)
                                                            <div><dt>{{ __('rest_days.types.'.$type) }} · {{ $part['days'] }} {{ __('rest_days.day_unit') }}</dt><dd>{{ $currency.number_format((float) $part['amount'], 2) }}</dd></div>
                                                        @endforeach
                                                        @continue
                                                    @endif
                                                    <div><dt>{{ __('index.monthly_payroll_deduction_'.$category, [], 'km') }}</dt><dd>{{ $currency.number_format((float) $amount, 2) }}</dd></div>
                                                @endforeach
                                            </dl>
                                        </details>
                                    @elseif($key === 'rest' && is_array($values['rest_day_details'] ?? null))
                                        @php $restDays = $values['rest_day_details']; @endphp
                                        <details class="monthly-deduction-details">
                                            <summary>{{ $values[$key] }}<small>{{ $restDays['extra'] > 0 ? __('rest_days.extra').' '.$restDays['extra'].' · +'.$currency.number_format((float) $restDays['extra_amount'], 2) : ($restDays['excess'] > 0 ? __('rest_days.excess').' '.$restDays['excess'] : __('rest_days.details')) }}</small></summary>
                                            <dl>
                                                @foreach(['allowed', 'not_worked', 'day_off', 'paid_leave', 'extra', 'daily_rate', 'extra_amount', 'excess', 'not_employed'] as $field)
                                                    <div><dt>{{ __('rest_days.'.$field) }}</dt><dd>{{ in_array($field, ['daily_rate', 'extra_amount'], true) ? $currency.number_format((float) $restDays[$field], 2) : $restDays[$field] }}</dd></div>
                                                @endforeach
                                                @unless($restDays['month_finished'])<div><dt>{{ __('rest_days.month_open') }}</dt></div>@endunless
                                            </dl>
                                        </details>
                                    @else
                                        {{ ($sheet[$key]['text'] ?? '') === '' ? '—' : $sheet[$key]['text'] }}
                                        @foreach($sheet[$key]['notes'] ?? [] as $note)
                                            <small class="d-block text-muted">{{ $note }}</small>
                                        @endforeach
                                        @if($key === 'salary' && empty($isPreview) && isset($changedSalaries[$payslip->employee_id]))
                                            <small class="d-block text-danger">{{ __('index.monthly_payroll_changed_now', ['amount' => $currency.number_format($changedSalaries[$payslip->employee_id]['new'], 2)]) }}</small>
                                        @endif
                                    @endif
                                </td>
                                @if($column['second'])
                                    <td class="{{ $key === 'leave' ? 'money deduction' : '' }}">{{ $sheet[$key]['second'] ?: '—' }}</td>
                                @endif
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($sheetColumns) + count(array_filter(array_column($sheetColumns, 'second'))) }}" class="text-center py-5 text-muted">{{ __('index.monthly_payroll_empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="monthly-payroll-footer mt-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <small class="text-muted">{{ __('index.showing') }} {{ $payslips->count() ? $offset : 0 }} {{ __('index.to') }} {{ $payslips->count() ? $offset+$payslips->count()-1 : 0 }} {{ __('index.of') }} {{ $summary['records'] }}</small>
            @if(method_exists($payslips,'links')){{ $payslips->links() }}@endif
        </div>
    </div></div>
</div>
