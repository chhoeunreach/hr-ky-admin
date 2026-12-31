<?php

namespace App\Services\Payroll;

use App\Helpers\AppHelper;

use App\Models\EmployeePayslip;
use App\Models\SellOutReport;
use App\Models\MonthlyPayrollRecord;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MonthlyPayrollReportService
{
    public function report(array $filters): array
    {
        $month = Carbon::createFromFormat('!Y-m', $filters['month']);
        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();
        $branchIds = AppHelper::branchIdsForFilter(AppHelper::employeeBranchFilter($filters['branch_id']));
        if (empty($filters['live'])) {
            $savedRecords = MonthlyPayrollRecord::where('month', $filters['month'])
                ->when($branchIds !== null, fn ($query) => $query->whereIn('branch_id', $branchIds))->orderBy('branch_id')->get();
            if ($savedRecords->isNotEmpty()) return $this->savedReport($savedRecords, $filters);
        }
        $query = EmployeePayslip::withoutGlobalScope('branch')->where('salary_cycle', 'monthly')
            ->whereBetween('salary_from', [$start->toDateString(), $end->toDateString()])
            ->whereHas('employee', function ($employee) use ($filters, $branchIds) {
                $employee->withTrashed()
                    ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
                    ->when($filters['department_id'], fn ($q, $id) => $q->where('department_id', $id))
                    ->when($filters['q'], fn ($q, $term) => $q->where(function ($search) use ($term) {
                        $search->where('name', 'like', '%'.$term.'%')->orWhere('username', 'like', '%'.$term.'%')
                            ->orWhere('employee_code', 'like', '%'.$term.'%');
                    }));
            })->when($filters['status'], fn ($q, $status) => $q->where('status', $status));

        $summary = ['records' => (clone $query)->count(), 'gross' => (clone $query)->sum('gross_salary'),
            'net' => (clone $query)->sum('net_salary'), 'bonus' => (clone $query)->sum('bonus')];
        $loans = app(MonthlyPayrollLoanService::class)->amounts($filters['month'], (clone $query)->distinct()->pluck('employee_id'));
        $summary['advance_salary'] = round(array_sum($loans), 2);
        $sales = SellOutReport::query()->whereIn('user_id', (clone $query)->select('employee_id'))
            ->whereBetween('created_at', [$start, $end])
            ->selectRaw('user_id, service_type, SUM(commission) as commission_total')
            ->groupBy('user_id', 'service_type')->get();
        $commissionTypes = [];
        $commissions = [];
        foreach ($sales as $sale) {
            $type = trim((string) $sale->service_type) ?: SellOutReport::DEFAULT_SERVICE_TYPE;
            $commissionTypes[$type] = $type;
            $commissions[$sale->user_id][$type] = round(($commissions[$sale->user_id][$type] ?? 0) + (float) $sale->commission_total, 2);
        }
        ksort($commissionTypes);
        $summary['commission'] = array_sum(array_map('array_sum', $commissions));
        $query->with(['employee' => fn ($q) => $q->withTrashed()->with(['branch', 'department']),
            'payslipDetail.salaryComponent', 'additionalData.salaryComponent']);
        // HEX keeps the same order as the PHP sort of saved records, whatever the database collation.
        $department = '(select %s from users u left join departments d on d.id = u.department_id where u.id = employee_payslips.employee_id)';
        $query->orderByRaw(sprintf($department, "case when coalesce(d.dept_name, '') = '' then 1 else 0 end"))
            ->orderByRaw(sprintf($department, 'hex(d.dept_name)'))->orderBy('employee_id')->orderBy('id');
        $payslips = $filters['per_page'] === 'all' || $filters['export']
            ? $query->get() : $query->paginate((int) $filters['per_page'])->withQueryString();
        $this->loadSalaryParts($payslips, $end);
        $counts = app(MonthlyAttendanceCountService::class)->counts($filters['month'], collect($payslips instanceof LengthAwarePaginator ? $payslips->items() : $payslips)->pluck('employee_id'));
        foreach ($payslips as $payslip) {
            $payslip->setAttribute('attendance_counts', $counts[$payslip->employee_id] ?? null);
            $payslip->setAttribute('monthly_loan_amount', $loans[$payslip->employee_id] ?? 0.0);
        }
        $listed = EmployeePayslip::withoutGlobalScope('branch')->with(['employee' => fn ($q) => $q->withTrashed()])
            ->whereIn('id', (clone $query)->reorder()->pluck('id'))->get(['id', 'employee_id', 'gross_salary', 'net_salary']);
        $alerts = $this->alerts($listed->map(fn ($payslip) => [
            'employee' => $payslip->employee?->only(['id', 'name', 'username', 'branch_id']) ?? [],
            'gross' => (float) $payslip->gross_salary, 'net' => (float) $payslip->net_salary,
        ]));

        return compact('month', 'payslips', 'summary', 'commissionTypes', 'commissions', 'alerts') + [
            'columns' => $this->columns(), 'isSavedReport' => false, 'savedRecords' => collect(),
        ];
    }

    public function savedReport($records, array $filters): array
    {
        $loanService = app(MonthlyPayrollLoanService::class);
        $rows = $records->flatMap(fn ($record) => ($record->options['loan_amount_source'] ?? null) === MonthlyPayrollLoanService::SOURCE
            ? $record->rows : $loanService->correctedRows($record->month, $record->rows))->filter(function ($row) use ($filters) {
            if (!empty($filters['department_id']) && ($row['employee']['department_id'] ?? null) != $filters['department_id']) return false;
            if (!empty($filters['status']) && ($row['attributes']['status'] ?? null) !== $filters['status']) return false;
            $term = trim((string) ($filters['q'] ?? ''));
            if ($term === '') return true;
            foreach (['name', 'english_name', 'username', 'employee_code'] as $key) {
                if (mb_stripos((string) ($row['employee'][$key] ?? ''), $term) !== false) return true;
            }
            return false;
        })->sort(fn ($a, $b) => $this->departmentOrder($a) <=> $this->departmentOrder($b)
            ?: $a['attributes']['employee_id'] <=> $b['attributes']['employee_id'])->values();
        $summary = ['records' => $rows->count(), 'gross' => 0, 'net' => 0, 'bonus' => 0, 'commission' => 0,
            'advance_salary' => $loanService->totalRows($rows)];
        foreach ($rows as $row) {
            foreach (['gross' => 'gross_salary', 'net' => 'net_salary', 'bonus' => 'bonus'] as $key => $field) {
                $summary[$key] += (float) ($row['values'][$field] ?? 0);
            }
            $summary['commission'] += (float) ($row['commission_total'] ?? 0);
        }
        $ids = $rows->pluck('attributes.employee_id')->unique()->values();
        $display = empty($filters['totals_only']);
        // Employment length is not money, so it follows the employee's current joining date.
        $joined = $display ? DB::table('users')->whereIn('id', $ids)->pluck('joining_date', 'id') : [];
        // Lists saved before the scan counts existed read them from attendance.
        $uncounted = $display ? $rows->filter(fn ($row) => !isset($row['values']['attendance_counts']))->pluck('attributes.employee_id') : collect();
        $counts = app(MonthlyAttendanceCountService::class)->counts($filters['month'], $uncounted);
        $payslips = $rows->map(function ($row) use ($joined, $counts) {
            $payslip = (new EmployeePayslip())->forceFill($row['attributes']);
            $row['values']['attendance_counts'] ??= $counts[$row['attributes']['employee_id']] ?? null;
            $payslip->setRelation('employee', (new User())->forceFill(($row['employee'] ?? []) + ['joining_date' => $joined[$row['attributes']['employee_id']] ?? null]));
            $payslip->setAttribute('monthly_saved_values', $row['values']);
            return $payslip;
        });
        $alerts = $this->alerts($rows->map(fn ($row) => [
            'employee' => $row['employee'] ?? [],
            'gross' => (float) ($row['values']['gross_salary'] ?? 0), 'net' => (float) ($row['values']['net_salary'] ?? 0),
        ]));
        if (($filters['per_page'] ?? 'all') !== 'all' && empty($filters['export'])) {
            $page = LengthAwarePaginator::resolveCurrentPage();
            $perPage = (int) $filters['per_page'];
            $payslips = new LengthAwarePaginator($payslips->forPage($page, $perPage)->values(), $payslips->count(), $perPage, $page,
                ['path' => LengthAwarePaginator::resolveCurrentPath(), 'query' => request()->query()]);
        }
        return [
            'month' => Carbon::createFromFormat('!Y-m', $filters['month']), 'payslips' => $payslips, 'summary' => $summary, 'alerts' => $alerts,
            // Keep the requested sheet layout consistent even for older snapshots.
            // Financial values still come exclusively from each saved record.
            'columns' => $this->columns(), 'commissions' => [], 'commissionTypes' => [],
            'savedRecords' => $records, 'isSavedReport' => true, 'savedCurrency' => $records->first()->currency,
        ];
    }

    /** Departments repeat in every branch, so rows are grouped by name. Employees without one come last. */
    private function departmentOrder(array $row): array
    {
        $name = (string) ($row['values']['department'] ?? '');
        return [$name === '' ? 1 : 0, bin2hex($name)];
    }

    private function alerts($rows): array
    {
        return [
            'negative' => $rows->filter(fn ($row) => round($row['net'], 2) < 0)->values()->all(),
            'zero' => $rows->filter(fn ($row) => round($row['gross'], 2) <= 0)->values()->all(),
            'employee_ids' => $rows->pluck('employee.id')->filter()->unique()->values()->all(),
            'branch_ids' => $rows->pluck('employee.branch_id')->filter()->unique()->values()->all(),
        ];
    }

    /**
     * Rows of saved lists whose salary is no longer the salary set for the employee, by employee id.
     * Only payslips that can still be replaced are checked.
     */
    public function changedSalaries(array $report): array
    {
        if (!$report['isSavedReport']) return [];
        $rows = $report['savedRecords']->flatMap(fn ($record) => $record->rows)->keyBy('attributes.employee_id');
        $open = EmployeePayslip::withoutGlobalScopes()->whereIn('id', $rows->pluck('attributes.id')->filter())->where('status', 'generated')->pluck('employee_id')->all();
        $salaries = $this->salaryParts($open, $report['month']->copy()->endOfMonth()->toDateString());
        $changed = [];
        foreach ($salaries as $employeeId => $parts) {
            $row = $rows[$employeeId];
            $values = $row['values'];
            $gross = (float) ($values['gross_salary'] ?? 0) - (float) ($row['attributes']['queue_payroll_adjustments']['gross_delta'] ?? 0);
            $known = ($values['basic_salary'] ?? null) !== null;
            $old = $known ? (float) $values['basic_salary'] + (float) ($values['increase'] ?? 0) : $gross;
            $new = array_sum($parts);
            // Gross can include an incentive that was imported or entered later.
            if (abs($old - $new) < .02 || (!$known && abs($old - (float) ($values['bonus'] ?? 0) - $new) < .02)) continue;
            $changed[$employeeId] = ['name' => $row['employee']['name'] ?? '', 'username' => $row['employee']['username'] ?? '', 'old' => $old, 'new' => $new];
        }
        return $changed;
    }

    /** Active employees who worked in the month but have no row in the list, with the likely reason. */
    public function missingEmployees(array $report, array $filters): array
    {
        $branchIds = $report['savedRecords']->pluck('branch_id')->all() ?: $report['alerts']['branch_ids'];
        if (!$branchIds || !empty($filters['q']) || !empty($filters['status'])) return [];
        $start = $report['month']->copy()->startOfMonth()->toDateString();
        $end = $report['month']->copy()->endOfMonth()->toDateString();
        $includeWithoutDate = app(PayrollRuleService::class)->get('include_without_joining_date');
        return DB::table('users')->leftJoin('employee_salaries', 'employee_salaries.employee_id', '=', 'users.id')
            ->whereIn('users.branch_id', $branchIds)->where('users.is_active', 1)->whereNull('users.deleted_at')
            ->when($filters['department_id'] ?? null, fn ($query, $id) => $query->where('users.department_id', $id))
            ->whereNotIn('users.id', $report['alerts']['employee_ids'])
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('attendances')->whereColumn('attendances.user_id', 'users.id')
                ->where('attendance_status', 1)->whereBetween('attendance_date', [$start, $end]))
            ->orderBy('users.username')->get(['users.id', 'users.name', 'users.username', 'users.joining_date', 'employee_salaries.id as salary_id'])
            ->unique('id')->map(fn ($user) => [
                'name' => $user->name, 'username' => $user->username,
                'reason' => match (true) {
                    !$user->salary_id => 'no_salary',
                    !$user->joining_date && !$includeWithoutDate => 'no_joining_date',
                    substr((string) $user->joining_date, 0, 10) > $end => 'joined_later',
                    default => 'other',
                },
            ])->values()->all();
    }

    /**
     * Basic salary and increase in force at the end of the month, found the same way as the
     * payroll calculator: the first later revision keeps the amounts that applied before it.
     */
    private function salaryParts(array $employeeIds, string $periodEnd): array
    {
        if (!$employeeIds) return [];
        $parts = [];
        $current = DB::table('employee_salaries')->whereIn('employee_id', $employeeIds)->orderByDesc('id')
            ->get(['employee_id', 'monthly_basic_salary', 'monthly_fixed_allowance']);
        foreach ($current as $salary) {
            $parts[$salary->employee_id] = [(float) $salary->monthly_basic_salary, (float) $salary->monthly_fixed_allowance];
        }
        $revisions = DB::table('salary_revise_histories')->whereIn('employee_id', $employeeIds)->where('date_from', '>', $periodEnd)
            ->orderByDesc('date_from')->orderByDesc('id')->get(['employee_id', 'base_monthly_salary', 'base_monthly_allowance']);
        foreach ($revisions as $revision) {
            $parts[$revision->employee_id] = [(float) $revision->base_monthly_salary, (float) $revision->base_monthly_allowance];
        }
        return $parts;
    }

    /** Monthly amount of the increases given in the month. Imported increases without a date count as earlier ones. */
    private function monthIncreases(array $employeeIds, Carbon $end): array
    {
        if (!$employeeIds || !Schema::hasColumn('salary_revise_histories', 'date_automatic')) return [];
        return DB::table('salary_revise_histories')->whereIn('employee_id', $employeeIds)->where('date_automatic', false)
            ->when(Schema::hasColumn('salary_revise_histories', 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))
            ->where('increment_amount', '>', 0)
            ->whereBetween('date_from', [$end->copy()->startOfMonth()->toDateString(), $end->toDateString()])
            ->groupBy('employee_id')->selectRaw('employee_id, sum(increment_amount) as amount')->pluck('amount', 'employee_id')
            ->map(fn ($amount) => round((float) $amount / 12, 2))->all();
    }

    public function yearly(array $filters, int $year): array
    {
        $branchIds = AppHelper::branchIdsForFilter(AppHelper::employeeBranchFilter($filters['branch_id']));
        $records = MonthlyPayrollRecord::whereBetween('month', [$year.'-01', $year.'-12'])
            ->when($branchIds !== null, fn ($query) => $query->whereIn('branch_id', $branchIds))->orderBy('month')->get();
        $months = collect(range(1, 12))->map(function ($number) use ($records, $filters, $year) {
            $month = sprintf('%04d-%02d', $year, $number);
            $saved = $records->where('month', $month)->values();
            $summary = $saved->isEmpty() ? ['records' => 0, 'gross' => 0, 'net' => 0, 'bonus' => 0, 'commission' => 0, 'advance_salary' => 0]
                : $this->savedReport($saved, array_replace($filters, ['month' => $month, 'per_page' => 'all', 'totals_only' => true]))['summary'];
            return compact('month', 'saved', 'summary');
        });
        $summary = [];
        foreach (['records', 'gross', 'net', 'bonus', 'commission', 'advance_salary'] as $key) {
            $sum = $months->sum(fn ($month) => $month['summary'][$key]);
            $summary[$key] = $key === 'records' ? (int) $sum : round($sum, 2);
        }
        return compact('months', 'summary');
    }

    /** One line per saved list (a month and a branch), newest first, like a list of invoices. */
    public function savedLists(array $filters, int $year): LengthAwarePaginator
    {
        $branchIds = AppHelper::branchIdsForFilter(AppHelper::employeeBranchFilter($filters['branch_id']));
        $query = MonthlyPayrollRecord::whereBetween('month', [$year.'-01', $year.'-12'])
            ->when($branchIds !== null, fn ($query) => $query->whereIn('branch_id', $branchIds))
            ->when($filters['q'] ?? null, fn ($query, $term) => $query->where(function ($q) use ($term) {
                $q->where('branch_name', 'like', '%'.$term.'%')->orWhere('month', 'like', '%'.$term.'%');
            }))
            ->orderByDesc('month')->orderBy('branch_name');
        $records = $query->get();
        // Status changes and payments update the payslips, not the saved snapshot,
        // so the list reads the live status of each payslip it contains.
        $payslipIds = fn (MonthlyPayrollRecord $record) => array_values(array_filter(array_map(fn ($row) => $row['attributes']['id'] ?? null, $record->rows ?? [])));
        $liveStatus = EmployeePayslip::withoutGlobalScope('branch')
            ->whereIn('id', $records->flatMap($payslipIds)->unique()->all())->pluck('status', 'id');
        $statusesByRecord = $records->mapWithKeys(fn (MonthlyPayrollRecord $record) => [$record->id =>
            collect($payslipIds($record))->map(fn ($id) => $liveStatus[$id] ?? null)->filter()->countBy()]);
        if (!empty($filters['status'])) {
            $records = $records->filter(fn (MonthlyPayrollRecord $record) => $statusesByRecord[$record->id]->has($filters['status']))->values();
        }
        $page = LengthAwarePaginator::resolveCurrentPage();
        $lists = new LengthAwarePaginator($records->forPage($page, 12)->values(), $records->count(), 12, $page, ['path' => LengthAwarePaginator::resolveCurrentPath(), 'query' => request()->query()]);
        $lists->through(function (MonthlyPayrollRecord $record) use ($statusesByRecord) {
            $totals = $this->savedReport(collect([$record]), ['month' => $record->month, 'per_page' => 'all', 'totals_only' => true]);
            $statuses = $statusesByRecord[$record->id];
            $paidPayslips = ($statuses['paid'] ?? 0) && PayrollPaymentReversalService::canRevert()
                ? EmployeePayslip::withoutGlobalScopes()->with(['employee' => fn ($q) => $q->withoutGlobalScopes()->withTrashed()->select('id', 'name')])
                    ->whereIn('id', array_filter(array_map(fn ($row) => $row['attributes']['id'] ?? null, $record->rows ?? [])))
                    ->where('status', 'paid')->orderBy('employee_id')->get(['id', 'employee_id', 'net_salary', 'paid_on'])
                : collect();
            return [
                'paid_payslips' => $paidPayslips,
                'record' => $record, 'number' => sprintf('PR-%s-%04d', str_replace('-', '', $record->month), $record->id),
                'summary' => $totals['summary'], 'paid' => (int) ($statuses['paid'] ?? 0), 'statuses' => $statuses,
                'warnings' => count($totals['alerts']['negative']) + count($totals['alerts']['zero']),
            ];
        });
        return $lists;
    }

    public function componentTotal(EmployeePayslip $payslip, string $type): float
    {
        return round($payslip->payslipDetail->concat($payslip->additionalData)
            ->filter(fn ($detail) => $detail->salaryComponent?->component_type === $type)->sum('amount'), 2);
    }

    /** The requested sheet order is shared by screen, print, CSV and Excel. */
    public function columns(): array
    {
        $definitions = [
            'number' => ['លរ', .45, 'number', 'text'],
            'employee_code' => ['លេខ', .9, 'monthly-code', 'text'],
            'photo' => ['រូប', .75, 'employee-photo', 'photo'],
            'employee' => ['ឈ្មោះខ្មែរ', 1.8, 'monthly-name employee-name', 'text'],
            'basic_salary' => ['ប្រាក់ខែគោល', 1.1, 'money', 'money'],
            'increase' => ['តម្លើង', .8, 'money earning', 'money'],
            'branch' => ['ទីតាំង', 1.1, '', 'text'],
            'present_days' => ['ធ្វើការ', .7, 'day-count', 'text'],
            'early' => ['មកលឿន', .8, 'money earning', 'money'],
            'late' => ['មកយឺត', .8, 'money deduction', 'money'],
            'early_out' => ['ចេញមុន', .8, 'money deduction', 'money'],
            'overtime' => ['ថែមម៉ោង', .9, 'money earning', 'money'],
            'department' => ['ផ្នែក', 1.1, '', 'text'],
            'rest' => ['សម្រាក', .7, 'day-count', 'text'],
            'penalty' => ['ពិន័យ', .8, 'money deduction', 'money'],
            'leave_days' => ['សុំច្បាប់', .7, 'day-count', 'text'],
            'pay' => ['ប្រាក់', .8, 'money deduction', 'money'],
            'advance_salary' => ['ខ្ចីលុយ', .9, 'money deduction', 'money'],
            'deduction' => ['កាត់', .9, 'money deduction fw-bold', 'money'],
            'attendance_bonus' => ['មិនឈប់', .9, 'money earning', 'money'],
            'sell' => ['លក់', .9, 'money earning', 'money'],
            'iron' => ['អ៊ុង', .9, 'money earning', 'money'],
            'material' => ['សម្ភារ', .9, 'money earning', 'money'],
            'repair' => ['ជួសជុល', .9, 'money earning', 'money'],
            'post' => ['ផុស', .9, 'money earning', 'money'],
            'bonus' => ['លើកទឹកចិត្ត', 1, 'money earning', 'money'],
            'gross_salary' => ['ប្រាក់សរុប', 1.1, 'money', 'money'],
            'net_salary' => ['ប្រាក់ត្រូវបើក', 1.1, 'money monthly-net net-pay', 'money'],
        ];
        return array_map(fn ($definition) => array_combine(['label', 'width', 'class', 'format'], $definition), $definitions);
    }

    /** The printed pay sheet: label, width, class and, for a heading over two cells, the width of the second one. */
    public function sheetColumns(): array
    {
        $columns = [
            'number' => ['ល.រ', .5, 'number'],
            'employee_code' => ['លេខសម្គាល់', 1.05, 'monthly-code'],
            'photo' => ['រូប', .65, 'employee-photo'],
            'employee' => ['ឈ្មោះខ្មែរ', 1.5, 'monthly-name employee-name'],
            'tenure' => ['ចូលធ្វើការបាន', 1.35, 'nowrap'],
            'salary' => ['ប្រាក់ខែគោល+តម្លើង', 1.65, 'nowrap', 1.1],
            'worked' => ['ធ្វើការ', 1.2, 'nowrap'],
            'early' => ['មកលឿន', .8, 'day-count earning'],
            'late' => ['មកយឺត', .8, 'day-count deduction'],
            'early_out' => ['ចេញមុន', .8, 'day-count deduction'],
            'overtime' => ['ថែមម៉ោង', 1.45, 'day-count nowrap'],
            'rest' => ['សម្រាក', .8, 'day-count'],
            'leave' => ['សុំច្បាប់&ប្រាក់', .7, 'day-count deduction', .85],
            'loan' => ['ខ្ចីលុយ', .85, 'money deduction'],
            'cut' => ['កាត់', .95, 'money deduction'],
            'never_off' => ['មិនឈប់', .9, 'money earning'],
            'sell' => ['លក់', .75, 'money earning'],
            'iron' => ['អ៊ុង', .75, 'money earning'],
            'material' => ['សម្ភារ', .75, 'money earning'],
            'incentive' => ['លើកទឹកចិត្ត', 1.1, 'money'],
            'net' => ['ប្រាក់សរុប', 1.05, 'money monthly-net net-pay'],
            'payable' => ['(ប្រាក់ខែ+ដំឡើង+មិនឈប់+លើកទឹកចិត្ត)-(ច្បាប់+ខ្ចី+កាត់)=', 2.5, 'salary-note'],
        ];
        return array_map(fn ($column) => ['label' => $column[0], 'width' => $column[1], 'class' => $column[2], 'second' => $column[3] ?? null], $columns);
    }

    /**
     * One pay sheet row, made from the same values as every other report. The amounts always add up to
     * net pay: anything without its own column is returned as "other" instead of being hidden.
     */
    public function sheetRow(array $values, EmployeePayslip $payslip, string $currency): array
    {
        $number = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
        $money = fn ($value) => round((float) $value, 2) == 0 ? '' : $currency.number_format((float) $value, 2);
        $salary = $values['basic_salary'] === null ? (float) $values['gross_salary'] : (float) $values['basic_salary'] + (float) $values['increase'];
        $increase = $values['basic_salary'] === null ? 0.0 : round((float) $values['increase'], 2);
        $types = $values['absence_types'] ?? [];
        $leaveAmount = (float) ($types ? ($types['unpaid_leave']['amount'] ?? 0) : $values['pay']);
        $breakdown = $values['deduction_breakdown'] ?? null;
        // What this payslip really deducts; loans released in the month are only the fallback of very old lists.
        $loan = (float) ($breakdown ? $breakdown['salary_advance'] : $values['advance_salary']);
        $cut = $breakdown ? round((float) $values['deduction'] - $loan - $leaveAmount, 2) : max(0, (float) $values['deduction'] - $leaveAmount);
        $rest = $values['rest_day_details'] ?? null;
        $neverOff = (float) $values['attendance_bonus'] + (float) ($rest['extra_amount'] ?? 0);
        $overtime = (float) $values['overtime'];
        $other = round((float) $values['net_salary'] - ($salary + $neverOff + (float) $values['bonus'] + $overtime - $leaveAmount - $loan - $cut), 2);
        $counts = $values['attendance_counts'] ?? null;
        $times = fn ($key) => !empty($counts[$key]) ? $counts[$key].' ដង' : '';
        $joined = $payslip->employee?->joining_date;
        $tenure = $joined && Carbon::parse($joined)->lte(now()) ? Carbon::parse($joined)->startOfDay()->diff(now()->startOfDay()) : null;
        $cutTypes = [];
        foreach ($types as $type => $part) {
            if ($type !== 'unpaid_leave' && round((float) $part['amount'], 2) != 0) $cutTypes[] = __('rest_days.types.'.$type).' '.$part['days'].': '.$money($part['amount']);
        }
        return [
            'number' => ['text' => $values['number']],
            // Codes such as KY-00180 are printed as the number everyone uses, KY0180.
            'employee_code' => ['text' => preg_match('/^KY-\d+$/i', (string) $values['employee_code']) && $payslip->employee?->username
                ? strtoupper($payslip->employee->username) : $values['employee_code']],
            'photo' => ['text' => ''],
            'employee' => ['text' => $values['employee'], 'notes' => array_filter([$values['department'] ?? null])],
            'tenure' => ['text' => $tenure ? "{$tenure->y}ឆ្នាំ {$tenure->m}ខែ {$tenure->d}ថ្ងៃ" : ''],
            'salary' => ['text' => 'ប្រាក់ខែគោល '.$number($salary - $increase), 'second' => $increase ? 'តម្លើងថ្មី '.$number($increase) : ''],
            'worked' => ['text' => $values['present_days'] === null ? '' : 'ធ្វើបាន '.$number($values['present_days']).' ថ្ងៃ'],
            'early' => ['text' => $times('early')],
            'late' => ['text' => $times('late')],
            'early_out' => ['text' => $times('early_out')],
            'overtime' => ['text' => $times('late_scan') === '' ? '' : 'ស្កែនយឺត '.$times('late_scan'), 'notes' => array_filter([$money($overtime)])],
            'rest' => ['text' => $values['rest'] === null || (float) $values['rest'] == 0 ? '' : $number($values['rest'])],
            'leave' => ['text' => (float) $values['leave_days'] > 0 ? 'ច្បាប់'.$number($values['leave_days']) : '', 'second' => $money($leaveAmount)],
            'loan' => ['text' => round($loan, 2) == 0 ? '' : 'ខ្ចី'.$number($loan)],
            'cut' => ['text' => $money($cut), 'notes' => $cutTypes],
            'never_off' => ['text' => $money($neverOff), 'notes' => ($rest['extra'] ?? 0) > 0 ? ['+'.$rest['extra'].' = '.$money($rest['extra_amount'])] : []],
            'sell' => ['text' => $money($values['sell'])],
            'iron' => ['text' => $money($values['iron'])],
            'material' => ['text' => $money($values['material'])],
            'incentive' => ['text' => $money($values['bonus']) ?: $currency.'0'],
            'net' => ['text' => ($values['net_salary'] < 0 ? '-' : '').$currency.number_format(abs((float) $values['net_salary']), 2)],
            'payable' => ['text' => 'ប្រាក់ខែត្រូវបើក '.number_format((float) $values['net_salary'], 2).$currency,
                'notes' => $other == 0 ? [] : ['ផ្សេងៗ '.($other > 0 ? '+' : '-').$money(abs($other))], 'other' => $other],
        ];
    }

    private function namedComponent(EmployeePayslip $payslip, array $names): ?float
    {
        $normalize = fn ($name) => mb_strtolower(trim((string) $name));
        $names = array_map($normalize, $names);
        $details = $payslip->payslipDetail->concat($payslip->additionalData)
            ->filter(fn ($detail) => $detail->salaryComponent && in_array($normalize($detail->salaryComponent->name), $names, true));
        return $details->isEmpty() ? null : round((float) $details->sum('amount'), 2);
    }

    public function loadSalaryParts(iterable $payslips, Carbon $end): void
    {
        $ids = collect($payslips)->pluck('employee_id')->unique()->all();
        $salaries = $this->salaryParts($ids, $end->toDateString());
        $increases = $this->monthIncreases($ids, $end);
        foreach ($payslips as $payslip) {
            $payslip->setAttribute('monthly_salary_parts', $salaries[$payslip->employee_id] ?? null);
            $payslip->setAttribute('monthly_increase', $increases[$payslip->employee_id] ?? 0.0);
        }
    }

    public function dashboardSalary(EmployeePayslip $payslip): array
    {
        $parts = $this->salaryBreakdown($payslip);
        $fallback = $parts['basic_salary'] === null;
        // Imported amounts may include past raises. Split out only this month's dated increases.
        $salary = $fallback ? (float) $payslip->gross_salary
            : round((float) $parts['basic_salary'] + (float) $parts['increase'], 2);
        $raise = (float) $payslip->monthly_increase;
        if ($raise <= 0 || $raise > $salary) {
            $raise = 0.0;
        }

        return [
            'basic_salary' => round($salary - $raise, 2),
            'increase' => $raise,
            'fallback' => $fallback && $salary !== 0.0,
        ];
    }

    /** Basic salary and this month's increase as the monthly payroll shows them. Null when they are not known. */
    public function salarySplit(EmployeePayslip $payslip): array
    {
        // The display attributes must not reach a payslip that is saved later.
        $payslip = clone $payslip;
        $this->loadSalaryParts([$payslip], Carbon::parse($payslip->salary_from)->endOfMonth());
        return $this->salaryBreakdown($payslip);
    }

    private function salaryBreakdown(EmployeePayslip $payslip): array
    {
        $values = [
            'basic_salary' => $this->namedComponent($payslip, ['ប្រាក់ខែគោល', 'Basic Salary', 'Base Salary']),
            'increase' => $this->namedComponent($payslip, ['តម្លើង', 'Salary Increase']),
        ];
        // Show the two parts of the salary only when they add up to the gross this payslip was paid with.
        $parts = $payslip->getAttribute('monthly_salary_parts');
        if (is_array($parts) && $values['basic_salary'] === null && $values['increase'] === null) {
            $paid = (float) $payslip->gross_salary - (float) ($payslip->queue_payroll_adjustments['gross_delta'] ?? 0);
            $total = array_sum($parts);
            // An imported incentive is part of gross but not of gross_delta.
            if ($total > 0 && (abs($paid - $total) < .02 || abs($paid - $total - (float) $payslip->bonus) < .02)) {
                // Increases of earlier months belong to the basic salary; only one given in this month stands apart.
                $increase = (float) ($payslip->getAttribute('monthly_increase') ?? 0);
                if ($increase <= 0 || $increase >= $total) $increase = 0.0;
                [$values['basic_salary'], $values['increase']] = [round($total - $increase, 2), round($increase, 2)];
            }
        }
        $adjustments = $payslip->queue_payroll_adjustments ?? [];
        $values['basic_salary'] = $adjustments['earnings']['basic_salary'] ?? $values['basic_salary'];
        return array_replace($values, array_intersect_key($adjustments['report'] ?? [], $values));
    }

    public function rowValues(EmployeePayslip $payslip, array $commissions, int $number): array
    {
        if (is_array($payslip->getAttribute('monthly_saved_values'))) {
            $defaults = array_fill_keys(array_keys($this->columns()), null);
            $saved = $payslip->getAttribute('monthly_saved_values');
            $values = array_replace($defaults, array_intersect_key($saved, $defaults), [
                'number' => $number,
                'deduction_breakdown' => $saved['deduction_breakdown'] ?? null,
                'rest_day_details' => $saved['rest_day_details'] ?? null,
                'absence_types' => $saved['absence_types'] ?? [],
                'attendance_counts' => $saved['attendance_counts'] ?? null,
            ]);
            return $values;
        }
        $employee = $payslip->employee;
        $values = [
            'number' => $number,
            'employee_code' => $employee?->employee_code ?: $employee?->username,
            'photo' => $employee?->avatar_url ?: asset('assets/images/img.png'),
            'employee' => $employee?->name,
            'branch' => $employee?->branch?->name,
            'department' => $employee?->department?->dept_name,
            'attendance_counts' => $payslip->getAttribute('attendance_counts'),
        ];
        foreach (['present_days', 'leave_days', 'overtime', 'bonus', 'gross_salary', 'net_salary'] as $key) {
            $values[$key] = is_numeric($payslip->$key) ? (float) $payslip->$key : null;
        }
        $values['advance_salary'] = (float) ($payslip->getAttribute('monthly_loan_amount') ?? 0);
        $values['rest'] = is_numeric($payslip->weekends) || is_numeric($payslip->holidays)
            ? (float) $payslip->weekends + (float) $payslip->holidays : null;
        $values['rest_day_details'] = is_array($payslip->rest_day_details) ? $payslip->rest_day_details : null;
        if ($values['rest_day_details']) {
            // Day Off requests are rest days here, so the two columns add up to the days not worked.
            $values['leave_days'] = (float) $values['rest_day_details']['leave'];
            $values['rest'] = (float) $values['rest_day_details']['not_worked'] - $values['leave_days'];
        }
        // Only saved payslip components are used here. Current profile amounts must
        // not rewrite historical payroll, and missing amounts are not estimated.
        foreach ([
            'early' => ['មកលឿន', 'Early Arrival'],
            'late' => ['មកយឺត', 'Late Arrival'],
            'early_out' => ['ចេញមុន', 'Early Departure'],
            'penalty' => ['ពិន័យ', 'Penalty'],
            'attendance_bonus' => ['មិនឈប់', 'Attendance Bonus'],
            'post' => ['ផុស', 'Post', 'Posting'],
        ] as $key => $names) {
            $values[$key] = $this->namedComponent($payslip, $names);
        }
        $values += $this->salaryBreakdown($payslip);
        $values['attendance_bonus'] ??= 0.0;
        // This is part of absent_deduction, not an additional deduction from net pay.
        $values['pay'] = $payslip->attendance === null ? null : ((int) $payslip->attendance === 1
            ? min(max(0, (float) $payslip->absent_deduction), MonthlyUnpaidLeaveCalculator::amount((float) $payslip->gross_salary, (float) $payslip->unpaid_leave))
            : 0.0);
        $values['deduction_breakdown'] = $this->deductionBreakdown($payslip);
        $values['deduction'] = round(array_sum($values['deduction_breakdown']), 2);
        // Names the reason for each part of the absence deduction; the parts add up to unpaid_absence.
        $values['absence_types'] = MonthlyRestDayService::deductionTypes($values['rest_day_details'], $values['deduction_breakdown']['unpaid_absence']);
        if ($values['absence_types']) $values['pay'] = (float) ($values['absence_types']['unpaid_leave']['amount'] ?? 0);
        $values['penalty'] = $payslip->queue_payroll_adjustments['deductions']['penalty'] ?? $values['penalty'];
        foreach ([
            'sell' => ['លក់', 'sell', 'sale'],
            'iron' => ['អ៊ុង', 'អ៊ុត', 'iron', 'scots'],
            'material' => ['សម្ភារ', 'material', 'materials'],
            'repair' => ['fix', 'repair', 'ជួសជុល'],
        ] as $key => $types) {
            $values[$key] = null;
            foreach ($commissions as $type => $amount) {
                $type = mb_strtolower(trim((string) preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $type)));
                if (in_array($type, $types, true)) $values[$key] = round(($values[$key] ?? 0) + (float) $amount, 2);
            }
        }
        $adjustments = $payslip->queue_payroll_adjustments ?? [];
        foreach (['basic_salary', 'overtime', 'attendance_bonus', 'sell', 'iron', 'material'] as $field) {
            $values[$field] = $adjustments['earnings'][$field] ?? $values[$field];
        }
        // Display columns set by the monthly payroll import.
        $values = array_replace($values, array_intersect_key($adjustments['report'] ?? [], $values));
        return $values;
    }

    /** Use amounts actually deducted on the payslip, never loan disbursements or warning counts. */
    private function deductionBreakdown(EmployeePayslip $payslip): array
    {
        $amounts = [
            // The calculator stores absence and unpaid leave together; do not estimate a split.
            'unpaid_absence' => (float) $payslip->absent_deduction,
            'late_undertime' => (float) $payslip->undertime,
            'salary_advance' => (float) $payslip->advance_salary,
            'installment' => 0.0,
            'warning' => 0.0,
            'other' => (float) $payslip->tds + (float) $payslip->ssf_deduction + (float) $payslip->pf_deduction,
        ];
        foreach ($payslip->payslipDetail->concat($payslip->additionalData) as $detail) {
            if ($detail->salaryComponent?->component_type !== 'deductions') continue;
            $name = mb_strtolower(trim($detail->salaryComponent->name));
            $category = match (true) {
                preg_match('/installment|instalment|បង់រំលស់/u', $name) === 1 => 'installment',
                preg_match('/warning|penalty|ព្រមាន|ពិន័យ/u', $name) === 1 => 'warning',
                preg_match('/late|undertime|early departure|មកយឺត|ចេញមុន/u', $name) === 1 => 'late_undertime',
                preg_match('/unpaid|absence|absent|មិនបើកប្រាក់|អវត្តមាន/u', $name) === 1 => 'unpaid_absence',
                preg_match('/advance|loan repayment|ប្រាក់បុរេប្រទាន|សងប្រាក់កម្ចី/u', $name) === 1 => 'salary_advance',
                default => 'other',
            };
            $amounts[$category] += (float) $detail->amount;
        }
        foreach ($payslip->queue_payroll_adjustments['deductions'] ?? [] as $field => $amount) {
            $category = match ($field) {
                'leave' => 'unpaid_absence',
                'penalty' => 'warning',
                default => $field,
            };
            $amounts[$category] = $amount;
        }
        return array_map(fn ($amount) => round($amount, 2), $amounts);
    }

    public function exportTable(array $report): array
    {
        $columns = $this->columns();
        $headings = array_column($columns, 'label');
        $allValues = $report['payslips']->values()->map(fn ($payslip, $index) =>
            $this->rowValues($payslip, $report['commissions'][$payslip->employee_id] ?? [], $index + 1));
        // Months calculated with the rest-day rule also list how the extra pay was worked out.
        $restDays = $allValues->contains(fn ($values) => !empty($values['rest_day_details']));
        if ($restDays) foreach (['allowed', 'not_worked', 'extra', 'extra_amount', 'excess'] as $key) $headings[] = __('rest_days.'.$key);
        $typed = $allValues->flatMap(fn ($values) => array_keys($values['absence_types'] ?? []))->unique();
        $types = array_values(array_filter(MonthlyRestDayService::DEDUCTION_TYPES, fn ($type) => $typed->contains($type)));
        foreach ($types as $type) $headings[] = __('rest_days.cut').': '.__('rest_days.types.'.$type);
        $rows = $allValues->map(function ($values) use ($columns, $restDays, $types) {
            $row = [];
            foreach ($columns as $key => $column) {
                $value = $values[$key] ?? null;
                $row[] = $value === null ? '' : ($column['format'] === 'money' ? number_format((float) $value, 2, '.', '') : (string) $value);
            }
            if ($restDays) {
                $details = $values['rest_day_details'];
                foreach (['allowed', 'not_worked', 'extra', 'extra_amount', 'excess'] as $key) {
                    $row[] = !$details ? '' : ($key === 'extra_amount' ? number_format((float) $details[$key], 2, '.', '') : (string) $details[$key]);
                }
            }
            foreach ($types as $type) {
                $amount = $values['absence_types'][$type]['amount'] ?? null;
                $row[] = $amount === null ? '' : number_format((float) $amount, 2, '.', '');
            }
            return $row;
        })->all();
        return compact('headings', 'rows');
    }
}
