<?php

namespace App\Imports;

use App\Imports\Concerns\ReadsSalaryRows;
use App\Models\EmployeePayslip;
use App\Models\EmployeeSalary;
use App\Models\SalaryReviseHistory;
use App\Models\User;
use App\Services\Payroll\EmployeeSalaryManagementService;
use App\Services\Payroll\PayrollRuleService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use RuntimeException;

class EmployeeSalaryIncreaseImport implements ToCollection, WithHeadingRow, SkipsEmptyRows
{
    use ReadsSalaryRows;

    public int $importedRows = 0;
    public int $deletedRows = 0;
    /** @var string[] usernames whose increase was already recorded */
    public array $duplicates = [];

    /** @var string[] employees left unchanged, with the reason */
    public array $review = [];

    /**
     * @param bool $complete the file lists every increase since the basic salary, so it replaces
     *                       the increases already recorded for the employees in it
     */
    public function __construct(
        private EmployeeSalaryManagementService $salaryService,
        private bool $complete = false,
        private ?Carbon $defaultDate = null,
    ) {}

    public function collection(Collection $rows): void
    {
        $groups = [];
        foreach ($rows as $index => $row) {
            $line = $index + 2;
            $data = $row->toArray();
            $employee = $this->employee($data, $line);
            if (!$employee) continue;
            if (!$this->complete && isset($groups[$employee->id])) {
                throw new RuntimeException(__('index.salary_increase_import_one_row', ['employee' => $employee->username, 'line' => $line]));
            }
            $groups[$employee->id]['employee'] = $employee;
            $groups[$employee->id]['rows'][] = $this->row($data, $line);
        }
        foreach ($groups as $group) {
            $employee = $group['employee'];
            // Lock before the duplicate check so that a double submit cannot raise the salary twice.
            User::whereKey($employee->id)->lockForUpdate()->firstOrFail();
            $salary = EmployeeSalary::where('employee_id', $employee->id)->lockForUpdate()->first();
            $this->complete ? $this->replaceAll($employee, $salary, $group['rows']) : $this->importNew($employee, $salary, $group['rows'][0]);
        }
        $this->requireMatches($rows->count());
    }

    private function row(array $data, int $line): array
    {
        $amount = $this->amount($data['increase_amount'] ?? null);
        if ($amount !== null && !is_numeric($amount) || ($amount === null && !$this->complete) || (!$this->complete && round((float) $amount, 2) <= 0)) {
            throw new RuntimeException("increase_amount must be greater than zero on import row {$line}.");
        }
        // Older files only have recorded_at, so it also serves as the start date.
        $recordedAt = $this->date($data['recorded_at'] ?? null, 'recorded_at', $line);
        $effectiveAt = $this->date($data['effective_at'] ?? null, 'effective_at', $line) ?? $recordedAt;
        if ($effectiveAt?->gt(now())) throw new RuntimeException("effective_at cannot be in the future (row {$line}).");

        return ['line' => $line, 'amount' => round((float) $amount, 2), 'recorded_at' => $recordedAt, 'effective_at' => $effectiveAt,
            'reason' => trim((string) ($data['reason'] ?? '')) ?: null];
    }

    private function importNew(User $employee, ?EmployeeSalary $salary, array $row): void
    {
        if (!$salary || (float) $salary->annual_salary <= 0) {
            throw new RuntimeException("Import the basic salary of {$employee->username} before the increase (row {$row['line']}).");
        }
        $row['effective_at'] ??= $this->automaticDate($employee->id);
        if ($this->alreadyRecorded($salary, $row['amount'], $row['effective_at'])) {
            $this->duplicates[] = (string) $employee->username;
            return;
        }
        $this->apply($employee, $row);
    }

    private function replaceAll(User $employee, ?EmployeeSalary $salary, array $rows): void
    {
        $rows = array_values(array_filter($rows, fn ($row) => $row['amount'] != 0));
        if (!$rows) return;
        $reason = match (true) {
            !$salary || (float) $salary->annual_salary <= 0 || (float) $salary->annual_basic_salary <= 0 => 'no_basic',
            min(array_column($rows, 'amount')) < 0 => 'negative',
            // The hourly rate sets the whole salary, so the basic part cannot be restored from it.
            $salary->payroll_type === 'hourly' => 'hourly',
            default => null,
        };
        if ($reason) {
            $this->review[] = "{$employee->username} (".__('index.salary_increase_import_'.$reason).')';
            return;
        }
        $periods = $salary->payment_type === 'weekly' ? 52 : 12;
        $deleted = $this->salaryService->clearIncreases($employee->id);
        $this->deletedRows += $deleted->count();
        $hadIncreases = $deleted->isNotEmpty();
        foreach ($rows as $key => $row) {
            if ($row['effective_at']) continue;
            // Keep an earlier start date that was already known for the same increase; payroll of past months depends on it.
            $same = $deleted->search(fn ($old) => abs((float) $old->increment_amount / $periods - $row['amount']) < 0.01);
            $old = $same === false ? null : $deleted->pull($same);
            $known = $old?->date_from ? ($old->effective_at ?? Carbon::parse($old->date_from)) : null;
            $automatic = $this->payrollMonthStart($employee->id);
            $rows[$key]['effective_at'] = $known && $known->lt($automatic) ? $known : $automatic;
            // The date says when the increase was given only if it was known before, or if this row is new to the list.
            $rows[$key]['date_automatic'] = $old
                ? (bool) $old->date_automatic || !$known?->isSameDay($rows[$key]['effective_at'])
                : !$hadIncreases;
            $rows[$key]['recorded_at'] ??= $old?->recorded_at;
            $rows[$key]['reason'] ??= $old?->remark ?: null;
        }
        usort($rows, fn ($a, $b) => [$a['effective_at'], $a['line']] <=> [$b['effective_at'], $b['line']]);
        foreach ($rows as $row) $this->apply($employee, $row);
    }

    /**
     * Payroll is calculated after the month ends, so an increase counts from the previous month
     * until that month's payslip is approved or paid, and from the current month after that.
     * The settings page can make it always start from the current month.
     */
    private function payrollMonthStart(int $employeeId): Carbon
    {
        if ($this->defaultDate) return $this->defaultDate->copy()->startOfDay();
        if (app(PayrollRuleService::class)->get('increase_start') === 'current') return now()->startOfMonth();
        $previous = now()->startOfMonth()->subMonth();
        $closed = EmployeePayslip::withoutGlobalScopes()->where('employee_id', $employeeId)
            ->whereIn('status', ['locked', 'paid'])
            ->whereBetween('salary_from', [$previous->toDateString(), $previous->copy()->endOfMonth()->toDateString()])->exists();
        return $closed ? now()->startOfMonth() : $previous;
    }

    /** A start date cannot be earlier than an increase that is already recorded. */
    private function automaticDate(int $employeeId): Carbon
    {
        $latest = SalaryReviseHistory::withoutGlobalScope(SoftDeletingScope::class)->where('employee_id', $employeeId)->max('date_from');
        $default = $this->payrollMonthStart($employeeId);
        return $latest && Carbon::parse($latest)->gt($default) ? Carbon::parse($latest) : $default;
    }

    private function apply(User $employee, array $row): void
    {
        try {
            $this->salaryService->revise([
                'employee_id' => $employee->id,
                'increase_type' => 'amount',
                'increase_period' => 'period',
                'increment_amount' => $row['amount'],
                'date_from' => $row['effective_at']->toDateString(),
                'effective_at' => $row['effective_at'],
                'recorded_at' => $row['recorded_at'],
                'remark' => $row['reason'],
                'date_automatic' => $row['date_automatic'] ?? false,
            ]);
        } catch (ValidationException $exception) {
            throw new RuntimeException("{$employee->username} (row {$row['line']}): ".$exception->getMessage(), 0, $exception);
        }
        $this->importedRows++;
    }

    /** The same amount from the same date, applied to the current salary setup. */
    private function alreadyRecorded(EmployeeSalary $salary, float $amount, Carbon $effectiveAt): bool
    {
        $annualIncrease = round($amount * ($salary->payment_type === 'weekly' ? 52 : 12), 2);

        // Hidden revisions count too: deleting one keeps its increase in the salary.
        return SalaryReviseHistory::withoutGlobalScope(SoftDeletingScope::class)
            ->where('employee_id', $salary->employee_id)
            ->where('date_from', $effectiveAt->toDateString())
            ->when($salary->created_at, fn ($query, $createdAt) => $query->where('salary_revised_on', '>=', $createdAt->toDateString()))
            ->lockForUpdate()->get(['increment_amount'])
            ->contains(fn ($revision) => abs((float) $revision->increment_amount - $annualIncrease) < 0.01);
    }

    /** Accepts YYYY-MM-DD, DD-MM-YY(YY) as Excel saves it, an Excel date cell, or ISO 8601 with a timezone offset. */
    private function date(mixed $value, string $field, int $line): ?Carbon
    {
        $value = trim((string) $value);
        if ($value === '') return null;
        $timezone = config('app.timezone');
        try {
            if (is_numeric($value) && (float) $value > 25569 && (float) $value < 100000) {
                return Carbon::parse(ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d H:i:s'), $timezone);
            }
            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
                return Carbon::parse($value.' 00:00:00', $timezone);
            }
            if (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4}|\d{2})$/', $value, $parts)) {
                $year = (int) $parts[3] + (strlen($parts[3]) === 2 ? 2000 : 0);
                if (checkdate((int) $parts[2], (int) $parts[1], $year)) return Carbon::create($year, (int) $parts[2], (int) $parts[1], 0, 0, 0, $timezone);
            }
            if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})$/', $value)) {
                return Carbon::parse($value)->setTimezone($timezone);
            }
        } catch (\Throwable) {
            // Reported below.
        }
        throw new RuntimeException("{$field} must be a date such as 2026-12-01 (row {$line}).");
    }
}
