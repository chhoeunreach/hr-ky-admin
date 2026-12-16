<?php

namespace Tests\Feature;

use App\Helpers\AttendanceHelper;
use App\Http\Controllers\Web\MonthlyRestDayController;
use App\Models\Admin;
use App\Models\EmployeePayslip;
use App\Models\User;
use App\Services\Payroll\MonthlyPayrollReportService;
use App\Services\Payroll\MonthlyRestDayService;
use App\Services\Payroll\PayrollRuleService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MonthlyRestDayTest extends TestCase
{
    public function createApplication()
    {
        $app = require __DIR__.'/../../bootstrap/app.php';
        $app->afterBootstrapping(\Illuminate\Foundation\Bootstrap\LoadConfiguration::class, function ($app) {
            $app['config']->set('database.default', 'sqlite');
            $app['config']->set('database.connections.sqlite.database', ':memory:');
        });
        $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp(); DB::purge('sqlite');
        $this->travelTo(Carbon::parse('2026-12-16 10:00:00'));
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('username')->nullable(); $t->string('employee_code')->nullable();
            $t->integer('company_id')->default(1); $t->integer('branch_id')->nullable(); $t->integer('role_id')->nullable();
            $t->integer('is_active')->default(1); $t->date('joining_date')->nullable(); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('companies', function (Blueprint $t) { $t->id(); $t->text('weekend')->nullable(); });
        Schema::create('branches', function (Blueprint $t) { $t->id(); $t->string('name'); });
        Schema::create('posts', function (Blueprint $t) { $t->id(); $t->string('post_name'); });
        Schema::create('departments', function (Blueprint $t) { $t->id(); $t->string('dept_name'); });
        Schema::create('attendances', function (Blueprint $t) { $t->id(); $t->integer('user_id'); $t->date('attendance_date'); $t->integer('attendance_status')->default(1); });
        Schema::create('holidays', function (Blueprint $t) { $t->id(); $t->integer('company_id'); $t->integer('is_active'); $t->date('event_date'); });
        Schema::create('leave_types', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('slug'); $t->integer('leave_allocated')->nullable(); });
        Schema::create('leave_requests_master', function (Blueprint $t) {
            $t->id(); $t->integer('requested_by'); $t->integer('leave_type_id'); $t->date('leave_from'); $t->date('leave_to'); $t->string('status');
        });
        Schema::create('permissions', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('permission_key'); $t->integer('permission_groups_id')->nullable(); });
        Schema::create('permission_roles', function (Blueprint $t) { $t->integer('permission_id'); $t->integer('role_id'); });
        Schema::create('employee_payslips', function (Blueprint $t) {
            $t->id(); foreach ((new EmployeePayslip)->getFillable() as $field) if (!in_array($field, ['rest_day_details', 'created_at', 'updated_at'])) $t->string($field)->nullable();
            $t->timestamps();
        });
        Schema::create('salary_components', function (Blueprint $t) {
            $t->id(); foreach (['name', 'component_type', 'value_type'] as $f) $t->string($f);
            foreach (['annual_component_value', 'status', 'apply_for_all'] as $f) $t->integer($f); $t->integer('created_by')->nullable(); $t->integer('updated_by')->nullable(); $t->timestamps();
        });
        foreach (['employee_payslip_details', 'employee_payslip_additional_details'] as $name) Schema::create($name, function (Blueprint $t) {
            $t->id(); $t->integer('employee_payslip_id'); $t->integer('salary_component_id'); $t->decimal('amount');
        });
        DB::table('companies')->insert(['id' => 1, 'weekend' => '[]']);
        DB::table('users')->insert(['id' => 1, 'name' => 'One', 'branch_id' => 1, 'joining_date' => '2025-01-01']);
        DB::table('leave_types')->insert([['id' => 1, 'name' => 'ថ្ងៃសម្រាក(Day Off)', 'slug' => 'day-off-2', 'leave_allocated' => 1000], ['id' => 2, 'name' => 'Other', 'slug' => 'other', 'leave_allocated' => null],
            ['id' => 3, 'name' => 'Maternity', 'slug' => 'maternity', 'leave_allocated' => 90]]);
        (require base_path('database/migrations/2026_12_16_000001_create_monthly_rest_day_settings.php'))->up();
        (require base_path('database/migrations/2026_12_16_000002_add_rules_to_monthly_rest_day_settings.php'))->up();
        DB::table('monthly_rest_day_settings')->update(['enabled' => 1, 'rules' => json_encode(['reward' => 'extra'])]);
    }

    private function work(int $off, string $month = '2026-11', int $from = 1): void
    {
        DB::table('attendances')->delete();
        $days = Carbon::parse($month.'-01')->daysInMonth;
        for ($day = $from; $day <= $days - $off; $day++) DB::table('attendances')->insert(['user_id' => 1, 'attendance_date' => sprintf('%s-%02d', $month, $day)]);
    }

    private function calculate(string $month = '2026-11', float $salary = 300): ?array
    {
        return app(MonthlyRestDayService::class)->calculate(1, $month, $salary);
    }

    public function test_unused_days_are_paid_and_excess_days_deducted_at_one_thirtieth(): void
    {
        foreach ([0 => [20.0, 0.0], 1 => [10.0, 0.0], 2 => [0.0, 0.0], 3 => [0.0, 10.0]] as $off => [$extra, $deduction]) {
            $this->work($off);
            $result = $this->calculate();
            $this->assertSame([$extra, $deduction], [$result['extra_amount'], $result['deduction']], "off $off");
        }
        $this->assertNull($this->calculate('2026-10'), 'before the start month the rule is not used');
        DB::table('monthly_rest_day_settings')->update(['multiplier' => 2]);
        $this->work(1);
        $this->assertSame(20.0, $this->calculate()['extra_amount']);
        $this->work(3);
        $this->assertSame(10.0, $this->calculate()['deduction'], 'the multiplier never raises a deduction');
        DB::table('monthly_rest_day_settings')->update(['enabled' => 0]);
        $this->assertNull($this->calculate());
    }

    public function test_conditions_change_rate_rounding_and_reward(): void
    {
        $rules = fn (array $changes) => app(PayrollRuleService::class)->save($changes + ['reward' => 'extra'], 'test');
        $this->work(3);
        $rules(['round_deduction' => 'nearest']);
        $this->assertSame(23.0, $this->calculate(salary: 700)['deduction']);
        $rules(['round_deduction' => 'up', 'divisor' => 26]);
        $this->assertSame(27.0, $this->calculate(salary: 700)['deduction']);
        $rules(['cut_absence' => 1.5]);
        $this->assertSame(15.0, $this->calculate()['deduction']);
        $rules(['cut_absence' => 0.0]);
        $this->assertSame(0.0, $this->calculate()['deduction']);

        $this->work(0);
        $rules(['divisor' => 0]);
        $this->assertSame(20.0, $this->calculate()['extra_amount'], 'November has 30 days');
        $rules(['reward' => 'bonus']);
        $this->assertSame(0.0, $this->calculate()['extra_amount']);

        // Day Off above the allowance is deducted only when a rate is set.
        $this->work(4);
        DB::table('leave_requests_master')->insert(['requested_by' => 1, 'leave_type_id' => 1, 'leave_from' => '2026-11-27', 'leave_to' => '2026-11-30', 'status' => 'approved']);
        $rules([]);
        $this->assertSame(0.0, $this->calculate()['deduction']);
        $rules(['cut_day_off' => 1.0]);
        $result = $this->calculate();
        $this->assertSame(20.0, $result['deduction']);
        $this->assertSame(['day_off'], array_keys(MonthlyRestDayService::deductionTypes($result, 20.0)));
    }

    public function test_conditions_are_saved_reset_and_protected(): void
    {
        Route::put('/_test/conditions', [MonthlyRestDayController::class, 'updateConditions']);
        $service = app(PayrollRuleService::class);
        $service->save(null, 'test');
        $this->assertEquals(PayrollRuleService::defaults(), $service->all());
        $input = ['reward' => 'extra', 'multiplier' => '2', 'bonus_default' => '25', 'bonus_require_checkout' => '1', 'bonus_allow_time_leave' => '1', 'bonus_missed_days' => '1', 'bonus_max_day_off' => '0',
            'bonus_rates' => [['match' => 'department', 'text' => ' ជាង ', 'amount' => '35'], ['match' => 'position', 'text' => '', 'amount' => '']],
            'divisor' => '26', 'cut_unpaid_leave' => '1', 'cut_absence' => '2', 'cut_day_off' => '0', 'round_deduction' => 'nearest', 'round_extra' => 'none',
            'loan' => 'carry', 'loan_from' => '2026-10', 'increase_start' => 'current', 'late_minutes' => '10', 'include_without_joining_date' => '0'];
        Gate::before(fn () => true);
        $this->actingAs(User::findOrFail(1));
        DB::table('branches')->insert(['id' => 1, 'name' => 'A']);
        $this->putJson('/_test/conditions', $input)->assertForbidden();
        $this->app['auth']->guard('admin')->setUser((new Admin)->forceFill(['id' => 1, 'name' => 'Admin']));
        $this->putJson('/_test/conditions', ['divisor' => 40] + $input)->assertUnprocessable();
        $this->putJson('/_test/conditions', ['reward' => 'both'] + $input)->assertUnprocessable();
        $this->putJson('/_test/conditions', $input)->assertRedirect();
        $this->assertEquals(2, $service->all()['reward'] === 'extra' ? DB::table('monthly_rest_day_settings')->value('multiplier') : 0);
        $rules = $service->all();
        $this->assertSame([['match' => 'department', 'text' => 'ជាង']], array_map(fn ($row) => array_diff_key($row, ['amount' => 1]), $rules['bonus_rates']));
        $this->assertEquals(35, $rules['bonus_rates'][0]['amount']);
        $this->assertSame([0, 26, 'carry', '2026-10', true, false], [$rules['bonus_max_day_off'], $rules['divisor'], $rules['loan'], $rules['loan_from'],
            $rules['bonus_require_checkout'], $rules['include_without_joining_date']]);
        $this->putJson('/_test/conditions', ['reset' => 1])->assertRedirect();
        $this->assertEquals(PayrollRuleService::defaults(), $service->all());
    }

    public function test_employee_exception_wins_over_month_rule_and_default(): void
    {
        $service = app(MonthlyRestDayService::class);
        $add = fn ($employee, $month, $days) => DB::table('monthly_rest_day_overrides')->insert(['employee_id' => $employee, 'month' => $month, 'days' => $days]);
        $this->assertSame(2, $service->allowance(1, '2026-11', 2));
        $add(null, '2026-11', 4); $this->assertSame(4, $service->allowance(1, '2026-11', 2));
        $add(1, null, 3); $this->assertSame(3, $service->allowance(1, '2026-11', 2));
        $add(1, '2026-11', 1); $this->assertSame(1, $service->allowance(1, '2026-11', 2));
        $this->assertSame(4, $service->allowance(2, '2026-11', 2));
        $this->assertSame(3, $service->allowance(1, '2026-12', 2));
    }

    public function test_partial_employment_leave_weekends_and_open_months(): void
    {
        // Joined on the 16th: half the month, so one rest day, and the first 15 days are unpaid.
        DB::table('users')->update(['joining_date' => '2026-11-16']);
        $this->work(0, '2026-11', 16);
        $result = $this->calculate();
        $this->assertSame([1, 0, 1, 15, 10.0, 150.0], [$result['allowed'], $result['not_worked'], $result['extra'], $result['not_employed'], $result['extra_amount'], $result['deduction']]);

        DB::table('users')->update(['joining_date' => '2025-01-01']);
        $this->work(3);
        DB::table('leave_requests_master')->insert([
            ['requested_by' => 1, 'leave_type_id' => 1, 'leave_from' => '2026-11-28', 'leave_to' => '2026-11-29', 'status' => 'approved'],
            ['requested_by' => 1, 'leave_type_id' => 2, 'leave_from' => '2026-11-30', 'leave_to' => '2026-11-30', 'status' => 'approved'],
        ]);
        $result = $this->calculate();
        $this->assertSame([3, 1, 1], [$result['not_worked'], $result['leave'], $result['excess']]);
        // The Day Off days use the allowance, so the other leave day is the one deducted.
        $this->assertSame(['unpaid_leave' => ['days' => 1, 'amount' => 10.0]], MonthlyRestDayService::deductionTypes($result, 10.0));
        $this->assertSame([], MonthlyRestDayService::deductionTypes($result, 12.0), 'an edited amount is not split');
        $this->work(5);
        $result = $this->calculate();
        $this->assertSame([['days' => 1, 'amount' => 10.0], ['days' => 2, 'amount' => 20.0]], array_values(MonthlyRestDayService::deductionTypes($result, 30.0)));
        $this->assertSame(['unpaid_leave', 'absence'], array_keys(MonthlyRestDayService::deductionTypes($result, 30.0)));
        $this->work(3);

        // Nov 28 and 29 are a Saturday and Sunday; company weekends do not use the allowance.
        DB::table('companies')->update(['weekend' => '["6","0"]']);
        $this->assertSame(1, $this->calculate()['not_worked']);

        DB::table('companies')->update(['weekend' => '[]']);
        $this->work(15, '2026-12');
        $this->assertSame(['upcoming'], array_keys(MonthlyRestDayService::deductionTypes($this->calculate('2026-12'), $this->calculate('2026-12')['deduction'])));
        $this->assertSame([0, false], [$this->calculate('2026-12')['extra'], $this->calculate('2026-12')['month_finished']]);
    }

    public function test_day_off_and_paid_leave_are_never_deducted(): void
    {
        $leave = fn ($type, $from, $to) => DB::table('leave_requests_master')->insert(['requested_by' => 1, 'leave_type_id' => $type, 'leave_from' => '2026-11-'.$from, 'leave_to' => '2026-11-'.$to, 'status' => 'approved']);
        $this->work(5);
        $leave(1, 26, 30);
        $result = $this->calculate();
        $this->assertSame([5, 0, 0, 0.0], [$result['day_off'], $result['excess'], $result['extra'], $result['deduction']]);
        // Paid leave is not deducted, and with no Day Off taken the allowance still covers unpaid days.
        DB::table('leave_requests_master')->delete();
        $leave(3, 26, 27); $leave(2, 28, 30);
        $result = $this->calculate();
        $this->assertSame([2, 1, 0, 10.0], [$result['paid_leave'], $result['excess'], $result['extra'], $result['deduction']]);
        DB::table('leave_requests_master')->delete();
        $this->work(1); $leave(3, 30, 30);
        $this->assertSame([1, 0.0], [$this->calculate()['extra'], $this->calculate()['deduction']]);
        // A leave type without an allocation is shown as Is Paid = No.
        DB::table('leave_types')->where('id', 3)->update(['leave_allocated' => 0]);
        $this->work(3); $leave(3, 28, 30);
        $this->assertSame(['unpaid_leave' => ['days' => 1, 'amount' => 10.0]], MonthlyRestDayService::deductionTypes($this->calculate(), 10.0));
    }

    public function test_no_configured_weekend_means_sunday_is_not_counted(): void
    {
        $this->assertSame(0, AttendanceHelper::countWeekdaysInMonth('2026-11-01', '2026-11-30'));
        DB::table('companies')->update(['weekend' => null]);
        $this->assertSame(0, AttendanceHelper::countWeekdaysInMonth('2026-11-01', '2026-11-30'));
        DB::table('companies')->update(['weekend' => '["0"]']);
        $this->assertSame(5, AttendanceHelper::countWeekdaysInMonth('2026-11-01', '2026-11-30'));
        DB::table('companies')->update(['weekend' => '["6","0"]']);
        $this->assertSame(9, AttendanceHelper::countWeekdaysInMonth('2026-11-01', '2026-11-30'));
    }

    public function test_report_shows_saved_details_and_export_adds_them_only_when_used(): void
    {
        $this->work(1);
        $service = app(MonthlyPayrollReportService::class);
        $payslip = EmployeePayslip::create(['employee_id' => 1, 'status' => 'generated', 'salary_cycle' => 'monthly', 'salary_from' => '2026-11-01',
            'salary_to' => '2026-11-30', 'gross_salary' => 300, 'net_salary' => 310, 'leave_days' => 1, 'weekends' => 0, 'rest_day_details' => $this->calculate()]);
        app(MonthlyRestDayService::class)->addEarning($payslip, $payslip->rest_day_details);
        $this->assertDatabaseHas('employee_payslip_additional_details', ['employee_payslip_id' => $payslip->id, 'amount' => 10]);
        $values = $service->rowValues($payslip->fresh(), [], 1);
        $this->assertSame([1.0, 0.0, 0.0], [$values['rest'], $values['leave_days'], $values['attendance_bonus']]);
        $table = $service->exportTable(['payslips' => collect([$payslip->fresh()]), 'commissions' => []]);
        $this->assertCount(33, $table['headings']);
        $this->assertSame(['2', '1', '1', '10.00', '0'], array_slice($table['rows'][0], 28));
        app()->setLocale('km');
        $shared = ['payslips' => collect([$payslip->fresh()]), 'commissions' => [], 'columns' => $service->columns(), 'month' => Carbon::parse('2026-11-01'),
            'summary' => ['records' => 1, 'gross' => 300, 'net' => 310, 'bonus' => 0, 'commission' => 0, 'advance_salary' => 0], 'currency' => '$', 'service' => $service];
        $screen = view('admin.payroll.monthly.results', $shared + ['isSavedReport' => false, 'isPreview' => true, 'savedRecords' => collect()])->render();
        $this->assertStringContainsString('ថ្ងៃថែម 1 · +$10.00', $screen);
        $print = view('admin.payroll.monthly.export', $shared + ['format' => 'print', 'paper' => 'A3', 'orientation' => 'landscape'])->render();
        $this->assertStringContainsString('+1 = $10.00', $print);
        $line = view('admin.payroll.restDays.summary', ['restDays' => $payslip->fresh()->rest_day_details, 'currency' => '$'])->render();
        $this->assertStringContainsString('ថ្ងៃថែម: 1 × $10.00 = $10.00', $line);
        $this->work(4);
        $payslip->update(['rest_day_details' => $this->calculate(), 'absent_deduction' => 20, 'attendance' => 1, 'net_salary' => 280]);
        $shared['payslips'] = collect([$payslip->fresh()]);
        $values = $service->rowValues($payslip->fresh(), [], 1);
        $this->assertSame([20.0, 0.0, ['absence' => ['days' => 2, 'amount' => 20]]], [$values['deduction'], $values['pay'], $values['absence_types']]);
        $screen = view('admin.payroll.monthly.results', $shared + ['isSavedReport' => false, 'isPreview' => true, 'savedRecords' => collect()])->render();
        $this->assertStringContainsString('អវត្តមានគ្មានច្បាប់ · 2 ថ្ងៃ', $screen);
        $this->assertStringNotContainsString('ច្បាប់មិនបើកប្រាក់ / អវត្តមាន', $screen);
        $this->assertStringContainsString('អវត្តមានគ្មានច្បាប់ 2: $20.00', view('admin.payroll.monthly.export', $shared + ['format' => 'print', 'paper' => 'A3', 'orientation' => 'landscape'])->render());
        $this->assertStringContainsString('អវត្តមានគ្មានច្បាប់: 2 ថ្ងៃ = $20.00', view('admin.payroll.restDays.deductions', ['payslip' => $payslip->fresh(), 'currency' => '$'])->render());
        $table = $service->exportTable(['payslips' => $shared['payslips'], 'commissions' => []]);
        $this->assertSame(['កាត់: អវត្តមានគ្មានច្បាប់', '20.00'], [$table['headings'][33], $table['rows'][0][33]]);
        $payslip->update(['rest_day_details' => null]);
        $this->assertCount(28, $service->exportTable(['payslips' => collect([$payslip->fresh()]), 'commissions' => []])['headings']);
    }

    public function test_settings_page_saves_rules_and_requires_permission(): void
    {
        $path = '/_test/rest-days';
        Route::get($path, [MonthlyRestDayController::class, 'index']);
        Route::put($path, [MonthlyRestDayController::class, 'update']);
        Route::post($path, [MonthlyRestDayController::class, 'storeRule']);
        Route::delete($path.'/{rule}', [MonthlyRestDayController::class, 'destroyRule']);
        DB::table('branches')->insert(['id' => 1, 'name' => 'A']);
        DB::table('users')->insert(['id' => 2, 'name' => 'Other branch', 'branch_id' => 2]);
        $this->actingAs(User::findOrFail(1));
        $allowed = false;
        Gate::before(function () use (&$allowed) { return $allowed; });
        $this->postJson($path, ['month' => '2026-10', 'days' => 4])->assertForbidden();

        // A branch user may only set exceptions for employees in that branch.
        $allowed = true;
        $this->postJson($path, ['month' => '2026-10', 'days' => 4])->assertForbidden();
        $this->putJson($path, ['enabled' => 0, 'default_days' => 9, 'start_month' => '2026-11'])->assertForbidden();
        $this->postJson($path, ['employee_id' => 2, 'days' => 1])->assertUnprocessable();
        $this->assertDatabaseCount('monthly_rest_day_overrides', 0);
        $this->postJson($path, ['employee_id' => 1, 'days' => 1])->assertRedirect();

        $admin = (new Admin)->forceFill(['id' => 1, 'name' => 'Admin']);
        $this->app['auth']->guard('admin')->setUser($admin);
        foreach ([3, 4] as $days) $this->postJson($path, ['month' => '2026-10', 'days' => $days])->assertRedirect();
        $this->assertEquals([1, 4], DB::table('monthly_rest_day_overrides')->orderBy('id')->pluck('days')->all());
        $this->postJson($path, ['days' => 1])->assertUnprocessable();
        $this->postJson($path, ['month' => '2026-13', 'days' => 1])->assertUnprocessable();
        $this->putJson($path, ['enabled' => 1, 'default_days' => 3, 'start_month' => '2026-12'])->assertRedirect();
        DB::table('monthly_rest_day_settings')->update(['multiplier' => 1.5]);
        $this->assertDatabaseHas('monthly_rest_day_settings', ['default_days' => 3, 'start_month' => '2026-12', 'updated_by' => 'admin:1']);

        $root = sys_get_temp_dir().'/rest-day-layout-'.bin2hex(random_bytes(5));
        mkdir($root.'/layouts', 0777, true);
        file_put_contents($root.'/layouts/master.blade.php', '@yield("main-content")');
        $this->app['view']->getFinder()->prependLocation($root);
        app()->setLocale('km');
        view()->share('errors', new \Illuminate\Support\ViewErrorBag);
        try {
            $this->get($path)->assertOk()->assertSee('ថ្ងៃសម្រាកប្រចាំខែ')->assertSee('2026-10')->assertSee('+45.00')->assertSee('រៀងរាល់ខែ')->assertSee('លក្ខខណ្ឌគណនាប្រាក់ខែ')->assertSee('ថ្នាក់ដឹកនាំ')->assertDontSee('rest_days.');
        } finally {
            unlink($root.'/layouts/master.blade.php'); rmdir($root.'/layouts'); rmdir($root);
        }
        $this->deleteJson($path.'/'.DB::table('monthly_rest_day_overrides')->where('month', '2026-10')->value('id'))->assertRedirect();
        $this->assertDatabaseCount('monthly_rest_day_overrides', 1);
    }
}
