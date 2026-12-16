<?php

namespace Tests\Feature;

use App\Http\Controllers\Web\EmployeeProfileController;
use App\Http\Controllers\Web\EmployeeSalaryController;
use App\Http\Controllers\Web\SalaryHistoryController;
use App\Models\EmployeeProfile;
use App\Models\EmployeeProfileAuditLog;
use App\Models\EmployeeSalary;
use App\Models\EmployeeSalaryHistory;
use App\Models\SalaryReviseHistory;
use App\Models\User;
use App\Services\Payroll\EmployeeSalaryManagementService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class EmployeeSalaryManagementTest extends TestCase
{
    private array $abilities = ['salary_increment', 'employee.salary.history.manage'];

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
        parent::setUp();
        DB::purge('sqlite');
        app()->setLocale('en');
        $this->travelTo(now()->setDate(2026, 10, 25)->setTime(12, 0));
        Schema::create('users', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->integer('branch_id')->nullable();
            $table->boolean('is_active')->default(true); $table->string('status')->default('verified');
            $table->softDeletes(); $table->timestamps();
        });
        DB::table('users')->insert([['id' => 1, 'name' => 'Salary manager'], ['id' => 20, 'name' => 'Employee'], ['id' => 21, 'name' => 'Other employee']]);
        $this->actingAs(User::findOrFail(1));
        Gate::before(fn ($user, $ability) => in_array($ability, $this->abilities, true));
        Schema::create('employee_salaries', function (Blueprint $table) {
            $table->id();
            foreach ((new EmployeeSalary)->getFillable() as $field) $table->string($field)->nullable();
            $table->timestamps();
        });
        Schema::create('employee_profiles', function (Blueprint $table) {
            $table->id(); $table->integer('employee_id')->unique();
            $table->decimal('current_base_salary', 15, 2)->nullable(); $table->decimal('allowances', 15, 2)->nullable();
            $table->integer('created_by')->nullable(); $table->integer('updated_by')->nullable(); $table->timestamps();
        });
        Schema::create('employee_salary_history', function (Blueprint $table) {
            $table->id();
            foreach ((new EmployeeSalaryHistory)->getFillable() as $field) $table->string($field)->nullable();
            $table->timestamps();
        });
        Schema::create('salary_revise_histories', function (Blueprint $table) {
            $table->id();
            foreach ((new SalaryReviseHistory)->getFillable() as $field) $table->string($field)->nullable();
            $table->softDeletes();
        });
        Schema::create('fiscal_years', function (Blueprint $table) { $table->id(); $table->string('year'); });
        DB::table('fiscal_years')->insert(['id' => 1, 'year' => '2026']);
        Schema::create('employee_profile_audit_logs', function (Blueprint $table) {
            $table->id();
            foreach ((new EmployeeProfileAuditLog)->getFillable() as $field) $table->text($field)->nullable();
        });
        Route::post('/_test/salary-increase', [SalaryHistoryController::class, 'store']);
        Route::post('/_test/profile-salary', fn (Request $request) => app(EmployeeProfileController::class)->storeSalary($request, User::findOrFail(20)));
        Route::patch('/_test/salary-status/{employee}/{salary}', function (Request $request, $employee, $salary) {
            return app(EmployeeProfileController::class)->updateSalaryStatus($request, User::findOrFail($employee), EmployeeSalaryHistory::findOrFail($salary));
        });
        Route::put('/_test/salary-history/{employee}/{salary}', function (Request $request, $employee, $salary) {
            return app(EmployeeProfileController::class)->updateSalaryHistory($request, User::findOrFail($employee), EmployeeSalaryHistory::findOrFail($salary));
        });
        Route::get('/_test/salary-history/{employee}/{salary}/edit', function ($employee, $salary) {
            return app(EmployeeProfileController::class)->editSalaryHistory(User::findOrFail($employee), EmployeeSalaryHistory::findOrFail($salary));
        });
        Route::delete('/_test/salary-history/{employee}/{salary}', function (Request $request, $employee, $salary) {
            return app(EmployeeProfileController::class)->deleteSalaryHistory($request, User::findOrFail($employee), EmployeeSalaryHistory::findOrFail($salary));
        });
        Route::get('/_test/salary-setup/{employee}', fn ($employee) => app(EmployeeSalaryController::class)->createSalary($employee));
        Route::get('/_test/salary-edit/{employee}', fn ($employee) => app(EmployeeSalaryController::class)->editSalary($employee));
        Route::post('/_test/salary-setup/{employee}', fn (Request $request, $employee) => app(EmployeeSalaryController::class)->saveSalary($request, $employee));
        Route::put('/_test/salary-edit/{employee}', fn (Request $request, $employee) => app(EmployeeSalaryController::class)->updateSalary($request, $employee));
        Route::delete('/_test/salary-setup/{employee}', fn ($employee) => app(EmployeeSalaryController::class)->deleteSalary($employee));
        Route::patch('/_test/salary-cycle/{employee}', fn ($employee) => app(EmployeeSalaryController::class)->changeSalaryCycle($employee, 'monthly'));
        Route::get('/_test/salary-directory', [EmployeeSalaryController::class, 'index']);
        Route::get('/_test/salary-filter-options', [EmployeeSalaryController::class, 'filterOptions']);
        Route::post('/_test/basic-salary-import', fn (Request $request) => app(EmployeeSalaryController::class)->importBasicSalaries($request));
        Route::post('/_test/salary-increase-import', fn (Request $request) => app(EmployeeSalaryController::class)->importSalaryIncreases($request));
        Route::get('/_test/basic-salary-export', fn (Request $request) => app(EmployeeSalaryController::class)->exportBasicSalaries($request));
        Route::get('/_test/salary-increase-export', fn (Request $request) => app(EmployeeSalaryController::class)->exportSalaryIncreases($request));
        Route::get('/_test/revision-history/{employeeId}', [SalaryHistoryController::class, 'getEmployeeAllSalaryHistory']);
        Route::get('/_test/revision-history/{employeeId}/{history}/edit', fn ($employeeId, $history) => app(SalaryHistoryController::class)->edit($employeeId, SalaryReviseHistory::findOrFail($history)));
        Route::get('/_test/revision-history/{employeeId}/{history}/delete-confirmation', fn ($employeeId, $history) => app(SalaryHistoryController::class)->confirmDelete($employeeId, SalaryReviseHistory::findOrFail($history)));
        Route::put('/_test/revision-history/{employeeId}/{history}', fn (Request $request, $employeeId, $history) => app(SalaryHistoryController::class)->update($request, $employeeId, SalaryReviseHistory::findOrFail($history)));
        Route::delete('/_test/revision-history/{employeeId}/{history}', fn (Request $request, $employeeId, $history) => app(SalaryHistoryController::class)->destroy($request, $employeeId, SalaryReviseHistory::findOrFail($history)));
    }

    private function salary(array $overrides = []): EmployeeSalary
    {
        return EmployeeSalary::create(array_replace([
            'employee_id' => 20, 'payroll_type' => 'annual', 'payment_type' => 'monthly',
            'annual_salary' => 12000, 'basic_salary_type' => 'percent', 'basic_salary_value' => 80,
            'annual_basic_salary' => 9600, 'monthly_basic_salary' => 800, 'weekly_basic_salary' => 184.62,
            'annual_fixed_allowance' => 2400, 'monthly_fixed_allowance' => 200, 'weekly_fixed_allowance' => 46.15,
            'hour_rate' => null, 'weekly_hours' => null, 'monthly_hours' => null,
        ], $overrides));
    }

    private function increase(array $overrides = []): array
    {
        return array_replace(['employee_id' => 20, 'current_salary' => 12000, 'increase_type' => 'amount',
            'increase_period' => 'period', 'increment_amount' => 100, 'date_from' => '2026-10-25', 'remark' => 'Annual review'], $overrides);
    }

    private function requestRecord(array $overrides = []): EmployeeSalaryHistory
    {
        return EmployeeSalaryHistory::create(array_replace([
            'employee_id' => 20, 'effective_date' => '2026-10-25', 'old_base_salary' => 800,
            'new_base_salary' => 900, 'allowance_before' => 200, 'allowance_after' => 200,
            'approval_status' => 'pending', 'requested_by' => 1, 'reason' => 'Performance review',
        ], $overrides));
    }

    private function revisionRecord(): SalaryReviseHistory
    {
        \Illuminate\Support\Facades\Cache::put('payment_currency_symbol', '$');
        if (!Schema::hasTable('app_settings')) Schema::create('app_settings', function (Blueprint $table) {
            $table->id(); $table->string('slug'); $table->boolean('status');
        });
        return SalaryReviseHistory::create([
            'employee_id' => 20, 'salary_revised_on' => '2026-10-25', 'date_from' => '2026-10-25',
            'base_salary' => 12000, 'revised_salary' => 13200, 'increment_amount' => 1200,
            'increment_percent' => 10, 'remark' => 'Original reason',
        ]);
    }

    public function test_revision_history_modal_returns_data_and_permission_controlled_actions(): void
    {
        $record = $this->revisionRecord();
        $this->abilities = ['show_salary_history'];
        $this->get('/_test/revision-history/20?salary_history_modal=1', ['Accept' => 'application/json'])
            ->assertOk()->assertSee('data-salary-history-content', false)->assertSee('Original reason')
            ->assertDontSee('<html', false)->assertDontSee('data-salary-history-panel', false);
        $this->getJson('/_test/revision-history/20/'.$record->id.'/edit')->assertForbidden();
        $this->putJson('/_test/revision-history/20/'.$record->id, ['remark' => 'Changed'])->assertForbidden();
        $this->deleteJson('/_test/revision-history/20/'.$record->id)->assertForbidden();
        $this->abilities[] = 'employee.salary.history.edit';
        $this->get('/_test/revision-history/20?salary_history_modal=1', ['Accept' => 'application/json'])
            ->assertOk()->assertSee('data-salary-history-panel', false);
    }

    public function test_revision_history_loads_before_the_soft_delete_and_actor_snapshot_migrations(): void
    {
        $this->revisionRecord();
        $this->abilities = ['show_salary_history'];
        Schema::table('salary_revise_histories', function (Blueprint $table) {
            $table->dropColumn(['deleted_at', 'created_by_name']);
        });
        $this->get('/_test/revision-history/20?salary_history_modal=1', ['Accept' => 'application/json'])
            ->assertOk()->assertSee('data-salary-history-content', false)->assertSee('Original reason')->assertSee('Salary manager');
    }

    public function test_revision_edit_updates_full_details_and_recalculates_the_increment_with_an_audit_record(): void
    {
        $record = $this->revisionRecord(); $salary = $this->salary();
        $this->abilities = ['show_salary_history', 'employee.salary.history.edit'];
        $this->get('/_test/revision-history/20/'.$record->id.'/edit')->assertOk()->assertSee('Original reason')
            ->assertSee('name="base_salary"', false)->assertSee('name="revised_salary"', false)
            ->assertSee('name="effective_at"', false)->assertDontSee('name="date_from"', false)
            ->assertSee('name="base_monthly_salary"', false);
        $this->putJson('/_test/revision-history/20/'.$record->id, [
            'base_salary' => 18000, 'revised_salary' => 19800, 'remark' => 'Corrected reason',
            'salary_revised_on' => '2026-10-24', 'date_from' => '2026-10-20', 'effective_at' => '2026-10-20T14:30',
            'date_to' => '2026-10-31', 'fiscal_year_id' => 1,
            'base_monthly_salary' => 1500, 'base_weekly_salary' => 346.15, 'base_monthly_allowance' => 10,
            'base_weekly_allowance' => 2.31, 'hour_rate' => 10, 'weekly_hours' => 37.5, 'monthly_hours' => 150,
        ])->assertOk();
        $this->assertSame('Corrected reason', $record->fresh()->remark);
        $this->assertEquals(19800, $record->fresh()->revised_salary);
        $this->assertEquals(1800, $record->fresh()->increment_amount);
        $this->assertEquals(10, $record->fresh()->increment_percent);
        $this->assertSame('2026-10-20', $record->fresh()->date_from);
        $this->assertSame('2026-10-20 14:30:00', $record->fresh()->effective_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-10-24', $record->fresh()->salary_revised_on);
        $this->assertEquals(1500, $record->fresh()->base_monthly_salary);
        $this->assertEquals(37.5, $record->fresh()->weekly_hours);
        $this->assertEquals(1, $record->fresh()->fiscal_year_id);
        $this->assertEquals(12000, $salary->fresh()->annual_salary);
        $audit = EmployeeProfileAuditLog::firstOrFail();
        $this->assertSame('revision_update', $audit->action);
        $this->assertEquals(13200, $audit->old_values['revised_salary']);
        $this->assertEquals(19800, $audit->new_values['revised_salary']);
        $this->deleteJson('/_test/revision-history/20/'.$record->id)->assertForbidden();
    }

    public function test_revision_edit_validates_full_inputs_and_rolls_back_invalid_changes(): void
    {
        $record = $this->revisionRecord();
        $this->abilities = ['show_salary_history', 'employee.salary.history.edit'];
        foreach ([
            ['base_salary' => -1], ['revised_salary' => null], ['base_monthly_salary' => -10],
            ['salary_revised_on' => 'bad-date'], ['date_from' => '2030-01-01'], ['date_to' => '2026-01-01'],
            ['fiscal_year_id' => 999], ['revised_salary' => 2000000], ['employee_id' => 21],
            ['created_by' => 21], ['increment_amount' => 999999], ['increment_percent' => 99],
        ] as $payload) {
            $this->putJson('/_test/revision-history/20/'.$record->id, $payload)->assertUnprocessable();
        }
        $this->assertEquals(13200, $record->fresh()->revised_salary);
        $this->assertDatabaseCount('employee_profile_audit_logs', 0);
    }

    public function test_revision_edit_supports_remark_only_updates_zero_base_and_salary_corrections(): void
    {
        $record = $this->revisionRecord();
        $this->abilities = ['show_salary_history', 'employee.salary.history.edit'];
        $this->putJson('/_test/revision-history/20/'.$record->id, ['remark' => 'Remark only'])->assertOk();
        $this->assertEquals(13200, $record->fresh()->revised_salary);
        $this->putJson('/_test/revision-history/20/'.$record->id, ['base_salary' => 0, 'revised_salary' => 100])->assertOk();
        $this->assertEquals(100, $record->fresh()->increment_amount);
        $this->assertEquals(0, $record->fresh()->increment_percent);
        $this->putJson('/_test/revision-history/20/'.$record->id, ['base_salary' => 12000, 'revised_salary' => 11000])->assertOk();
        $this->assertEquals(-1000, $record->fresh()->increment_amount);
        $this->assertEquals(-8.33, $record->fresh()->increment_percent);
        $this->assertSame('Remark only', $record->fresh()->remark);
    }

    public function test_revision_delete_hides_the_entry_but_preserves_payroll_snapshots_and_audit(): void
    {
        $record = $this->revisionRecord(); $salary = $this->salary();
        $this->abilities = ['show_salary_history', 'employee.salary.history.delete'];
        $this->get('/_test/revision-history/20/'.$record->id.'/delete-confirmation')->assertOk()->assertSee('data-salary-history-form', false);
        $this->deleteJson('/_test/revision-history/20/'.$record->id)->assertOk();
        $this->assertNull(SalaryReviseHistory::find($record->id));
        $this->assertTrue(SalaryReviseHistory::withTrashed()->findOrFail($record->id)->trashed());
        $this->assertEquals(12000, $salary->fresh()->annual_salary);
        $snapshot = app(\App\Repositories\SalaryReviseHistoryRepository::class)->getSalaryHistoryByEmployee(20, '2026-10-01');
        $this->assertSame($record->id, $snapshot->id);
        $this->assertSame('revision_delete', EmployeeProfileAuditLog::firstOrFail()->action);
        $this->abilities[] = 'salary_increment';
        $this->postJson('/_test/salary-increase', $this->increase(['date_from' => '2026-10-24']))->assertUnprocessable();
        $this->deleteJson('/_test/revision-history/20/'.$record->id)->assertNotFound();
    }

    public function test_revision_actions_enforce_employee_and_branch_scope(): void
    {
        $record = $this->revisionRecord();
        $this->abilities = ['show_salary_history', 'employee.salary.history.edit', 'employee.salary.history.delete'];
        $this->putJson('/_test/revision-history/21/'.$record->id)->assertNotFound();
        $this->deleteJson('/_test/revision-history/21/'.$record->id)->assertNotFound();
        auth()->user()->branch_id = 1;
        DB::table('users')->where('id', 20)->update(['branch_id' => 2]);
        $this->getJson('/_test/revision-history/20?salary_history_modal=1')->assertForbidden();
        $this->putJson('/_test/revision-history/20/'.$record->id)->assertForbidden();
        $this->deleteJson('/_test/revision-history/20/'.$record->id)->assertForbidden();
        $this->assertNotNull($record->fresh());
    }

    private function setupSalaryGroup(): void
    {
        Schema::create('salary_groups', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->boolean('is_active');
        });
        Schema::create('salary_components', function (Blueprint $table) {
            $table->id(); $table->string('component_type'); $table->string('value_type');
            $table->double('annual_component_value'); $table->boolean('status');
        });
        Schema::create('salary_group_component', function (Blueprint $table) {
            $table->integer('salary_group_id'); $table->integer('salary_component_id');
        });
        Schema::create('salary_group_employees', function (Blueprint $table) {
            $table->id(); $table->integer('salary_group_id'); $table->integer('employee_id');
        });
        DB::table('salary_groups')->insert(['id' => 1, 'name' => 'Benefits', 'is_active' => true]);
        DB::table('salary_components')->insert([
            ['id' => 1, 'component_type' => 'earning', 'value_type' => 'ctc', 'annual_component_value' => 5, 'status' => true],
            ['id' => 2, 'component_type' => 'earning', 'value_type' => 'fixed', 'annual_component_value' => 120, 'status' => true],
        ]);
        DB::table('salary_group_component')->insert([
            ['salary_group_id' => 1, 'salary_component_id' => 1], ['salary_group_id' => 1, 'salary_component_id' => 2],
        ]);
        DB::table('salary_group_employees')->insert(['salary_group_id' => 1, 'employee_id' => 20]);
    }

    private function setupSalaryDirectory(): void
    {
        \Illuminate\Support\Facades\Cache::put('payment_currency_symbol', '$');
        $this->setupSalaryGroup();
        Schema::create('roles', function (Blueprint $table) {$table->id(); $table->string('name');});
        DB::table('roles')->insert(['id' => 1, 'name' => 'Staff']);
        Schema::create('branches', function (Blueprint $table) {$table->id(); $table->string('name');});
        DB::table('branches')->insert([['id' => 1, 'name' => 'Head Office'], ['id' => 2, 'name' => 'Second Office']]);
        Schema::create('office_times', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('company_id')->nullable(); $table->integer('branch_id')->nullable();
            $table->integer('office_time_schedule_id')->nullable(); $table->string('shift')->nullable();
            $table->time('opening_time')->nullable(); $table->time('closing_time')->nullable();
            $table->boolean('is_active')->default(true); $table->timestamps();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->integer('role_id')->default(1); $table->integer('department_id')->default(1);
            $table->integer('office_time_id')->nullable();
            $table->string('email')->nullable(); $table->string('marital_status')->nullable();
            $table->string('username')->nullable(); $table->string('avatar')->nullable();
            $table->date('joining_date')->nullable();
        });
        Schema::create('employee_accounts', function (Blueprint $table) {
            $table->id(); $table->integer('user_id'); $table->decimal('salary')->nullable();
            $table->string('salary_cycle')->nullable(); $table->boolean('allow_generate_payroll')->default(true);
        });
        DB::table('users')->where('id', 1)->update(['is_active' => false]);
        DB::table('users')->where('id', 20)->update(['branch_id' => 1, 'email' => 'employee@ky.test', 'username' => 'ky.employee20']);
        DB::table('users')->where('id', 21)->update(['branch_id' => 2]);
        for ($id = 30; $id < 60; $id++) {
            DB::table('users')->insert(['id' => $id, 'name' => 'Staff '.$id, 'branch_id' => 1]);
        }
        $this->salary();
        auth()->user()->branch_id = 1;
        $this->abilities = ['view_salary_list', 'export_salary', 'import_basic_salary'];
    }

    public function test_salary_directory_renders_the_toolbar_and_paginated_rows(): void
    {
        $this->setupSalaryDirectory();
        $this->mock(\App\Repositories\CompanyRepository::class, fn ($mock) => $mock->shouldReceive('getCompanyDetail')->andReturn(null));
        // Render this page without unrelated dashboard, notification and navigation data.
        $layoutRoot = sys_get_temp_dir().'/salary-layout-'.bin2hex(random_bytes(5));
        mkdir($layoutRoot.'/layouts', 0777, true);
        file_put_contents($layoutRoot.'/layouts/master.blade.php', "@yield('main-content')");
        $this->app['view']->getFinder()->prependLocation($layoutRoot);
        try {
            $this->get('/_test/salary-directory?per_page=10')->assertOk()
                ->assertSee('employeeSalaryToolkit')->assertSee('salarySearch')->assertSee('salaryRows')
                ->assertSee(__('index.export_excel'))->assertSee(__('index.column_visibility'))
                ->assertSee('salary-employee-avatar')->assertSee('ky.employee20')
                ->assertSee('directory-list-heading')->assertSee('directory-filter-actions')
                ->assertSee(__('index.department_apply_filters'))->assertSee(__('index.clear_filters'))
                ->assertSee('data-salary-refresh')->assertSee('id="office_time_id"', false)
                ->assertSee('basicSalaryImportModal')->assertSee('data-basic-salary-import-form')
                ->assertSee('Staff 38')->assertDontSee('Staff 39');
        } finally {
            unlink($layoutRoot.'/layouts/master.blade.php');
            rmdir($layoutRoot.'/layouts'); rmdir($layoutRoot);
        }
    }

    public function test_salary_fragment_refresh_returns_only_the_filtered_results_block(): void
    {
        $this->setupSalaryDirectory();
        $this->mock(\App\Repositories\CompanyRepository::class, fn ($mock) => $mock->shouldNotReceive('getCompanyDetail'));
        $this->get('/_test/salary-directory?per_page=10&q=Staff&page=2', ['X-Salary-Fragment' => '1', 'Accept' => 'application/json'])
            ->assertOk()->assertSee('employeeSalaryResults')->assertSee('employeeSalaryToolkit')
            ->assertSee('Staff 40')->assertDontSee('Staff 30')->assertDontSee('<html', false)
            ->assertDontSee('id="employeeSalaryFilters"', false);
        $this->abilities = [];
        $this->get('/_test/salary-directory', ['X-Salary-Fragment' => '1', 'Accept' => 'application/json'])->assertForbidden();
    }

    public function test_salary_delete_and_cycle_changes_return_json_for_block_refresh(): void
    {
        $this->setupSalaryDirectory();
        $this->abilities = ['delete_salary', 'change_salary_cycle'];
        DB::table('employee_accounts')->insert(['user_id' => 20, 'salary_cycle' => 'monthly']);
        $this->patchJson('/_test/salary-cycle/20')->assertOk()->assertJsonStructure(['message']);
        $this->deleteJson('/_test/salary-setup/20')->assertOk()->assertJsonStructure(['message']);
        $this->assertSame(0, EmployeeSalary::where('employee_id', 20)->count());
        $this->deleteJson('/_test/salary-setup/20')->assertNotFound();
    }

    public function test_salary_directory_paginates_and_filters_by_search_cycle_and_setup(): void
    {
        $this->setupSalaryDirectory();
        $repository = app(\App\Repositories\UserRepository::class);
        $page = $repository->getAllVerifiedActiveEmployeeWithSalaryGroup(['branch_id' => 1, 'per_page' => '10']);
        $this->assertCount(10, $page);
        $this->assertSame(31, $page->total());
        $filtered = $repository->getAllVerifiedActiveEmployeeWithSalaryGroup([
            'branch_id' => 1, 'q' => 'employee@ky.test', 'per_page' => 'all', 'payment_type' => 'monthly', 'salary_status' => 'configured',
        ]);
        $this->assertCount(1, $filtered);
        $this->assertEquals(20, $filtered->first()->employee_id);
        $this->assertCount(1, $repository->getAllVerifiedActiveEmployeeWithSalaryGroup(['branch_id' => 1, 'q' => 'ky.employee20', 'per_page' => 'all']));
        $this->assertCount(30, $repository->getAllVerifiedActiveEmployeeWithSalaryGroup(['branch_id' => 1, 'salary_status' => 'missing', 'per_page' => 'all']));
    }

    public function test_salary_directory_sorts_by_every_column_with_blanks_last(): void
    {
        $this->setupSalaryDirectory();
        foreach ([30 => ['monthly', 500, 100], 31 => ['weekly', 150, 20], 32 => ['monthly', 900, 5]] as $id => [$type, $basic, $allowance]) {
            $key = $type === 'weekly' ? 'weekly' : 'monthly';
            $this->salary(['employee_id' => $id, 'payment_type' => $type, 'annual_salary' => ($basic + $allowance) * ($key === 'weekly' ? 52 : 12),
                "{$key}_basic_salary" => $basic, "{$key}_fixed_allowance" => $allowance]);
        }
        $today = today();
        DB::table('users')->where('id', 30)->update(['joining_date' => $today->copy()->subYears(1), 'marital_status' => 'single']);
        DB::table('users')->where('id', 31)->update(['joining_date' => $today->copy()->subYears(3), 'marital_status' => 'married']);
        DB::table('users')->where('id', 32)->update(['joining_date' => $today->copy()->addMonth(), 'marital_status' => '']);
        DB::table('employee_accounts')->insert([['user_id' => 31, 'salary_cycle' => 'monthly'], ['user_id' => 32, 'salary_cycle' => 'weekly']]);
        $ids = fn ($sort, $direction, $count) => app(\App\Repositories\UserRepository::class)->getAllVerifiedActiveEmployeeWithSalaryGroup(
            ['branch_id' => 1, 'per_page' => 'all', 'sort' => $sort, 'direction' => $direction])->pluck('employee_id')->take($count)->all();
        // Employee 20 has basic 800 and allowance 200.
        $this->assertSame([31, 30, 32, 20], $ids('salary', 'asc', 4));
        $this->assertSame([20, 32, 30, 31], $ids('salary', 'desc', 4));
        $this->assertSame([32, 20, 30, 31], $ids('basic_salary', 'desc', 4));
        $this->assertSame([32, 31, 30, 20], $ids('allowance', 'asc', 4));
        $this->assertSame([30, 31], $ids('working_life', 'asc', 2));
        $this->assertSame([31, 30], $ids('working_life', 'desc', 2));
        $this->assertSame([31], $ids('payment_type', 'desc', 1));
        $this->assertSame([31, 30], $ids('marital_status', 'asc', 2));
        $this->assertSame([32, 31], $ids('salary_cycle', 'desc', 2));
        $this->assertNotContains($ids('status', 'desc', 1)[0], [20, 30, 31, 32]);
        foreach (array_keys(\App\Repositories\UserRepository::SALARY_SORTS) as $sort) foreach (['asc', 'desc'] as $direction) $this->assertCount(31, $ids($sort, $direction, 99));

        $this->get('/_test/salary-directory?sort=salary&direction=desc&per_page=10', ['X-Salary-Fragment' => '1', 'Accept' => 'application/json'])->assertOk()
            ->assertSee('aria-sort="descending"', false)->assertSee('id="salarySort-salary_group"', false)->assertSee('name="sort" form="employeeSalaryFilters" value="salary"', false);
        $this->getJson('/_test/salary-directory?sort=password')->assertUnprocessable();
    }

    public function test_salary_directory_filters_by_office_time_and_lists_office_time_options(): void
    {
        $this->setupSalaryDirectory();
        $this->mock(\App\Repositories\CompanyRepository::class, fn ($mock) => $mock->shouldReceive('getCompanyDetail')->andReturn(null));
        DB::table('office_times')->insert([
            ['id' => 1, 'shift' => 'Morning', 'opening_time' => '09:00:00', 'closing_time' => '17:00:00',
                'office_time_schedule_id' => 11, 'branch_id' => 1, 'is_active' => 1],
            ['id' => 2, 'shift' => 'Night', 'opening_time' => '21:00:00', 'closing_time' => '05:00:00',
                'office_time_schedule_id' => 12, 'branch_id' => 2, 'is_active' => 1],
            ['id' => 3, 'shift' => 'Evening', 'opening_time' => '13:00:00', 'closing_time' => '21:00:00',
                'office_time_schedule_id' => 13, 'branch_id' => 1, 'is_active' => 0],
        ]);
        DB::table('users')->where('id', 20)->update(['office_time_id' => 1]);
        DB::table('users')->where('id', 21)->update(['office_time_id' => 2]);
        DB::table('users')->where('id', 30)->update(['office_time_id' => 3]);

        $this->getJson('/_test/salary-filter-options?branch_id=1')
            ->assertOk()
            ->assertJsonCount(1, 'officeTimes')
            ->assertJsonPath('officeTimes.0.id', 1)
            ->assertJsonPath('officeTimes.0.name', 'Morning');

        $layoutRoot = sys_get_temp_dir().'/salary-office-time-'.bin2hex(random_bytes(5));
        mkdir($layoutRoot.'/layouts', 0777, true);
        file_put_contents($layoutRoot.'/layouts/master.blade.php', "@yield('main-content')");
        $this->app['view']->getFinder()->prependLocation($layoutRoot);
        try {
            $this->get('/_test/salary-directory?per_page=10&office_time_id[]=1')
                ->assertOk()
                ->assertSee('ky.employee20')
                ->assertDontSee('Staff 30')
                ->assertDontSee('Other employee');

            $this->get('/_test/salary-directory?per_page=10&office_time_id[]=2')
                ->assertOk()
                ->assertDontSee('ky.employee20')
                ->assertDontSee('Staff 30');
        } finally {
            unlink($layoutRoot.'/layouts/master.blade.php');
            rmdir($layoutRoot.'/layouts'); rmdir($layoutRoot);
        }
    }

    public function test_salary_directory_works_before_shared_office_time_schedule_migration(): void
    {
        $this->setupSalaryDirectory();
        $this->mock(\App\Repositories\CompanyRepository::class, fn ($mock) => $mock->shouldReceive('getCompanyDetail')->andReturn(null));
        Schema::table('office_times', fn (Blueprint $table) => $table->dropColumn('office_time_schedule_id'));
        DB::table('office_times')->insert([
            'id' => 1, 'branch_id' => 1, 'shift' => 'Morning', 'opening_time' => '09:00:00',
            'closing_time' => '17:00:00', 'is_active' => 1,
        ]);
        DB::table('users')->where('id', 20)->update(['office_time_id' => 1]);

        $this->getJson('/_test/salary-filter-options?branch_id=1')
            ->assertOk()
            ->assertJsonPath('officeTimes.0.id', 1)
            ->assertJsonPath('officeTimes.0.name', 'Morning');

        $layoutRoot = sys_get_temp_dir().'/salary-legacy-office-time-'.bin2hex(random_bytes(5));
        mkdir($layoutRoot.'/layouts', 0777, true);
        file_put_contents($layoutRoot.'/layouts/master.blade.php', "@yield('main-content')");
        $this->app['view']->getFinder()->prependLocation($layoutRoot);
        try {
            $this->get('/_test/salary-directory?per_page=10&office_time_id[]=1')
                ->assertOk()
                ->assertSee('ky.employee20');
        } finally {
            unlink($layoutRoot.'/layouts/master.blade.php');
            rmdir($layoutRoot.'/layouts'); rmdir($layoutRoot);
        }
    }

    public function test_basic_salary_import_keeps_increases_and_updates_the_total(): void
    {
        $this->setupSalaryDirectory();
        $this->abilities = ['import_basic_salary'];

        $file = UploadedFile::fake()->createWithContent('basic-salaries.csv', "username,basic_salary\nky.employee20,900.00\n");
        $this->post('/_test/basic-salary-import', ['file' => $file, 'existing_action' => 'overwrite'])->assertRedirect();

        $salary = EmployeeSalary::where('employee_id', 20)->firstOrFail();
        $this->assertSame('fixed', $salary->basic_salary_type);
        $this->assertEquals(900, $salary->monthly_basic_salary);
        $this->assertEquals(13200, $salary->annual_salary);
        $this->assertEquals(200, $salary->monthly_fixed_allowance);
        $this->assertEquals(900, EmployeeProfile::where('employee_id', 20)->value('current_base_salary'));
    }

    private function importFile(string $url, string $csv, array $data = [])
    {
        // The import pop-ups post with fetch and expect JSON.
        return $this->post($url, $data + ['file' => UploadedFile::fake()->createWithContent('salaries.csv', $csv)], ['Accept' => 'application/json']);
    }

    public function test_basic_salary_import_repairs_old_records_and_creates_missing_ones(): void
    {
        $this->setupSalaryDirectory();
        $this->abilities = ['import_basic_salary'];
        // Old records kept the whole salary in the allowance and nothing in the total.
        EmployeeSalary::where('employee_id', 20)->update(['payroll_type' => 'monthly', 'payment_type' => 'bank', 'annual_salary' => 0,
            'annual_basic_salary' => 0, 'monthly_basic_salary' => 0, 'basic_salary_type' => 'fixed', 'basic_salary_value' => 0,
            'monthly_fixed_allowance' => 350, 'annual_fixed_allowance' => 0]);
        EmployeeSalary::where('employee_id', 21)->delete();
        User::whereKey(21)->update(['username' => 'ky.employee21', 'branch_id' => 1]);
        $csv = "username,basic_salary\nky.employee20,350\nky.employee21,280\n";
        foreach ([1, 2] as $attempt) {
            $this->importFile('/_test/basic-salary-import', $csv, ['existing_action' => 'overwrite'])->assertOk();
            foreach ([20 => 350, 21 => 280] as $id => $amount) {
                $salary = EmployeeSalary::where('employee_id', $id)->sole();
                $this->assertSame(['annual', 'monthly'], [$salary->payroll_type, $salary->payment_type]);
                $this->assertEquals([$amount * 12, $amount, 0], [$salary->annual_salary, $salary->monthly_basic_salary, $salary->monthly_fixed_allowance]);
            }
        }
        $this->importFile('/_test/basic-salary-import', "username,basic_salary\nky.employee20,\n", ['existing_action' => 'overwrite'])
            ->assertOk()->assertJsonPath('message', 'Basic salary import complete. Updated: 0. Skipped: 1.');
        $this->assertEquals(4200, EmployeeSalary::where('employee_id', 20)->value('annual_salary'));
    }

    public function test_basic_salary_import_reads_currency_text_and_skips_unknown_employees(): void
    {
        $this->setupSalaryDirectory();
        User::whereKey(21)->update(['username' => 'ky.employee21', 'branch_id' => 1]);
        $this->abilities = ['import_basic_salary'];
        app()->setLocale('en');
        $csv = "username,basic_salary\r\nnobody,\$300.00 \r\nky.employee20,\"\$1,250.50 \"\r\nky.employee21, \$ -   \r\n";
        $this->importFile('/_test/basic-salary-import', $csv, ['existing_action' => 'overwrite'])->assertOk()
            ->assertJsonPath('message', 'Basic salary import complete. Updated: 1. Skipped: 1. Skipped 1 rows because the username is inactive or was not found: nobody.');
        $this->assertEquals(1250.5, EmployeeSalary::where('employee_id', 20)->value('monthly_basic_salary'));
        foreach (["nobody,300\n", "nobody,300\nky.employee20,abc\n", "ky.employee20,-5\n", "ky.employee20,\"1,2\"\n"] as $rows) {
            $this->importFile('/_test/basic-salary-import', "username,basic_salary\n".$rows, ['existing_action' => 'overwrite'])->assertUnprocessable();
        }
        $this->assertEquals(1250.5, EmployeeSalary::where('employee_id', 20)->value('monthly_basic_salary'));
    }

    public function test_weekly_basic_salary_import_uses_the_weekly_amount(): void
    {
        $this->setupSalaryDirectory();
        $this->abilities = ['import_basic_salary'];
        EmployeeSalary::where('employee_id', 20)->update(['payment_type' => 'weekly']);
        $this->importFile('/_test/basic-salary-import', "username,basic_salary\nky.employee20,100\n", ['existing_action' => 'overwrite'])->assertOk();
        $salary = EmployeeSalary::where('employee_id', 20)->firstOrFail();
        $this->assertEquals(100, $salary->weekly_basic_salary);
        $this->assertEquals(5200, $salary->annual_basic_salary);
        $this->assertEquals(46.15, $salary->weekly_fixed_allowance);
    }

    public function test_salary_increase_import_matches_a_manual_increase_and_never_applies_twice(): void
    {
        $this->setupSalaryDirectory();
        $this->abilities = ['import_salary_increase'];
        EmployeeSalary::where('employee_id', 20)->update(['basic_salary_type' => 'fixed', 'basic_salary_value' => 800]);
        $csv = "username,increase_amount,effective_at,reason\nky.employee20,30,2026-10-01,Review\n";
        $this->importFile('/_test/salary-increase-import', $csv)->assertOk()->assertJsonPath('message', 'Salary increases imported: 1.');
        $salary = EmployeeSalary::where('employee_id', 20)->firstOrFail();
        $this->assertEquals([800, 230, 12360], [$salary->monthly_basic_salary, $salary->monthly_fixed_allowance, $salary->annual_salary]);
        $revision = SalaryReviseHistory::where('employee_id', 20)->sole();
        $this->assertSame('2026-10-01', $revision->date_from);
        $this->assertEquals(360, $revision->increment_amount);
        $this->importFile('/_test/salary-increase-import', $csv)->assertOk()
            ->assertJsonPath('message', 'Salary increases imported: 0. Skipped because they were already recorded: 1 (ky.employee20).');
        $this->assertEquals(12360, $salary->fresh()->annual_salary);
        // 46296 is 2026-10-01 in an Excel date cell.
        $this->importFile('/_test/salary-increase-import', str_replace('2026-10-01', '46296', $csv))->assertOk()->assertJsonPath('message', fn ($message) => str_contains($message, 'imported: 0'));
        $this->importFile('/_test/salary-increase-import', str_replace('2026-10-01', '2026-10-05', $csv))->assertOk();
        $this->assertEquals(12720, $salary->fresh()->annual_salary);
        foreach (['01-10-26', '1/10/2026', '05.10.2026'] as $date) {
            $this->importFile('/_test/salary-increase-import', str_replace('2026-10-01', $date, $csv))->assertOk()->assertJsonPath('message', fn ($message) => str_contains($message, 'imported: 0'));
        }
        foreach (['31-13-26', '2026-13-01', '2026-10-26', 'soon'] as $date) {
            $this->importFile('/_test/salary-increase-import', str_replace('2026-10-01', $date, $csv))->assertUnprocessable();
        }
        EmployeeSalary::where('employee_id', 20)->update(['annual_salary' => 0]);
        $this->importFile('/_test/salary-increase-import', str_replace('2026-10-01', '2026-10-06', $csv))->assertUnprocessable();
        $this->assertSame(2, SalaryReviseHistory::count());
    }

    public function test_basic_salary_import_can_skip_employees_with_an_existing_basic_salary(): void
    {
        $this->setupSalaryDirectory();
        $this->abilities = ['import_basic_salary'];

        $file = UploadedFile::fake()->createWithContent('basic-salaries.csv', "username,basic_salary\nky.employee20,900.00\n");
        $this->post('/_test/basic-salary-import', ['file' => $file, 'existing_action' => 'skip'])
            ->assertRedirect()->assertSessionHas('success', 'Basic salary import complete. Updated: 0. Skipped: 1.');

        $salary = EmployeeSalary::where('employee_id', 20)->firstOrFail();
        $this->assertEquals(800, $salary->monthly_basic_salary);
        $this->assertSame('percent', $salary->basic_salary_type);
    }

    public function test_full_increase_list_replaces_the_recorded_increases_with_automatic_dates(): void
    {
        app()->setLocale('en');
        $this->setupSalaryDirectory();
        $this->abilities = ['import_salary_increase'];
        EmployeeSalary::where('employee_id', 20)->update(['basic_salary_type' => 'fixed', 'basic_salary_value' => 800, 'annual_salary' => 9600, 'annual_basic_salary' => 9600,
            'monthly_basic_salary' => 800, 'monthly_fixed_allowance' => 0, 'annual_fixed_allowance' => 0]);
        $import = fn ($rows, $type = 'complete') => $this->importFile('/_test/salary-increase-import', "username,increase_amount,effective_at,reason\n".$rows, ['list_type' => $type]);
        if (!Schema::hasTable('employee_payslips')) {
            Schema::create('employee_payslips', function (Blueprint $table) {$table->id(); $table->integer('employee_id'); $table->string('status'); $table->date('salary_from');});
        }
        $pay = fn () => (float) EmployeeSalary::where('employee_id', 20)->value('monthly_fixed_allowance');
        $first = "nobody,\$30 ,,\nky.employee20,\$50 ,,\nky.employee20,\$50 ,,\nky.employee20,\$30 ,,Review\n";
        $import($first)->assertOk()->assertJsonPath('message', fn ($message) => str_contains($message, 'imported: 3.') && str_contains($message, 'nobody'));
        $this->assertSame(130.0, $pay());
        // Last month is not paid yet, so the increases count in that payroll. Once it is paid they start this month.
        $this->assertSame(['2026-09-01'], SalaryReviseHistory::distinct()->pluck('date_from')->all());
        SalaryReviseHistory::query()->update(['date_from' => '2026-10-20', 'effective_at' => '2026-10-20 00:00:00']);
        \Illuminate\Support\Facades\DB::table('employee_payslips')->insert(['employee_id' => 20, 'status' => 'paid', 'salary_from' => '2026-09-01']);
        $import($first)->assertOk();
        $this->assertSame(['2026-10-01'], SalaryReviseHistory::distinct()->pluck('date_from')->all());
        // The same list again replaces the records without raising the salary twice, and keeps known dates.
        SalaryReviseHistory::where('increment_amount', 360)->update(['date_from' => '2026-09-01', 'effective_at' => null]);
        $import($first)->assertOk()->assertJsonPath('message', fn ($message) => str_contains($message, 'imported: 3.') && str_contains($message, 'Old increases deleted: 3.'));
        $this->assertSame(130.0, $pay());
        $this->assertSame(3, SalaryReviseHistory::withTrashed()->count());
        // Dates of the first list are unknown. A row added to that list later is an increase of this payroll month.
        $flags = fn () => SalaryReviseHistory::orderBy('id')->get()->map(fn ($row) => [(int) $row->increment_amount, $row->date_automatic])->sort()->values()->all();
        $this->assertSame([[360, true], [600, true], [600, true]], $flags());
        $import($first."ky.employee20,\$10,,\n")->assertOk();
        $this->assertSame([[120, false], [360, true], [600, true], [600, true]], $flags());
        $import($first."ky.employee20,\$10,,\n")->assertOk();
        $this->assertSame([120, false], $flags()[0]);
        $import($first)->assertOk();
        $import($first)->assertOk();
        $this->assertSame('2026-09-01', SalaryReviseHistory::where('increment_amount', 360)->value('date_from'));
        $this->assertSame(3, \App\Models\EmployeeSalaryHistory::where('employee_id', 20)->count());
        $this->assertCount(3, \App\Models\EmployeeProfileAuditLog::where('action', 'increases_replaced')->latest('id')->first()->old_values['increases']);
        // A shorter list lowers the salary to basic + that list.
        $import("ky.employee20,20,,\n")->assertOk();
        $this->assertSame(20.0, $pay());
        $this->assertEquals([800, 9840], [EmployeeSalary::where('employee_id', 20)->value('monthly_basic_salary'), EmployeeSalary::where('employee_id', 20)->value('annual_salary')]);
        // Nothing is deleted when the rows cannot be used or the file is rejected.
        $import("ky.employee20,50,,\nky.employee20,(\$20),,\n")->assertOk()->assertJsonPath('message', fn ($message) => str_contains($message, 'contains a reduction'));
        $import("ky.employee20,50,2026-13-01,\n")->assertUnprocessable();
        $import("ky.employee20,,,\n")->assertOk();
        $import($first, 'new')->assertUnprocessable();
        $this->assertSame(20.0, $pay());
        $import("ky.employee20,\$30,,\n", 'new')->assertOk();
        $this->assertSame(50.0, $pay());
    }

    public function test_salary_increase_import_uses_the_recorded_date_when_no_start_date_is_given(): void
    {
        $this->setupSalaryDirectory();
        $this->abilities = ['import_salary_increase'];
        config(['app.timezone' => 'Asia/Phnom_Penh']);

        $file = UploadedFile::fake()->createWithContent('salary-increases.csv', "username,increase_amount,recorded_at,reason\nky.employee20,100.00,2026-10-25T08:20:45+07:00,Annual review\n");
        $this->post('/_test/salary-increase-import', ['file' => $file])->assertRedirect();

        $salary = EmployeeSalary::where('employee_id', 20)->firstOrFail();
        $this->assertEquals(880, $salary->monthly_basic_salary);
        $this->assertEquals(13200, $salary->annual_salary);
        $revision = SalaryReviseHistory::where('employee_id', 20)->firstOrFail();
        $this->assertSame('2026-10-25 08:20:45', $revision->effective_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-10-25 08:20:45', $revision->recorded_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-10-25', $revision->date_from);
    }

    public function test_salary_data_exports_include_basic_and_exact_increase_timestamps(): void
    {
        $this->setupSalaryDirectory();
        $this->abilities = ['export_basic_salary', 'export_salary_increase'];
        $revision = $this->revisionRecord();
        $revision->fill(['effective_at' => '2026-10-25 08:15:30', 'recorded_at' => '2026-10-25 08:20:45'])->save();
        \Maatwebsite\Excel\Facades\Excel::fake();

        $this->get('/_test/basic-salary-export?format=csv')->assertOk();
        \Maatwebsite\Excel\Facades\Excel::assertDownloaded('employee-basic-salaries-20261025.csv', function ($export) {
            $this->assertSame(['username', 'basic_salary'], $export->headings());
            $this->assertSame(['ky.employee20', '800'], array_map('strval', $export->array()[0]));
            return true;
        });

        $this->get('/_test/salary-increase-export?format=csv')->assertOk();
        \Maatwebsite\Excel\Facades\Excel::assertDownloaded('employee-salary-increases-20261025.csv', function ($export) {
            $this->assertSame('effective_at', $export->headings()[8]);
            $this->assertSame('recorded_at', $export->headings()[9]);
            $this->assertSame('2026-10-25T08:15:30+07:00', $export->array()[0][8]);
            $this->assertSame('2026-10-25T08:20:45+07:00', $export->array()[0][9]);
            return true;
        });
    }

    public function test_recommended_salary_columns_export_the_breakdown_for_the_selected_payment_cycle(): void
    {
        $this->setupSalaryDirectory();
        $this->getJson('/_test/salary-directory?export=json&employee_id=20')
            ->assertOk()->assertJsonCount(7, 'headings')
            ->assertJsonPath('rows.0', ['Employee', '—', '1000.00', '800.00', '200.00', __('index.monthly'), __('index.salary_setup_ready')]);
        EmployeeSalary::where('employee_id', 20)->update([
            'payment_type' => 'weekly', 'annual_salary' => 10400,
            'weekly_basic_salary' => 160, 'weekly_fixed_allowance' => 40,
        ]);
        $this->getJson('/_test/salary-directory?export=json&employee_id=20')
            ->assertOk()->assertJsonPath('rows.0', ['Employee', '—', '200.00', '160.00', '40.00', __('index.weekly'), __('index.salary_setup_ready')]);
    }

    public function test_salary_export_requires_export_permission_and_ignores_foreign_branch_override(): void
    {
        $this->setupSalaryDirectory();
        $this->abilities = ['view_salary_list'];
        $this->getJson('/_test/salary-directory?export=json')->assertForbidden();
        $this->abilities[] = 'export_salary';
        $response = $this->getJson('/_test/salary-directory?export=json&branch_id=2&per_page=10&page=2&columns[]=employee&columns[]=salary');
        $response->assertOk()->assertJsonCount(31, 'rows')->assertJsonCount(2, 'headings');
        $this->assertSame(['Employee', '1000.00'], $response->json('rows.0'));
        $this->assertNotContains('Other employee', array_column($response->json('rows'), 0));
        $this->getJson('/_test/salary-directory?export=json&q=employee@ky.test')->assertOk()->assertJsonCount(1, 'rows');
        $this->getJson('/_test/salary-directory?export=json&columns[]=password')->assertUnprocessable();
    }

    public function test_salary_import_export_options_have_independent_role_permissions(): void
    {
        $keys = array_column(\App\Helpers\RolePermissionHelper::permissionArray(), 'permission_key');
        foreach (['import_basic_salary', 'export_basic_salary', 'import_salary_increase', 'export_salary_increase'] as $key) {
            $this->assertContains($key, $keys);
        }
    }

    public function test_salary_import_export_permissions_are_added_for_role_configuration(): void
    {
        Schema::create('permissions', function (Blueprint $table) {
            $table->id(); $table->string('permission_key')->unique(); $table->string('name')->unique();
            $table->integer('permission_groups_id')->nullable();
        });
        Schema::create('permission_roles', function (Blueprint $table) {
            $table->integer('permission_id'); $table->integer('role_id');
        });
        DB::table('permissions')->insert(['permission_key' => 'view_salary_list', 'name' => 'View Salary', 'permission_groups_id' => 33]);

        $migration = require database_path('migrations/2026_12_03_000001_add_employee_salary_import_export_permissions.php');
        $migration->up();
        $migration->up();

        $this->assertSame(5, DB::table('permissions')->count());
        $this->assertSame(0, DB::table('permission_roles')->count());
        $this->assertSame(33, DB::table('permissions')->where('permission_key', 'import_basic_salary')->value('permission_groups_id'));
        $migration->down();
        $this->assertSame(1, DB::table('permissions')->count());
    }

    public function test_salary_csv_and_excel_export_selected_columns_and_escape_csv_formulas(): void
    {
        $this->setupSalaryDirectory();
        DB::table('users')->where('id', 20)->update(['name' => '=FORMULA']);
        \Maatwebsite\Excel\Facades\Excel::fake();
        $this->get('/_test/salary-directory?export=csv&employee_id=20&columns[]=employee')->assertOk();
        \Maatwebsite\Excel\Facades\Excel::assertDownloaded('employee-salaries-20261025.csv', function ($export) {
            $this->assertSame([["'=FORMULA"]], $export->array());
            return true;
        });
        $this->get('/_test/salary-directory?export=excel&employee_id=20&columns[]=employee')->assertOk();
        \Maatwebsite\Excel\Facades\Excel::assertDownloaded('employee-salaries-20261025.xlsx', fn ($export) => $export->array() === [['=FORMULA']]);
        $this->get('/_test/salary-directory?export=pdf&employee_id=20&orientation=portrait&columns[]=employee')
            ->assertOk()->assertSee('A4 portrait', false)->assertDontSee('Salary Group');
    }

    public function test_salary_list_modal_saves_return_to_the_list_without_profile_permissions(): void
    {
        $this->setupSalaryDirectory();
        $this->abilities = ['view_salary_list', 'edit_salary', 'salary_increment'];
        $destination = route('admin.employee-salaries.index', ['employee_modal' => '1', 'salary_modal' => '1']);
        $this->put('/_test/salary-edit/20', [
            'payroll_type' => 'annual', 'payment_type' => 'monthly', 'annual_salary' => 12000,
            'basic_salary_type' => 'percent', 'basic_salary_value' => 80,
            'employee_modal' => '1', 'salary_modal' => '1',
        ])->assertRedirect($destination)->assertSessionHas('success');
        $result = app(EmployeeSalaryController::class)->index(Request::create('/_test/salary-directory', 'GET', ['salary_modal' => '1']));
        $this->assertSame('admin.payroll.employeeSalary.partials.modal-saved', $result->name());
        $this->post('/_test/salary-increase', $this->increase(['employee_modal' => '1', 'salary_modal' => '1']))
            ->assertRedirect($destination)->assertSessionHasNoErrors();
    }

    public function test_salary_setup_and_edit_save_server_calculated_earnings_and_allowance(): void
    {
        $this->setupSalaryGroup(); $this->abilities = ['add_salary', 'edit_salary'];
        $data = ['payroll_type' => 'annual', 'payment_type' => 'monthly', 'annual_salary' => 12000,
            'basic_salary_type' => 'percent', 'basic_salary_value' => 80, 'annual_fixed_allowance' => 99999];
        $this->post('/_test/salary-setup/20', $data)->assertRedirect()->assertSessionHasNoErrors();
        $salary = EmployeeSalary::firstOrFail();
        $this->assertEquals(1680, $salary->annual_fixed_allowance);
        $this->assertEquals(140, EmployeeProfile::firstOrFail()->allowances);
        $data['annual_salary'] = 13200;
        $this->put('/_test/salary-edit/20', $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertEquals(1860, $salary->fresh()->annual_fixed_allowance);
        $this->assertEquals(155, EmployeeProfile::firstOrFail()->allowances);
    }

    public function test_setup_rejects_earning_components_exceeding_total_salary(): void
    {
        $this->setupSalaryGroup(); $this->abilities = ['add_salary'];
        $this->post('/_test/salary-setup/20', [
            'payroll_type' => 'annual', 'payment_type' => 'monthly', 'annual_salary' => 12000,
            'basic_salary_type' => 'percent', 'basic_salary_value' => 100,
        ])->assertRedirect()->assertSessionHasErrors('basic_salary_value');
        $this->assertSame(0, EmployeeSalary::count());
    }

    public function test_salary_setup_routes_enforce_roles_and_branch_scope_before_processing(): void
    {
        $routes = [
            ['get', '/_test/salary-setup/20'], ['get', '/_test/salary-edit/20'],
            ['post', '/_test/salary-setup/20'], ['put', '/_test/salary-edit/20'],
            ['delete', '/_test/salary-setup/20'], ['patch', '/_test/salary-cycle/20'],
        ];
        $this->abilities = [];
        foreach ($routes as [$method, $url]) $this->json($method, $url)->assertForbidden();
        $this->abilities = ['add_salary', 'edit_salary', 'delete_salary', 'change_salary_cycle'];
        auth()->user()->branch_id = 1;
        DB::table('users')->where('id', 20)->update(['branch_id' => 2]);
        foreach ($routes as [$method, $url]) $this->json($method, $url)->assertForbidden();
    }

    public function test_setup_uses_annual_basic_salary_before_rounding_monthly_amounts(): void
    {
        $amounts = app(EmployeeSalaryManagementService::class)->setupAmounts([
            'payroll_type' => 'annual', 'payment_type' => 'monthly', 'annual_salary' => 1000,
            'basic_salary_type' => 'percent', 'basic_salary_value' => 80,
        ]);
        $this->assertEquals(800, $amounts['annual_basic_salary']);
        $this->assertEquals(66.67, $amounts['monthly_basic_salary']);
        $this->assertEquals(200, $amounts['annual_fixed_allowance']);
        $this->assertEquals(16.67, $amounts['monthly_fixed_allowance']);
    }

    public function test_hourly_setup_calculates_annual_salary_from_rate_and_hours(): void
    {
        $amounts = app(EmployeeSalaryManagementService::class)->setupAmounts([
            'payroll_type' => 'hourly', 'payment_type' => 'weekly', 'annual_salary' => 1,
            'hour_rate' => 5, 'weekly_hours' => 40, 'basic_salary_type' => 'percent', 'basic_salary_value' => 100,
        ]);
        $this->assertEquals(10400, $amounts['annual_salary']);
        $this->assertEquals(200, $amounts['weekly_basic_salary']);
        $this->assertEquals(0, $amounts['weekly_fixed_allowance']);
    }

    public function test_setup_rejects_hourly_amounts_above_the_supported_limit(): void
    {
        $this->expectException(ValidationException::class);
        app(EmployeeSalaryManagementService::class)->setupAmounts([
            'payroll_type' => 'hourly', 'payment_type' => 'weekly', 'annual_salary' => 1,
            'hour_rate' => 99999999, 'weekly_hours' => 40, 'basic_salary_type' => 'percent', 'basic_salary_value' => 100,
        ]);
    }

    public function test_draft_requests_must_be_submitted_before_approval(): void
    {
        $salary = $this->salary(); $record = $this->requestRecord(['approval_status' => 'draft']);
        $this->patchJson('/_test/salary-status/20/'.$record->id, ['approval_status' => 'approved'])->assertUnprocessable();
        $this->assertSame('draft', $record->fresh()->approval_status);
        $this->patch('/_test/salary-status/20/'.$record->id, ['approval_status' => 'pending'])->assertSessionHasNoErrors();
        $this->patch('/_test/salary-status/20/'.$record->id, ['approval_status' => 'approved'])->assertSessionHasNoErrors();
        $this->assertSame('approved', $record->fresh()->approval_status);
        $this->assertEquals(13200, $salary->fresh()->annual_salary);
    }

    public function test_salary_history_manage_does_not_grant_edit_or_delete(): void
    {
        $record = $this->requestRecord();
        $this->getJson('/_test/salary-history/20/'.$record->id.'/edit')->assertForbidden();
        $this->putJson('/_test/salary-history/20/'.$record->id, ['reason' => 'Changed'])->assertForbidden();
        $this->deleteJson('/_test/salary-history/20/'.$record->id)->assertForbidden();
        $this->assertSame('Performance review', $record->fresh()->reason);
    }

    public function test_history_edit_recalculates_pending_amounts_without_approving_or_changing_payroll(): void
    {
        $salary = $this->salary(); $record = $this->requestRecord();
        $this->abilities = ['employee.salary.history.edit'];
        $this->put('/_test/salary-history/20/'.$record->id, [
            'effective_date' => '2026-10-26', 'old_base_salary' => 800, 'new_base_salary' => 1000,
            'allowance_before' => 200, 'allowance_after' => 250, 'reason' => 'Corrected request', 'note' => 'Updated',
            'increase_amount' => 999, 'increase_percentage' => 999, 'approval_status' => 'approved',
            'employee_modal' => '1',
        ])->assertRedirect(route('admin.employees.profile.show', ['employee' => 20, 'tab' => 'salary', 'employee_modal' => '1']))
            ->assertSessionHasNoErrors();
        $this->assertEquals(200, $record->fresh()->increase_amount);
        $this->assertEquals(25, $record->fresh()->increase_percentage);
        $this->assertSame('pending', $record->fresh()->approval_status);
        $this->assertEquals(12000, $salary->fresh()->annual_salary);
        $this->assertSame('update', EmployeeProfileAuditLog::firstOrFail()->action);
        $this->deleteJson('/_test/salary-history/20/'.$record->id)->assertForbidden();
    }

    public function test_history_edit_validates_amounts_and_locks_finalized_values(): void
    {
        $record = $this->requestRecord(); $this->abilities = ['employee.salary.history.edit'];
        $this->put('/_test/salary-history/20/'.$record->id, [
            'effective_date' => 'invalid', 'old_base_salary' => 800, 'new_base_salary' => 700,
        ])->assertRedirect()->assertSessionHasErrors(['effective_date', 'new_base_salary']);
        $record->update(['approval_status' => 'approved']);
        $this->put('/_test/salary-history/20/'.$record->id, ['new_base_salary' => 2000])
            ->assertRedirect()->assertSessionHasErrors('new_base_salary');
        session()->forget('errors');
        $this->put('/_test/salary-history/20/'.$record->id, ['reason' => 'Corrected reason', 'note' => 'Reviewed'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Corrected reason', $record->fresh()->reason);
        $this->assertEquals(900, $record->fresh()->new_base_salary);
    }

    public function test_history_delete_requires_its_own_permission_and_keeps_audit_and_payroll(): void
    {
        $salary = $this->salary(); $record = $this->requestRecord(['approval_status' => 'approved']);
        $this->abilities = ['employee.salary.history.delete'];
        $this->putJson('/_test/salary-history/20/'.$record->id, ['reason' => 'Change'])->assertForbidden();
        $this->delete('/_test/salary-history/20/'.$record->id, ['employee_modal' => '1'])
            ->assertRedirect(route('admin.employees.profile.show', ['employee' => 20, 'tab' => 'salary', 'employee_modal' => '1']));
        $this->assertNull($record->fresh());
        $this->assertEquals(12000, $salary->fresh()->annual_salary);
        $audit = EmployeeProfileAuditLog::firstOrFail();
        $this->assertSame('delete', $audit->action);
        $this->assertEquals(900, $audit->old_values['new_base_salary']);
    }

    public function test_history_update_and_delete_enforce_employee_and_branch_scope(): void
    {
        $record = $this->requestRecord();
        $this->abilities = ['employee.salary.history.edit', 'employee.salary.history.delete'];
        $this->getJson('/_test/salary-history/21/'.$record->id.'/edit')->assertNotFound();
        $this->putJson('/_test/salary-history/21/'.$record->id)->assertNotFound();
        $this->deleteJson('/_test/salary-history/21/'.$record->id)->assertNotFound();
        auth()->user()->branch_id = 1;
        DB::table('users')->where('id', 20)->update(['branch_id' => 2]);
        $this->getJson('/_test/salary-history/20/'.$record->id.'/edit')->assertForbidden();
        $this->putJson('/_test/salary-history/20/'.$record->id)->assertForbidden();
        $this->deleteJson('/_test/salary-history/20/'.$record->id)->assertForbidden();
        $this->assertNotNull($record->fresh());
    }

    public function test_history_permissions_are_registered_for_roles_without_automatic_assignment(): void
    {
        Schema::create('permissions', function (Blueprint $table) {
            $table->id(); $table->string('permission_key')->unique();
            $table->string('name'); $table->integer('permission_groups_id');
        });
        Schema::create('permission_roles', function (Blueprint $table) {
            $table->integer('permission_id'); $table->integer('role_id');
        });
        DB::table('permissions')->insert([
            'permission_key' => 'employee.salary.history.manage', 'name' => 'Manage', 'permission_groups_id' => 5,
        ]);
        $migration = require database_path('migrations/2026_10_26_000001_add_salary_history_edit_delete_permissions.php');
        $migration->up(); $migration->up();
        $this->assertSame(3, DB::table('permissions')->count());
        $this->assertSame(0, DB::table('permission_roles')->count());
        $keys = array_column(\App\Helpers\RolePermissionHelper::permissionArray(), 'permission_key');
        foreach (['edit', 'delete'] as $action) {
            $this->assertContains('employee.salary.history.'.$action, $keys);
        }
        $migration->down();
        $this->assertSame(1, DB::table('permissions')->count());
    }

    public function test_modal_payroll_increase_returns_to_embedded_employee_salary(): void
    {
        $this->salary();
        $this->post('/_test/salary-increase', $this->increase(['employee_modal' => '1']))
            ->assertRedirect(route('admin.employees.profile.show', [
                'employee' => 20, 'tab' => 'salary', 'employee_modal' => '1',
            ]))->assertSessionHas('success');
        $this->assertEquals(13200, EmployeeSalary::where('employee_id', 20)->first()->annual_salary);
    }

    public function test_modal_salary_approval_returns_to_embedded_employee_salary(): void
    {
        $this->salary();
        $record = $this->requestRecord();
        $this->patch('/_test/salary-status/20/'.$record->id, [
            'approval_status' => 'approved', 'employee_modal' => '1',
        ])->assertRedirect(route('admin.employees.profile.show', [
            'employee' => 20, 'tab' => 'salary', 'employee_modal' => '1',
        ]))->assertSessionHas('success');
        $this->assertSame('approved', $record->fresh()->approval_status);
    }

    public function test_monthly_increase_updates_payroll_profile_and_both_histories_using_server_calculations(): void
    {
        $salary = $this->salary();
        $this->post('/_test/salary-increase', $this->increase(['revised_salary' => 999999]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertEquals(13200, $salary->fresh()->annual_salary);
        $this->assertEquals(880, $salary->fresh()->monthly_basic_salary);
        $this->assertEquals(220, EmployeeProfile::firstOrFail()->allowances);
        $this->assertEquals(880, EmployeeProfile::firstOrFail()->current_base_salary);
        $this->assertEquals(1200, SalaryReviseHistory::firstOrFail()->increment_amount);
        $this->assertEquals(80, EmployeeSalaryHistory::firstOrFail()->increase_amount);
        $this->assertSame('approved', EmployeeSalaryHistory::firstOrFail()->approval_status);
        $this->assertEquals(1, EmployeeSalaryHistory::firstOrFail()->approved_by);
        $this->assertSame(2, EmployeeProfileAuditLog::count());
    }

    public function test_percentage_increase_preserves_fixed_basic_and_updates_allowance(): void
    {
        $salary = $this->salary(['basic_salary_type' => 'fixed', 'basic_salary_value' => 800]);
        app(EmployeeSalaryManagementService::class)->revise($this->increase(['increase_type' => 'percent', 'increment_percent' => 10]));
        $this->assertEquals(13200, $salary->fresh()->annual_salary);
        $this->assertEquals(800, $salary->fresh()->monthly_basic_salary);
        $this->assertEquals(300, EmployeeProfile::firstOrFail()->allowances);
    }

    public function test_weekly_hourly_increase_updates_weekly_monthly_and_hour_rate(): void
    {
        $salary = $this->salary(['payroll_type' => 'hourly', 'payment_type' => 'weekly', 'annual_salary' => 10400,
            'basic_salary_value' => 100, 'annual_basic_salary' => 10400, 'weekly_basic_salary' => 200,
            'weekly_fixed_allowance' => 0, 'hour_rate' => 5, 'weekly_hours' => 40]);
        app(EmployeeSalaryManagementService::class)->revise($this->increase(['current_salary' => 10400, 'increment_amount' => 20]));
        $this->assertEquals(11440, $salary->fresh()->annual_salary);
        $this->assertEquals(220, $salary->fresh()->weekly_basic_salary);
        $this->assertEquals(5.5, $salary->fresh()->hour_rate);
        $this->assertEquals(953.33, $salary->fresh()->monthly_basic_salary);
        $this->assertEquals(220, EmployeeProfile::firstOrFail()->current_base_salary);
    }

    public function test_approval_updates_payroll_and_preserves_original_request(): void
    {
        $salary = $this->salary(); $record = $this->requestRecord();
        $this->patch('/_test/salary-status/20/'.$record->id, ['approval_status' => 'approved'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertEquals(13200, $salary->fresh()->annual_salary);
        $this->assertEquals(900, EmployeeProfile::firstOrFail()->current_base_salary);
        $this->assertSame('approved', $record->fresh()->approval_status);
        $this->assertEquals(12.5, $record->fresh()->increase_percentage);
        $this->assertSame(1, EmployeeSalaryHistory::count());
        $this->assertSame(1, SalaryReviseHistory::count());
        $this->patchJson('/_test/salary-status/20/'.$record->id, ['approval_status' => 'approved'])->assertUnprocessable();
        $this->assertSame(1, SalaryReviseHistory::count());
    }

    public function test_future_and_stale_approvals_leave_payroll_unchanged(): void
    {
        $salary = $this->salary();
        foreach ([['effective_date' => '2026-11-01'], ['old_base_salary' => 700], ['allowance_before' => 100]] as $override) {
            $record = $this->requestRecord($override);
            $this->patchJson('/_test/salary-status/20/'.$record->id, ['approval_status' => 'approved'])->assertUnprocessable();
            $this->assertSame('pending', $record->fresh()->approval_status);
        }
        $this->assertEquals(12000, $salary->fresh()->annual_salary);
        $this->assertSame(0, SalaryReviseHistory::count());
    }

    public function test_cancellation_and_rejection_keep_history_without_changing_salary(): void
    {
        $salary = $this->salary();
        foreach (['cancelled', 'rejected'] as $status) {
            $record = $this->requestRecord();
            $this->patch('/_test/salary-status/20/'.$record->id, ['approval_status' => $status])->assertRedirect();
            $this->assertSame($status, $record->fresh()->approval_status);
        }
        $this->assertEquals(12000, $salary->fresh()->annual_salary);
        $this->assertSame(2, EmployeeProfileAuditLog::count());
    }

    public function test_approval_requires_permission_and_employee_ownership(): void
    {
        $this->salary(); $record = $this->requestRecord();
        $this->patchJson('/_test/salary-status/21/'.$record->id, ['approval_status' => 'approved'])->assertNotFound();
        $this->abilities = ['employee.salary.history.manage'];
        $this->patchJson('/_test/salary-status/20/'.$record->id, ['approval_status' => 'approved'])->assertForbidden();
        $this->postJson('/_test/salary-increase', $this->increase())->assertForbidden();
    }

    public function test_invalid_or_stale_increases_do_not_create_history(): void
    {
        $salary = $this->salary();
        foreach ([['current_salary' => 10000], ['increment_amount' => -10], ['date_from' => '2026-11-01'],
            ['date_from' => 'invalid'], ['increment_amount' => 99999999], ['remark' => '']] as $override) {
            $this->postJson('/_test/salary-increase', $this->increase($override))->assertUnprocessable();
        }
        $this->assertEquals(12000, $salary->fresh()->annual_salary);
        $this->assertSame(0, SalaryReviseHistory::count());
    }

    public function test_audit_failure_rolls_back_salary_profile_and_both_histories(): void
    {
        $salary = $this->salary();
        EmployeeProfileAuditLog::creating(function () {throw new \RuntimeException('Audit unavailable');});
        try {
            app(EmployeeSalaryManagementService::class)->revise($this->increase());
            $this->fail('Expected audit failure');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Audit unavailable', $exception->getMessage());
        } finally {
            EmployeeProfileAuditLog::flushEventListeners();
        }
        $this->assertEquals(12000, $salary->fresh()->annual_salary);
        $this->assertSame(0, EmployeeProfile::count());
        $this->assertSame(0, EmployeeSalaryHistory::count());
        $this->assertSame(0, SalaryReviseHistory::count());
    }

    public function test_multiple_increases_resolve_the_correct_salary_for_past_payroll_periods(): void
    {
        $this->salary();
        $service = app(EmployeeSalaryManagementService::class);
        $service->revise($this->increase(['date_from' => '2026-10-10']));
        $service->revise($this->increase(['date_from' => '2026-10-20', 'current_salary' => 13200]));
        $repository = app(\App\Repositories\SalaryReviseHistoryRepository::class);
        $this->assertEquals(12000, $repository->getSalaryHistoryByEmployee(20, '2026-10-05')->base_salary);
        $this->assertEquals(13200, $repository->getSalaryHistoryByEmployee(20, '2026-10-15')->base_salary);
        $this->assertNull($repository->getSalaryHistoryByEmployee(20, '2026-10-25'));
        $this->postJson('/_test/salary-increase', $this->increase(['date_from' => '2026-10-15', 'current_salary' => 14400]))->assertUnprocessable();
        $this->assertSame(2, SalaryReviseHistory::count());
    }

    public function test_salary_group_earnings_are_kept_separate_from_fixed_allowance(): void
    {
        Schema::create('salary_groups', function (Blueprint $table) {$table->id(); $table->string('name');});
        Schema::create('salary_components', function (Blueprint $table) {
            $table->id(); $table->string('component_type'); $table->string('value_type');
            $table->double('annual_component_value'); $table->boolean('status');
        });
        Schema::create('salary_group_component', function (Blueprint $table) {$table->integer('salary_group_id'); $table->integer('salary_component_id');});
        DB::table('salary_groups')->insert(['id' => 1, 'name' => 'Employee benefits']);
        DB::table('salary_components')->insert(['id' => 1, 'component_type' => 'earning', 'value_type' => 'ctc', 'annual_component_value' => 5, 'status' => true]);
        DB::table('salary_group_component')->insert(['salary_group_id' => 1, 'salary_component_id' => 1]);
        $salary = $this->salary(['salary_group_id' => 1, 'monthly_fixed_allowance' => 150, 'annual_fixed_allowance' => 1800]);
        app(EmployeeSalaryManagementService::class)->revise($this->increase());
        $this->assertEquals(165, $salary->fresh()->monthly_fixed_allowance);
        $this->assertEquals(165, EmployeeProfile::firstOrFail()->allowances);
        $this->assertEquals(880, $salary->fresh()->monthly_basic_salary);
    }

    public function test_zero_salary_can_receive_an_amount_increase_without_division_by_zero(): void
    {
        $salary = $this->salary(['annual_salary' => 0, 'basic_salary_value' => 100]);
        app(EmployeeSalaryManagementService::class)->revise($this->increase(['current_salary' => 0, 'increment_amount' => 100]));
        $this->assertEquals(1200, $salary->fresh()->annual_salary);
        $this->assertEquals(0, SalaryReviseHistory::firstOrFail()->increment_percent);
    }

    public function test_removing_payroll_preserves_history_and_clears_current_profile_amounts(): void
    {
        $salary = $this->salary();
        $service = app(EmployeeSalaryManagementService::class);
        $service->revise($this->increase());
        $service->remove($salary->fresh());
        $this->assertSame(0, EmployeeSalary::count());
        $this->assertNull(EmployeeProfile::firstOrFail()->current_base_salary);
        $this->assertSame(1, EmployeeSalaryHistory::count());
        $this->assertSame(1, SalaryReviseHistory::count());
        $this->assertSame(1, EmployeeProfileAuditLog::where('action', 'payroll_delete')->count());
    }

    public function test_selected_salaries_can_be_cleared_with_or_without_the_basic_salary(): void
    {
        \Illuminate\Support\Facades\Route::delete('/_test/salary-clear', [EmployeeSalaryController::class, 'clearSalaries']);
        $this->salary(['basic_salary_type' => 'fixed', 'basic_salary_value' => 800]);
        app(EmployeeSalaryManagementService::class)->revise($this->increase());
        $this->abilities = [];
        $this->deleteJson('/_test/salary-clear', ['employee_ids' => '20', 'scope' => 'all'])->assertForbidden();
        $this->abilities = ['delete_salary'];
        $this->deleteJson('/_test/salary-clear', ['employee_ids' => '20;1', 'scope' => 'all'])->assertUnprocessable();

        $this->deleteJson('/_test/salary-clear', ['employee_ids' => '20', 'scope' => 'increases'])->assertOk()
            ->assertJson(['message' => __('index.salary_clear_done_increases', ['count' => 1])]);
        $salary = EmployeeSalary::firstOrFail();
        $this->assertEquals([800, 0, 9600], [$salary->monthly_basic_salary, $salary->monthly_fixed_allowance, $salary->annual_salary]);
        $this->assertSame([0, 0], [SalaryReviseHistory::count(), EmployeeSalaryHistory::count()]);
        $this->assertEquals(800, EmployeeProfile::firstOrFail()->current_base_salary);
        $this->deleteJson('/_test/salary-clear', ['employee_ids' => '20', 'scope' => 'increases'])->assertOk()
            ->assertJson(['message' => __('index.salary_clear_done_increases', ['count' => 0])]);

        // The whole salary is in the allowance, so it must not be mistaken for an increase.
        $salary->update(['monthly_basic_salary' => 0, 'annual_basic_salary' => 0, 'monthly_fixed_allowance' => 800]);
        $this->deleteJson('/_test/salary-clear', ['employee_ids' => '20', 'scope' => 'increases'])->assertOk();
        $this->assertEquals(800, $salary->fresh()->monthly_fixed_allowance);

        $salary->update(['monthly_basic_salary' => 800, 'annual_basic_salary' => 9600, 'monthly_fixed_allowance' => 0]);
        app(EmployeeSalaryManagementService::class)->revise($this->increase(['current_salary' => 9600]));
        $this->deleteJson('/_test/salary-clear', ['employee_ids' => '20', 'scope' => 'all'])->assertOk();
        $this->assertSame([0, 0, 0], [EmployeeSalary::count(), SalaryReviseHistory::count(), EmployeeSalaryHistory::count()]);
        $this->assertNull(EmployeeProfile::firstOrFail()->current_base_salary);
        $this->assertSame(2, EmployeeProfileAuditLog::where('action', 'increases_replaced')->count());
    }

    public function test_profile_request_is_pending_and_does_not_accept_spoofed_approvers_or_totals(): void
    {
        $salary = $this->salary();
        $this->post('/_test/profile-salary', [
            'effective_date' => '2026-11-01', 'old_base_salary' => 800, 'new_base_salary' => 900,
            'increase_amount' => 9999, 'increase_percentage' => 9999, 'approved_by' => 21,
            'approval_status' => 'pending', 'reason' => 'Monthly review',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $record = EmployeeSalaryHistory::firstOrFail();
        $this->assertEquals(100, $record->increase_amount);
        $this->assertEquals(12.5, $record->increase_percentage);
        $this->assertNull($record->approved_by);
        $this->assertEquals(12000, $salary->fresh()->annual_salary);
        $this->assertSame(0, SalaryReviseHistory::count());
    }

    public function test_profile_request_cannot_apply_salary_without_increment_permission(): void
    {
        $salary = $this->salary(); $this->abilities = ['employee.salary.history.manage'];
        $this->postJson('/_test/profile-salary', [
            'effective_date' => '2026-10-25', 'old_base_salary' => 800, 'new_base_salary' => 900,
            'approval_status' => 'approved',
        ])->assertForbidden();
        $this->assertSame(0, EmployeeSalaryHistory::count());
        $this->assertEquals(12000, $salary->fresh()->annual_salary);
    }

    public function test_salary_increases_cannot_cross_the_managers_branch(): void
    {
        $salary = $this->salary(); $record = $this->requestRecord();
        auth()->user()->branch_id = 1;
        DB::table('users')->where('id', 20)->update(['branch_id' => 2]);
        $this->postJson('/_test/salary-increase', $this->increase())->assertForbidden();
        $this->patchJson('/_test/salary-status/20/'.$record->id, ['approval_status' => 'approved'])->assertForbidden();
        $this->assertEquals(12000, $salary->fresh()->annual_salary);
    }

    public function test_system_administrator_history_keeps_the_name_without_using_an_employee_id(): void
    {
        $this->salary();
        auth()->logout();
        $admin = (new \App\Models\Admin)->forceFill(['id' => 99, 'name' => 'System administrator']);
        $this->actingAs($admin, 'admin');
        app(EmployeeSalaryManagementService::class)->revise($this->increase());
        $revision = SalaryReviseHistory::firstOrFail();
        $this->assertNull($revision->created_by);
        $this->assertSame('System administrator', $revision->created_by_name);
        $record = EmployeeSalaryHistory::firstOrFail();
        $this->assertNull($record->approved_by);
        $this->assertSame('System administrator', $record->approved_by_name);
        $this->assertNull(EmployeeProfileAuditLog::firstOrFail()->performed_by);
    }

    public function test_actor_snapshot_migration_preserves_existing_history(): void
    {
        DB::table('salary_revise_histories')->insert(['employee_id' => 20, 'created_by' => 1, 'base_salary' => 12000]);
        Schema::table('salary_revise_histories', fn (Blueprint $table) => $table->dropColumn('created_by_name'));
        Schema::table('employee_salary_history', fn (Blueprint $table) => $table->dropColumn(['requested_by_name', 'approved_by_name']));
        $migration = require database_path('migrations/2026_10_25_000007_add_salary_history_actor_snapshots.php');
        $migration->up();
        $this->assertTrue(Schema::hasColumn('salary_revise_histories', 'created_by_name'));
        $this->assertTrue(Schema::hasColumn('employee_salary_history', 'approved_by_name'));
        $this->assertEquals(12000, DB::table('salary_revise_histories')->value('base_salary'));
        DB::table('salary_revise_histories')->insert(['employee_id' => 20, 'created_by' => null, 'created_by_name' => 'Administrator']);
        $this->assertSame(2, DB::table('salary_revise_histories')->count());
        $migration->down();
        $this->assertSame(2, DB::table('salary_revise_histories')->count());
    }
}
