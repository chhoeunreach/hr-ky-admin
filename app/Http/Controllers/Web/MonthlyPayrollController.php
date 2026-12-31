<?php

namespace App\Http\Controllers\Web;

use App\Exports\EmployeeSalaryTableExport;
use App\Exports\MonthlyPayrollImportTemplateExport;
use App\Helpers\AppHelper;
use App\Http\Controllers\Controller;
use App\Imports\MonthlyPayrollPreviewImport;
use App\Models\Branch;
use App\Models\Department;
use App\Models\EmployeePayslip;
use App\Models\MonthlyPayrollRecord;
use App\Models\SalaryReviseHistory;
use App\Services\Payroll\MonthlyPayrollImportService;
use App\Services\Payroll\PayrollPaymentReversalService;
use App\Services\Payroll\MonthlyPayrollReportService;
use App\Services\Payroll\MonthlyPayrollRecordService;
use App\Traits\CustomAuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

class MonthlyPayrollController extends Controller
{
    use CustomAuthorizesRequests;

    public function updateIncentive(Request $request, int $payslipId)
    {
        $this->authorize('view_monthly_payroll');
        $this->authorize('edit_payroll');
        $data = $request->validate([
            'bonus' => ['required', 'numeric', 'min:0', 'max:999999999', 'decimal:0,2'],
            'expected_bonus' => ['required', 'numeric'],
            'expected_net' => ['required', 'numeric'],
        ]);
        $month = $branchId = null;
        DB::transaction(function () use ($payslipId, $data, &$month, &$branchId) {
            $payslip = EmployeePayslip::with('employee')->findOrFail($payslipId);
            $branchId = $payslip->employee?->branch_id;
            abort_unless(AppHelper::canAccessBranch($branchId), 403);
            abort_unless($branchId && $payslip->salary_cycle === 'monthly', 422);
            // Generation and saving acquire this same lock before snapshotting payroll.
            Branch::whereKey($branchId)->lockForUpdate()->firstOrFail();
            $payslip = EmployeePayslip::whereKey($payslipId)->lockForUpdate()->firstOrFail();
            $month = substr((string) $payslip->salary_from, 0, 7);
            if (!in_array($payslip->status, ['generated', 'review'], true)
                || MonthlyPayrollRecord::where('month', $month)->where('branch_id', $branchId)->exists()) {
                throw ValidationException::withMessages(['bonus' => __('index.monthly_payroll_incentive_readonly')]);
            }
            if (round((float) $payslip->bonus, 2) !== round((float) $data['expected_bonus'], 2)
                || round((float) $payslip->net_salary, 2) !== round((float) $data['expected_net'], 2)) {
                throw ValidationException::withMessages(['bonus' => __('index.monthly_payroll_incentive_stale')]);
            }
            $amount = round((float) $data['bonus'], 2);
            $payslip->update([
                'bonus' => $amount,
                'net_salary' => round((float) $payslip->net_salary + $amount - (float) $payslip->bonus, 2),
                'updated_by' => auth()->id(),
            ]);
        });
        return redirect()->route('admin.monthly-payroll.index', ['month' => $month, 'branch_id' => $branchId])
            ->with('success', __('index.monthly_payroll_incentive_saved'));
    }

    public function index(Request $request, MonthlyPayrollReportService $service)
    {
        $this->authorize('view_monthly_payroll');
        $request->validate([
            'month' => ['nullable', 'date_format:Y-m'], 'branch_id' => ['nullable', 'integer', 'min:1'],
            'department_id' => ['nullable', 'integer', 'min:1'], 'q' => ['nullable', 'string', 'max:200'],
            'status' => ['nullable', 'in:generated,review,locked,paid,canceled'], 'per_page' => ['nullable', 'in:10,25,50,100,all'],
            'export' => ['nullable', 'in:csv,excel,print,pdf'], 'orientation' => ['nullable', 'in:portrait,landscape'],
            'paper' => ['nullable', 'in:A3,A4'],
            'view' => ['nullable', 'in:monthly,generate,yearly,list'], 'year' => ['nullable', 'integer', 'between:2000,2100'],
        ]);
        if ($request->filled('export')) $this->authorize('export_monthly_payroll');
        $allowedBranchId = AppHelper::employeeBranchFilter();
        $branchId = $allowedBranchId ?: $request->input('branch_id');
        $filters = ['month' => $request->input('month') ?: now()->format('Y-m'), 'branch_id' => $branchId,
            'department_id' => $request->input('department_id'), 'q' => trim((string) $request->input('q')),
            'status' => $request->input('status'), 'per_page' => $request->input('per_page') ?: '25', 'export' => $request->input('export')];
        $year = (int) ($request->input('year') ?: substr($filters['month'], 0, 4));
        if ($request->input('view') === 'list') {
            $branches = Branch::query()->when($allowedBranchId, fn ($q) => $q->whereKey($allowedBranchId))->orderBy('name')->get(['id', 'name']);
            return view('admin.payroll.monthly.list', ['lists' => $service->savedLists($filters, $year)] + compact('branches', 'filters', 'year'));
        }
        if ($request->input('view') === 'yearly') {
            $filters['month'] = sprintf('%04d-%02d', $year, (int) substr($filters['month'], 5));
            $branches = Branch::query()->when($allowedBranchId, fn ($q) => $q->whereKey($allowedBranchId))->orderBy('name')->get(['id', 'name']);
            $departments = Department::query()->when($allowedBranchId, fn ($q) => $q->where('branch_id', $allowedBranchId))->orderBy('dept_name')->get(['id', 'dept_name', 'branch_id']);
            $currency = AppHelper::getCompanyPaymentCurrencySymbol();
            return view('admin.payroll.monthly.yearly', $service->yearly($filters, $year) + compact('branches', 'departments', 'filters', 'currency', 'year'));
        }
        $report = $service->report($filters);
        $currency = $report['savedCurrency'] ?? AppHelper::getCompanyPaymentCurrencySymbol();
        if ($filters['export']) {
            if (in_array($filters['export'], ['csv', 'excel'], true)) {
                $table = $service->exportTable($report);
                if ($filters['export'] === 'csv') $table['rows'] = array_map(fn ($row) => array_map(fn ($value) => preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value, $row), $table['rows']);
                return Excel::download(new EmployeeSalaryTableExport($table['headings'], $table['rows']), 'monthly-payroll-'.$filters['month'].($filters['export'] === 'csv' ? '.csv' : '.xlsx'));
            }
            return view('admin.payroll.monthly.export', $report + compact('currency', 'service', 'filters') + [
                'format' => $filters['export'], 'orientation' => $request->input('orientation') ?: 'landscape',
                'paper' => $request->input('paper') ?: 'A4']);
        }
        $data = $report + compact('filters', 'currency', 'service') + [
            'missingEmployees' => $service->missingEmployees($report, $filters), 'changedSalaries' => $service->changedSalaries($report)];
        if ($request->header('X-Monthly-Payroll-Fragment') === '1') return view('admin.payroll.monthly.fragment', $data);
        $branches = Branch::query()->when($allowedBranchId, fn ($q) => $q->whereKey($allowedBranchId))->orderBy('name')->get(['id', 'name']);
        $departments = Department::query()->when($allowedBranchId, fn ($q) => $q->where('branch_id', $allowedBranchId))->orderBy('dept_name')->get(['id', 'dept_name', 'branch_id']);
        return view('admin.payroll.monthly.index', $data + compact('branches', 'departments'));
    }

    public function generate(Request $request, MonthlyPayrollRecordService $service)
    {
        $this->authorize('view_monthly_payroll');
        $this->authorize('generate_payroll');
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'], 'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'branch_ids' => ['nullable', 'array'], 'branch_ids.*' => ['integer', 'distinct', 'exists:branches,id'],
            'return_view' => ['nullable', 'in:monthly,yearly'],
            'attendance' => ['nullable', 'boolean'], 'include_tds' => ['nullable', 'boolean'],
            'include_ssf' => ['nullable', 'boolean'], 'include_pf' => ['nullable', 'boolean'],
            'include_tada' => ['nullable', 'boolean'], 'include_advance_salary' => ['nullable', 'boolean'],
            'absent_paid' => ['nullable', 'boolean'], 'approved_paid_leaves' => ['nullable', 'boolean'],
        ]);
        $allowedBranchId = AppHelper::employeeBranchFilter();
        $branchIds = array_map('intval', $data['branch_ids'] ?? (isset($data['branch_id']) ? [$data['branch_id']] : []));
        abort_if(auth()->user()?->branch_id && !AppHelper::canAccessAllBranches() && array_diff($branchIds, AppHelper::accessibleBranchIds()), 403);
        $branches = Branch::query()->when($allowedBranchId, fn ($query) => $query->whereKey($allowedBranchId))
            ->when($branchIds, fn ($query) => $query->whereIn('id', $branchIds))->orderBy('id')->get();
        abort_if($branchIds && $branches->count() !== count($branchIds), 403);
        if ($branches->isEmpty()) throw \Illuminate\Validation\ValidationException::withMessages(['branch_ids' => __('index.monthly_payroll_no_branches')]);
        $options = ['absent_paid' => (int) ($data['absent_paid'] ?? 0), 'approved_paid_leaves' => (int) ($data['approved_paid_leaves'] ?? 0)];
        foreach (['attendance', 'include_tds', 'include_ssf', 'include_pf', 'include_tada', 'include_advance_salary'] as $key) $options[$key] = (int) ($data[$key] ?? 0);
        $batch = $service->previewBranches($data['month'], $branches, $options, AppHelper::getCompanyPaymentCurrencySymbol(),
            auth('admin')->check() || (bool) auth()->user()?->can('delete_payroll'));
        return $this->openPreview($batch, $data['return_view'] ?? 'monthly');
    }

    /** Prototype: Import salary directly from Excel without running Generate first. */
    public function importDirect(Request $request, MonthlyPayrollImportService $importer, MonthlyPayrollRecordService $service)
    {
        $this->authorize('view_monthly_payroll');
        $this->authorize('generate_payroll');
        $this->authorize('edit_payroll');
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'branch_ids' => ['nullable', 'array'],
            'branch_ids.*' => ['integer', 'distinct', 'exists:branches,id'],
            'return_view' => ['nullable', 'in:monthly,yearly'],
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:5120'],
        ]);
        $allowedBranchId = AppHelper::employeeBranchFilter();
        $branchIds = array_map('intval', $data['branch_ids'] ?? (isset($data['branch_id']) ? [$data['branch_id']] : []));
        abort_if(auth()->user()?->branch_id && !AppHelper::canAccessAllBranches() && array_diff($branchIds, AppHelper::accessibleBranchIds()), 403);
        $branches = Branch::query()->when($allowedBranchId, fn ($query) => $query->whereKey($allowedBranchId))
            ->when($branchIds, fn ($query) => $query->whereIn('id', $branchIds))->orderBy('id')->get();
        abort_if($branchIds && $branches->count() !== count($branchIds), 403);
        if ($branches->isEmpty()) {
            throw ValidationException::withMessages(['branch_ids' => __('index.monthly_payroll_no_branches')]);
        }

        try {
            $sheet = Excel::toArray(new MonthlyPayrollPreviewImport(), $request->file('file'))[0] ?? [];
        } catch (\Throwable $exception) {
            report($exception);
            throw ValidationException::withMessages(['file' => __('index.monthly_payroll_import_unreadable')]);
        }

        $options = ['absent_paid' => 0, 'approved_paid_leaves' => 1, 'attendance' => 1, 'include_tds' => 1, 'include_ssf' => 1, 'include_pf' => 1, 'include_tada' => 1, 'include_advance_salary' => 1, 'include_inactive' => 1];
        $batch = $service->previewBranches(
            $data['month'],
            $branches,
            $options,
            AppHelper::getCompanyPaymentCurrencySymbol(),
            auth('admin')->check() || (bool) auth()->user()?->can('delete_payroll')
        );

        $result = $importer->parse($sheet, $batch['payloads']);
        foreach ($batch['payloads'] as &$payload) {
            $imports = $result['imports'][(int) $payload['branch_id']] ?? [];
            if (!$imports) continue;

            $sysBasicByEmp = $sysIncreaseByEmp = [];
            foreach ($payload['rows'] ?? [] as $row) {
                $eid = (int) ($row['attributes']['employee_id'] ?? 0);
                if ($eid) {
                    $sysBasicByEmp[$eid] = round((float) ($row['values']['basic_salary'] ?? 0), 2);
                    $sysIncreaseByEmp[$eid] = (float) ($row['values']['increase'] ?? 0);
                }
            }

            foreach ($imports as $eid => &$imp) {
                // Without a basic salary in the system, or with an increase of this month, both columns are used as typed.
                $asTyped = ($sysBasicByEmp[(int) $eid] ?? 0.0) <= 0 || ($imp['increase'] ?? $sysIncreaseByEmp[(int) $eid] ?? 0) > 0;
                if (isset($imp['basic_salary']) && !$asTyped) {
                    $excelBasic = round((float) $imp['basic_salary'], 2);
                    $sysBasic = $sysBasicByEmp[(int) $eid] ?? 0.0;
                    unset($imp['basic_salary']); // Do not overwrite system basic_salary
                    if ($excelBasic > $sysBasic) {
                        $imp['increase'] = round($excelBasic - $sysBasic, 2);
                    }
                }
            }
            unset($imp);

            $payload = $service->preview(
                $payload['month'],
                Branch::findOrFail($payload['branch_id']),
                $payload['options'],
                $payload['currency'],
                $imports,
                $payload['replaces'] ?? null
            );
        }
        unset($payload);

        $message = __('index.monthly_payroll_imported', ['count' => $result['imported']]);
        if ($result['skipped']) $message .= ' '.__('index.monthly_payroll_import_skipped', ['count' => $result['skipped']]);
        if ($result['ignored']) $message .= ' '.__('index.monthly_payroll_import_ignored', ['columns' => implode(', ', $result['ignored'])]);

        return $this->openPreview($batch, $data['return_view'] ?? 'monthly')->with('success', $message);
    }

    /** Download Excel template for direct salary import. */
    public function importDirectTemplate(Request $request, MonthlyPayrollImportService $importer, MonthlyPayrollRecordService $service)
    {
        $this->authorize('view_monthly_payroll');
        $this->authorize('edit_payroll');
        $data = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
        ]);
        $month = $data['month'] ?? now()->format('Y-m');
        $allowedBranchId = AppHelper::employeeBranchFilter();
        $branchIds = isset($data['branch_id']) ? [(int) $data['branch_id']] : [];
        $branches = Branch::query()->when($allowedBranchId, fn ($query) => $query->whereKey($allowedBranchId))
            ->when($branchIds, fn ($query) => $query->whereIn('id', $branchIds))->orderBy('id')->get();
        if ($branches->isEmpty()) {
            throw ValidationException::withMessages(['branch_id' => __('index.monthly_payroll_no_branches')]);
        }

        $options = ['absent_paid' => 0, 'approved_paid_leaves' => 1, 'attendance' => 1, 'include_tds' => 1, 'include_ssf' => 1, 'include_pf' => 1, 'include_tada' => 1, 'include_advance_salary' => 1, 'include_inactive' => 1];
        $batch = $service->previewBranches(
            $month,
            $branches,
            $options,
            AppHelper::getCompanyPaymentCurrencySymbol(),
            auth('admin')->check() || (bool) auth()->user()?->can('delete_payroll')
        );
        $template = $importer->template($batch['payloads']);

        return Excel::download(
            new MonthlyPayrollImportTemplateExport($template['headings'], $template['rows']),
            'monthly-payroll-import-' . $month . '.xlsx'
        );
    }

    /** Recalculate a saved list. Nothing is deleted until the new preview is saved. */
    public function regenerate(int $recordId, MonthlyPayrollRecordService $service)
    {
        $this->authorize('view_monthly_payroll');
        $this->authorize('generate_payroll');
        $this->authorize('delete_payroll');
        $record = MonthlyPayrollRecord::findOrFail($recordId);
        abort_unless(AppHelper::canAccessBranch($record->branch_id), 403);
        $payload = $service->previewReplacement($record, Branch::findOrFail($record->branch_id), AppHelper::getCompanyPaymentCurrencySymbol());
        return $this->openPreview(['payloads' => [$payload], 'emptyBranches' => []], 'monthly');
    }

    public function destroyRecord(int $recordId, MonthlyPayrollRecordService $service)
    {
        $this->authorize('view_monthly_payroll');
        $this->authorize('delete_payroll');
        $record = MonthlyPayrollRecord::findOrFail($recordId);
        abort_unless(AppHelper::canAccessBranch($record->branch_id), 403);
        $service->deleteSavedRecord($record);
        return redirect()->route('admin.monthly-payroll.index', [
            'view' => 'list', 'year' => substr($record->month, 0, 4),
        ])->with('success', __('index.monthly_payroll_deleted'));
    }

    public function updateRecordStatus(Request $request, int $recordId)
    {
        $this->authorize('view_monthly_payroll');
        $this->authorize('edit_payroll');
        $data = $request->validate(['status' => ['required', 'in:generated,review,locked,paid,canceled']]);
        $record = MonthlyPayrollRecord::findOrFail($recordId);
        abort_unless(AppHelper::canAccessBranch($record->branch_id), 403);
        // Update the payslips this saved list contains; History reads its status from them.
        $payslipIds = array_values(array_filter(array_map(fn ($row) => $row['attributes']['id'] ?? null, $record->rows ?? [])));
        $payslips = EmployeePayslip::withoutGlobalScopes()->where('salary_cycle', 'monthly');
        if ($payslipIds) {
            $payslips->whereIn('id', $payslipIds);
        } else {
            $payslips->where('salary_from', $record->month.'-01')
                ->whereHas('employee', fn ($employee) => $employee->withTrashed()->where('branch_id', $record->branch_id));
        }
        // Paid payslips stay paid; History hides the form once any payslip is paid.
        $payslips->where('status', '!=', 'paid')->update(['status' => $data['status']]);
        return back()->with('success', 'Payroll status updated.');
    }

    /** Admin only: undo queue payments of payslips in this saved list so it can be corrected or deleted. */
    public function revertPayments(Request $request, int $recordId, PayrollPaymentReversalService $service)
    {
        abort_unless(PayrollPaymentReversalService::canRevert(), 403);
        $data = $request->validate([
            'payslip_ids' => ['required', 'array', 'min:1'],
            'payslip_ids.*' => ['integer', 'min:1'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);
        $record = MonthlyPayrollRecord::findOrFail($recordId);
        abort_unless(AppHelper::canAccessBranch($record->branch_id), 403);
        // Only payslips that belong to this saved list may be reverted from it.
        $recordPayslipIds = array_map('intval', array_filter(array_map(fn ($row) => $row['attributes']['id'] ?? null, $record->rows ?? [])));
        $ids = array_values(array_intersect(array_map('intval', $data['payslip_ids']), $recordPayslipIds));
        if (!$ids) {
            return back()->with('danger', 'The selected payslips are not in this payroll list.');
        }
        try {
            $count = $service->revert($ids, trim($data['reason']));
        } catch (\DomainException $e) {
            return back()->with('danger', $e->getMessage());
        }
        return back()->with('success', "Payment reverted for {$count} payslip(s). They are now locked and can be paid again from the payroll queue.");
    }

    private function openPreview(array $batch, string $returnView)
    {
        $token = (string) Str::uuid();
        Cache::put('monthly-payroll-preview:'.$token, ['owner' => $this->previewOwner(), 'return_view' => $returnView] + $batch, now()->addMinutes(30));
        return redirect()->route('admin.monthly-payroll.preview', ['token' => $token]);
    }

    private function previewOwner(): string
    {
        return auth('admin')->check() ? 'admin:'.auth('admin')->id() : 'user:'.auth()->id();
    }

    private function previewData(string $token): array
    {
        $this->authorize('view_monthly_payroll');
        $this->authorize('generate_payroll');
        $preview = Cache::get('monthly-payroll-preview:'.$token);
        abort_unless($preview, 410, __('index.monthly_payroll_preview_expired'));
        abort_unless($preview['owner'] === $this->previewOwner(), 403);
        $preview['payloads'] ??= [$preview['payload']]; // Keep existing single-branch preview links valid.
        foreach ($preview['payloads'] as $payload) abort_unless(AppHelper::canAccessBranch($payload['branch_id']), 403);
        return $preview;
    }

    public function preview(string $token, MonthlyPayrollReportService $service)
    {
        $preview = $this->previewData($token);
        $payloads = $preview['payloads'];
        $payload = $payloads[0];
        $branchId = count($payloads) === 1 ? $payload['branch_id'] : null;
        $filters = ['month' => $payload['month'], 'branch_id' => $branchId, 'department_id' => null,
            'q' => '', 'status' => null, 'per_page' => 'all', 'export' => null];
        $report = $service->savedReport(collect($payloads)->map(fn ($item) => (new MonthlyPayrollRecord())->forceFill($item)), $filters);
        $returnUrl = route('admin.monthly-payroll.index', ['month' => $payload['month'], 'branch_id' => $branchId,
            'view' => $preview['return_view'], 'year' => substr($payload['month'], 0, 4)]);
        return view('admin.payroll.monthly.preview', array_replace($report, [
            'missingEmployees' => $service->missingEmployees($report, $filters),
            'isSavedReport' => false, 'isPreview' => true, 'currency' => $payload['currency'],
            'service' => $service, 'filters' => $filters, 'token' => $token, 'payload' => $payload, 'returnUrl' => $returnUrl,
            'branchPreviews' => $payloads, 'emptyBranches' => $preview['emptyBranches'] ?? [],
            'importedIds' => collect($payloads)->flatMap(fn ($item) => array_keys($item['imports'] ?? []))->all(),
            'canSave' => collect($payloads)->contains(fn ($item) => empty($item['already_saved'])),
        ]));
    }

    public function importTemplate(string $token, MonthlyPayrollImportService $service)
    {
        $preview = $this->previewData($token);
        $this->authorize('edit_payroll');
        $template = $service->template($preview['payloads']);
        return Excel::download(new MonthlyPayrollImportTemplateExport($template['headings'], $template['rows']),
            'monthly-payroll-import-'.$preview['payloads'][0]['month'].'.xlsx');
    }

    public function importPreview(Request $request, string $token, MonthlyPayrollImportService $importer, MonthlyPayrollRecordService $service)
    {
        $preview = $this->previewData($token);
        $this->authorize('edit_payroll');
        $request->validate(['file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:5120']]);
        try {
            $sheet = Excel::toArray(new MonthlyPayrollPreviewImport(), $request->file('file'))[0] ?? [];
        } catch (\Throwable $exception) {
            report($exception);
            throw ValidationException::withMessages(['file' => __('index.monthly_payroll_import_unreadable')]);
        }
        $result = $importer->parse($sheet, $preview['payloads']);
        foreach ($preview['payloads'] as &$payload) {
            $imports = $result['imports'][(int) $payload['branch_id']] ?? [];
            if (!$imports) continue;
            // A later file replaces only the employees it contains.
            $payload = $service->preview($payload['month'], Branch::findOrFail($payload['branch_id']), $payload['options'],
                $payload['currency'], $imports + ($payload['imports'] ?? []), $payload['replaces'] ?? null);
        }
        unset($payload);
        Cache::put('monthly-payroll-preview:'.$token, $preview, now()->addMinutes(30));
        $message = __('index.monthly_payroll_imported', ['count' => $result['imported']]);
        if ($result['skipped']) $message .= ' '.__('index.monthly_payroll_import_skipped', ['count' => $result['skipped']]);
        if ($result['ignored']) $message .= ' '.__('index.monthly_payroll_import_ignored', ['columns' => implode(', ', $result['ignored'])]);
        return redirect()->route('admin.monthly-payroll.preview', ['token' => $token])->with('success', $message);
    }

    public function savePreview(string $token, MonthlyPayrollRecordService $service)
    {
        $preview = $this->previewData($token);
        $data = $preview['payloads'][0];
        if (array_filter(array_column($preview['payloads'], 'replaces'))) $this->authorize('delete_payroll');
        $service->saveBranches($preview['payloads']);
        foreach ($preview['payloads'] as $payload) {
            $month = $payload['month'];
            $revisedOn = $month . '-01';
            $sysBasicByEmp = [];
            foreach ($payload['rows'] ?? [] as $row) {
                $eid = (int) ($row['attributes']['employee_id'] ?? 0);
                if ($eid) {
                    $sysBasicByEmp[$eid] = round((float) ($row['values']['basic_salary'] ?? 0), 2);
                }
            }
            foreach ($payload['imports'] ?? [] as $eid => $imp) {
                $inc = round((float) ($imp['increase'] ?? 0), 2);
                if ($inc <= 0) continue;
                $base = $sysBasicByEmp[(int) $eid] ?? 0.0;
                SalaryReviseHistory::updateOrCreate(
                    ['employee_id' => (int) $eid, 'salary_revised_on' => $revisedOn],
                    [
                        'effective_at' => $revisedOn,
                        'recorded_at' => now(),
                        'increment_amount' => $inc,
                        'base_salary' => $base,
                        'revised_salary' => round($base + $inc, 2),
                        'remark' => 'Imported from monthly payroll Excel (' . $month . ')',
                        'created_by' => auth()->id(),
                        'updated_by' => auth()->id(),
                    ]
                );
            }
        }
        Cache::forget('monthly-payroll-preview:'.$token);
        return redirect()->route('admin.monthly-payroll.index', [
            'view' => $preview['return_view'], 'year' => substr($data['month'], 0, 4),
            'month' => $data['month'], 'branch_id' => count($preview['payloads']) === 1 ? $data['branch_id'] : null,
        ])->with('success', __('index.monthly_payroll_saved'));
    }
}
