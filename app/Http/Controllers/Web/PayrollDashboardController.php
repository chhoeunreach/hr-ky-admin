<?php

namespace App\Http\Controllers\Web;

use App\Helpers\AppHelper;
use App\Http\Controllers\Controller;
use App\Models\AdvanceSalary;
use App\Models\Branch;
use App\Models\EmployeePayslip;
use App\Models\PayrollDisbursement;
use App\Models\User;
use App\Services\Payroll\MonthlyPayrollReportService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class PayrollDashboardController extends Controller
{
    private const DEDUCTION_SQL = 'COALESCE(tds,0)+COALESCE(advance_salary,0)+COALESCE(absent_deduction,0)+COALESCE(ssf_deduction,0)+COALESCE(pf_deduction,0)';

    public function index(Request $request)
    {
        abort_unless(Auth::guard('admin')->check() || Gate::any(['view_monthly_payroll', 'view_payroll_list']), 403);
        $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
            'branch_ids' => ['nullable', 'array'],
            'branch_ids.*' => ['integer', 'min:1'],
            'salary_list' => ['sometimes', 'in:branch_id,dept_id,all'],
            'group_id' => ['required_with:salary_list', 'integer', 'min:0'],
        ]);

        $allowedBranchId = AppHelper::employeeBranchFilter();
        $branchId = $allowedBranchId ?: $request->input('branch_id');
        $branchIds = collect($request->input('branch_ids', []))->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();
        if ($allowedBranchId) $branchIds = [$allowedBranchId];
        if (!$branchIds && $branchId) $branchIds = [$branchId];
        if ($branchIds && collect($branchIds)->contains(fn ($id) => !AppHelper::canAccessBranch($id))) abort(403);
        if ($branchId && !AppHelper::canAccessBranch($branchId)) abort(403);

        $month = $request->input('month') ?: now()->format('Y-m');
        $start = Carbon::createFromFormat('Y-m-d', $month.'-01')->startOfMonth();
        $end = $start->copy()->endOfMonth();

        // Payslips are already scoped to the user's accessible branches by a global scope.
        $payslips = fn () => EmployeePayslip::query()
            ->where('salary_cycle', 'monthly')
            ->when($branchIds, fn ($q) => $q->whereHas('employee', fn ($e) => $e->whereIn('branch_id', $branchIds)));

        $monthSlips = fn () => $payslips()->whereBetween('salary_from', [$start->toDateString(), $end->toDateString()]);

        $totals = $monthSlips()->selectRaw('COUNT(*) as records, COALESCE(SUM(gross_salary),0) as gross, COALESCE(SUM(net_salary),0) as net, COALESCE(SUM(bonus),0) as bonus, COALESCE(SUM(overtime),0) as overtime, COALESCE(SUM('.self::DEDUCTION_SQL.'),0) as deductions')->first();

        $statusRows = $monthSlips()->selectRaw('status, COUNT(*) as total, COALESCE(SUM(net_salary),0) as amount')->groupBy('status')->get()->keyBy('status');
        $statuses = collect(['generated', 'review', 'locked', 'paid'])->mapWithKeys(fn ($s) => [$s => [
            'count' => (int) ($statusRows[$s]->total ?? 0),
            'amount' => (float) ($statusRows[$s]->amount ?? 0),
        ]]);

        $activeEmployees = User::query()
            ->where('is_active', 1)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId), fn ($q) => AppHelper::canAccessAllBranches() || !Auth::user()?->branch_id ? $q : $q->whereIn('branch_id', AppHelper::accessibleBranchIds()))
            ->count();
        $employeesWithSlip = (int) $monthSlips()->distinct('employee_id')->count('employee_id');

        // Six-month gross / net / deductions trend ending at the selected month.
        $payrollHistory = $payslips()->toBase()
            ->selectRaw("SUBSTR(salary_from, 1, 7) as ym, MAX(updated_at) as saved,
                COUNT(DISTINCT employee_id) as staff, SUM(gross_salary) as gross,
                SUM(CASE WHEN status = 'paid' THEN net_salary ELSE 0 END) as paid_net")
            ->groupBy('ym')->orderByDesc('ym')->get();

        $trendStart = $start->copy()->subMonths(5);
        $trendRows = $payslips()
            ->whereBetween('salary_from', [$trendStart->toDateString(), $end->toDateString()])
            ->selectRaw("SUBSTR(salary_from, 1, 7) as ym, COALESCE(SUM(gross_salary),0) as gross, COALESCE(SUM(net_salary),0) as net, COALESCE(SUM(".self::DEDUCTION_SQL.'),0) as deductions')
            ->groupBy('ym')->get()->keyBy('ym');
        $trend = ['labels' => [], 'gross' => [], 'net' => [], 'deductions' => []];
        for ($m = $trendStart->copy(); $m <= $start; $m->addMonth()) {
            $key = $m->format('Y-m');
            $trend['labels'][] = $m->translatedFormat('M Y');
            $trend['gross'][] = round((float) ($trendRows[$key]->gross ?? 0), 2);
            $trend['net'][] = round((float) ($trendRows[$key]->net ?? 0), 2);
            $trend['deductions'][] = round((float) ($trendRows[$key]->deductions ?? 0), 2);
        }

        $branchBreakdown = $monthSlips()
            ->join('users', 'users.id', '=', 'employee_payslips.employee_id')
            ->leftJoin('branches', 'branches.id', '=', 'users.branch_id')
            ->selectRaw("COALESCE(branches.name, '-') as branch_name, COUNT(*) as records, COALESCE(SUM(employee_payslips.net_salary),0) as net")
            ->groupBy('branch_name')->orderByDesc('net')->limit(8)->get();

        $advance = AdvanceSalary::query()
            ->when($branchId, fn ($q) => $q->whereHas('requestedBy', fn ($e) => $e->where('branch_id', $branchId)))
            ->selectRaw("SUM(CASE WHEN status IN ('pending','processing') THEN 1 ELSE 0 END) as pending_count, COALESCE(SUM(CASE WHEN status IN ('pending','processing') THEN requested_amount ELSE 0 END),0) as pending_amount, COALESCE(SUM(CASE WHEN status = 'approved' AND is_settled = 0 THEN released_amount ELSE 0 END),0) as outstanding")
            ->first();

        $disbursements = PayrollDisbursement::query()
            ->with('user:id,name,avatar,branch_id')
            ->where('month', $month)
            ->whereHas('user', function ($q) use ($branchId) {
                if ($branchId) $q->where('branch_id', $branchId);
                elseif (!AppHelper::canAccessAllBranches() && Auth::user()?->branch_id) $q->whereIn('branch_id', AppHelper::accessibleBranchIds());
            });
        $disbursedTotal = (float) (clone $disbursements)->where('status', 'paid')->sum('net_received_salary');
        $recentDisbursements = $disbursements->latest('disbursed_at')->limit(8)->get();

        $topEarners = $monthSlips()->with('employee:id,name,avatar,branch_id,department_id', 'employee.department:id,dept_name')
            ->orderByDesc('net_salary')->limit(5)->get(['id', 'employee_id', 'net_salary', 'gross_salary', 'status']);

        $branches = Branch::query()->when($allowedBranchId, fn ($q) => $q->whereKey($allowedBranchId))
            ->when(!$allowedBranchId && !AppHelper::canAccessAllBranches() && Auth::user()?->branch_id, fn ($q) => $q->whereIn('id', AppHelper::accessibleBranchIds()))
            ->orderBy('name')->get(['id', 'name']);
        $currency = AppHelper::getCompanyPaymentCurrencySymbol();



        $branchRows = $monthSlips()
            ->join('users', 'users.id', '=', 'employee_payslips.employee_id')
            ->leftJoin('branches', 'branches.id', '=', 'users.branch_id')
            ->selectRaw("
                COALESCE(branches.id, 0) as branch_id,
                COALESCE(branches.name, 'Unassigned') as branch_name,
                COUNT(DISTINCT employee_payslips.employee_id) as staff_count,
                COALESCE(SUM(employee_payslips.gross_salary), 0) as gross_salary,
                COALESCE(SUM(employee_payslips.advance_salary), 0) as loan,
                COALESCE(SUM(employee_payslips.absent_deduction), 0) as absence,
                COALESCE(SUM(COALESCE(employee_payslips.tds,0) + COALESCE(employee_payslips.ssf_deduction,0) + COALESCE(employee_payslips.pf_deduction,0)), 0) as deduction,
                COALESCE(SUM(employee_payslips.bonus), 0) as bonus,
                COALESCE(SUM(employee_payslips.overtime), 0) as overtime,
                COALESCE(SUM(employee_payslips.net_salary), 0) as net_salary,
                SUM(CASE WHEN employee_payslips.status = 'paid' THEN 1 ELSE 0 END) as paid_count, COUNT(*) as slip_count, SUM(CASE WHEN employee_payslips.status = 'paid' THEN employee_payslips.net_salary ELSE 0 END) as paid_net
            ")
            ->groupBy('branch_id', 'branch_name')
            ->toBase()->orderByDesc('gross_salary')
            ->get();
        $reportedIds = $branchRows->pluck('branch_id')->all();
        foreach ($branches as $branch) {
            // Show empty rows only for the selected branches (all branches when none is selected).
            if (($branchIds && !in_array((int) $branch->id, $branchIds, true)) || in_array($branch->id, $reportedIds)) {
                continue;
            }
            $branchRows->push((object) [
                'branch_id' => $branch->id, 'branch_name' => $branch->name,
                'staff_count' => 0, 'gross_salary' => 0, 'loan' => 0,
                'absence' => 0, 'deduction' => 0, 'bonus' => 0,
                'overtime' => 0, 'net_salary' => 0, 'paid_count' => 0, 'slip_count' => 0, 'paid_net' => 0,
            ]);
        }

        $deptRows = $monthSlips()
            ->join('users', 'users.id', '=', 'employee_payslips.employee_id')
            ->leftJoin('departments', 'departments.id', '=', 'users.department_id')
            ->selectRaw("
                COALESCE(departments.id, 0) as dept_id,
                COALESCE(departments.dept_name, 'Unassigned') as dept_name,
                COUNT(DISTINCT employee_payslips.employee_id) as staff_count,
                COALESCE(SUM(employee_payslips.gross_salary), 0) as gross_salary, COALESCE(SUM(employee_payslips.net_salary), 0) as net_salary
            ")
            ->groupBy('dept_id', 'dept_name')
            ->toBase()->orderByDesc('gross_salary')
            ->get();
        // Present one row per department name with summed totals.
        $deptRows = $deptRows->groupBy(fn ($row) => mb_strtolower(trim((string) $row->dept_name)))->map(function ($rows) {
            $first = $rows->first();
            $first->dept_id = $rows->pluck('dept_id')->first(fn ($id) => (int) $id > 0) ?? 0;
            foreach (['staff_count', 'gross_salary', 'net_salary'] as $field) {
                $first->{$field} = $rows->sum(fn ($row) => (float) $row->{$field});
            }
            return $first;
        })->sortByDesc('gross_salary')->values();

        $salarySlips = $monthSlips()
            ->join('users', 'users.id', '=', 'employee_payslips.employee_id')
            ->leftJoin('branches', 'branches.id', '=', 'users.branch_id')
            ->leftJoin('departments', 'departments.id', '=', 'users.department_id')
            ->with(['payslipDetail.salaryComponent', 'additionalData.salaryComponent'])
            ->get(['employee_payslips.*', 'branches.id as branch_id', 'departments.id as dept_id', 'users.name as employee_name']);
        $report = app(MonthlyPayrollReportService::class);
        $report->loadSalaryParts($salarySlips, $end);
        $parts = $salarySlips->map(fn ($slip) => [
            'branch_id' => $slip->branch_id ?? 0,
            'dept_id' => $slip->dept_id ?? 0,
        ] + $report->dashboardSalary($slip));
        if ($request->has('salary_list')) {
            Gate::authorize('view_monthly_payroll');
            $group = $request->input('salary_list');
            $items = $salarySlips->filter(fn ($slip, $i) => $group === 'all'
                || (int) $parts[$i][$group] === $request->integer('group_id'))
                ->sortBy('employee_name')->map(fn ($slip, $i) => [
                    'name' => $slip->employee_name,
                    'base' => $parts[$i]['basic_salary'],
                    'raise' => $parts[$i]['increase'],
                    'fallback' => $parts[$i]['fallback'],
                    'gross' => $slip->gross_salary,
                    'net' => $slip->net_salary,
                    'status' => $slip->status,
                ])->values();
            return response()->json($items)->header('Cache-Control', 'private, no-store');
        }

        foreach (['branch_id' => $branchRows, 'dept_id' => $deptRows] as $key => $rows) {
            $groups = $parts->groupBy($key);
            foreach ($rows as $row) {
                $group = $groups->get($row->$key, collect());
                $row->base = round($group->sum('basic_salary'), 2);
                $row->raise = round($group->sum('increase'), 2);
                $row->missing_parts = $group->sum('fallback');
            }
        }

        $payrollCloneData = [
            'id' => 'db-' . $month,
            'companyNameKh' => config('app.name', 'ហាងទូរសព្ទដៃគ្នាយើង'),
            'companyNameEn' => config('app.name', 'Knear Yerng Mobile Store'),
            'reportTitleTop' => 'របាយការណ៍ ធ្វើការប្រចាំខែ',
            'reportTitleDept' => 'របាយការណ៍ ប្រាក់ខែប្រចាំខែ',
            'selectedBranchLabel' => $branchIds ? $branches->whereIn('id', $branchIds)->pluck('name')->implode(', ') : 'គ្រប់សាខា',
            'selectedBranchIds' => $branchIds,
            // Every branch the user may pick in the branch filter.
            'branchOptions' => $branches->map(fn ($branch) => ['id' => (int) $branch->id, 'name' => $branch->name])->values()->all(),
            'month' => (int) $start->month,
            'year' => (int) $start->year,
            'startDate' => $start->toDateString(),
            'endDate' => $end->toDateString(),
            'mealDays' => $start->daysInMonth,
            'updatedAt' => now()->toIso8601String(),
            'branches' => $branchRows->values()->all(),
            'departments' => $deptRows->values()->all(),
        ];

        return view('admin.payroll.dashboard.clone', compact(
            'month', 'branchId', 'branches', 'currency', 'totals', 'statuses', 'activeEmployees', 'employeesWithSlip',
            'trend', 'branchBreakdown', 'advance', 'disbursedTotal', 'recentDisbursements', 'topEarners', 'payrollHistory', 'payrollCloneData'
        ));
    }
}
