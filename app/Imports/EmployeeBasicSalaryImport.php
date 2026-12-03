<?php

namespace App\Imports;

use App\Models\EmployeeSalary;
use App\Models\User;
use App\Services\Payroll\EmployeeSalaryManagementService;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use RuntimeException;

class EmployeeBasicSalaryImport implements ToCollection, WithHeadingRow, SkipsEmptyRows
{
    public int $importedRows = 0;
    public int $skippedRows = 0;

    public function __construct(
        private EmployeeSalaryManagementService $salaryService,
        private string $existingAction = 'overwrite',
    ) {}

    public function collection(Collection $rows): void
    {
        $seen = [];
        foreach ($rows as $index => $row) {
            $line = $index + 2;
            $data = $row->toArray();
            $employee = $this->employee($data, $line);
            if (isset($seen[$employee->id])) throw new RuntimeException("Duplicate employee on import row {$line}.");
            $seen[$employee->id] = true;

            $salary = EmployeeSalary::where('employee_id', $employee->id)->first();
            if (!$salary) throw new RuntimeException("Employee {$employee->username} does not have a salary record (row {$line}).");

            $currentBasicSalary = $salary->payment_type === 'weekly'
                ? (float) $salary->weekly_basic_salary
                : (float) $salary->monthly_basic_salary;
            if ($this->existingAction === 'skip' && $currentBasicSalary > 0) {
                $this->skippedRows++;
                continue;
            }

            $value = $data['basic_salary'] ?? null;
            if (!is_numeric($value) || (float) $value < 0) {
                throw new RuntimeException("Invalid basic_salary on import row {$line}.");
            }

            // This import format represents a fixed basic salary. The type is
            // intentionally inferred so the spreadsheet only needs two columns.
            $this->salaryService->updateBasicSalary($employee->id, 'fixed', (float) $value);
            $this->importedRows++;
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
}
