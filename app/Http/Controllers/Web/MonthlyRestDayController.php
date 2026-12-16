<?php

namespace App\Http\Controllers\Web;

use App\Helpers\AppHelper;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Payroll\MonthlyRestDayService;
use App\Services\Payroll\PayrollRuleService;
use App\Traits\CustomAuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MonthlyRestDayController extends Controller
{
    use CustomAuthorizesRequests;

    public function __construct(private MonthlyRestDayService $service, private PayrollRuleService $conditions) {}

    public function index()
    {
        $this->prepare();
        $employees = $this->employees()->orderBy('name')->get(['id', 'name', 'username', 'employee_code']);
        $rules = DB::table('monthly_rest_day_overrides')->orderByDesc('month')->orderBy('id')->get();
        return view('admin.payroll.restDays.index', [
            'conditions' => $this->conditions->all(), 'conditionsReady' => $this->conditions->ready(),
            'positions' => DB::table('posts')->distinct()->orderBy('post_name')->pluck('post_name'),
            'departments' => DB::table('departments')->distinct()->orderBy('dept_name')->pluck('dept_name'),
            'settings' => $this->service->settings(), 'employees' => $employees,
            'canEditGeneral' => AppHelper::canAccessAllBranches(),
            'monthRules' => $rules->whereNull('employee_id'),
            'employeeRules' => $rules->whereIn('employee_id', $employees->pluck('id')),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->prepare(true);
        $data = $request->validate([
            'enabled' => ['required', 'boolean'], 'default_days' => ['required', 'integer', 'min:0', 'max:31'],
            'start_month' => ['required', 'date_format:Y-m'],
        ]);
        DB::table('monthly_rest_day_settings')->where('id', 1)->update($data + ['updated_by' => $this->actor(), 'updated_at' => now()]);
        return $this->back('saved');
    }

    /** Used by payroll generated from now on; saved payslips and records keep their amounts. */
    public function updateConditions(Request $request): RedirectResponse
    {
        $this->prepare(true);
        abort_unless($this->conditions->ready(), 503, __('rest_days.not_ready'));
        if ($request->boolean('reset')) {
            $this->conditions->save(null, $this->actor());
            return $this->back('conditions_reset');
        }
        // A row left without a name is not used.
        $request->merge(['bonus_rates' => collect((array) $request->input('bonus_rates'))
            ->filter(fn ($row) => is_array($row) && trim((string) ($row['text'] ?? '')) !== '')->values()->all()]);
        $money = ['required', 'numeric', 'min:0', 'max:100000'];
        $perDay = ['required', 'numeric', 'min:0', 'max:5'];
        $rounding = ['required', Rule::in(PayrollRuleService::ROUNDING)];
        $data = $request->validate([
            'reward' => ['required', Rule::in(PayrollRuleService::REWARDS)],
            'multiplier' => ['required', 'numeric', 'min:0', 'max:5'],
            'bonus_default' => $money,
            'bonus_rates' => ['array', 'max:50'],
            'bonus_rates.*.match' => ['required', Rule::in(['position', 'department'])],
            'bonus_rates.*.text' => ['required', 'string', 'max:191'],
            'bonus_rates.*.amount' => $money,
            'bonus_require_checkout' => ['required', 'boolean'],
            'bonus_allow_time_leave' => ['required', 'boolean'],
            'bonus_missed_days' => ['required', 'integer', 'min:0', 'max:31'],
            'bonus_max_day_off' => ['nullable', 'integer', 'min:0', 'max:31'],
            'divisor' => ['required', 'integer', 'min:0', 'max:31'],
            'cut_unpaid_leave' => $perDay, 'cut_absence' => $perDay, 'cut_day_off' => $perDay,
            'round_deduction' => $rounding, 'round_extra' => $rounding,
            'loan' => ['required', Rule::in(['month', 'carry'])],
            'loan_from' => ['nullable', 'date_format:Y-m'],
            'increase_start' => ['required', Rule::in(['previous', 'current'])],
            'late_minutes' => ['required', 'integer', 'min:0', 'max:600'],
            'include_without_joining_date' => ['required', 'boolean'],
        ], [], __('rest_days.conditions'));
        $rules = [];
        foreach (PayrollRuleService::defaults() as $key => $default) {
            $value = $data[$key] ?? null;
            $rules[$key] = match (true) {
                $key === 'bonus_rates' => array_map(fn ($row) => ['match' => $row['match'], 'text' => trim($row['text']), 'amount' => (float) $row['amount']], $value ?? []),
                is_bool($default) => (bool) $value,
                is_float($default) => (float) $value,
                is_int($default) => (int) $value,
                $key === 'bonus_max_day_off' => $value === null ? null : (int) $value,
                default => $value,
            };
        }
        DB::transaction(function () use ($rules, $data) {
            $this->conditions->save($rules, $this->actor());
            DB::table('monthly_rest_day_settings')->where('id', 1)->update(['multiplier' => $data['multiplier']]);
        });
        return $this->back('conditions_saved');
    }

    public function storeRule(Request $request): RedirectResponse
    {
        // Month rules affect every branch; employee exceptions only need access to that employee.
        $this->prepare(!$request->filled('employee_id'));
        $data = $request->validate([
            'employee_id' => ['nullable', 'integer'],
            'month' => ['nullable', 'required_without:employee_id', 'date_format:Y-m'],
            'days' => ['required', 'integer', 'min:0', 'max:31'],
        ]);
        $key = ['employee_id' => $data['employee_id'] ?? null, 'month' => $data['month'] ?? null];
        if ($key['employee_id'] && !$this->employees()->whereKey($key['employee_id'])->exists()) {
            throw ValidationException::withMessages(['employee_id' => __('rest_days.choose_employee')]);
        }
        DB::transaction(function () use ($key, $data) {
            DB::table('monthly_rest_day_settings')->where('id', 1)->lockForUpdate()->first();
            DB::table('monthly_rest_day_overrides')->where($key)->delete();
            DB::table('monthly_rest_day_overrides')->insert($key + ['days' => $data['days'], 'updated_by' => $this->actor(),
                'created_at' => now(), 'updated_at' => now()]);
        });
        return $this->back('saved');
    }

    public function destroyRule(int $rule): RedirectResponse
    {
        $this->prepare();
        $row = DB::table('monthly_rest_day_overrides')->where('id', $rule)->first();
        abort_unless($row, 404);
        abort_unless($row->employee_id ? $this->employees()->whereKey($row->employee_id)->exists() : AppHelper::canAccessAllBranches(), 403);
        DB::table('monthly_rest_day_overrides')->where('id', $rule)->delete();
        return $this->back('deleted');
    }

    private function prepare(bool $companyWide = false): void
    {
        $this->authorize('manage_monthly_rest_days');
        abort_unless($this->service->ready(), 503, __('rest_days.not_ready'));
        abort_if($companyWide && !AppHelper::canAccessAllBranches(), 403);
    }

    private function employees()
    {
        $branchIds = AppHelper::branchIdsForFilter();
        return User::query()->where('is_active', 1)->when($branchIds !== null, fn ($query) => $query->whereIn('branch_id', $branchIds));
    }

    private function actor(): string
    {
        return Auth::guard('admin')->check() ? 'admin:'.Auth::guard('admin')->id() : 'user:'.Auth::id();
    }

    private function back(string $message): RedirectResponse
    {
        return redirect()->route('admin.monthly-rest-days.index')->with('success', __('rest_days.'.$message));
    }
}
