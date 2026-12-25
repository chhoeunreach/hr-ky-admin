<?php

namespace App\Http\Controllers\Web;

use App\Exports\MonthlyPayrollImportTemplateExport;
use App\Helpers\AppHelper;
use App\Http\Controllers\Controller;
use App\Imports\MonthlyPayrollPreviewImport;
use App\Models\Branch;
use App\Models\EmployeeSalary;
use App\Models\SalaryReviseHistory;
use App\Models\User;
use App\Traits\CustomAuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

class SalaryIncrementImportController extends Controller
{
    use CustomAuthorizesRequests;

    public function index(Request $request)
    {
        $this->authorize('view_payroll_list');
        $allowedBranchId = AppHelper::employeeBranchFilter();
        $branches = Branch::query()
            ->when($allowedBranchId, fn ($q) => $q->whereKey($allowedBranchId))
            ->orderBy('name')
            ->get(['id', 'name']);

        $month = $request->input('month') ?: now()->format('Y-m');
        $branchId = $allowedBranchId ?: $request->input('branch_id');
        $token = $request->input('token');
        $comparison = $token ? Cache::get('salary-increment-import:' . $token) : null;

        return view('admin.payroll.employeeSalary.increment_import', compact(
            'branches',
            'month',
            'branchId',
            'token',
            'comparison'
        ));
    }

    public function template(Request $request)
    {
        $this->authorize('view_payroll_list');
        $data = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
        ]);

        $month = $data['month'] ?? now()->format('Y-m');
        $allowedBranchId = AppHelper::employeeBranchFilter();
        $branchId = $allowedBranchId ?: ($data['branch_id'] ?? null);

        $users = User::query()
            ->with('employeeSalary:id,employee_id,monthly_basic_salary,annual_salary')
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->whereNull('deleted_at')
            ->orderBy('username')
            ->get(['id', 'username', 'name', 'branch_id']);

        $headings = ['username', 'salary'];
        $rows = [];
        foreach ($users as $user) {
            $sal = $user->employeeSalary;
            $current = $sal ? round((float) ($sal->monthly_basic_salary ?? ($sal->annual_salary / 12)), 2) : 0.0;
            $rows[] = [(string) $user->username, $current];
        }

        return Excel::download(
            new MonthlyPayrollImportTemplateExport($headings, $rows),
            'salary-increment-template-' . $month . '.xlsx'
        );
    }

    public function compare(Request $request)
    {
        $this->authorize('view_payroll_list');
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:5120'],
        ]);

        try {
            $sheet = Excel::toArray(new MonthlyPayrollPreviewImport(), $request->file('file'))[0] ?? [];
        } catch (\Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['file' => __('index.monthly_payroll_import_unreadable')]);
        }

        if (count($sheet) < 2) {
            throw ValidationException::withMessages(['file' => 'File Excel មិនមានទិន្នន័យទេ។']);
        }

        $headerRow = array_map(fn ($h) => mb_strtolower(trim((string) $h)), $sheet[0]);
        $userCol = array_search('username', $headerRow, true);
        $salCol = array_search('salary', $headerRow, true);
        if ($salCol === false) {
            $salCol = array_search('ប្រាក់ខែគោល', $headerRow, true);
        }
        if ($userCol === false || $salCol === false) {
            throw ValidationException::withMessages(['file' => 'ត្រូវតែមាន Column "username" និង "salary"។']);
        }

        $allowedBranchId = AppHelper::employeeBranchFilter();
        $branchId = $allowedBranchId ?: ($data['branch_id'] ?? null);

        $users = User::query()
            ->with(['employeeSalary:id,employee_id,monthly_basic_salary,annual_salary', 'branch:id,name'])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->whereNull('deleted_at')
            ->get(['id', 'username', 'name', 'branch_id'])
            ->keyBy(fn ($u) => mb_strtolower(trim((string) $u->username)));

        $rows = [];
        $seen = [];
        foreach (array_slice($sheet, 1) as $cells) {
            $username = trim((string) ($cells[$userCol] ?? ''));
            $rawSal = trim((string) ($cells[$salCol] ?? ''));
            if ($username === '' || $rawSal === '') continue;

            $key = mb_strtolower($username);
            if (isset($seen[$key])) continue;
            $seen[$key] = true;

            $user = $users->get($key);
            if (!$user) continue;

            $imported = round((float) str_replace([',', '$', ' '], '', $rawSal), 2);
            $sal = $user->employeeSalary;
            $current = $sal ? round((float) ($sal->monthly_basic_salary ?? ($sal->annual_salary / 12)), 2) : 0.0;
            $diff = round($imported - $current, 2);

            $status = 'same';
            if ($current <= 0 && $imported > 0) $status = 'new_base';
            elseif ($diff > 0) $status = 'increase';
            elseif ($diff < 0) $status = 'decrease';

            $rows[$user->id] = [
                'employee_id' => $user->id,
                'username' => $user->username,
                'name' => $user->name,
                'branch' => $user->branch?->name ?? '-',
                'current_salary' => $current,
                'imported_salary' => $imported,
                'increase' => $diff,
                'status' => $status,
                'applied' => false,
            ];
        }

        $token = (string) Str::uuid();
        Cache::put('salary-increment-import:' . $token, [
            'month' => $data['month'],
            'branch_id' => $branchId,
            'rows' => $rows,
        ], now()->addMinutes(60));

        return redirect()->route('admin.employee-salary.increment-import.index', [
            'month' => $data['month'],
            'branch_id' => $branchId,
            'token' => $token,
        ])->with('success', 'បានប្រៀបធៀបទិន្នន័យចំនួន ' . count($rows) . ' នាក់។');
    }

    public function applyOne(string $token, int $employeeId)
    {
        $this->authorize('view_payroll_list');
        $batch = Cache::get('salary-increment-import:' . $token);
        abort_unless($batch && isset($batch['rows'][$employeeId]), 404);

        $row = &$batch['rows'][$employeeId];
        if ((float) $row['increase'] !== 0.0 && !$row['applied']) {
            $this->saveIncrement($batch['month'], $row);
            $row['applied'] = true;
            Cache::put('salary-increment-import:' . $token, $batch, now()->addMinutes(60));
        }

        return redirect()->route('admin.employee-salary.increment-import.index', [
            'month' => $batch['month'],
            'branch_id' => $batch['branch_id'],
            'token' => $token,
        ])->with('success', 'បាន Apply តម្លើងប្រាក់ខែសម្រាប់ ' . $row['username'] . ' រួចរាល់។');
    }

    public function applyAll(string $token)
    {
        $this->authorize('view_payroll_list');
        $batch = Cache::get('salary-increment-import:' . $token);
        abort_unless($batch, 404);

        $count = 0;
        DB::transaction(function () use (&$batch, &$count) {
            foreach ($batch['rows'] as &$row) {
                if ((float) $row['increase'] !== 0.0 && !$row['applied']) {
                    $this->saveIncrement($batch['month'], $row);
                    $row['applied'] = true;
                    $count++;
                }
            }
            unset($row);
        });

        Cache::put('salary-increment-import:' . $token, $batch, now()->addMinutes(60));

        return redirect()->route('admin.employee-salary.increment-import.index', [
            'month' => $batch['month'],
            'branch_id' => $batch['branch_id'],
            'token' => $token,
        ])->with('success', 'បាន Apply តម្លើងប្រាក់ខែទាំងអស់ចំនួន ' . $count . ' នាក់ រួចរាល់។');
    }

    private function saveIncrement(string $month, array $row): void
    {
        if (($row['status'] ?? '') === 'new_base') {
            EmployeeSalary::updateOrCreate(
                ['employee_id' => (int) $row['employee_id']],
                [
                    'monthly_basic_salary' => $row['imported_salary'],
                    'annual_salary' => round($row['imported_salary'] * 12, 2),
                    'payroll_type' => 'monthly',
                    'updated_by' => auth()->id(),
                ]
            );
            return;
        }

        $revisedOn = $month . '-01';
        SalaryReviseHistory::updateOrCreate(
            ['employee_id' => (int) $row['employee_id'], 'salary_revised_on' => $revisedOn],
            [
                'effective_at' => $revisedOn,
                'recorded_at' => now(),
                'increment_amount' => $row['increase'],
                'base_salary' => $row['current_salary'],
                'revised_salary' => $row['imported_salary'],
                'remark' => 'Imported & compared from Excel (' . $month . ')',
                'created_by' => auth()->id(),
                'updated_by' => auth()->id(),
            ]
        );

        EmployeeSalary::updateOrCreate(
            ['employee_id' => (int) $row['employee_id']],
            [
                'monthly_basic_salary' => $row['imported_salary'],
                'annual_salary' => round($row['imported_salary'] * 12, 2),
                'payroll_type' => 'monthly',
                'updated_by' => auth()->id(),
            ]
        );
    }
}
