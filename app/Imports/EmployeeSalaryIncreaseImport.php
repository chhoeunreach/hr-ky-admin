<?php

namespace App\Imports;

use App\Models\User;
use App\Models\EmployeeSalary;
use App\Services\Payroll\EmployeeSalaryManagementService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use RuntimeException;

class EmployeeSalaryIncreaseImport implements ToCollection, WithHeadingRow, SkipsEmptyRows
{
    public function __construct(private EmployeeSalaryManagementService $salaryService) {}

    public function collection(Collection $rows): void
    {
        $seen = [];
        foreach ($rows as $index => $row) {
            $line = $index + 2;
            $data = $row->toArray();
            $employee = $this->employee($data, $line);
            if (isset($seen[$employee->id])) throw new RuntimeException("Use one salary increase per employee in each import file (row {$line}).");
            $seen[$employee->id] = true;

            $salary = EmployeeSalary::where('employee_id', $employee->id)->first();
            if (!$salary) throw new RuntimeException("Employee {$employee->username} does not have a salary record (row {$line}).");
            $increaseAmount = $data['increase_amount'] ?? null;
            if (!is_numeric($increaseAmount) || (float) $increaseAmount <= 0) {
                throw new RuntimeException("increase_amount must be greater than zero on import row {$line}.");
            }
            $currentBasic = (float) ($salary->payment_type === 'weekly' ? $salary->weekly_basic_salary : $salary->monthly_basic_salary);
            $newBasic = $currentBasic + (float) $increaseAmount;
            $effectiveAt = isset($data['effective_at']) && trim((string) $data['effective_at']) !== ''
                ? $this->timestamp($data['effective_at'], 'effective_at', $line)
                : now();
            if ($effectiveAt->gt(now())) throw new RuntimeException("effective_at cannot be in the future (row {$line}).");
            $recordedAt = isset($data['recorded_at']) && trim((string) $data['recorded_at']) !== ''
                ? $this->timestamp($data['recorded_at'], 'recorded_at', $line)
                : now();

            $this->salaryService->reviseToBasicSalary(
                $employee->id,
                (float) $newBasic,
                $effectiveAt,
                $recordedAt,
                trim((string) ($data['reason'] ?? '')) ?: null,
            );
        }
    }

    private function employee(array $row, int $line): User
    {
        $id = $row['employee_id'] ?? null;
        $username = trim((string) ($row['username'] ?? ''));
        if (!$id && $username === '') throw new RuntimeException("employee_id or username is required on import row {$line}.");

        $query = User::query()->where('is_active', 1)->where('status', 'verified');
        $byId = $id && is_numeric($id) ? (clone $query)->whereKey((int) $id)->first() : null;
        $byUsername = $username !== '' ? (clone $query)->where('username', $username)->first() : null;
        if (($id && !$byId) || ($username !== '' && !$byUsername)) {
            throw new RuntimeException("Active employee was not found on import row {$line}.");
        }
        if ($byId && $byUsername && $byId->id !== $byUsername->id) {
            throw new RuntimeException("employee_id and username do not match on import row {$line}.");
        }

        return $byId ?: $byUsername;
    }

    private function timestamp(mixed $value, string $field, int $line): Carbon
    {
        $value = trim((string) $value);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})$/', $value)) {
            throw new RuntimeException("{$field} must use ISO 8601, for example 2026-12-01T08:00:00+07:00 (row {$line}).");
        }
        try {
            return Carbon::parse($value, config('app.timezone'))->setTimezone(config('app.timezone'));
        } catch (\Throwable) {
            throw new RuntimeException("Invalid {$field} timestamp on import row {$line}.");
        }
    }
}
