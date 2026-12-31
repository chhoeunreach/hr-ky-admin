<?php

namespace App\Services\Payroll;

use App\Models\EmployeePayslip;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Overrides generated monthly payroll amounts with values from a spreadsheet.
 * A blank cell keeps the generated value, except a blank commission beside a filled total, which is 0. Filled gross, net and cut (កាត់, without
 * unpaid leave and loans) cells are used exactly; when blank they follow the other imported amounts.
 */
class MonthlyPayrollImportService
{
    /** Report columns that may be imported. Released loans come from the loan ledger only. */
    private const FIELDS = [
        'basic_salary', 'increase', 'present_days', 'early', 'late', 'early_out', 'overtime', 'rest', 'penalty',
        'leave_days', 'pay', 'deduction', 'attendance_bonus', 'sell', 'iron', 'material', 'repair', 'post',
        'bonus', 'gross_salary', 'net_salary',
    ];
    /** Amount columns of the downloaded template, in order. Other FIELDS are still accepted in an uploaded file.
     *  advance_salary is shown for reference only. */
    private const TEMPLATE_FIELDS = [
        'basic_salary', 'increase', 'rest', 'penalty', 'leave_days', 'pay', 'advance_salary', 'deduction', 'attendance_bonus', 'sell', 'iron', 'material',
        'repair', 'post', 'bonus', 'gross_salary', 'net_salary',
    ];
    private const TEMPLATE_LABELS = ['repair' => 'fix'];
    private const TOTALS = ['deduction', 'gross_salary', 'net_salary'];
    /** Earnings that the report and payroll queue already read from queue_payroll_adjustments. */
    private const SHARED_EARNINGS = ['basic_salary', 'overtime', 'attendance_bonus', 'sell', 'iron', 'material'];
    private const REPORT_EARNINGS = ['increase', 'early', 'post', 'repair'];
    private const COMMISSIONS = ['sell', 'iron', 'material'];
    private const DAYS = ['present_days', 'leave_days', 'rest'];
    private const DEDUCTION_KEYS = [
        'unpaid_absence' => 'leave', 'late_undertime' => 'late_undertime', 'salary_advance' => 'salary_advance',
        'installment' => 'installment', 'warning' => 'penalty', 'other' => 'other',
    ];
    private const EDITABLE = ['generated', 'review'];
    private const MAX_AMOUNT = 99999999.99;

    public function __construct(private MonthlyPayrollReportService $reports) {}

    public function template(array $payloads): array
    {
        $columns = $this->reports->columns();
        $headings = ['username', $columns['employee']['label']];
        foreach (self::TEMPLATE_FIELDS as $field) $headings[] = self::TEMPLATE_LABELS[$field] ?? $columns[$field]['label'];
        $rows = [];
        foreach ($payloads as $payload) {
            if (!empty($payload['already_saved'])) continue;
            foreach ($payload['rows'] as $row) {
                if (!in_array($row['attributes']['status'] ?? null, self::EDITABLE, true)) continue;
                $values = $row['values'];
                // Totals stay blank so they recalculate, unless they were imported as fixed amounts.
                foreach (self::TOTALS as $field) {
                    $values[$field] = $payload['imports'][$row['attributes']['employee_id']][$field] ?? null;
                }
                $line = [(string) ($row['employee']['username'] ?? ''), (string) ($row['employee']['name'] ?? '')];
                foreach (self::TEMPLATE_FIELDS as $field) $line[] = isset($values[$field]) ? round((float) $values[$field], 2) : null;
                $rows[] = $line;
            }
        }
        return compact('headings', 'rows');
    }

    /**
     * @return array{imports: array<int, array<int, array<string, float>>>, imported: int, skipped: int, ignored: string[]}
     */
    public function parse(array $sheet, array $payloads): array
    {
        [$headerIndex, $headers, $ignored] = $this->headers($sheet);
        $employees = $this->previewEmployees($payloads);
        $openBranches = $previous = [];
        foreach ($payloads as $payload) if (empty($payload['already_saved'])) $openBranches[] = (int) $payload['branch_id'];
        foreach ($payloads as $payload) $previous += $payload['imports'] ?? [];

        $imports = $errors = $seen = $ignoredLoans = [];
        $imported = $skipped = 0;
        foreach (array_slice($sheet, $headerIndex + 1, null, true) as $index => $cells) {
            $line = $index + 1;
            if (!array_filter($cells, fn ($cell) => trim((string) $cell) !== '')) continue;
            $username = trim((string) ($cells[array_search('username', $headers, true)] ?? ''));
            $code = trim((string) ($cells[array_search('employee_code', $headers, true)] ?? ''));
            if (!in_array('username', $headers, true)) $username = '';
            if (!in_array('employee_code', $headers, true)) $code = '';
            if ($username === '' && $code === '') {
                // A totals line at the bottom of a sheet is not an employee.
                $text = mb_strtolower(implode(' ', array_map('strval', $cells)));
                if (!str_contains($text, 'សរុប') && !str_contains($text, 'total')) $errors[] = __('index.monthly_payroll_import_no_employee', ['row' => $line]);
                continue;
            }
            $label = $username ?: $code;
            $values = [];
            foreach ($headers as $position => $field) {
                if (!in_array($field, self::FIELDS, true)) continue;
                $number = $this->number($cells[$position] ?? null);
                if ($number === false) {
                    $errors[] = __('index.monthly_payroll_import_bad_number', ['row' => $line,
                        'column' => $this->reports->columns()[$field]['label'], 'value' => mb_substr((string) $cells[$position], 0, 40)]);
                } elseif ($number !== null) {
                    $values[$field] = $number;
                }
            }
            $employee = $this->findEmployee($employees, $username, $code, $openBranches);
            if (!$employee) {
                $skipped++;
                continue;
            }
            if (isset($seen[$employee['id']])) {
                $errors[] = __('index.monthly_payroll_import_duplicate', ['row' => $line, 'employee' => $label]);
                continue;
            }
            $seen[$employee['id']] = true;
            if (!$employee['editable']) { $skipped++; continue; }
            // Loans come from the loan ledger, so say so when the file has another amount.
            $loanColumn = array_search('advance_salary', $headers, true);
            $loan = $loanColumn === false ? null : $this->number($cells[$loanColumn] ?? null);
            if ($loan !== null && $loan !== round((float) ($employee['loan'] ?? 0), 2)) {
                $ignoredLoans[$employee['id']] = $loan;
                $ignored['advance_salary'] = $this->reports->columns()['advance_salary']['label'];
            }
            if (!$values) continue;
            // A total from the file already says what was paid, so a blank commission cell means none.
            if (isset($values['gross_salary']) || isset($values['net_salary'])) {
                $values += array_fill_keys(array_intersect(self::COMMISSIONS, $headers), 0.0);
            }
            // Amounts imported earlier stay when this file has no column for them. Totals recalculate instead.
            $values += array_diff_key($previous[$employee['id']] ?? [], array_flip([...$headers, ...self::TOTALS]));
            // Kept only to check the totals of the file; apply() never changes a loan.
            if (isset($ignoredLoans[$employee['id']])) $values['advance_salary'] = $ignoredLoans[$employee['id']];
            // Saving records an imported increase in the salary history, so an unchanged one is not an import.
            if (isset($values['increase']) && !isset($previous[$employee['id']]['increase'])
                && $values['increase'] === round((float) ($employee['increase'] ?? 0), 2)) unset($values['increase']);
            if ($employee['new'] && !isset($values['basic_salary']) && !isset($values['net_salary'])) {
                $errors[] = __('index.monthly_payroll_import_new_needs_salary', ['row' => $line, 'employee' => $label]);
                continue;
            }
            $imports[$employee['branch_id']][$employee['id']] = $values;
            $imported++;
        }
        if (!$errors && !$imported) $errors[] = $skipped ? __('index.monthly_payroll_import_skipped', ['count' => $skipped]) : __('index.monthly_payroll_import_empty');
        if ($errors) {
            $more = count($errors) - 10;
            $errors = array_slice($errors, 0, 10);
            if ($more > 0) $errors[] = __('index.monthly_payroll_import_more_errors', ['count' => $more]);
            throw ValidationException::withMessages(['file' => $errors]);
        }
        return compact('imports', 'imported', 'skipped', 'ignored');
    }

    /** Create the payslip of an employee the generator left out, for example without attendance. */
    public function createPayslip(int $employeeId, int $branchId, string $month, array $options, ?int $presentDays = null): void
    {
        $start = Carbon::createFromFormat('!Y-m', $month)->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $inBranch = User::whereKey($employeeId)->where('branch_id', $branchId)->exists();
        $overlaps = EmployeePayslip::withoutGlobalScopes()->where('employee_id', $employeeId)->where('salary_cycle', 'monthly')
            ->where('salary_from', '<=', $end->toDateString())->where('salary_to', '>=', $start->toDateString())->exists();
        if (!$inBranch || $overlaps) $this->changed();
        EmployeePayslip::create([
            'employee_id' => $employeeId, 'status' => 'generated', 'salary_cycle' => 'monthly',
            'salary_from' => $start->toDateString(), 'salary_to' => $end->toDateString(), 'total_days' => $start->daysInMonth,
            'gross_salary' => 0, 'net_salary' => 0, 'tds' => 0, 'advance_salary' => 0, 'tada' => 0, 'bonus' => 0,
            'absent_deduction' => 0, 'overtime' => 0, 'undertime' => 0, 'include_tada' => 0, 'include_advance_salary' => 0,
            'present_days' => $presentDays,
            'attendance' => (int) ($options['attendance'] ?? 0), 'created_by' => auth()->user()->id ?? null,
        ]);
    }

    /** Apply one employee's imported values. $current holds the report values before the import. */
    public function apply(EmployeePayslip $payslip, array $import, array $current): void
    {
        if (!in_array($payslip->status, self::EDITABLE, true)) $this->changed();
        $changed = fn (string $field) => isset($import[$field])
            && (!isset($current[$field]) || round((float) $current[$field], 2) !== round((float) $import[$field], 2));
        $adjustments = $payslip->queue_payroll_adjustments ?? [];
        $updates = [];
        $earnings = 0.0;

        foreach ([...self::SHARED_EARNINGS, ...self::REPORT_EARNINGS] as $field) {
            if (!$changed($field)) continue;
            // Gross already contains the base salary even when the report has no base salary component.
            $old = $current[$field] ?? ($field === 'basic_salary' ? $this->baseSalary($payslip) : 0);
            $earnings += $import[$field] - (float) $old;
            $adjustments[in_array($field, self::SHARED_EARNINGS, true) ? 'earnings' : 'report'][$field] = $import[$field];
        }
        $bonus = $changed('bonus') ? $import['bonus'] - (float) $payslip->bonus : 0.0;
        if ($changed('bonus')) $updates['bonus'] = $import['bonus'];
        foreach (self::DAYS as $field) {
            if (!$changed($field)) continue;
            $adjustments['report'][$field] = $import[$field];
            if ($field !== 'rest') $updates[$field] = (int) round($import[$field]);
        }

        $before = $current['deduction_breakdown'];
        $after = $before;
        if ($changed('late') || $changed('early_out')) {
            $after['late_undertime'] = (float) ($import['late'] ?? $current['late'] ?? 0)
                + (float) ($import['early_out'] ?? $current['early_out'] ?? 0);
        }
        if ($changed('penalty')) $after['warning'] = $import['penalty'];
        // ប្រាក់ is the unpaid-leave part of the absence deduction.
        if ($changed('pay')) $after['unpaid_absence'] = max(0, $after['unpaid_absence'] + $import['pay'] - (float) ($current['pay'] ?? 0));
        foreach (['late', 'early_out', 'pay'] as $field) if ($changed($field)) $adjustments['report'][$field] = $import[$field];
        if (isset($import['deduction'])) $after = $this->matchCut($after, $import['deduction'], (float) ($import['pay'] ?? $current['pay'] ?? 0));
        foreach (self::DEDUCTION_KEYS as $category => $key) {
            if (round($after[$category], 2) !== round($before[$category], 2)) $adjustments['deductions'][$key] = round($after[$category], 2);
        }

        $oldGross = round((float) $payslip->gross_salary, 2);
        $gross = round($import['gross_salary'] ?? $oldGross + $earnings + $bonus, 2);
        $net = round($import['net_salary']
            ?? (float) $payslip->net_salary + $earnings + $bonus - array_sum($after) + array_sum($before), 2);
        foreach ([$gross, $net] as $amount) {
            if ($amount < 0 || $amount > self::MAX_AMOUNT) {
                throw ValidationException::withMessages(['file' => __('index.monthly_payroll_import_bad_total', [
                    'employee' => $payslip->employee?->name, 'amount' => number_format($amount, 2)])]);
            }
        }
        // The payroll queue leaves the bonus out of gross_delta.
        $grossDelta = round(($adjustments['gross_delta'] ?? 0) + $gross - $oldGross - $bonus, 2);
        if ($grossDelta !== 0.0 || isset($adjustments['gross_delta'])) $adjustments['gross_delta'] = $grossDelta;
        $payslip->update($updates + [
            'queue_payroll_adjustments' => $adjustments ?: null,
            'gross_salary' => $gross, 'net_salary' => $net, 'updated_by' => auth()->id(),
        ]);
    }

    /**
     * Check an imported row: salary + increase + never off + sell + iron + material + incentive
     * - leave - loan - cut = total. Files round the total to whole amounts, so up to 0.50 is not a mistake.
     *
     * @return array{ok: bool, expected: float, total: float, difference: float, rounded: bool, never_off: float, loan: float, cut: float, system_loan: ?float}
     */
    public function verify(array $values, array $import): array
    {
        $value = fn (string $field) => (float) ($values[$field] ?? 0);
        $fileTotal = isset($import['gross_salary']) || isset($import['net_salary']);
        $deductedLoan = (float) ($values['deduction_breakdown']['salary_advance'] ?? 0);
        // A total from the file already has the loan taken off; a calculated one only what the payslip deducts.
        $loan = $fileTotal ? (float) ($import['advance_salary'] ?? $value('advance_salary')) : $deductedLoan;
        // កាត់ in a file stands apart from leave and loans, but the calculated deduction includes them.
        $cut = (float) ($import['deduction'] ?? max(0, $value('deduction') - $value('pay') - $deductedLoan));
        $neverOff = $value('attendance_bonus') + (float) ($values['rest_day_details']['extra_amount'] ?? 0);
        $expected = round($value('basic_salary') + $value('increase') + $neverOff + $value('sell') + $value('iron')
            + $value('material') + $value('bonus') - $value('pay') - $loan - $cut, 2);
        // Without an imported total, gross is the amount before deductions and net is the result.
        $total = round($value(isset($import['gross_salary']) ? 'gross_salary' : 'net_salary'), 2);
        $difference = round($total - $expected, 2);
        $rounded = $fileTotal && $difference != 0 && abs($difference) <= .5 && floor($total) === $total;
        return [
            'ok' => abs($difference) < .01 || $rounded, 'expected' => $expected, 'total' => $total,
            'difference' => $difference, 'rounded' => $rounded, 'never_off' => $neverOff, 'loan' => $loan, 'cut' => $cut,
            'system_loan' => $fileTotal && isset($import['advance_salary']) ? $value('advance_salary') : null,
        ];
    }

    private function baseSalary(EmployeePayslip $payslip): float
    {
        return round((float) $payslip->gross_salary - (float) ($payslip->queue_payroll_adjustments['gross_delta'] ?? 0), 2);
    }

    /** Set the cut (every deduction except unpaid leave and the salary advance) to the imported amount. */
    private function matchCut(array $amounts, float $cut, float $leave): array
    {
        // Unpaid leave is part of the absence deduction and has its own column.
        $leave = min(max(0, $leave), max(0, $amounts['unpaid_absence']));
        $difference = round($cut - (array_sum($amounts) - $leave - $amounts['salary_advance']), 2);
        if ($difference >= 0) {
            $amounts['other'] += $difference;
            return $amounts;
        }
        foreach (['other', 'installment', 'unpaid_absence', 'late_undertime', 'warning'] as $category) {
            $available = max(0, $amounts[$category] - ($category === 'unpaid_absence' ? $leave : 0));
            $reduction = min($available, -$difference);
            $amounts[$category] = round($amounts[$category] - $reduction, 2);
            $difference = round($difference + $reduction, 2);
        }
        return $amounts;
    }

    /** @return array{0: int, 1: array<int, string>, 2: string[]} heading row, field per column, unused headings */
    private function headers(array $sheet): array
    {
        $aliases = ['username' => 'username', 'ឈ្មោះអ្នកប្រើ' => 'username', 'code' => 'employee_code',
            ...array_flip(self::TEMPLATE_LABELS)];
        $known = [];
        foreach ($this->reports->columns() as $key => $column) {
            $known[$this->heading($column['label'])] = $known[$key] = true;
            if (in_array($key, ['employee_code', 'advance_salary', ...self::FIELDS], true)) {
                $aliases[$this->heading($column['label'])] = $aliases[$key] = $key;
            }
        }
        foreach (array_slice($sheet, 0, 10, true) as $index => $cells) {
            $headers = $ignored = $duplicates = [];
            foreach ($cells as $position => $cell) {
                $heading = $this->heading($cell);
                if ($heading === '') continue;
                $field = $aliases[$heading] ?? null;
                if ($field && in_array($field, $headers, true)) $duplicates[] = trim((string) $cell);
                elseif ($field) $headers[$position] = $field;
                elseif (!isset($known[$heading])) $ignored[] = trim((string) $cell);
            }
            if (!array_intersect($headers, ['username', 'employee_code']) || !array_intersect($headers, self::FIELDS)) continue;
            if ($duplicates) {
                throw ValidationException::withMessages(['file' => __('index.monthly_payroll_import_duplicate_column', ['column' => $duplicates[0]])]);
            }
            return [$index, $headers, $ignored];
        }
        throw ValidationException::withMessages(['file' => __('index.monthly_payroll_import_bad_headings')]);
    }

    private function heading(mixed $value): string
    {
        $value = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', (string) $value);
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $value)));
    }

    /** null = blank, false = not a valid non-negative amount. */
    private function number(mixed $value): float|null|false
    {
        if (is_int($value) || is_float($value)) {
            $number = (float) $value;
        } else {
            $text = strtr((string) $value, ['០' => '0', '១' => '1', '២' => '2', '៣' => '3', '៤' => '4',
                '៥' => '5', '៦' => '6', '៧' => '7', '៨' => '8', '៩' => '9']);
            $text = preg_replace('/[\s\x{00A0}\x{200B}-\x{200D}\x{FEFF}$៛]/u', '', $text);
            if (in_array($text, ['', '-', '—', '–'], true)) return null;
            if (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $text)) $text = str_replace(',', '', $text);
            if (!preg_match('/^(\d+\.?\d*|\.\d+)$/', $text)) return false;
            $number = (float) $text;
        }
        return $number < 0 || $number > self::MAX_AMOUNT ? false : round($number, 2);
    }

    private function previewEmployees(array $payloads): array
    {
        $employees = [];
        foreach ($payloads as $payload) {
            foreach ($payload['rows'] as $row) {
                $id = (int) $row['attributes']['employee_id'];
                $employees[$id] = [
                    'id' => $id, 'branch_id' => (int) $payload['branch_id'],
                    'username' => mb_strtolower(trim((string) ($row['employee']['username'] ?? ''))),
                    'employee_code' => mb_strtolower(trim((string) ($row['employee']['employee_code'] ?? ''))),
                    'editable' => empty($payload['already_saved']) && in_array($row['attributes']['status'] ?? null, self::EDITABLE, true),
                    'increase' => $row['values']['increase'] ?? 0,
                    'loan' => $row['values']['advance_salary'] ?? 0,
                    // A payslip created by an earlier import still has no generated salary behind it.
                    'new' => in_array($id, $payload['created_ids'] ?? [], true),
                ];
            }
        }
        return $employees;
    }

    private function findEmployee(array $employees, string $username, string $code, array $openBranches): ?array
    {
        $name = mb_strtolower($username);
        $number = mb_strtolower($code);
        $matches = array_filter($employees, function ($employee) use ($name, $number) {
            if ($name !== '') return $employee['username'] === $name && ($number === '' || $employee['employee_code'] === $number);
            // The payroll export uses the username in the code column when there is no code.
            return $employee['employee_code'] === $number || ($employee['employee_code'] === '' && $employee['username'] === $number);
        });
        if ($matches) return count($matches) === 1 ? reset($matches) : null;
        $users = User::query()->whereIn('branch_id', $openBranches)->where('is_active', 1)->where('status', 'verified')
            ->when($username !== '', fn ($query) => $query->where('username', $username))
            ->when($code !== '', fn ($query) => $query->where('employee_code', $code))
            ->limit(2)->get(['id', 'branch_id']);
        if ($users->count() !== 1 || isset($employees[$users->first()->id])) return null;
        return ['id' => (int) $users->first()->id, 'branch_id' => (int) $users->first()->branch_id, 'editable' => true, 'new' => true];
    }

    private function changed(): never
    {
        throw ValidationException::withMessages(['preview' => __('index.monthly_payroll_preview_changed')]);
    }
}
