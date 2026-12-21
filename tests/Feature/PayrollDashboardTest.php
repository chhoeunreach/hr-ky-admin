<?php

namespace Tests\Feature;

use App\Http\Controllers\Web\PayrollDashboardController;
use App\Models\EmployeePayslip;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PayrollDashboardTest extends TestCase
{
    private array $abilities = ['view_monthly_payroll'];
    private string $viewDirectory;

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
        parent::setUp(); DB::purge('sqlite'); app()->setLocale('en');
        $this->travelTo(now()->setDate(2026, 10, 26));
        Cache::put('payment_currency_symbol', '$');
        Schema::create('users', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->string('avatar')->nullable(); $table->integer('branch_id')->nullable();
            $table->integer('department_id')->nullable(); $table->boolean('is_active')->default(1); $table->softDeletes();
        });
        Schema::create('branches', function (Blueprint $table) {$table->id(); $table->string('name');});
        Schema::create('departments', function (Blueprint $table) {$table->id(); $table->string('dept_name'); $table->integer('branch_id');});
        Schema::create('employee_payslips', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('employee_id');
            foreach ((new EmployeePayslip)->getFillable() as $field) if ($field !== 'employee_id') $table->string($field)->nullable();
        });
        Schema::create('advance_salaries', function (Blueprint $table) {
            $table->id(); $table->integer('employee_id'); $table->decimal('requested_amount', 15, 2)->nullable();
            $table->decimal('released_amount', 15, 2)->nullable(); $table->string('status'); $table->boolean('is_settled')->default(false);
        });
        Schema::create('payroll_disbursements', function (Blueprint $table) {
            $table->id(); $table->integer('user_id'); $table->string('month', 7); $table->timestamp('disbursed_at');
            $table->decimal('net_received_salary', 15, 2)->default(0); $table->string('payment_method')->nullable();
            $table->string('status')->default('paid'); $table->timestamps();
        });
        DB::table('branches')->insert([['id' => 1, 'name' => 'HQ'], ['id' => 2, 'name' => 'Other branch']]);
        DB::table('departments')->insert(['id' => 1, 'dept_name' => 'Sales', 'branch_id' => 1]);
        DB::table('users')->insert([
            ['id' => 1, 'name' => 'Manager', 'branch_id' => 1, 'department_id' => 1, 'is_active' => 1],
            ['id' => 20, 'name' => 'Alice Employee', 'branch_id' => 1, 'department_id' => 1, 'is_active' => 1],
            ['id' => 21, 'name' => 'Other Branch Staff', 'branch_id' => 2, 'department_id' => 1, 'is_active' => 1],
        ]);
        $this->payslip(20, ['gross_salary' => 400, 'net_salary' => 370, 'bonus' => 10, 'tds' => 5, 'absent_deduction' => 25, 'status' => 'paid']);
        $this->payslip(1, ['gross_salary' => 600, 'net_salary' => 600, 'status' => 'review']);
        $this->payslip(20, ['salary_from' => '2026-09-01', 'salary_to' => '2026-09-30', 'gross_salary' => 300, 'net_salary' => 300]);
        $this->payslip(20, ['salary_cycle' => 'weekly', 'net_salary' => 888]);
        $this->payslip(21, ['gross_salary' => 9999, 'net_salary' => 9999]);
        DB::table('advance_salaries')->insert([
            ['employee_id' => 20, 'requested_amount' => 50, 'released_amount' => null, 'status' => 'pending', 'is_settled' => 0],
            ['employee_id' => 20, 'requested_amount' => 80, 'released_amount' => 80, 'status' => 'approved', 'is_settled' => 0],
            ['employee_id' => 21, 'requested_amount' => 999, 'released_amount' => null, 'status' => 'pending', 'is_settled' => 0],
        ]);
        DB::table('payroll_disbursements')->insert([
            ['user_id' => 20, 'month' => '2026-10', 'disbursed_at' => '2026-10-25 09:00:00', 'net_received_salary' => 370, 'payment_method' => 'cash', 'status' => 'paid'],
            ['user_id' => 21, 'month' => '2026-10', 'disbursed_at' => '2026-10-25 10:00:00', 'net_received_salary' => 9999, 'payment_method' => 'cash', 'status' => 'paid'],
        ]);
        $this->actingAs(User::findOrFail(1));
        Gate::before(fn ($user, $ability) => in_array($ability, $this->abilities, true));
        Route::get('/_test/payroll-dashboard', [PayrollDashboardController::class, 'index']);

        // Stub the admin layout so the page renders without the theme/sidebar tables.
        $this->viewDirectory = sys_get_temp_dir().'/payroll-dashboard-view-'.bin2hex(random_bytes(6));
        mkdir($this->viewDirectory.'/layouts', 0777, true);
        mkdir($this->viewDirectory.'/admin/section', 0777, true);
        file_put_contents($this->viewDirectory.'/layouts/master.blade.php', "@yield('main-content')@yield('scripts')");
        file_put_contents($this->viewDirectory.'/admin/section/flash_message.blade.php', '');
        view()->getFinder()->prependLocation($this->viewDirectory);
        view()->getFinder()->flush();
    }

    protected function tearDown(): void
    {
        if (isset($this->viewDirectory)) {
            @unlink($this->viewDirectory.'/layouts/master.blade.php');
            @unlink($this->viewDirectory.'/admin/section/flash_message.blade.php');
            @rmdir($this->viewDirectory.'/layouts');
            @rmdir($this->viewDirectory.'/admin/section');
            @rmdir($this->viewDirectory.'/admin');
            @rmdir($this->viewDirectory);
        }
        parent::tearDown();
    }

    public function test_dashboard_summarises_selected_month_for_own_branch_only(): void
    {
        $response = $this->get('/_test/payroll-dashboard?month=2026-10')->assertOk();

        $totals = $response->viewData('totals');
        $this->assertEquals(2, $totals->records);
        $this->assertEquals(1000, $totals->gross);
        $this->assertEquals(970, $totals->net);
        $this->assertEquals(30, $totals->deductions);

        $statuses = $response->viewData('statuses');
        $this->assertSame(1, $statuses['paid']['count']);
        $this->assertSame(1, $statuses['review']['count']);
        $this->assertSame(0, $statuses['generated']['count']);

        $this->assertSame(2, $response->viewData('activeEmployees'));
        $this->assertSame(2, $response->viewData('employeesWithSlip'));
        $this->assertEquals(370, $response->viewData('disbursedTotal'));

        $advance = $response->viewData('advance');
        $this->assertEquals(1, $advance->pending_count);
        $this->assertEquals(50, $advance->pending_amount);
        $this->assertEquals(80, $advance->outstanding);

        $trend = $response->viewData('trend');
        $this->assertCount(6, $trend['labels']);
        $this->assertEquals([0, 0, 0, 0, 300, 970], $trend['net']);

        $response->assertSee('Alice Employee')->assertDontSee('Other Branch Staff');
    }

    public function test_dashboard_requires_payroll_permission(): void
    {
        $this->abilities = [];
        $this->get('/_test/payroll-dashboard')->assertForbidden();
        $this->abilities = ['view_payroll_list'];
        $this->get('/_test/payroll-dashboard')->assertOk();
    }

    public function test_dashboard_rejects_other_branch_filter(): void
    {
        $this->get('/_test/payroll-dashboard?branch_id=2')->assertOk();
        $this->assertSame(1, (int) $this->get('/_test/payroll-dashboard?branch_id=2')->viewData('branchId'));
    }

    private function payslip(int $employeeId, array $data = []): void
    {
        DB::table('employee_payslips')->insert(array_merge(['employee_id' => $employeeId, 'salary_cycle' => 'monthly',
            'salary_from' => '2026-10-01', 'salary_to' => '2026-10-31', 'status' => 'generated', 'gross_salary' => 0, 'net_salary' => 0], $data));
    }
}
