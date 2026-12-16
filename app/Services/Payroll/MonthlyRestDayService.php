<?php

namespace App\Services\Payroll;

use App\Models\Attendance;
use App\Models\EmployeePayslip;
use App\Models\EmployeePayslipAdditionalDetail;
use App\Models\SalaryComponent;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Compares the days an employee did not work with the rest days allowed in the month.
 * Unused rest days are paid, and unpaid leave and absence are deducted once no allowed rest days are
 * left to cover them. Paid leave is never deducted. The daily rate and the amount taken for each kind
 * of day come from PayrollRuleService.
 */
class MonthlyRestDayService
{
    public const COMPONENT = 'ប្រាក់ថ្ងៃថែម';

    /** Allowed rest days are used up in this order, after Day Off. */
    public const DEDUCTION_TYPES = ['unpaid_leave', 'absence', 'upcoming', 'day_off', 'not_employed'];

    private ?bool $ready = null;

    public function __construct(private PayrollRuleService $rules) {}

    /** False until the migration has been run; payroll then works as before. */
    public function ready(): bool
    {
        return $this->ready ??= Schema::hasTable('monthly_rest_day_settings')
            && Schema::hasColumn('employee_payslips', 'rest_day_details');
    }

    public function settings(): ?object
    {
        return $this->ready() ? DB::table('monthly_rest_day_settings')->where('id', 1)->first() : null;
    }

    public function appliesTo(string $month): bool
    {
        $settings = $this->settings();
        return $settings && $settings->enabled && $month >= $settings->start_month;
    }

    /** Employee for this month, then employee for every month, then month rule, then the default. */
    public function allowance(int $employeeId, string $month, int $default): int
    {
        $rules = DB::table('monthly_rest_day_overrides')
            ->where(fn ($query) => $query->where('employee_id', $employeeId)->orWhereNull('employee_id'))
            ->where(fn ($query) => $query->where('month', $month)->orWhereNull('month'))->get();
        $rule = $rules->sortByDesc(fn ($row) => ($row->employee_id ? 2 : 0) + ($row->month ? 1 : 0))->first();
        return $rule ? (int) $rule->days : $default;
    }

    /** Null when the rule is not in use for the month. */
    public function calculate(int $employeeId, string $month, float $salary): ?array
    {
        if (!$this->appliesTo($month)) return null;
        $settings = $this->settings();
        return $this->calculateWith($employeeId, $month, $salary,
            $this->allowance($employeeId, $month, (int) $settings->default_days), (float) $settings->multiplier);
    }

    public function calculateWith(int $employeeId, string $month, float $salary, int $monthlyAllowance, float $multiplier): array
    {
        $start = Carbon::createFromFormat('!Y-m', $month)->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $range = [$start->toDateString(), $end->toDateString()];
        $employee = DB::table('users')->where('id', $employeeId)->first(['company_id', 'joining_date']);
        $periods = $this->employmentPeriods($employeeId, $employee?->joining_date);
        $present = Attendance::where('user_id', $employeeId)->where('attendance_status', 1)
            ->whereBetween('attendance_date', $range)->distinct()->pluck('attendance_date')
            ->mapWithKeys(fn ($date) => [Carbon::parse($date)->toDateString() => true])->all();
        $weekends = json_decode((string) DB::table('companies')->where('id', $employee?->company_id)->value('weekend'), true);
        $weekends = array_map('intval', is_array($weekends) ? $weekends : []);
        $holidays = DB::table('holidays')->where('company_id', $employee?->company_id)->where('is_active', 1)
            ->whereBetween('event_date', $range)->pluck('event_date')->map(fn ($date) => substr($date, 0, 10))->all();
        $leaves = DB::table('leave_requests_master as leave')->leftJoin('leave_types as type', 'type.id', '=', 'leave.leave_type_id')
            ->where('leave.requested_by', $employeeId)->where('leave.status', 'approved')
            ->whereDate('leave.leave_from', '<=', $range[1])->whereDate('leave.leave_to', '>=', $range[0])
            ->get(['leave.leave_from', 'leave.leave_to', 'type.name', 'type.slug', 'type.leave_allocated'])
            ->groupBy(fn ($leave) => match (true) {
                str_contains(mb_strtolower((string) $leave->name), 'day off') || str_starts_with((string) $leave->slug, 'day-off') => 'day_off',
                // The same test as the "Is Paid" column of the leave type page.
                $leave->leave_allocated > 0 => 'paid_leave',
                default => 'unpaid_leave',
            });

        $employed = $dayOff = $paidLeave = 0;
        $types = ['unpaid_leave' => 0, 'absence' => 0, 'upcoming' => 0];
        $today = now()->toDateString();
        for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
            $date = $day->toDateString();
            $worked = isset($present[$date]);
            if (!$worked && !collect($periods)->contains(fn ($period) => $period[0] <= $date && ($period[1] === null || $period[1] >= $date))) continue;
            $employed++;
            // Company weekends and public holidays are paid days and do not use the allowance.
            if ($worked || in_array($day->dayOfWeek, $weekends, true) || in_array($date, $holidays, true)) continue;
            $covers = fn ($leave) => substr($leave->leave_from, 0, 10) <= $date && substr($leave->leave_to, 0, 10) >= $date;
            if ($leaves->get('day_off', collect())->contains($covers)) { $dayOff++; continue; }
            if ($leaves->get('paid_leave', collect())->contains($covers)) { $paidLeave++; continue; }
            $types[match (true) {
                $leaves->get('unpaid_leave', collect())->contains($covers) => 'unpaid_leave',
                $date >= $today => 'upcoming',
                default => 'absence',
            }]++;
        }
        $notWorked = $dayOff + $paidLeave + array_sum($types);
        $allowed = (int) round($monthlyAllowance * $employed / $start->daysInMonth);
        $finished = !$end->isFuture();
        $rules = $this->rules->all();
        $extra = $finished && $rules['reward'] === 'extra' ? max(0, $allowed - $notWorked) : 0;
        $notEmployed = $start->daysInMonth - $employed;
        $salary = max(0, $salary);
        $divisor = (int) $rules['divisor'] ?: $start->daysInMonth;
        $cut = fn (float $amount) => PayrollRuleService::round($amount, $rules['round_deduction']);
        $perDay = ['unpaid_leave' => $rules['cut_unpaid_leave'], 'absence' => $rules['cut_absence'], 'upcoming' => $rules['cut_absence']];
        $remaining = max(0, $allowed - $dayOff);
        $deductions = [];
        foreach ($types as $type => $days) {
            $over = max(0, $days - $remaining);
            $remaining = max(0, $remaining - $days);
            $deductions[$type] = ['days' => $over, 'amount' => $cut($salary / $divisor * $over * $perDay[$type])];
        }
        if ($rules['cut_day_off'] > 0) {
            $over = max(0, $dayOff - $allowed);
            $deductions['day_off'] = ['days' => $over, 'amount' => $cut($salary / $divisor * $over * $rules['cut_day_off'])];
        }
        $excess = array_sum(array_column($deductions, 'days'));
        // Days before joining or after leaving are not paid.
        $deductions['not_employed'] = ['days' => $notEmployed, 'amount' => $cut($salary / $start->daysInMonth * $notEmployed)];

        return [
            'allowed' => $allowed, 'not_worked' => $notWorked, 'day_off' => $dayOff, 'paid_leave' => $paidLeave,
            'leave' => $paidLeave + $types['unpaid_leave'],
            'extra' => $extra, 'excess' => $excess, 'not_employed' => $notEmployed,
            'month_finished' => $finished, 'multiplier' => $multiplier, 'daily_rate' => round($salary / $divisor, 2), 'divisor' => $divisor,
            'extra_amount' => PayrollRuleService::round($salary / $divisor * $extra * $multiplier, $rules['round_extra']),
            'deductions' => $deductions, 'deduction' => round(array_sum(array_column($deductions, 'amount')), 2),
        ];
    }

    /**
     * Deduction types with an amount, in a fixed order. Empty when the recorded amount was
     * edited, imported or capped afterwards, because the split would no longer add up to it.
     */
    public static function deductionTypes(?array $details, ?float $recorded): array
    {
        if (empty($details['deductions']) || $recorded === null || abs($details['deduction'] - $recorded) > 0.005) return [];
        return array_filter(array_map(fn ($type) => $details['deductions'][$type] ?? null,
            array_combine(self::DEDUCTION_TYPES, self::DEDUCTION_TYPES)), fn ($row) => $row && $row['days'] > 0);
    }

    public function addEarning(EmployeePayslip $payslip, array $details): void
    {
        if ($details['extra_amount'] <= 0) return;
        $component = SalaryComponent::firstOrCreate(['name' => self::COMPONENT, 'component_type' => 'earning'], [
            'value_type' => 'fixed', 'annual_component_value' => 0, 'status' => 0, 'apply_for_all' => 0,
        ]);
        EmployeePayslipAdditionalDetail::create([
            'employee_payslip_id' => $payslip->id, 'salary_component_id' => $component->id, 'amount' => $details['extra_amount'],
        ]);
    }

    /** @return array<int, array{0: string, 1: ?string}> */
    private function employmentPeriods(int $employeeId, ?string $joiningDate): array
    {
        if (Schema::hasTable('employee_employment_periods')) {
            $periods = DB::table('employee_employment_periods')->where('employee_id', $employeeId)->get(['start_date', 'end_date']);
            if ($periods->isNotEmpty()) {
                return $periods->map(fn ($row) => [substr($row->start_date, 0, 10), $row->end_date ? substr($row->end_date, 0, 10) : null])->all();
            }
        }
        return [[$joiningDate ? substr($joiningDate, 0, 10) : '0000-00-00', null]];
    }
}
