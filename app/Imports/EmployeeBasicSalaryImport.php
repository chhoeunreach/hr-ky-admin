<?php

namespace App\Imports;

use App\Imports\Concerns\ReadsSalaryRows;
use App\Models\EmployeeSalary;
use App\Models\User;
use App\Services\Payroll\EmployeeSalaryManagementService;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use RuntimeException;

class EmployeeBasicSalaryImport implements ToCollection, WithHeadingRow, SkipsEmptyRows
{
    use ReadsSalaryRows;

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
            if (!$employee) continue;
            if (isset($seen[$employee->id])) throw new RuntimeException("Duplicate employee on import row {$line}.");
            $seen[$employee->id] = true;

            // A row that has not been filled in yet leaves the employee unchanged.
            $value = $this->amount($data['basic_salary'] ?? null);
            if ($value === null) {
                $this->skippedRows++;
                continue;
            }

            $salary = EmployeeSalary::where('employee_id', $employee->id)->first();
            $currentBasicSalary = (float) ($salary?->payment_type === 'weekly'
                ? $salary->weekly_basic_salary
                : $salary?->monthly_basic_salary);
            if ($this->existingAction === 'skip' && $currentBasicSalary > 0) {
                $this->skippedRows++;
                continue;
            }

            if (!is_numeric($value) || (float) $value < 0) {
                throw new RuntimeException("Invalid basic_salary for {$employee->username} on import row {$line}.");
            }

            // This import format represents a fixed basic salary. The type is
            // intentionally inferred so the spreadsheet only needs two columns.
            try {
                $this->salaryService->updateBasicSalary($employee->id, round((float) $value, 2));
            } catch (ValidationException $exception) {
                throw new RuntimeException("{$employee->username} (row {$line}): ".$exception->getMessage(), 0, $exception);
            }
            $this->importedRows++;
        }
        $this->requireMatches($rows->count());
    }
}
