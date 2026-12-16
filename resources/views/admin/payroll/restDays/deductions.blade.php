{{-- Expects $payslip and $currency. Falls back to the formula when the amount has no recorded types. --}}
@php $absenceTypes = \App\Services\Payroll\MonthlyRestDayService::deductionTypes($payslip->rest_day_details, (float) $payslip->absent_deduction); @endphp
@forelse($absenceTypes as $type => $part)
    <br>{{ __('rest_days.types.'.$type) }}: {{ $part['days'] }} {{ __('rest_days.day_unit') }} = {{ $currency.number_format((float) $part['amount'], 2) }}
@empty
    {{ $payslip->rest_day_details ? __('rest_days.formula', ['divisor' => $payslip->rest_day_details['divisor'] ?? 30]) : __('index.absent_deduction_formula') }}
@endforelse
