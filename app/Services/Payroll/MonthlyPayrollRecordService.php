<?php

namespace App\Services\Payroll;

use App\Models\Branch;
use App\Models\EmployeePayslip;
use App\Models\MonthlyPayrollRecord;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MonthlyPayrollRecordService
{
    private const SNAPSHOT_FIELDS = ['month', 'branch_id', 'branch_name', 'currency', 'options', 'columns', 'rows', 'summary'];
    public function __construct(private GeneratePayrollService $generator, private MonthlyPayrollReportService $reports) {}

    public function preview(string $month, Branch $branch, array $options, string $currency, array $imports = [], ?int $replaces = null): array
    {
        // Use the same calculator and persistence path as Save, but roll back
        // every database change before returning the private preview snapshot.
        $level = DB::transactionLevel();
        DB::beginTransaction();
        try {
            $record = $this->generate($month, $branch, $options, $currency, null, $imports, $replaces);
            return $record->only(self::SNAPSHOT_FIELDS) + ($imports ? [
                'imports' => $imports, 'created_ids' => $record->options['import_created_employee_ids'],
            ] : []) + ($replaces ? ['replaces' => $replaces] : []);
        } finally {
            DB::rollBack($level);
        }
    }

    /**
     * A month that is already saved is shown as saved, unless $canReplace: then it is calculated again
     * when it is the only branch requested or its salaries changed. The old list stays until Save.
     */
    public function previewBranches(string $month, iterable $branches, array $options, string $currency, bool $canReplace = false): array
    {
        $single = collect($branches)->count() === 1;
        $payloads = $emptyBranches = [];
        foreach ($branches as $branch) {
            $saved = MonthlyPayrollRecord::where('month', $month)->where('branch_id', $branch->id)->first();
            if ($saved && $canReplace && ($single || $this->reports->changedSalaries([
                'isSavedReport' => true, 'savedRecords' => collect([$saved]), 'month' => Carbon::createFromFormat('!Y-m', $month),
            ]))) {
                try {
                    $payloads[] = $this->preview($month, $branch, $options, $currency, [], $saved->id);
                    continue;
                } catch (ValidationException) {
                    // Approved or paid payslips cannot be replaced, so the saved list is shown.
                }
            }
            if ($saved) {
                $payloads[] = $saved->only(self::SNAPSHOT_FIELDS) + ['already_saved' => true, 'record_id' => $saved->id];
                continue;
            }
            try {
                $payloads[] = $this->preview($month, $branch, $options, $currency);
            } catch (ValidationException $exception) {
                if (($exception->errors()['month'] ?? []) !== [__('index.monthly_payroll_nothing_to_save')]) throw $exception;
                $emptyBranches[] = $branch->name;
            }
        }
        if (!$payloads) throw ValidationException::withMessages(['month' => __('index.monthly_payroll_nothing_to_save')]);
        if (count(array_unique(array_column($payloads, 'currency'))) > 1) {
            throw ValidationException::withMessages(['branch_ids' => __('index.monthly_payroll_mixed_currencies')]);
        }
        return compact('payloads', 'emptyBranches');
    }

    public function saveBranches(array $payloads): void
    {
        DB::transaction(function () use ($payloads) {
            $payloads = collect($payloads)->sortBy('branch_id')->values();
            $branches = Branch::whereIn('id', $payloads->pluck('branch_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($branches->count() !== $payloads->count()) {
                throw ValidationException::withMessages(['branch_ids' => __('index.monthly_payroll_preview_changed')]);
            }
            $created = 0;
            foreach ($payloads as $payload) {
                if (!empty($payload['already_saved'])) {
                    $record = MonthlyPayrollRecord::whereKey($payload['record_id'])->lockForUpdate()->first();
                    if (!$record || !hash_equals($this->fingerprint($payload), $this->fingerprint($record->only(self::SNAPSHOT_FIELDS)))) {
                        throw ValidationException::withMessages(['preview' => __('index.monthly_payroll_preview_changed')]);
                    }
                    continue;
                }
                $this->generate($payload['month'], $branches[$payload['branch_id']], $payload['options'], $payload['currency'], $payload, $payload['imports'] ?? [], $payload['replaces'] ?? null);
                $created++;
            }
            if (!$created) throw ValidationException::withMessages(['month' => __('index.monthly_payroll_already_saved')]);
        });
    }

    /**
     * Preview a saved list again with its own settings. The old list and its payslips are deleted
     * in the same transaction as the new calculation, so they stay until the preview is saved.
     */
    public function previewReplacement(MonthlyPayrollRecord $record, Branch $branch, string $currency): array
    {
        $keys = ['absent_paid', 'approved_paid_leaves', 'attendance', 'include_tds', 'include_ssf', 'include_pf', 'include_tada', 'include_advance_salary'];
        $options = array_replace(array_fill_keys($keys, 0), array_intersect_key($record->options ?? [], array_flip($keys)));
        return $this->preview($record->month, $branch, $options, $currency, [], $record->id);
    }

    private function deleteRecord(int $recordId, string $month, Branch $branch): void
    {
        $record = MonthlyPayrollRecord::whereKey($recordId)->where('month', $month)->where('branch_id', $branch->id)->lockForUpdate()->first();
        if (!$record) throw ValidationException::withMessages(['preview' => __('index.monthly_payroll_preview_changed')]);
        $savedIds = fn ($records) => $records->flatMap(fn ($item) => array_map(fn ($row) => (int) ($row['attributes']['id'] ?? 0), $item->rows))->filter()->all();
        // An employee who changed branch keeps the payslip that another saved list contains.
        $elsewhere = $savedIds(MonthlyPayrollRecord::where('month', $month)->whereKeyNot($record->id)->get());
        $payslips = EmployeePayslip::withoutGlobalScopes()->where('salary_cycle', 'monthly')->where('salary_from', $month.'-01')
            ->where(fn ($query) => $query->whereIn('id', $savedIds(collect([$record])))
                ->orWhereHas('employee', fn ($employee) => $employee->withTrashed()->where('branch_id', $branch->id)))
            ->whereNotIn('id', $elsewhere)->lockForUpdate()->get();
        $blocked = $payslips->whereNotIn('status', ['generated', 'canceled']);
        if ($blocked->isNotEmpty()) {
            throw ValidationException::withMessages(['month' => __('index.monthly_payroll_regenerate_blocked', ['count' => $blocked->count()])]);
        }
        foreach ($payslips as $payslip) {
            $payslip->payslipDetail()->delete();
            $payslip->additionalData()->delete();
            $payslip->delete();
        }
        $record->delete();
    }

    public function deleteSavedRecord(MonthlyPayrollRecord $record): void
    {
        DB::transaction(function () use ($record) {
            $record = MonthlyPayrollRecord::lockForUpdate()->findOrFail($record->id);
            $branch = Branch::findOrFail($record->branch_id);
            $this->deleteRecord($record->id, $record->month, $branch);
        });
    }

    /**
     * Employees who worked in the month but have no salary yet are listed with zero amounts.
     *
     * @return int[] their ids
     */
    private function addEmployeesWithoutSalary(string $month, Branch $branch, array $options): array
    {
        $start = Carbon::createFromFormat('!Y-m', $month)->startOfMonth();
        $period = [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()];
        $days = DB::table('users')->join('attendances', 'attendances.user_id', '=', 'users.id')
            ->where('users.branch_id', $branch->id)
            ->when(empty($options['include_inactive']), fn ($q) => $q->where('users.is_active', 1)->where('users.status', 'verified'))
            ->whereNull('users.deleted_at')
            ->where(fn ($query) => $query->whereNull('users.joining_date')->orWhere('users.joining_date', '<=', $period[1]))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('employee_salaries')->whereColumn('employee_salaries.employee_id', 'users.id'))
            ->where('attendances.attendance_status', 1)->whereBetween('attendances.attendance_date', $period)
            ->groupBy('users.id')->selectRaw('users.id, count(distinct attendances.attendance_date) as days')->pluck('days', 'id');
        $existing = EmployeePayslip::withoutGlobalScopes()->whereIn('employee_id', $days->keys())->where('salary_cycle', 'monthly')
            ->where('salary_from', '<=', $period[1])->where('salary_to', '>=', $period[0])->pluck('employee_id')->all();
        $days = $days->except($existing);
        foreach ($days as $employeeId => $count) {
            app(MonthlyPayrollImportService::class)->createPayslip($employeeId, $branch->id, $month, $options, (int) $count);
        }
        return $days->keys()->all();
    }

    /** @return int[] employees whose payslip was created by the import */
    private function applyImports(array $imports, Branch $branch, array $options, array $filters): array
    {
        $service = app(MonthlyPayrollImportService::class);
        $existing = $this->reports->report($filters)['payslips']->pluck('employee_id')->all();
        $created = array_values(array_diff(array_keys($imports), $existing));
        foreach ($created as $employeeId) $service->createPayslip($employeeId, $branch->id, $filters['month'], $options);
        $report = $this->reports->report($filters);
        $payslips = $report['payslips']->groupBy('employee_id');
        foreach ($imports as $employeeId => $values) {
            // An amount for the month cannot be split between two payslips.
            if (($payslips[$employeeId] ?? collect())->count() !== 1) {
                throw ValidationException::withMessages(['file' => __('index.monthly_payroll_import_multiple_payslips', ['employee' => $employeeId])]);
            }
            $payslip = $payslips[$employeeId]->first();
            $current = $this->reports->rowValues($payslip, $report['commissions'][$employeeId] ?? [], 1);
            // Reload: the report adds display attributes that are not payslip columns.
            $service->apply(EmployeePayslip::with('employee')->findOrFail($payslip->id), $values, $current);
        }
        return $created;
    }

    private function fingerprint(array $snapshot): string
    {
        $rows = array_map(fn ($row) => [
            'employee' => $row['employee'], 'values' => $row['values'],
            'status' => $row['attributes']['status'] ?? null,
            'salary_from' => $row['attributes']['salary_from'] ?? null,
            'salary_to' => $row['attributes']['salary_to'] ?? null,
        ], $snapshot['rows']);
        return hash('sha256', json_encode([
            $snapshot['month'], (int) $snapshot['branch_id'], $snapshot['currency'],
            $snapshot['columns'], $rows, $snapshot['summary'],
        ], JSON_THROW_ON_ERROR));
    }

    public function generate(string $month, Branch $branch, array $options, string $currency, ?array $reviewed = null, array $imports = [], ?int $replaces = null): MonthlyPayrollRecord
    {
        return DB::transaction(function () use ($month, $branch, $options, $currency, $reviewed, $imports, $replaces) {
            // Serialize generation for this branch, including simultaneous requests.
            Branch::whereKey($branch->id)->lockForUpdate()->firstOrFail();
            if ($replaces) $this->deleteRecord($replaces, $month, $branch);
            if (MonthlyPayrollRecord::where('month', $month)->where('branch_id', $branch->id)->exists()) {
                throw ValidationException::withMessages(['month' => __('index.monthly_payroll_already_saved')]);
            }
            [$year, $number] = explode('-', $month);
            $this->generator->getEmployeeSalariesToCreatePayslip($options + [
                'salary_cycle' => 'monthly', 'year' => $year, 'month' => $number,
                'branch_id' => $branch->id, 'department_id' => null,
                'preserve_existing' => true, 'is_bs_enabled' => false,
            ]);
            $withoutSalary = $this->addEmployeesWithoutSalary($month, $branch, $options);
            $attendanceBonus = app(MonthlyAttendanceBonusService::class);
            EmployeePayslip::with(['employee', 'payslipDetail.salaryComponent', 'additionalData.salaryComponent'])
                ->where('salary_cycle', 'monthly')->where('salary_from', $month.'-01')
                ->whereIn('status', ['generated', 'review'])->whereNotIn('employee_id', $withoutSalary)
                ->whereHas('employee', fn ($query) => $query->where('branch_id', $branch->id))
                ->get()->each(fn ($payslip) => $attendanceBonus->apply($payslip));
            $filters = [
                'month' => $month, 'branch_id' => $branch->id, 'department_id' => null,
                'q' => '', 'status' => null, 'per_page' => 'all', 'export' => null, 'live' => true,
            ];
            if ($imports) {
                // Values a user imported into the preview override the calculated payslips.
                $options = array_replace($options, [
                    'imported_employee_ids' => array_keys($imports),
                    'import_created_employee_ids' => $this->applyImports($imports, $branch, $options, $filters),
                ]);
            }
            $report = $this->reports->report($filters);
            if ($report['payslips']->isEmpty()) {
                throw ValidationException::withMessages(['month' => __('index.monthly_payroll_nothing_to_save')]);
            }
            $rows = $report['payslips']->values()->map(function ($payslip, $index) use ($report) {
                $commissions = $report['commissions'][$payslip->employee_id] ?? [];
                return [
                    'attributes' => array_diff_key($payslip->getAttributes(), ['monthly_salary_parts' => true, 'monthly_increase' => true, 'attendance_counts' => true]),
                    'employee' => $payslip->employee?->only(['id', 'name', 'english_name', 'username', 'employee_code', 'branch_id', 'department_id']),
                    'values' => $this->reports->rowValues($payslip, $commissions, $index + 1),
                    'commission_total' => array_sum($commissions),
                ];
            })->all();
            if ($reviewed !== null && !hash_equals($this->fingerprint($reviewed), $this->fingerprint([
                'month' => $month, 'branch_id' => $branch->id, 'currency' => $currency,
                'columns' => $report['columns'], 'rows' => $rows, 'summary' => $report['summary'],
            ]))) {
                throw ValidationException::withMessages(['preview' => __('index.monthly_payroll_preview_changed')]);
            }
            $actor = auth('admin')->user() ?? auth()->user();
            return MonthlyPayrollRecord::create([
                'month' => $month, 'branch_id' => $branch->id, 'branch_name' => $branch->name,
                'currency' => $currency, 'options' => $options + ['loan_amount_source' => MonthlyPayrollLoanService::SOURCE], 'columns' => $report['columns'],
                'rows' => $rows, 'summary' => $report['summary'],
                'generated_by' => $actor?->id, 'generated_by_name' => $actor?->name,
                'generated_by_type' => auth('admin')->check() ? 'admin' : 'user',
            ]);
        });
    }
}
