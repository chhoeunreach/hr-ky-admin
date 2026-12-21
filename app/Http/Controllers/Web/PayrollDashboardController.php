<?php

namespace App\Http\Controllers\Web;

use App\Helpers\AppHelper;
use App\Http\Controllers\Controller;
use App\Models\AdvanceSalary;
use App\Models\Branch;
use App\Models\EmployeePayslip;
use App\Models\PayrollDisbursement;
use App\Models\User;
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
        ]);

        $allowedBranchId = AppHelper::employeeBranchFilter();
        $branchId = $allowedBranchId ?: $request->input('branch_id');
        if ($branchId && !AppHelper::canAccessBranch($branchId)) abort(403);

        $month = $request->input('month') ?: now()->format('Y-m');
        $start = Carbon::createFromFormat('Y-m-d', $month.'-01')->startOfMonth();
        $end = $start->copy()->endOfMonth();

        // Payslips are already scoped to the user's accessible branches by a global scope.
        $payslips = fn () => EmployeePayslip::query()
            ->where('salary_cycle', 'monthly')
            ->when($branchId, fn ($q) => $q->whereHas('employee', fn ($e) => $e->where('branch_id', $branchId)));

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

        return view('admin.payroll.dashboard.index', compact(
            'month', 'branchId', 'branches', 'currency', 'totals', 'statuses', 'activeEmployees', 'employeesWithSlip',
            'trend', 'branchBreakdown', 'advance', 'disbursedTotal', 'recentDisbursements', 'topEarners'
        ));
    }
}
