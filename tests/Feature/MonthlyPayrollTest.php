<?php

namespace Tests\Feature;

use App\Http\Controllers\Web\MonthlyPayrollController;
use App\Models\EmployeePayslip;
use App\Models\User;
use App\Services\Payroll\MonthlyPayrollReportService;
use App\Services\Payroll\MonthlyPayrollRecordService;
use App\Services\Payroll\GeneratePayrollService;
use App\Services\Payroll\MonthlyPayrollLoanService;
use App\Models\MonthlyPayrollRecord;
use App\Models\Branch;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

class MonthlyPayrollTest extends TestCase
{
    private array $abilities = ['view_monthly_payroll', 'export_monthly_payroll'];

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
            $table->id(); $table->string('name'); $table->string('username')->nullable(); $table->string('employee_code')->nullable();
            $table->string('avatar')->nullable(); $table->integer('branch_id')->nullable(); $table->integer('department_id')->nullable();
            $table->date('joining_date')->nullable(); $table->boolean('is_active')->default(1); $table->string('status')->default('verified'); $table->integer('office_time_id')->nullable(); $table->softDeletes();
        });
        Schema::create('branches', function (Blueprint $table) {$table->id(); $table->string('name');});
        Schema::create('departments', function (Blueprint $table) {$table->id(); $table->string('dept_name'); $table->integer('branch_id');});
        Schema::create('employee_payslips', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('employee_id');
            foreach ((new EmployeePayslip)->getFillable() as $field) if ($field !== 'employee_id') $table->string($field)->nullable();
        });
        Schema::create('salary_components', function (Blueprint $table) {$table->id(); $table->string('name'); $table->string('component_type');});
        foreach (['employee_payslip_details', 'employee_payslip_additional_details'] as $name) {
            Schema::create($name, function (Blueprint $table) {$table->id(); $table->integer('employee_payslip_id'); $table->integer('salary_component_id'); $table->decimal('amount', 15, 2);});
        }
        Schema::create('sell_out_reports', function (Blueprint $table) {
            $table->id(); $table->integer('user_id'); $table->string('service_type')->nullable(); $table->decimal('commission',15,2); $table->timestamps();
        });
        Schema::create('employee_salaries', function (Blueprint $table) {
            $table->id(); $table->integer('employee_id'); $table->decimal('monthly_basic_salary', 15, 2)->default(0); $table->decimal('monthly_fixed_allowance', 15, 2)->default(0);
        });
        Schema::create('salary_revise_histories', function (Blueprint $table) {
            $table->id(); $table->integer('employee_id'); $table->date('date_from');
            $table->decimal('base_monthly_salary', 15, 2)->default(0); $table->decimal('base_monthly_allowance', 15, 2)->default(0);
        });
        Schema::create('attendances', function (Blueprint $table) {
            $table->id(); $table->integer('user_id'); $table->date('attendance_date'); $table->integer('attendance_status')->default(1);
            foreach (['check_in_at', 'check_out_at', 'night_checkin', 'night_checkout'] as $field) $table->string($field)->nullable();
            $table->integer('office_time_id')->nullable();
        });
        Schema::create('office_times', function (Blueprint $table) {$table->id(); $table->string('opening_time'); $table->string('closing_time');});
        Schema::create('advance_salaries', function (Blueprint $table) {
            $table->id(); $table->integer('employee_id'); $table->decimal('requested_amount', 15, 2)->nullable();
            $table->decimal('released_amount', 15, 2)->nullable(); $table->string('status');
            $table->dateTime('amount_granted_date')->nullable(); $table->boolean('is_settled')->default(false);
        });
        (require database_path('migrations/2026_10_30_000001_create_monthly_payroll_records_table.php'))->up();
        DB::table('branches')->insert([['id'=>1,'name'=>'HQ'],['id'=>2,'name'=>'Other branch']]);
        DB::table('departments')->insert(['id'=>1,'dept_name'=>'Sales','branch_id'=>1]);
        DB::table('users')->insert([
            ['id'=>1,'name'=>'Manager','username'=>'manager','employee_code'=>'M1','branch_id'=>1,'department_id'=>1],
            ['id'=>20,'name'=>'Employee','username'=>'ky20','employee_code'=>'KY0020','branch_id'=>1,'department_id'=>1],
            ['id'=>21,'name'=>'Other employee','username'=>'other21','employee_code'=>'KY0021','branch_id'=>2,'department_id'=>1],
        ]);
        $this->actingAs(User::findOrFail(1));
        Gate::before(fn ($user, $ability) => in_array($ability, $this->abilities, true));
        $this->payslip(20, ['gross_salary'=>400,'net_salary'=>390,'bonus'=>10,'absent_deduction'=>20,'present_days'=>22]);
        $this->payslip(21, ['gross_salary'=>9999,'net_salary'=>9999]);
        $this->payslip(20, ['salary_from'=>'2026-09-01','salary_to'=>'2026-09-30','net_salary'=>777]);
        $this->payslip(20, ['salary_cycle'=>'weekly','net_salary'=>888]);
        for ($id=100; $id<112; $id++) {
            DB::table('users')->insert(['id'=>$id,'name'=>'Staff '.$id,'username'=>'staff'.$id,'branch_id'=>1,'department_id'=>1]);
            $this->payslip($id, ['gross_salary'=>100,'net_salary'=>100,'status'=>'paid']);
        }
        DB::table('sell_out_reports')->insert([
            ['user_id'=>20,'service_type'=>'Sell','commission'=>3.5,'created_at'=>'2026-10-10 12:00:00'],
            ['user_id'=>20,'service_type'=>'Iron','commission'=>0.2,'created_at'=>'2026-10-11 12:00:00'],
            ['user_id'=>20,'service_type'=>'Sell','commission'=>500,'created_at'=>'2026-09-10 12:00:00'],
            ['user_id'=>21,'service_type'=>'Sell','commission'=>900,'created_at'=>'2026-10-10 12:00:00'],
        ]);
        Route::get('/_test/monthly-payroll', [MonthlyPayrollController::class,'index']);
        Route::post('/_test/monthly-payroll/import', [MonthlyPayrollController::class,'importDirect']);
        Route::post('/_test/monthly-payroll/generate', [MonthlyPayrollController::class,'generate']);
        Route::get('/_test/monthly-payroll/preview/{token}', [MonthlyPayrollController::class,'preview']);
        Route::get('/_test/monthly-payroll/preview/{token}/import-template', [MonthlyPayrollController::class,'importTemplate']);
        Route::post('/_test/monthly-payroll/preview/{token}/import', [MonthlyPayrollController::class,'importPreview']);
        Route::post('/_test/monthly-payroll/preview/{token}/save', [MonthlyPayrollController::class,'savePreview']);
        Route::post('/_test/monthly-payroll/records/{recordId}/regenerate', [MonthlyPayrollController::class,'regenerate']);
        Route::post('/_test/monthly-payroll/{payslipId}/incentive', [MonthlyPayrollController::class,'updateIncentive']);
    }

    public function test_monthly_incentive_updates_only_bonus_and_net_for_selected_employee_month(): void
    {
        $this->abilities[] = 'edit_payroll';
        $payslip = EmployeePayslip::where('employee_id', 20)->where('salary_cycle', 'monthly')->where('salary_from', '2026-10-01')->firstOrFail();
        $url = '/_test/monthly-payroll/'.$payslip->id.'/incentive';
        $payload = ['bonus' => 35.25, 'expected_bonus' => 10, 'expected_net' => 390];
        $this->get('/_test/monthly-payroll?month=2026-10&q=ky20', ['X-Monthly-Payroll-Fragment' => '1'])
            ->assertOk()->assertSee('monthly-incentive-editor')->assertSee('ប្រាក់លើកទឹកចិត្តសរុបសម្រាប់ខែនេះ');
        $this->post($url, $payload)->assertRedirect()->assertSessionHasNoErrors();
        $payslip->refresh();
        $this->assertEquals(35.25, $payslip->bonus);
        $this->assertEquals(415.25, $payslip->net_salary);
        $this->assertEquals(400, $payslip->gross_salary);
        $this->assertEquals(20, $payslip->absent_deduction);
        $this->assertEquals(1, $payslip->updated_by);
        $this->assertEquals(777, EmployeePayslip::where('salary_from', '2026-09-01')->value('net_salary'));
        // Resubmitting the old form cannot add the incentive twice.
        $this->postJson($url, $payload)->assertUnprocessable();
        $this->assertEquals(415.25, $payslip->fresh()->net_salary);
        $this->post($url, ['bonus' => 0, 'expected_bonus' => 35.25, 'expected_net' => 415.25])->assertSessionHasNoErrors();
        $this->assertEquals(0, $payslip->fresh()->bonus);
        $this->assertEquals(380, $payslip->fresh()->net_salary);
    }

    public function test_incentive_requires_both_permissions_and_own_branch(): void
    {
        $own = EmployeePayslip::where('employee_id', 20)->firstOrFail();
        $other = EmployeePayslip::where('employee_id', 21)->firstOrFail();
        $data = ['bonus' => 20, 'expected_bonus' => 10, 'expected_net' => 390];
        $this->postJson('/_test/monthly-payroll/'.$own->id.'/incentive', $data)->assertForbidden();
        $this->get('/_test/monthly-payroll?month=2026-10&q=ky20', ['X-Monthly-Payroll-Fragment' => '1'])
            ->assertOk()->assertDontSee('monthly-incentive-editor');
        $this->abilities = ['edit_payroll'];
        $this->postJson('/_test/monthly-payroll/'.$own->id.'/incentive', $data)->assertForbidden();
        $this->abilities[] = 'view_monthly_payroll';
        $this->postJson('/_test/monthly-payroll/'.$other->id.'/incentive', $data)->assertForbidden();
    }

    public function test_incentive_rejects_paid_locked_weekly_and_invalid_amounts(): void
    {
        $this->abilities[] = 'edit_payroll';
        $payslip = EmployeePayslip::where('employee_id', 20)->firstOrFail();
        $url = '/_test/monthly-payroll/'.$payslip->id.'/incentive';
        $data = ['bonus' => 20, 'expected_bonus' => 10, 'expected_net' => 390];
        foreach (['paid', 'locked'] as $status) {
            $payslip->update(['status' => $status]);
            $this->postJson($url, $data)->assertUnprocessable();
        }
        $payslip->update(['status' => 'generated', 'salary_cycle' => 'weekly']);
        $this->postJson($url, $data)->assertUnprocessable();
        $payslip->update(['salary_cycle' => 'monthly']);
        foreach ([-1, 'abc', '1.234', 1000000000] as $invalid) {
            $this->postJson($url, array_replace($data, ['bonus' => $invalid]))->assertUnprocessable();
        }
        $this->assertEquals(390, $payslip->fresh()->net_salary);
    }

    public function test_incentive_cannot_change_a_saved_monthly_record(): void
    {
        $this->abilities[] = 'edit_payroll';
        $this->allowMonthlyGeneration(1);
        $branch = Branch::findOrFail(1);
        $record = app(MonthlyPayrollRecordService::class)->generate('2026-10', $branch, [], '$');
        $rows = $record->rows;
        $payslip = EmployeePayslip::where('employee_id', 20)->where('salary_cycle', 'monthly')->where('salary_from', '2026-10-01')->firstOrFail();
        $this->postJson('/_test/monthly-payroll/'.$payslip->id.'/incentive', ['bonus' => 30, 'expected_bonus' => 10, 'expected_net' => 390])->assertUnprocessable();
        $this->assertEquals(10, $payslip->fresh()->bonus);
        $this->assertSame($rows, $record->fresh()->rows);
    }

    public function test_incentive_change_invalidates_an_earlier_generate_preview(): void
    {
        $this->abilities[] = 'edit_payroll';
        $this->allowMonthlyGeneration(2);
        $token = $this->previewToken();
        $payslip = EmployeePayslip::where('employee_id', 20)->where('salary_cycle', 'monthly')->where('salary_from', '2026-10-01')->firstOrFail();
        $this->post('/_test/monthly-payroll/'.$payslip->id.'/incentive', ['bonus' => 25, 'expected_bonus' => 10, 'expected_net' => 390])->assertSessionHasNoErrors();
        $this->postJson('/_test/monthly-payroll/preview/'.$token.'/save')->assertUnprocessable();
        $this->assertDatabaseCount('monthly_payroll_records', 0);
        $this->assertEquals(405, $payslip->fresh()->net_salary);
    }

    public function test_unpaid_money_column_uses_salary_over_30_without_deducting_twice(): void
    {
        $payslip = EmployeePayslip::where('employee_id', 20)->where('salary_cycle', 'monthly')->where('salary_from', '2026-10-01')->firstOrFail();
        $payslip->update(['gross_salary' => 300, 'net_salary' => 280, 'bonus' => 0,
            'attendance' => 1, 'unpaid_leave' => 2, 'paid_leave' => 5, 'leave_days' => 7, 'absent_deduction' => 20]);
        $service = app(MonthlyPayrollReportService::class);
        $values = $service->rowValues($payslip, [], 1);
        $this->assertEquals(20, $values['pay']);
        $this->assertEquals(20, $values['deduction']);
        $this->assertEquals(280, $values['net_salary']);
        $report = $service->report($this->filters(['q' => 'ky20']));
        $table = $service->exportTable($report);
        $this->assertSame('20.00', $table['rows'][0][16]);
        $this->assertSame('20.00', $table['rows'][0][18]);
        $this->assertSame('280.00', $table['rows'][0][27]);
        $payslip->attendance = 0;
        $this->assertEquals(0, $service->rowValues($payslip, [], 1)['pay']);
        $payslip->attendance = 1;
        $payslip->unpaid_leave = 0;
        $this->assertEquals(0, $service->rowValues($payslip, [], 1)['pay']);
        $payslip->unpaid_leave = 2;
        $payslip->absent_deduction = 5;
        $this->assertEquals(5, $service->rowValues($payslip, [], 1)['pay']);
        $payslip->setAttribute('monthly_saved_values', ['pay' => 7, 'net_salary' => 999]);
        $this->assertSame(7, $service->rowValues($payslip, [], 1)['pay']);
        $this->assertSame(999, $service->rowValues($payslip, [], 1)['net_salary']);
    }

    private function payslip(int $employeeId, array $data = []): void
    {
        DB::table('employee_payslips')->insert(array_merge(['employee_id'=>$employeeId,'salary_cycle'=>'monthly',
            'salary_from'=>'2026-10-01','salary_to'=>'2026-10-31','status'=>'generated','gross_salary'=>0,'net_salary'=>0],$data));
    }
    private function filters(array $overrides = []): array
    {
        return array_merge(['month'=>'2026-10','branch_id'=>null,'department_id'=>null,'q'=>'','status'=>null,'per_page'=>'10','export'=>null],$overrides);
    }

    public function test_month_branch_commissions_and_saved_totals_are_consistent(): void
    {
        $report = app(MonthlyPayrollReportService::class)->report($this->filters(['branch_id'=>2]));
        $this->assertCount(10,$report['payslips']);
        $this->assertSame(13,$report['summary']['records']);
        $this->assertEquals(1590,$report['summary']['net']);
        $this->assertEquals(3.7,$report['summary']['commission']);
        $this->assertEquals(3.5,$report['commissions'][20]['Sell']);
        $this->assertArrayNotHasKey(21,$report['commissions']);
        $this->assertEquals(390,$report['payslips']->first()->net_salary);
    }

    public function test_filters_and_departed_employees_use_saved_payroll_records(): void
    {
        DB::table('users')->where('id',20)->update(['deleted_at'=>now()]);
        $report = app(MonthlyPayrollReportService::class)->report($this->filters(['q'=>'ky20','per_page'=>'all']));
        $this->assertCount(1,$report['payslips']);
        $this->assertEquals(390,$report['summary']['net']);
        $paid = app(MonthlyPayrollReportService::class)->report($this->filters(['status'=>'paid']));
        $this->assertSame(12,$paid['summary']['records']);
    }

    public function test_fragment_renders_the_sheet_without_the_page_layout(): void
    {
        $this->get('/_test/monthly-payroll?month=2026-10&per_page=10', ['X-Monthly-Payroll-Fragment'=>'1','Accept'=>'application/json'])
            ->assertOk()->assertSee('monthlyPayrollResults')->assertSee('monthlyPayrollSummary')->assertSee('KY0020')
            ->assertSee(app(MonthlyPayrollReportService::class)->columns()['iron']['label'])
            ->assertSee('$390.00')->assertDontSee('Other employee')->assertDontSee('<html',false);
    }

    public function test_monthly_payroll_page_renders_filters_and_toolbar(): void
    {
        $root=sys_get_temp_dir().'/monthly-payroll-layout-'.bin2hex(random_bytes(5));
        mkdir($root.'/layouts',0777,true);
        file_put_contents($root.'/layouts/master.blade.php', "@yield('main-content')");
        $this->app['view']->getFinder()->prependLocation($root);
        try {
            $this->get('/_test/monthly-payroll?month=2026-10')->assertOk()->assertSee('monthlyPayrollFilters')
                ->assertSeeInOrder(['id="monthlyPayrollSummary"', 'id="monthlyPayrollFilters"', 'class="monthly-payroll-toolbar"', 'id="monthlyPayrollResults"'], false)
                ->assertSee('KY0020')->assertSee('HQ')->assertDontSee('Other branch')
                ->assertSee(__('index.export_excel'))->assertSee('employeeProfileFormModal');
        } finally {
            unlink($root.'/layouts/master.blade.php'); rmdir($root.'/layouts'); rmdir($root);
        }
    }

    public function test_permissions_and_invalid_filters_are_enforced(): void
    {
        $this->abilities=[];
        $this->getJson('/_test/monthly-payroll')->assertForbidden();
        $this->abilities=['view_monthly_payroll'];
        $this->getJson('/_test/monthly-payroll?export=csv')->assertForbidden();
        $this->getJson('/_test/monthly-payroll?month=bad')->assertUnprocessable();
        $this->getJson('/_test/monthly-payroll?per_page=9999')->assertUnprocessable();
    }

    public function test_exports_cover_all_filtered_records_and_commission_does_not_change_net(): void
    {
        Excel::fake();
        $this->get('/_test/monthly-payroll?month=2026-10&per_page=10&page=2&export=excel')->assertOk();
        Excel::assertDownloaded('monthly-payroll-2026-10.xlsx', function ($export) {
            $this->assertCount(13,$export->array());
            $headings=$export->headings(); $first=$export->array()[0];
            $this->assertSame('390.00',$first[array_search('ប្រាក់ត្រូវបើក',$headings,true)]);
            $this->assertSame('3.50',$first[array_search('លក់',$headings,true)]);
            return true;
        });
        $this->get('/_test/monthly-payroll?month=2026-10&export=pdf')->assertOk()->assertSee('A4 landscape',false)->assertSee('KY0020');
    }

    public function test_print_matches_the_employee_sheet_layout_and_uses_all_filtered_rows(): void
    {
        $response = $this->get('/_test/monthly-payroll?month=2026-10&per_page=10&page=2&export=print&paper=A4&orientation=portrait');
        $response->assertOk()->assertSee('A4 portrait', false)->assertSee('payrollPrintPaper')
            ->assertSee('payrollPrintOrientation')->assertSee('payroll-print-signatures')->assertSee('KY0020')
            ->assertSee('ប្រាក់ខែត្រូវបើក 390.00$')->assertSee('$390.00')->assertDontSee('Other employee');
        $html = $response->getContent();
        $this->assertSame(13, substr_count($html, 'class="payroll-sample-table"'));
        $this->assertSame(13, substr_count($html, '<colgroup>'));
        $this->assertSame(13, substr_count($html, 'width="44" height="57"'));
        $this->assertStringContainsString('Kantumruy+Pro', $html);
        $this->getJson('/_test/monthly-payroll?export=print&paper=invalid')->assertUnprocessable();
    }

    public function test_khmer_print_uses_translated_headers_and_commission_columns(): void
    {
        app()->setLocale('km');
        $this->get('/_test/monthly-payroll?month=2026-10&q=ky20&export=print')->assertOk()
            ->assertSee(__('index.monthly_payroll'))->assertSee('ឈ្មោះខ្មែរ')
            ->assertSee('ប្រាក់ខែត្រូវបើក 390.00$')->assertSee('លក់')->assertSee('អ៊ុង')
            ->assertSee('$390.00')->assertDontSee('index.monthly_payroll');
    }

    private function expectedHeadings(): array
    {
        return ['លរ', 'លេខ', 'រូប', 'ឈ្មោះខ្មែរ', 'ប្រាក់ខែគោល', 'តម្លើង', 'ទីតាំង', 'ធ្វើការ',
            'មកលឿន', 'មកយឺត', 'ចេញមុន', 'ថែមម៉ោង', 'ផ្នែក', 'សម្រាក', 'ពិន័យ', 'សុំច្បាប់',
            'ប្រាក់', 'ខ្ចីលុយ', 'កាត់', 'មិនឈប់', 'លក់', 'អ៊ុង', 'សម្ភារ', 'ជួសជុល', 'ផុស',
            'លើកទឹកចិត្ត', 'ប្រាក់សរុប', 'ប្រាក់ត្រូវបើក'];
    }

    /** The sheet people are paid from: the screen and the printed page share it. */
    private function sheetHeadings(): array
    {
        return ['ល.រ', 'លេខសម្គាល់', 'រូប', 'ឈ្មោះខ្មែរ', 'ចូលធ្វើការបាន', 'ប្រាក់ខែគោល+តម្លើង', 'ធ្វើការ', 'មកលឿន', 'មកយឺត', 'ចេញមុន',
            'ថែមម៉ោង', 'សម្រាក', 'សុំច្បាប់&ប្រាក់', 'ខ្ចីលុយ', 'កាត់', 'មិនឈប់', 'លក់', 'អ៊ុង', 'សម្ភារ', 'លើកទឹកចិត្ត', 'ប្រាក់សរុប',
            '(ប្រាក់ខែ+ដំឡើង+មិនឈប់+លើកទឹកចិត្ត)-(ច្បាប់+ខ្ចី+កាត់)='];
    }

    public function test_pay_sheet_matches_the_requested_layout_and_adds_up(): void
    {
        DB::table('office_times')->insert(['id' => 7, 'opening_time' => '09:00:00', 'closing_time' => '19:00:00']);
        DB::table('users')->where('id', 20)->update(['office_time_id' => 7, 'joining_date' => '2024-02-20']);
        foreach ([['01', '08:58:55', '19:07:58'], ['02', '09:00:36', '19:00:00'], ['03', '09:15:58', '18:59:59'], ['04', '09:15:00', null]] as [$day, $in, $out]) {
            DB::table('attendances')->insert(['user_id' => 20, 'attendance_date' => '2026-10-'.$day, 'check_in_at' => $in, 'check_out_at' => $out]);
        }
        DB::table('attendances')->insert(['user_id' => 20, 'attendance_date' => '2026-10-05', 'check_in_at' => '07:00:00', 'attendance_status' => 0]);
        DB::table('employee_salaries')->insert(['employee_id' => 20, 'monthly_basic_salary' => 250, 'monthly_fixed_allowance' => 150]);
        // 400 + 10 incentive + 12 overtime - 20 leave - 50 loan - 5 penalty + 3 from a source without a column.
        $this->october(20)->update(['attendance' => 1, 'unpaid_leave' => 2, 'leave_days' => 2, 'weekends' => 3, 'holidays' => 0, 'advance_salary' => 50,
            'overtime' => 12, 'ssf_deduction' => 5, 'net_salary' => 350]);
        $service = app(MonthlyPayrollReportService::class);
        $payslip = $service->report($this->filters(['q' => 'ky20']))['payslips']->first();
        $sheet = $service->sheetRow($service->rowValues($payslip, [], 1), $payslip, '$');
        $this->assertSame(array_keys($service->sheetColumns()), array_keys($sheet));
        foreach (['tenure' => '2ឆ្នាំ 8ខែ 6ថ្ងៃ', 'salary' => 'ប្រាក់ខែគោល 400', 'worked' => 'ធ្វើបាន 22 ថ្ងៃ', 'early' => '1 ដង', 'late' => '1 ដង', 'early_out' => '1 ដង',
            'overtime' => 'ស្កែនយឺត 1 ដង', 'rest' => '3', 'leave' => 'ច្បាប់2', 'loan' => 'ខ្ចី50', 'cut' => '$5.00', 'never_off' => '', 'incentive' => '$10.00',
            'net' => '$350.00', 'payable' => 'ប្រាក់ខែត្រូវបើក 350.00$'] as $key => $text) $this->assertSame($text, $sheet[$key]['text'], $key);
        $this->assertSame(['', '$20.00'], [$sheet['salary']['second'], $sheet['leave']['second']]);
        $this->assertSame([3.0, ['ផ្សេងៗ +$3.00']], [$sheet['payable']['other'], $sheet['payable']['notes']]);
    }

    public function test_spreadsheet_keeps_the_28_detail_columns_with_deduction_details(): void
    {
        $service = app(MonthlyPayrollReportService::class);
        $report = $service->report($this->filters(['q' => 'ky20']));
        $table = $service->exportTable($report);
        $this->assertSame($this->expectedHeadings(), $table['headings']);
        $this->assertCount(28, $table['rows'][0]);
        $this->assertCount(28, array_unique($table['headings']));
        foreach (['unpaid_absence', 'late_undertime', 'salary_advance', 'installment', 'warning', 'other'] as $category) {
            $this->assertArrayNotHasKey('deduction_'.$category, $service->columns());
        }
        app()->setLocale('km');
        $this->assertSame($this->expectedHeadings(), array_column($service->columns(), 'label'));
        app()->setLocale('en');
        foreach ([null, 'print'] as $format) {
            $response = $this->get('/_test/monthly-payroll?month=2026-10&q=ky20'.($format ? '&export='.$format : ''), ['X-Monthly-Payroll-Fragment' => '1']);
            $response->assertOk();
            preg_match('/<thead>(.*?)<\/thead>/s', $response->getContent(), $thead);
            preg_match_all('/<th\b[^>]*>(.*?)<\/th>/s', $thead[1], $headers);
            $this->assertSame($this->sheetHeadings(), array_map(fn ($label) => trim(html_entity_decode(strip_tags($label), ENT_QUOTES, 'UTF-8')), $headers[1]));
        }
    }

    public function test_saved_components_fill_custom_columns_without_changing_gross_or_net(): void
    {
        $payslipId = DB::table('employee_payslips')->where('employee_id', 20)->where('salary_cycle', 'monthly')->where('salary_from', '2026-10-01')->value('id');
        foreach (['ប្រាក់ខែគោល' => 250, 'តម្លើង' => 10, 'មកលឿន' => 2, 'មកយឺត' => 3, 'ចេញមុន' => 4,
            'ពិន័យ' => 5, 'ប្រាក់' => 6, 'កាត់' => 7, 'មិនឈប់' => 8, 'ផុស' => 9] as $name => $amount) {
            $componentId = DB::table('salary_components')->insertGetId(['name' => $name, 'component_type' => 'earning']);
            DB::table('employee_payslip_details')->insert(['employee_payslip_id' => $payslipId, 'salary_component_id' => $componentId, 'amount' => $amount]);
        }
        DB::table('employee_payslips')->where('id', $payslipId)->update(['weekends' => 4, 'holidays' => 1, 'leave_days' => 2]);
        $service = app(MonthlyPayrollReportService::class);
        $report = $service->report($this->filters(['q' => 'ky20']));
        $values = $service->rowValues($report['payslips']->first(), $report['commissions'][20], 1);
        foreach (['basic_salary' => 250, 'increase' => 10, 'early' => 2, 'late' => 3, 'early_out' => 4,
            'penalty' => 5, 'deduction' => 20, 'attendance_bonus' => 8, 'post' => 9,
            'rest' => 5, 'leave_days' => 2, 'gross_salary' => 400, 'net_salary' => 390] as $key => $amount) {
            $this->assertEquals($amount, $values[$key], $key);
        }
    }

    public function test_deduction_breakdown_uses_recorded_charges_once_and_not_loan_disbursements(): void
    {
        $payslip = EmployeePayslip::where('employee_id', 20)->where('salary_from', '2026-10-01')->firstOrFail();
        $payslip->update(['absent_deduction' => 20, 'undertime' => 4, 'advance_salary' => 30,
            'tds' => 2, 'ssf_deduction' => 3, 'pf_deduction' => 1]);
        foreach (['Late Arrival' => 6, 'Loan Installment' => 12, 'Warning Penalty' => 8, 'កាត់' => 5] as $name => $amount) {
            $id = DB::table('salary_components')->insertGetId(['name' => $name, 'component_type' => 'deductions']);
            DB::table('employee_payslip_details')->insert(['employee_payslip_id' => $payslip->id, 'salary_component_id' => $id, 'amount' => $amount]);
        }
        // An earning with a similar name must never become a deduction.
        $id = DB::table('salary_components')->insertGetId(['name' => 'Installment Refund', 'component_type' => 'earning']);
        DB::table('employee_payslip_details')->insert(['employee_payslip_id' => $payslip->id, 'salary_component_id' => $id, 'amount' => 99]);
        $payslip->setAttribute('monthly_loan_amount', 90);
        $service = app(MonthlyPayrollReportService::class);
        $values = $service->rowValues($payslip, [], 1);
        $this->assertSame(['unpaid_absence' => 20.0, 'late_undertime' => 10.0, 'salary_advance' => 30.0,
            'installment' => 12.0, 'warning' => 8.0, 'other' => 11.0], $values['deduction_breakdown']);
        $this->assertSame(91.0, $values['deduction']);
        $this->assertSame(90.0, $values['advance_salary']);
        $this->assertSame(390.0, $values['net_salary']);

        $response = $this->get('/_test/monthly-payroll?month=2026-10&q=ky20', ['X-Monthly-Payroll-Fragment' => '1']);
        $response->assertOk()->assertSee('monthly-deduction-details')->assertSee('សងប្រាក់ខែបើកមុន')->assertSee('$91.00');
        $report = $service->report($this->filters(['q' => 'ky20']));
        $table = $service->exportTable($report);
        $this->assertSame('91.00', $table['rows'][0][18]);
        $this->get('/_test/monthly-payroll?month=2026-10&q=ky20&export=print')->assertOk()->assertSee('ខ្ចី30')->assertSee('$61.00');
    }

    public function test_saved_deduction_breakdown_is_frozen_and_legacy_amounts_are_preserved(): void
    {
        $service = app(MonthlyPayrollReportService::class);
        $payslip = new EmployeePayslip;
        $saved = ['deduction' => 25.0, 'deduction_breakdown' => ['installment' => 25.0], 'net_salary' => 375.0];
        $payslip->setAttribute('monthly_saved_values', $saved);
        $payslip->absent_deduction = 999;
        $values = $service->rowValues($payslip, [], 3);
        $this->assertSame(25.0, $values['deduction']);
        $this->assertSame(['installment' => 25.0], $values['deduction_breakdown']);
        $this->assertSame(375.0, $values['net_salary']);
        $this->assertSame(3, $values['number']);
        $payslip->setAttribute('monthly_saved_values', ['deduction' => 7.0]);
        $values = $service->rowValues($payslip, [], 1);
        $this->assertSame(7.0, $values['deduction']);
        $this->assertNull($values['deduction_breakdown']);
    }

    public function test_commission_aliases_use_the_fixed_columns_and_do_not_change_saved_pay(): void
    {
        DB::table('sell_out_reports')->insert([
            ['user_id' => 20, 'service_type' => 'លក់', 'commission' => .5, 'created_at' => '2026-10-15 12:00:00'],
            ['user_id' => 20, 'service_type' => 'Scots', 'commission' => .4, 'created_at' => '2026-10-15 12:00:00'],
            ['user_id' => 20, 'service_type' => 'Material', 'commission' => .25, 'created_at' => '2026-10-15 12:00:00'],
            ['user_id' => 20, 'service_type' => 'Repair', 'commission' => .6, 'created_at' => '2026-10-15 12:00:00'],
            ['user_id' => 20, 'service_type' => 'fix', 'commission' => .8, 'created_at' => '2026-10-15 12:00:00'],
        ]);
        $service = app(MonthlyPayrollReportService::class);
        $report = $service->report($this->filters(['q' => 'ky20']));
        $values = $service->rowValues($report['payslips']->first(), $report['commissions'][20], 1);
        foreach (['sell' => 4, 'iron' => .6, 'material' => .25, 'repair' => 1.4, 'net_salary' => 390] as $key => $amount) {
            $this->assertEquals($amount, $values[$key], $key);
        }
        $this->assertNull($values['basic_salary']);
        $this->assertNull($values['increase']);
        $this->assertCount(28, $service->columns());
    }

    public function test_rows_are_ordered_by_department_name_on_live_and_saved_lists(): void
    {
        // The same department name exists once per branch, so ids cannot be used for the order.
        DB::table('departments')->insert([
            ['id' => 5, 'dept_name' => 'ជាង', 'branch_id' => 1], ['id' => 6, 'dept_name' => 'អ្នកលក់', 'branch_id' => 1],
            ['id' => 7, 'dept_name' => 'ជាង', 'branch_id' => 2],
        ]);
        DB::table('users')->where('id', '>=', 100)->update(['department_id' => 6]);
        DB::table('users')->whereIn('id', [20, 110])->update(['department_id' => 5]);
        DB::table('users')->where('id', 21)->update(['department_id' => 7]);
        DB::table('users')->where('id', 100)->update(['department_id' => null]);
        $service = app(MonthlyPayrollReportService::class);
        $expected = [20, 110, 101, 102, 103, 104, 105, 106, 107, 108, 109, 111, 100];
        $live = $service->report($this->filters(['per_page' => 'all']));
        $this->assertSame($expected, $live['payslips']->pluck('employee_id')->map(fn ($id) => (int) $id)->all());
        $page = $service->report($this->filters(['per_page' => '10']));
        $this->assertSame(array_slice($expected, 0, 10), collect($page['payslips']->items())->pluck('employee_id')->map(fn ($id) => (int) $id)->all());
        $rows = $live['payslips']->values()->map(fn ($payslip, $index) => ['attributes' => ['employee_id' => $payslip->employee_id],
            'employee' => ['id' => $payslip->employee_id], 'values' => $service->rowValues($payslip, [], $index + 1)])->shuffle()->all();
        $record = (new MonthlyPayrollRecord)->forceFill(['month' => '2026-10', 'branch_id' => 1, 'currency' => '$', 'rows' => $rows,
            'options' => ['loan_amount_source' => MonthlyPayrollLoanService::SOURCE]]);
        $saved = $service->savedReport(collect([$record]), $this->filters(['per_page' => 'all']));
        $this->assertSame($expected, $saved['payslips']->pluck('employee_id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_basic_salary_and_increase_are_the_amounts_the_payslip_was_paid_with(): void
    {
        DB::table('employee_salaries')->insert([
            ['employee_id' => 20, 'monthly_basic_salary' => 350, 'monthly_fixed_allowance' => 250],
            ['employee_id' => 100, 'monthly_basic_salary' => 60, 'monthly_fixed_allowance' => 40],
            ['employee_id' => 101, 'monthly_basic_salary' => 500, 'monthly_fixed_allowance' => 0],
        ]);
        // Two later increases: the first one after the month holds what applied in October.
        DB::table('salary_revise_histories')->insert([
            ['employee_id' => 20, 'date_from' => '2026-12-01', 'base_monthly_salary' => 350, 'base_monthly_allowance' => 150],
            ['employee_id' => 20, 'date_from' => '2026-11-01', 'base_monthly_salary' => 350, 'base_monthly_allowance' => 50],
            ['employee_id' => 20, 'date_from' => '2026-10-01', 'base_monthly_salary' => 350, 'base_monthly_allowance' => 0],
        ]);
        $service = app(MonthlyPayrollReportService::class);
        $payslips = $service->report($this->filters(['per_page' => 'all']))['payslips']->keyBy('employee_id');
        $parts = fn ($id) => array_values(\Illuminate\Support\Arr::only($service->rowValues($payslips[$id], [], 1), ['basic_salary', 'increase']));
        $this->assertSame([400.0, 0.0], $parts(20));
        $this->assertSame([100.0, 0.0], $parts(100));
        // Paid 100 but the profile now says 500: the old payslip is not rewritten.
        $this->assertSame([null, null], $parts(101));
    }

    public function test_only_an_increase_given_in_the_month_is_shown_apart_from_the_salary(): void
    {
        Schema::table('salary_revise_histories', function (Blueprint $table) {
            $table->decimal('increment_amount', 15, 2)->default(0); $table->dateTime('recorded_at')->nullable(); $table->text('remark')->nullable();
        });
        DB::table('employee_salaries')->insert(['employee_id' => 20, 'monthly_basic_salary' => 300, 'monthly_fixed_allowance' => 100]);
        // 60 a month imported without a date, and 40 a month given on 1 October.
        DB::table('salary_revise_histories')->insert([
            ['employee_id' => 20, 'date_from' => '2026-10-01', 'increment_amount' => 720, 'recorded_at' => '2026-11-16 18:20:25', 'remark' => null],
            ['employee_id' => 20, 'date_from' => '2026-10-01', 'increment_amount' => 480, 'recorded_at' => '2026-11-16 18:20:25', 'remark' => 'Review'],
        ]);
        $service = app(MonthlyPayrollReportService::class);
        $cell = function () use ($service) {
            $payslip = $service->report($this->filters(['per_page' => 'all']))['payslips']->firstWhere('employee_id', 20);
            return $service->sheetRow($service->rowValues($payslip, [], 1), $payslip, '$')['salary'];
        };
        $this->assertSame(['text' => 'ប្រាក់ខែគោល 400', 'second' => ''], $cell(), 'before the migration only the total is shown');
        (require database_path('migrations/2026_12_16_000003_add_date_automatic_to_salary_revise_histories.php'))->up();
        $this->assertEquals([1, 0], DB::table('salary_revise_histories')->orderBy('id')->pluck('date_automatic')->all());
        $this->assertSame(['text' => 'ប្រាក់ខែគោល 360', 'second' => 'តម្លើងថ្មី 40'], $cell());
        $slip = $service->report($this->filters(['per_page' => 'all']))['payslips']->firstWhere('employee_id', 20);
        $slip->queue_payroll_adjustments = ['report' => ['basic_salary' => 300, 'increase' => 100]];
        $this->assertSame(['basic_salary' => 360.0, 'increase' => 40.0, 'fallback' => false], $service->dashboardSalary($slip));
        $service->loadSalaryParts([$slip], \Carbon\Carbon::parse('2026-11-30'));
        $this->assertSame(['basic_salary' => 400.0, 'increase' => 0.0, 'fallback' => false], $service->dashboardSalary($slip));
        DB::table('salary_revise_histories')->where('remark', 'Review')->update(['date_from' => '2026-09-01']);
        $this->assertSame(['text' => 'ប្រាក់ខែគោល 400', 'second' => ''], $cell(), 'an increase of an earlier month is part of the basic salary');
    }

    public function test_list_warns_about_negative_zero_and_missing_employees(): void
    {
        $this->october(100)->update(['net_salary' => -138]);
        $this->october(101)->update(['gross_salary' => 0]);
        DB::table('users')->insert([
            ['id' => 60, 'name' => 'No salary', 'username' => 'ky60', 'branch_id' => 1, 'joining_date' => '2026-01-01', 'is_active' => 1],
            ['id' => 61, 'name' => 'No date', 'username' => 'ky61', 'branch_id' => 1, 'joining_date' => null, 'is_active' => 1],
            ['id' => 62, 'name' => 'Inactive', 'username' => 'ky62', 'branch_id' => 1, 'joining_date' => null, 'is_active' => 0],
            ['id' => 63, 'name' => 'Elsewhere', 'username' => 'ky63', 'branch_id' => 2, 'joining_date' => null, 'is_active' => 1],
            ['id' => 64, 'name' => 'Did not work', 'username' => 'ky64', 'branch_id' => 1, 'joining_date' => null, 'is_active' => 1],
        ]);
        DB::table('employee_salaries')->insert(['employee_id' => 61, 'monthly_basic_salary' => 200]);
        foreach ([20, 60, 61, 62, 63] as $id) DB::table('attendances')->insert(['user_id' => $id, 'attendance_date' => '2026-10-05']);
        $service = app(MonthlyPayrollReportService::class);
        $report = $service->report($this->filters(['per_page' => '10']));
        $this->assertSame([100], array_column(array_column($report['alerts']['negative'], 'employee'), 'id'));
        $this->assertSame([101], array_column(array_column($report['alerts']['zero'], 'employee'), 'id'));
        $this->assertSame(['ky60' => 'no_salary', 'ky61' => 'no_joining_date'],
            array_column($service->missingEmployees($report, $this->filters()), 'reason', 'username'));
        $this->get('/_test/monthly-payroll?month=2026-10', ['X-Monthly-Payroll-Fragment' => '1'])->assertOk()
            ->assertSee('data-payroll-alerts', false)->assertSee('-$138.00')->assertSee('ky61 No date');
    }

    public function test_a_saved_list_is_replaced_only_when_the_new_preview_is_saved(): void
    {
        DB::table('employee_payslips')->where('status', 'paid')->update(['status' => 'generated']);
        $net = 390;
        $this->abilities[] = 'generate_payroll';
        $this->mock(GeneratePayrollService::class, function ($mock) use (&$net) {
            $mock->shouldReceive('getEmployeeSalariesToCreatePayslip')->andReturnUsing(function ($options) use (&$net) {
                $this->assertSame(1, $options['include_advance_salary']);
                if (!EmployeePayslip::where('employee_id', 20)->where('salary_cycle', 'monthly')->where('salary_from', '2026-10-01')->exists()) {
                    $this->payslip(20, ['gross_salary' => $net, 'net_salary' => $net]);
                }
                return [];
            });
        });
        $this->postJson('/_test/monthly-payroll/preview/'.$this->previewToken(['include_advance_salary' => 1]).'/save')->assertRedirect();
        $old = MonthlyPayrollRecord::firstOrFail();
        $url = '/_test/monthly-payroll/records/'.$old->id.'/regenerate';
        $button = fn () => $this->get('/_test/monthly-payroll?month=2026-10', ['X-Monthly-Payroll-Fragment' => '1'])->assertOk();
        $this->postJson($url)->assertForbidden();
        $button()->assertDontSee(__('index.monthly_payroll_regenerate'));
        $this->abilities[] = 'delete_payroll';
        $button()->assertSee(__('index.monthly_payroll_regenerate'))->assertDontSee('data-payroll-changed', false);
        // The salary was raised after the list was saved. A list that matches or is paid does not warn.
        DB::table('employee_salaries')->insert(['employee_id' => 20, 'monthly_basic_salary' => 390, 'monthly_fixed_allowance' => 0]);
        $button()->assertDontSee('data-payroll-changed', false);
        DB::table('employee_salaries')->update(['monthly_fixed_allowance' => 250]);
        $button()->assertSee('data-payroll-changed', false)->assertSee('390.00')->assertSee(__('index.monthly_payroll_changed_now', ['amount' => '$640.00']));
        $this->october(20)->update(['status' => 'paid']);
        $button()->assertDontSee('data-payroll-changed', false);
        $this->october(20)->update(['status' => 'generated']);

        $oldSlip = $this->october(20)->id;
        DB::table('employee_payslip_details')->insert(['employee_payslip_id' => $oldSlip, 'salary_component_id' => 1, 'amount' => 5]);
        $net = 640;
        // An approved payslip stops everything.
        $this->october(101)->update(['status' => 'locked']);
        $this->postJson($url)->assertUnprocessable();
        $this->october(101)->update(['status' => 'generated']);

        // The normal Generate button calculates a saved month again too, and shows the saved list when it cannot be replaced.
        $payload = fn () => Cache::get('monthly-payroll-preview:'.$this->previewToken(['include_advance_salary' => 1]))['payloads'][0];
        $this->assertSame([$old->id, 640.0], [$payload()['replaces'], (float) collect($payload()['rows'])->firstWhere('attributes.employee_id', 20)['values']['net_salary']]);
        $this->october(101)->update(['status' => 'paid']);
        $this->assertTrue($payload()['already_saved']);
        $this->october(101)->update(['status' => 'generated']);
        $this->abilities = array_diff($this->abilities, ['delete_payroll']);
        $this->assertTrue($payload()['already_saved']);
        // Administrators are not limited by role permissions.
        $this->app['auth']->guard('admin')->setUser((new \App\Models\Admin)->forceFill(['id' => 1, 'name' => 'Admin']));
        $this->assertSame($old->id, $payload()['replaces']);
        $button()->assertSee(__('index.monthly_payroll_regenerate'));
        $this->app['auth']->forgetGuards(); $this->actingAs(User::findOrFail(1));
        $this->abilities[] = 'delete_payroll';
        $this->assertNotNull($old->fresh());

        $count = DB::table('employee_payslips')->count();
        $token = basename(parse_url($this->postJson($url)->assertRedirect()->headers->get('Location'), PHP_URL_PATH));
        $this->assertEquals(640, $this->previewValues($token, 20)['net_salary']);
        $this->assertTrue($old->fresh()->is($old));
        $root = sys_get_temp_dir().'/monthly-regenerate-layout-'.bin2hex(random_bytes(5));
        mkdir($root.'/layouts', 0777, true);
        file_put_contents($root.'/layouts/master.blade.php', '@yield("main-content")');
        $this->app['view']->getFinder()->prependLocation($root);
        try {
            $this->get('/_test/monthly-payroll/preview/'.$token)->assertOk()->assertSee(__('index.monthly_payroll_regenerate_warning'))
                ->assertSee(__('index.monthly_payroll_regenerate_save'))->assertDontSee('/regenerate"', false);
        } finally {
            unlink($root.'/layouts/master.blade.php'); rmdir($root.'/layouts'); rmdir($root);
        }
        $this->assertSame([$count, $oldSlip], [DB::table('employee_payslips')->count(), $this->october(20)->id]);

        // Approved after the preview was opened: the old list stays.
        $this->october(101)->update(['status' => 'paid']);
        $this->postJson('/_test/monthly-payroll/preview/'.$token.'/save')->assertUnprocessable();
        $this->assertNotNull($old->fresh());
        $this->october(101)->update(['status' => 'generated']);

        $this->postJson('/_test/monthly-payroll/preview/'.$token.'/save')->assertRedirect();
        $this->assertNull($old->fresh());
        $this->assertDatabaseCount('monthly_payroll_records', 1);
        $this->assertEquals(640, $this->october(20)->net_salary);
        $this->assertDatabaseMissing('employee_payslip_details', ['employee_payslip_id' => $oldSlip, 'amount' => 5]);
        // Other branches, months and weekly payslips are untouched.
        foreach ([['employee_id' => 21, 'net_salary' => 9999], ['salary_from' => '2026-09-01', 'net_salary' => 777], ['salary_cycle' => 'weekly', 'net_salary' => 888]] as $row) {
            $this->assertDatabaseHas('employee_payslips', $row);
        }
    }

    public function test_a_loan_is_deducted_in_the_month_it_was_released(): void
    {
        $loan = fn ($date, $amount, $status = 'approved', $settled = 0, $employee = 20) => DB::table('advance_salaries')->insertGetId(['employee_id' => $employee,
            'released_amount' => $amount, 'status' => $status, 'amount_granted_date' => $date, 'is_settled' => $settled]);
        $loan('2026-09-30 23:59:59', 500);
        $first = $loan('2026-10-01 00:00:00', 30);
        $last = $loan('2026-10-31 23:59:59', 20);
        $loan('2026-11-01 00:00:00', 70);
        $loan('2026-10-10 10:00:00', 11, 'pending');
        $loan('2026-10-10 10:00:00', 12, 'approved', 1);
        $loan('2026-10-10 10:00:00', 13, 'approved', 0, 21);
        $loans = app(\App\Repositories\AdvanceSalaryRepository::class)->getUnsettledReleasedBetween(20, '2026-10-01', '2026-10-31');
        $this->assertSame([$first, $last], $loans->pluck('id')->all());
        $this->assertEquals(50, $loans->sum('released_amount'));

        // The loan condition can also carry older loans that no other payslip deducts.
        $service = app(\App\Services\Payroll\AdvanceSalaryService::class);
        $ids = fn () => $service->getEmployeeAdvancesReleasedBetween(20, '2026-10-01', '2026-10-31')->pluck('id')->sort()->values()->all();
        $this->assertSame([$first, $last], $ids());
        Schema::create('monthly_rest_day_settings', function (Blueprint $table) {
            $table->id(); $table->text('rules')->nullable(); $table->string('updated_by')->nullable(); $table->timestamps();
        });
        DB::table('monthly_rest_day_settings')->insert(['id' => 1]);
        $rules = app(\App\Services\Payroll\PayrollRuleService::class);
        $rules->save(['loan' => 'carry'], 'test');
        $this->assertSame([$first - 1, $first, $last], $ids());
        $rules->save(['loan' => 'carry', 'loan_from' => '2026-10'], 'test');
        $this->assertSame([$first, $last], $ids());
        $rules->save(['loan' => 'carry'], 'test');
        $this->payslip(20, ['salary_from' => '2026-09-01', 'salary_to' => '2026-09-30', 'advance_salary_ids' => json_encode([$first - 1])]);
        $this->assertSame([$first, $last], $ids(), 'a loan that an earlier payslip deducts is not deducted again');
    }

    private function generateAndSave(array $data)
    {
        $response = $this->postJson('/_test/monthly-payroll/generate', $data);
        if (!$response->isRedirect()) return $response;
        $token = basename(parse_url($response->headers->get('Location'), PHP_URL_PATH));
        return $this->postJson('/_test/monthly-payroll/preview/'.$token.'/save');
    }

    private function allowMonthlyGeneration(int $calls = 2): void
    {
        $this->abilities[] = 'generate_payroll';
        $this->mock(GeneratePayrollService::class, function ($mock) use ($calls) {
            $mock->shouldReceive('getEmployeeSalariesToCreatePayslip')->times($calls)->withArgs(fn ($options) =>
                $options['preserve_existing'] === true && $options['is_bs_enabled'] === false && $options['branch_id'] === 1
                && $options['salary_cycle'] === 'monthly' && $options['department_id'] === null)->andReturn([]);
        });
    }

    private function previewToken(array $data = []): string
    {
        $response = $this->postJson('/_test/monthly-payroll/generate', $data + ['month' => '2026-10', 'branch_id' => 1]);
        $response->assertRedirect();
        return basename(parse_url($response->headers->get('Location'), PHP_URL_PATH));
    }

    public function test_preview_creates_no_payroll_records_and_save_persists_the_reviewed_values(): void
    {
        $this->abilities = array_merge($this->abilities, ['generate_payroll', 'show_payroll_detail', 'edit_payroll']);
        $this->mock(GeneratePayrollService::class, function ($mock) {
            $mock->shouldReceive('getEmployeeSalariesToCreatePayslip')->twice()->andReturnUsing(function () {
                $this->payslip(20, ['salary_from' => '2026-11-01', 'salary_to' => '2026-11-30', 'gross_salary' => 350, 'net_salary' => 300]);
                return [];
            });
        });
        $token = $this->previewToken(['month' => '2026-11']);
        $this->assertDatabaseCount('monthly_payroll_records', 0);
        $this->assertDatabaseCount('employee_payslips', 16);
        $this->assertDatabaseMissing('employee_payslips', ['salary_from' => '2026-11-01']);
        $root = sys_get_temp_dir().'/monthly-preview-layout-'.bin2hex(random_bytes(5));
        mkdir($root.'/layouts', 0777, true);
        file_put_contents($root.'/layouts/master.blade.php', '@yield("main-content")');
        $this->app['view']->getFinder()->prependLocation($root);
        try {
            $response = $this->get('/_test/monthly-payroll/preview/'.$token);
            $response->assertOk()->assertSee('Payroll Preview')->assertSee('Save payroll')->assertSee('$300.00')
                ->assertSee('ប្រាក់ខែត្រូវបើក 300.00$')->assertDontSee('data-open-employee-form', false);
        } finally {
            unlink($root.'/layouts/master.blade.php'); rmdir($root.'/layouts'); rmdir($root);
        }
        $this->assertDatabaseCount('monthly_payroll_records', 0);
        $this->postJson('/_test/monthly-payroll/preview/'.$token.'/save', ['month' => '2027-12', 'branch_id' => 2])->assertRedirect();
        $this->assertDatabaseCount('monthly_payroll_records', 1);
        $this->assertDatabaseCount('employee_payslips', 17);
        $record = MonthlyPayrollRecord::firstOrFail();
        $this->assertSame('2026-11', $record->month);
        $this->assertEquals(1, $record->branch_id);
        $this->assertEquals(300, $record->rows[0]['values']['net_salary']);
        $this->assertNull(Cache::get('monthly-payroll-preview:'.$token));
        $this->postJson('/_test/monthly-payroll/preview/'.$token.'/save')->assertGone();
        $this->assertDatabaseCount('monthly_payroll_records', 1);
    }

    public function test_preview_rejects_changed_payroll_values_and_rolls_back_save(): void
    {
        $this->allowMonthlyGeneration();
        $token = $this->previewToken();
        DB::table('employee_payslips')->where('employee_id', 20)->where('salary_from', '2026-10-01')->where('salary_cycle', 'monthly')->update(['net_salary' => 500]);
        $this->postJson('/_test/monthly-payroll/preview/'.$token.'/save')->assertUnprocessable()
            ->assertSee(__('index.monthly_payroll_preview_changed'));
        $this->assertDatabaseCount('monthly_payroll_records', 0);
        $this->assertDatabaseCount('employee_payslips', 16);
        $this->assertDatabaseHas('employee_payslips', ['employee_id' => 20, 'net_salary' => 500]);
    }

    public function test_previews_expire_without_creating_records(): void
    {
        $this->allowMonthlyGeneration(1);
        $token = $this->previewToken();
        $this->travel(31)->minutes();
        $this->getJson('/_test/monthly-payroll/preview/'.$token)->assertGone();
        $this->postJson('/_test/monthly-payroll/preview/'.$token.'/save')->assertGone();
        $this->assertDatabaseCount('monthly_payroll_records', 0);
    }

    public function test_preview_is_private_to_its_creator_and_save_requires_generation_permission(): void
    {
        $this->allowMonthlyGeneration(1);
        $token = $this->previewToken();
        $creator = auth()->user();
        $this->actingAs(User::findOrFail(20));
        $this->getJson('/_test/monthly-payroll/preview/'.$token)->assertForbidden();
        $this->postJson('/_test/monthly-payroll/preview/'.$token.'/save')->assertForbidden();
        $this->actingAs($creator);
        $this->abilities = ['view_monthly_payroll'];
        $this->postJson('/_test/monthly-payroll/preview/'.$token.'/save')->assertForbidden();
        $this->abilities = ['generate_payroll'];
        $this->getJson('/_test/monthly-payroll/preview/'.$token)->assertForbidden();
        $this->postJson('/_test/monthly-payroll/preview/'.$token.'/save')->assertForbidden();
        $this->assertDatabaseCount('monthly_payroll_records', 0);
    }

    private function allowBranchBatch(int $calls = 4): void
    {
        $this->abilities[] = 'generate_payroll';
        auth()->user()->branch_id = null;
        $this->mock(GeneratePayrollService::class, function ($mock) use ($calls) {
            $mock->shouldReceive('getEmployeeSalariesToCreatePayslip')->times($calls)
                ->withArgs(fn ($options) => in_array($options['branch_id'], [1, 2, 3], true) && $options['preserve_existing'] === true)->andReturn([]);
        });
    }

    public function test_multiple_branches_preview_together_and_save_one_record_for_each_branch(): void
    {
        $this->allowBranchBatch();
        $token = $this->previewToken(['branch_ids' => [1, 2]]);
        $preview = Cache::get('monthly-payroll-preview:'.$token);
        $this->assertCount(2, $preview['payloads']);
        $this->assertSame([1, 2], array_column($preview['payloads'], 'branch_id'));
        $this->assertDatabaseCount('monthly_payroll_records', 0);
        $this->postJson('/_test/monthly-payroll/preview/'.$token.'/save')->assertRedirect();
        $this->assertDatabaseCount('monthly_payroll_records', 2);
        $this->assertDatabaseHas('monthly_payroll_records', ['month' => '2026-10', 'branch_id' => 1]);
        $this->assertDatabaseHas('monthly_payroll_records', ['month' => '2026-10', 'branch_id' => 2]);
        $this->assertDatabaseCount('employee_payslips', 16);
    }

    public function test_no_branch_selection_means_all_accessible_branches_and_empty_branches_are_skipped(): void
    {
        $this->allowBranchBatch(5);
        DB::table('branches')->insert(['id' => 3, 'name' => 'Empty branch']);
        $token = $this->previewToken(['branch_id' => null]);
        $preview = Cache::get('monthly-payroll-preview:'.$token);
        $this->assertCount(2, $preview['payloads']);
        $this->assertSame(['Empty branch'], $preview['emptyBranches']);
        $this->postJson('/_test/monthly-payroll/preview/'.$token.'/save')->assertRedirect();
        $this->assertDatabaseCount('monthly_payroll_records', 2);
        $this->assertDatabaseMissing('monthly_payroll_records', ['branch_id' => 3]);
    }

    public function test_empty_branch_selection_never_expands_a_branch_restricted_users_access(): void
    {
        $this->allowMonthlyGeneration();
        $token = $this->previewToken(['branch_ids' => []]);
        $preview = Cache::get('monthly-payroll-preview:'.$token);
        $this->assertSame([1], array_column($preview['payloads'], 'branch_id'));
        $this->postJson('/_test/monthly-payroll/preview/'.$token.'/save')->assertRedirect();
        $this->postJson('/_test/monthly-payroll/generate', ['month' => '2026-10', 'branch_ids' => [1, 2]])->assertForbidden();
        $this->assertDatabaseCount('monthly_payroll_records', 1);
        $this->assertDatabaseMissing('monthly_payroll_records', ['branch_id' => 2]);
    }

    public function test_multi_branch_save_rolls_back_every_new_record_when_one_branch_changes(): void
    {
        $this->allowBranchBatch();
        $token = $this->previewToken(['branch_ids' => [1, 2]]);
        DB::table('employee_payslips')->where('employee_id', 21)->update(['net_salary' => 9500]);
        $this->postJson('/_test/monthly-payroll/preview/'.$token.'/save')->assertUnprocessable();
        $this->assertDatabaseCount('monthly_payroll_records', 0);
        $this->assertDatabaseCount('employee_payslips', 16);
        $this->assertDatabaseHas('employee_payslips', ['employee_id' => 21, 'net_salary' => 9500]);
    }

    public function test_batch_preview_keeps_existing_saved_branch_records_unchanged(): void
    {
        $this->allowMonthlyGeneration();
        $this->generateAndSave(['month' => '2026-10', 'branch_id' => 1])->assertRedirect();
        $original = MonthlyPayrollRecord::firstOrFail();
        $rows = $original->rows;
        $this->allowBranchBatch(2);
        $token = $this->previewToken(['branch_ids' => [1, 2]]);
        $preview = Cache::get('monthly-payroll-preview:'.$token);
        $this->assertTrue($preview['payloads'][0]['already_saved']);
        $this->postJson('/_test/monthly-payroll/preview/'.$token.'/save')->assertRedirect();
        $this->assertDatabaseCount('monthly_payroll_records', 2);
        $this->assertSame($rows, $original->fresh()->rows);
    }

    public function test_generate_saves_a_branch_month_and_existing_pay_is_preserved(): void
    {
        $this->allowMonthlyGeneration();
        $this->generateAndSave(['month' => '2026-10', 'branch_id' => 1, 'attendance' => 1])->assertRedirect();
        $record = MonthlyPayrollRecord::firstOrFail();
        $this->assertSame('2026-10', $record->month);
        $this->assertSame(13, $record->summary['records']);
        $this->assertEquals(1590, $record->summary['net']);
        $this->assertCount(28, $record->columns);
        $this->assertSame('Manager', $record->generated_by_name);
        $this->assertCount(13, $record->rows);
        $this->assertEquals(390, $record->rows[0]['values']['net_salary']);
        $this->assertDatabaseCount('employee_payslips', 16);
    }

    public function test_saved_month_is_immutable_after_employee_payslip_and_commission_changes(): void
    {
        $this->allowMonthlyGeneration();
        $this->generateAndSave(['month' => '2026-10', 'branch_id' => 1])->assertRedirect();
        DB::table('employee_payslips')->where('employee_id', 20)->update(['net_salary' => 999]);
        DB::table('users')->where('id', 20)->update(['name' => 'Changed name']);
        DB::table('sell_out_reports')->where('user_id', 20)->update(['commission' => 100]);
        $service = app(MonthlyPayrollReportService::class);
        $report = $service->report($this->filters(['q' => 'ky20']));
        $this->assertTrue($report['isSavedReport']);
        $this->assertEquals(390, $report['summary']['net']);
        $values = $service->rowValues($report['payslips']->first(), [], 1);
        $this->assertSame('Employee', $values['employee']);
        $this->assertEquals(3.5, $values['sell']);
        $export = $service->exportTable($report);
        $this->assertSame('390.00', $export['rows'][0][array_search('ប្រាក់ត្រូវបើក', $export['headings'], true)]);
        $this->get('/_test/monthly-payroll?month=2026-10&q=ky20', ['X-Monthly-Payroll-Fragment' => '1'])
            ->assertOk()->assertSee('Saved')->assertSee('$390.00')->assertDontSee('Changed name');
    }

    public function test_duplicate_generation_is_rejected_without_overwriting_the_saved_record(): void
    {
        $this->allowMonthlyGeneration();
        $data = ['month' => '2026-10', 'branch_id' => 1];
        $this->generateAndSave($data)->assertRedirect();
        $original = MonthlyPayrollRecord::first()->rows;
        $this->generateAndSave($data)->assertUnprocessable()->assertSee(__('index.monthly_payroll_already_saved'));
        $this->assertDatabaseCount('monthly_payroll_records', 1);
        $this->assertSame($original, MonthlyPayrollRecord::first()->rows);
    }

    public function test_generated_and_older_saved_reports_keep_the_exact_requested_columns(): void
    {
        $this->allowMonthlyGeneration();
        $this->generateAndSave(['month' => '2026-10', 'branch_id' => 1])->assertRedirect();
        $record = MonthlyPayrollRecord::firstOrFail();
        $this->assertSame($this->expectedHeadings(), array_column($record->columns, 'label'));
        // Simulate an older saved layout, including fields it did not record.
        $rows = $record->rows;
        foreach ($rows as &$row) {
            unset($row['values']['increase'], $row['values']['early'], $row['values']['post']);
        }
        unset($row);
        $record->update(['columns' => ['net_salary' => ['label' => 'Old Net Salary', 'format' => 'money', 'class' => '', 'width' => 1]], 'rows' => $rows]);

        foreach ([null, 'print'] as $format) {
            $response = $this->get('/_test/monthly-payroll?month=2026-10&q=ky20'.($format ? '&export='.$format : ''), ['X-Monthly-Payroll-Fragment' => '1']);
            $response->assertOk()->assertSee('$390.00')->assertDontSee('Old Net Salary');
            preg_match('/<thead>(.*?)<\/thead>/s', $response->getContent(), $thead);
            preg_match_all('/<th\b[^>]*>(.*?)<\/th>/s', $thead[1], $headers);
            $this->assertSame($this->sheetHeadings(), array_map(fn ($label) => trim(html_entity_decode(strip_tags($label), ENT_QUOTES, 'UTF-8')), $headers[1]));
            preg_match('/<tbody>\s*<tr>(.*?)<\/tr>/s', $response->getContent(), $body);
            $this->assertSame(24, preg_match_all('/<td\b/', $body[1]));
        }
        $service = app(MonthlyPayrollReportService::class);
        $report = $service->report($this->filters(['q' => 'ky20']));
        $table = $service->exportTable($report);
        $this->assertSame($this->expectedHeadings(), $table['headings']);
        $this->assertCount(28, $table['rows'][0]);
        $this->assertSame('390.00', $table['rows'][0][27]);
        $this->assertSame('', $table['rows'][0][5]);
        $this->assertSame($rows, $record->fresh()->rows);
    }

    public function test_empty_month_is_not_marked_as_saved(): void
    {
        $this->allowMonthlyGeneration(1);
        $this->generateAndSave(['month' => '2026-11', 'branch_id' => 1])->assertUnprocessable();
        $this->assertDatabaseCount('monthly_payroll_records', 0);
    }

    public function test_generation_requires_its_permission_and_respects_the_users_branch(): void
    {
        $this->mock(GeneratePayrollService::class, fn ($mock) => $mock->shouldNotReceive('getEmployeeSalariesToCreatePayslip'));
        $this->generateAndSave(['month' => '2026-10', 'branch_id' => 1])->assertForbidden();
        $this->abilities[] = 'generate_payroll';
        $this->generateAndSave(['month' => '2026-10', 'branch_id' => 2])->assertForbidden();
        $this->assertDatabaseCount('monthly_payroll_records', 0);
    }

    public function test_failed_generation_rolls_back_all_new_payslips(): void
    {
        $this->mock(GeneratePayrollService::class, function ($mock) {
            $mock->shouldReceive('getEmployeeSalariesToCreatePayslip')->once()->andReturnUsing(function () {
                $this->payslip(20, ['salary_from' => '2026-11-01', 'salary_to' => '2026-11-30']);
                throw new \RuntimeException('Calculation failed');
            });
        });
        try {
            app(MonthlyPayrollRecordService::class)->generate('2026-11', Branch::findOrFail(1), [], '$');
            $this->fail('Expected generation failure');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Calculation failed', $exception->getMessage());
        }
        $this->assertDatabaseMissing('employee_payslips', ['salary_from' => '2026-11-01']);
        $this->assertDatabaseCount('monthly_payroll_records', 0);
    }

    public function test_generation_engine_skips_every_existing_monthly_payslip_status(): void
    {
        Schema::create('ssf', fn (Blueprint $table) => $table->id());
        $dependencies = [];
        foreach ((new \ReflectionClass(GeneratePayrollService::class))->getConstructor()->getParameters() as $parameter) {
            $dependency = \Mockery::mock($parameter->getType()->getName());
            if ($parameter->getName() === 'employeeSalaryRepository') {
                $dependency->shouldReceive('getAllEmployeeForPayroll')->times(4)->andReturn(collect([(object) ['employee_id' => 20]]));
            } elseif ($parameter->getName() === 'ssfService') {
                $dependency->shouldReceive('getSSFDetailForPayroll')->times(4)->andReturn(null);
            } elseif ($parameter->getName() === 'pfService') {
                $dependency->shouldReceive('getPFDetailForPayroll')->times(4)->andReturn(null);
            } elseif ($parameter->getName() === 'payslipRepository') {
                $dependency->shouldNotReceive('getEmployeePayslipSummary');
            }
            $dependencies[] = $dependency;
        }
        $generator = new GeneratePayrollService(...$dependencies);
        foreach (['generated', 'review', 'locked', 'paid'] as $status) {
            DB::table('employee_payslips')->where('employee_id', 20)->update(['status' => $status]);
            $result = $generator->getEmployeeSalariesToCreatePayslip([
                'salary_cycle' => 'monthly', 'year' => 2026, 'month' => 10,
                'branch_id' => 1, 'is_bs_enabled' => false, 'preserve_existing' => true,
            ]);
            $this->assertEmpty($result['employeeSalary']);
            $this->assertDatabaseHas('employee_payslips', ['employee_id' => 20, 'net_salary' => 390, 'status' => $status]);
        }
    }

    public function test_yearly_overview_contains_twelve_months_and_only_saved_month_totals(): void
    {
        $this->allowMonthlyGeneration();
        $this->generateAndSave(['month' => '2026-10', 'branch_id' => 1])->assertRedirect();
        $report = app(MonthlyPayrollReportService::class)->yearly($this->filters(), 2026);
        $this->assertCount(12, $report['months']);
        $this->assertSame('2026-01', $report['months']->first()['month']);
        $this->assertSame('2026-12', $report['months']->last()['month']);
        $this->assertEquals(1590, $report['summary']['net']);
        $this->assertSame(0, $report['months'][8]['summary']['records']);
        $this->assertSame(13, $report['months'][9]['summary']['records']);
        $root = sys_get_temp_dir().'/monthly-yearly-layout-'.bin2hex(random_bytes(5));
        mkdir($root.'/layouts', 0777, true);
        file_put_contents($root.'/layouts/master.blade.php', '@yield("main-content")');
        $this->app['view']->getFinder()->prependLocation($root);
        try {
            $response = $this->get('/_test/monthly-payroll?view=yearly&year=2026');
            $response->assertOk()->assertSee('2026-01')->assertSee('2026-12')->assertSee('Generate Preview', false);
            $this->assertSame(12, substr_count($response->getContent(), 'data-payroll-month-row='));
        } finally {
            unlink($root.'/layouts/master.blade.php'); rmdir($root.'/layouts'); rmdir($root);
        }
    }

    public function test_created_lists_show_one_row_per_branch_and_month_and_open_the_full_list(): void
    {
        $service = app(MonthlyPayrollReportService::class);
        $row = fn ($id, $employee, $gross, $net) => ['attributes' => ['id' => $id, 'employee_id' => $employee, 'status' => 'generated'],
            'employee' => ['id' => $employee, 'name' => 'E'.$employee, 'branch_id' => 1], 'values' => ['gross_salary' => $gross, 'net_salary' => $net]];
        $save = fn ($month, $branch, $name, $rows) => MonthlyPayrollRecord::create(['month' => $month, 'branch_id' => $branch, 'branch_name' => $name, 'currency' => '$',
            'options' => ['loan_amount_source' => MonthlyPayrollLoanService::SOURCE], 'columns' => [], 'rows' => $rows, 'summary' => [], 'generated_by_name' => 'Maker', 'generated_by_type' => 'user']);
        // Employee 100 was paid after the list was saved.
        $october = $save('2026-10', 1, 'HQ', [$row($this->october(20)->id, 20, 400, 390), $row($this->october(100)->id, 100, 100, -5)]);
        $save('2026-09', 1, 'HQ', [$row(9999, 20, 300, 300)]);
        $save('2026-10', 2, 'Hidden branch', [$row(9998, 21, 700, 700)]);
        $save('2025-10', 1, 'HQ', [$row(9997, 20, 1, 1)]);
        $lists = $service->savedLists($this->filters(['branch_id' => 1]), 2026);
        $this->assertSame(['2026-10', '2026-09'], collect($lists->items())->pluck('record.month')->all());
        $first = $lists->items()[0];
        $this->assertSame(['PR-202610-'.sprintf('%04d', $october->id), 2, 1, 1], [$first['number'], $first['summary']['records'], $first['paid'], $first['warnings']]);
        $this->assertEquals([500, 385], [$first['summary']['gross'], $first['summary']['net']]);

        $root = sys_get_temp_dir().'/monthly-list-layout-'.bin2hex(random_bytes(5));
        mkdir($root.'/layouts', 0777, true);
        file_put_contents($root.'/layouts/master.blade.php', '@yield("main-content")');
        $this->app['view']->getFinder()->prependLocation($root);
        try {
            $response = $this->get('/_test/monthly-payroll?view=list&year=2026')->assertOk()->assertSee($first['number'])->assertSee('Paid 1 of 2')
                ->assertSee('$385.00')->assertSee('Maker')->assertDontSee('Hidden branch');
            $this->assertSame(2, substr_count($response->getContent(), 'data-payroll-list-row='));
            $this->assertStringContainsString('month=2026-10&amp;branch_id=1&amp;per_page=all', $response->getContent());
            $this->get('/_test/monthly-payroll?view=list&year=2024')->assertOk()->assertSee(__('index.monthly_payroll_lists_empty'));
        } finally {
            unlink($root.'/layouts/master.blade.php'); rmdir($root.'/layouts'); rmdir($root);
        }
        $this->abilities = [];
        $this->get('/_test/monthly-payroll?view=list')->assertForbidden();
    }

    private function loan(array $values = []): int
    {
        return DB::table('advance_salaries')->insertGetId(array_replace([
            'employee_id' => 20, 'requested_amount' => 999, 'released_amount' => 100,
            'status' => 'approved', 'amount_granted_date' => '2026-10-01 00:00:00', 'is_settled' => false,
        ], $values));
    }

    private function monthlyLoans(): void
    {
        $this->loan();
        $this->loan(['released_amount' => 25.50, 'amount_granted_date' => '2026-10-31 23:59:59', 'is_settled' => true]);
        $this->loan(['released_amount' => .25, 'amount_granted_date' => '2026-10-15 12:00:00']);
        $this->loan(['released_amount' => 900, 'amount_granted_date' => '2026-09-30 23:59:59']);
        $this->loan(['released_amount' => 700, 'amount_granted_date' => '2026-11-01 00:00:00']);
        $this->loan(['released_amount' => 600, 'amount_granted_date' => '2025-10-15 12:00:00']);
        foreach (['pending', 'processing', 'rejected'] as $status) $this->loan(['released_amount' => 500, 'status' => $status]);
        $this->loan(['released_amount' => 200, 'amount_granted_date' => null]);
    }

    public function test_monthly_loans_use_approved_released_money_including_settled_loans_and_month_end(): void
    {
        $this->monthlyLoans();
        DB::table('employee_payslips')->where('employee_id', 20)->update(['advance_salary' => 7]);
        $service = app(MonthlyPayrollReportService::class);
        $report = $service->report($this->filters(['q' => 'ky20']));
        $values = $service->rowValues($report['payslips']->first(), [], 1);
        $this->assertEquals(125.75, $values['advance_salary']);
        $this->assertEquals(125.75, $report['summary']['advance_salary']);
        $this->assertEquals(390, $values['net_salary']);
        $this->assertEquals(7, $report['payslips']->first()->advance_salary);
        $this->assertSame('125.75', $service->exportTable($report)['rows'][0][17]);
    }

    public function test_monthly_loan_total_covers_all_filtered_employees_not_only_the_current_page(): void
    {
        $this->monthlyLoans();
        $this->loan(['employee_id' => 111, 'released_amount' => 8]);
        $this->loan(['employee_id' => 21, 'released_amount' => 5000]);
        $service = app(MonthlyPayrollReportService::class);
        $report = $service->report($this->filters(['per_page' => '10', 'branch_id' => 2]));
        $this->assertEquals(133.75, $report['summary']['advance_salary']);
        $this->assertNotContains(111, $report['payslips']->pluck('employee_id'));
        $this->assertEquals(125.75, $service->report($this->filters(['q' => 'ky20']))['summary']['advance_salary']);
        $this->assertEquals(8, $service->report($this->filters(['status' => 'paid']))['summary']['advance_salary']);
        $this->payslip(20, ['advance_salary' => 7]);
        $this->assertEquals(125.75, $service->report($this->filters(['q' => 'ky20']))['summary']['advance_salary']);
    }

    public function test_released_loan_calculation_handles_leap_year_february(): void
    {
        $this->loan(['released_amount' => 5, 'amount_granted_date' => '2024-02-01 00:00:00']);
        $this->loan(['released_amount' => 7, 'amount_granted_date' => '2024-02-29 23:59:59']);
        $this->loan(['released_amount' => 100, 'amount_granted_date' => '2024-03-01 00:00:00']);
        $this->loan(['released_amount' => 200, 'amount_granted_date' => '2023-02-28 12:00:00']);
        $loans = app(MonthlyPayrollLoanService::class);
        $this->assertEquals([20 => 12], $loans->amounts('2024-02', [20]));
        $this->assertEquals([20 => 100], $loans->amounts('2024-03', [20]));
    }

    public function test_saved_monthly_loan_amounts_freeze_and_yearly_totals_add_saved_months(): void
    {
        $this->monthlyLoans(); $this->allowMonthlyGeneration();
        $this->generateAndSave(['month' => '2026-10', 'branch_id' => 1])->assertRedirect();
        $record = MonthlyPayrollRecord::firstOrFail();
        $this->assertEquals(125.75, $record->summary['advance_salary']);
        $this->assertSame(MonthlyPayrollLoanService::SOURCE, $record->options['loan_amount_source']);
        $september = $record->replicate();
        $rows = $record->rows;
        foreach ($rows as &$row) $row['values']['advance_salary'] = $row['attributes']['employee_id'] === 20 ? 30 : 0;
        unset($row);
        $september->fill(['month' => '2026-09', 'rows' => $rows, 'summary' => array_replace($record->summary, ['advance_salary' => 30])])->save();
        DB::table('advance_salaries')->update(['released_amount' => 5000]);
        $this->loan(['released_amount' => 60]);
        $service = app(MonthlyPayrollReportService::class);
        $this->assertEquals(125.75, $service->report($this->filters())['summary']['advance_salary']);
        $yearly = $service->yearly($this->filters(), 2026);
        $this->assertEquals(155.75, $yearly['summary']['advance_salary']);
        $this->assertEquals(30, $yearly['months'][8]['summary']['advance_salary']);
        $this->assertEquals(125.75, $yearly['months'][9]['summary']['advance_salary']);
        $this->assertEquals(0, $yearly['months'][0]['summary']['advance_salary']);
    }

    public function test_loan_correction_updates_only_legacy_loan_values_and_can_be_rolled_back(): void
    {
        $this->loan(); $this->allowMonthlyGeneration();
        $this->generateAndSave(['month' => '2026-10', 'branch_id' => 1])->assertRedirect();
        $record = MonthlyPayrollRecord::firstOrFail();
        $options = $record->options; unset($options['loan_amount_source']);
        $rows = $record->rows;
        foreach ($rows as &$row) $row['values']['advance_salary'] = 7;
        unset($row);
        $summary = $record->summary; unset($summary['advance_salary']);
        $record->update(['options' => $options, 'rows' => $rows, 'summary' => $summary]);
        $migration = require database_path('migrations/2026_10_30_000002_correct_monthly_payroll_loan_amounts.php');
        $migration->up();
        $fixed = $record->fresh();
        $this->assertEquals(100, $fixed->rows[0]['values']['advance_salary']);
        $this->assertEquals(0, $fixed->rows[1]['values']['advance_salary']);
        $this->assertEquals(390, $fixed->rows[0]['values']['net_salary']);
        $this->assertEquals(100, $fixed->summary['advance_salary']);
        $this->assertEquals(1590, $fixed->summary['net']);
        $beforeSecondRun = $fixed->rows;
        $migration->up();
        $this->assertSame($beforeSecondRun, $record->fresh()->rows);
        $migration->down();
        $this->assertSame($rows, $record->fresh()->rows);
        $this->assertSame($summary, $record->fresh()->summary);
        $this->assertSame($options, $record->fresh()->options);
    }

    private function import(string $token, array $rows)
    {
        $csv = fopen('php://temp', 'r+');
        foreach ($rows as $row) fputcsv($csv, $row);
        rewind($csv);
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('payroll.csv', stream_get_contents($csv));
        return $this->post('/_test/monthly-payroll/preview/'.$token.'/import', ['file' => $file], ['Accept' => 'application/json']);
    }

    private function previewValues(string $token, int $employeeId): ?array
    {
        $rows = Cache::get('monthly-payroll-preview:'.$token)['payloads'][0]['rows'];
        return collect($rows)->first(fn ($row) => (int) $row['attributes']['employee_id'] === $employeeId)['values'] ?? null;
    }

    private function october(int $employeeId): EmployeePayslip
    {
        return EmployeePayslip::where('employee_id', $employeeId)->where('salary_cycle', 'monthly')->where('salary_from', '2026-10-01')->firstOrFail();
    }

    public function test_import_overrides_the_preview_and_save_writes_the_same_values_to_the_payslip(): void
    {
        $this->abilities[] = 'edit_payroll';
        $this->allowMonthlyGeneration(3);
        $token = $this->previewToken();
        // 400 gross, 390 net, 10 bonus, 20 absence, 3.5 sell before the import.
        $this->import($token, [
            ['username', 'ប្រាក់ខែគោល', 'តម្លើង', 'មកយឺត', 'ពិន័យ', 'លក់', 'ផុស', 'លើកទឹកចិត្ត', 'ធ្វើការ', 'កំណត់ចំណាំ'],
            ['ky20', '$420', '១៥', '5', '2', '13.5', '', '30', '25.5', 'x'],
            ['សរុប', '', '', '', '', '', '', '', '', ''],
        ])->assertUnprocessable(); // The total label is in the username column, so it is not silently dropped.
        $this->import($token, [
            ['username', 'ប្រាក់ខែគោល', 'តម្លើង', 'មកយឺត', 'ពិន័យ', 'លក់', 'ផុស', 'លើកទឹកចិត្ត', 'ធ្វើការ', 'កំណត់ចំណាំ'],
            ['ky20', '$420', '១៥', '5', '2', '13.5', '', '30', '25.5', 'x'],
        ])->assertRedirect()->assertSessionHas('success', fn ($message) => str_contains($message, 'កំណត់ចំណាំ'));
        $values = $this->previewValues($token, 20);
        // Earnings +20 +15 +10 +20 bonus; deductions +5 +2.
        foreach (['basic_salary' => 420, 'increase' => 15, 'late' => 5, 'penalty' => 2, 'sell' => 13.5, 'bonus' => 30,
            'present_days' => 25.5, 'deduction' => 27, 'gross_salary' => 465, 'net_salary' => 448] as $field => $expected) {
            $this->assertEquals($expected, $values[$field], $field);
        }
        $root = sys_get_temp_dir().'/monthly-import-layout-'.bin2hex(random_bytes(5));
        mkdir($root.'/layouts', 0777, true);
        file_put_contents($root.'/layouts/master.blade.php', '@yield("main-content")');
        $this->app['view']->getFinder()->prependLocation($root);
        try {
            $this->get('/_test/monthly-payroll/preview/'.$token)->assertOk()->assertSee('data-payroll-preview-import', false)
                ->assertSee(__('index.monthly_payroll_import_badge'))->assertSee('$448.00');
        } finally {
            unlink($root.'/layouts/master.blade.php'); rmdir($root.'/layouts'); rmdir($root);
        }
        $this->assertNull($values['post']);
        $this->assertEquals(390, $this->october(20)->net_salary, 'Importing must not save anything');
        $this->assertDatabaseCount('monthly_payroll_records', 0);

        $this->postJson('/_test/monthly-payroll/preview/'.$token.'/save')->assertRedirect();
        $record = MonthlyPayrollRecord::firstOrFail();
        $this->assertEquals($values, collect($record->rows)->firstWhere('employee.id', 20)['values']);
        $this->assertSame([20], $record->options['imported_employee_ids']);
        $this->assertEquals(448, $this->october(20)->net_salary);
        $this->assertEquals(465, $this->october(20)->gross_salary);
    }

    public function test_import_uses_filled_totals_exactly(): void
    {
        $this->october(100)->update(['status' => 'generated']);
        $this->abilities[] = 'edit_payroll';
        $this->allowMonthlyGeneration(3);
        $token = $this->previewToken();
        $this->import($token, [['លេខ', 'កាត់', 'ប្រាក់សរុប', 'ប្រាក់ត្រូវបើក'], ['KY0020', '8', '1,500.00', '1234.56']])->assertRedirect();
        $values = $this->previewValues($token, 20);
        $this->assertEquals([8, 1500, 1234.56], [$values['deduction'], $values['gross_salary'], $values['net_salary']]);
        // A second file for another employee keeps the first import.
        $this->import($token, [['username', 'net_salary'], ['staff100', '77']])->assertRedirect();
        $this->assertEquals(1234.56, $this->previewValues($token, 20)['net_salary']);
        $this->assertEquals(77, $this->previewValues($token, 100)['net_salary']);
    }

    public function test_downloaded_template_can_be_imported_unchanged_without_changing_pay(): void
    {
        $this->october(100)->update(['status' => 'generated']);
        $this->abilities[] = 'edit_payroll';
        $this->allowMonthlyGeneration(4);
        $token = $this->previewToken();
        $this->import($token, [['username', 'net_salary'], ['staff100', '77']])->assertRedirect();
        $before = Cache::get('monthly-payroll-preview:'.$token)['payloads'][0];
        $path = $this->get('/_test/monthly-payroll/preview/'.$token.'/import-template')->assertOk()->baseResponse->getFile()->getPathname();
        $upload = new \Illuminate\Http\UploadedFile($path, 'payroll.xlsx', null, null, true);
        $this->post('/_test/monthly-payroll/preview/'.$token.'/import', ['file' => $upload], ['Accept' => 'application/json'])->assertRedirect();
        $after = Cache::get('monthly-payroll-preview:'.$token)['payloads'][0];
        $this->assertCount(2, $after['imports']);
        $this->assertEquals($before['summary'], $after['summary']);
        foreach ($before['rows'] as $index => $row) {
            foreach (['net_salary', 'gross_salary', 'deduction', 'sell', 'bonus'] as $field) {
                $this->assertEquals($row['values'][$field], $after['rows'][$index]['values'][$field], $field);
            }
        }
        $this->postJson('/_test/monthly-payroll/preview/'.$token.'/save')->assertRedirect();
        $this->assertEquals(77, $this->october(100)->net_salary);
    }

    public function test_template_has_only_the_requested_columns_and_keeps_an_earlier_imported_salary(): void
    {
        DB::table('users')->insert(['id' => 50, 'name' => 'No attendance', 'username' => 'ky50', 'branch_id' => 1]);
        $this->abilities[] = 'edit_payroll';
        $this->allowMonthlyGeneration(4);
        $token = $this->previewToken();
        $this->import($token, [['username', 'basic_salary', 'bonus'], ['ky50', '300', '10'], ['ky20', '420', '']])->assertRedirect();
        $before = $this->previewValues($token, 20);
        $path = $this->get('/_test/monthly-payroll/preview/'.$token.'/import-template')->assertOk()->baseResponse->getFile()->getPathname();
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet()->toArray();
        $this->assertSame(['username', 'ឈ្មោះខ្មែរ', 'ប្រាក់ខែគោល', 'តម្លើង', 'សម្រាក', 'ពិន័យ', 'សុំច្បាប់', 'ប្រាក់', 'ខ្ចីលុយ', 'កាត់', 'មិនឈប់', 'លក់', 'អ៊ុង',
            'សម្ភារ', 'fix', 'ផុស', 'លើកទឹកចិត្ត', 'ប្រាក់សរុប', 'ប្រាក់ត្រូវបើក'], $sheet[0]);
        $upload = new \Illuminate\Http\UploadedFile($path, 'payroll.xlsx', null, null, true);
        $this->post('/_test/monthly-payroll/preview/'.$token.'/import', ['file' => $upload], ['Accept' => 'application/json'])->assertRedirect();
        $this->assertEquals(310, $this->previewValues($token, 50)['net_salary']);
        $this->assertEquals($before, $this->previewValues($token, 20));
        $this->assertStringNotContainsString('ខ្ចីលុយ', session('success'));
        $this->import($token, [['username', 'ខ្ចីលុយ', 'fix'], ['ky20', '999', '7']])->assertRedirect()
            ->assertSessionHas('success', fn ($message) => str_contains($message, 'ខ្ចីលុយ'));
        $after = $this->previewValues($token, 20);
        $this->assertEquals([7, $before['advance_salary'], $before['net_salary'] + 7 - (float) $before['repair']],
            [$after['repair'], $after['advance_salary'], $after['net_salary']]);
    }

    public function test_an_unchanged_increase_is_not_imported_again(): void
    {
        $payload = ['branch_id' => 1, 'rows' => [[
            'attributes' => ['employee_id' => 20, 'status' => 'generated'], 'employee' => ['username' => 'ky20'],
            'values' => ['basic_salary' => 300, 'increase' => 20],
        ]]];
        $parse = fn ($increase, $extra = []) => app(\App\Services\Payroll\MonthlyPayrollImportService::class)
            ->parse([['username', 'basic_salary', 'តម្លើង'], ['ky20', 300, $increase]], [$payload + $extra])['imports'][1][20];
        $this->assertSame(['basic_salary' => 300.0], $parse(20));
        $this->assertSame(['basic_salary' => 300.0, 'increase' => 35.0], $parse(35));
        $this->assertSame(['basic_salary' => 300.0, 'increase' => 20.0], $parse(20, ['imports' => [20 => ['increase' => 20.0]]]));
    }

    public function test_direct_import_of_an_unknown_basic_salary_does_not_double_the_pay(): void
    {
        array_push($this->abilities, 'edit_payroll', 'generate_payroll');
        $this->allowMonthlyGeneration(2);
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('payroll.csv', "username,basic_salary\nky20,420\n");
        $response = $this->post('/_test/monthly-payroll/import', ['month' => '2026-10', 'branch_id' => 1, 'file' => $file],
            ['Accept' => 'application/json'])->assertRedirect();
        $values = $this->previewValues(basename(parse_url($response->headers->get('Location'), PHP_URL_PATH)), 20);
        $this->assertEquals([420, 420, 410], [$values['basic_salary'], $values['gross_salary'], $values['net_salary']]);
        $this->assertEmpty($values['increase']);
    }

    public function test_direct_import_keeps_basic_salary_and_increase_apart(): void
    {
        Schema::drop('salary_revise_histories');
        Schema::create('salary_revise_histories', function (Blueprint $table) {
            $table->id(); $table->softDeletes();
            foreach ((new \App\Models\SalaryReviseHistory())->getFillable() as $field) $table->string($field)->nullable();
        });
        DB::table('users')->insert(['id' => 50, 'name' => 'No salary', 'username' => 'ky50', 'branch_id' => 1]);
        DB::table('employee_salaries')->insert(['employee_id' => 20, 'monthly_basic_salary' => 400]);
        array_push($this->abilities, 'edit_payroll', 'generate_payroll');
        $this->allowMonthlyGeneration(5);
        $import = function (string $rows) {
            $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('payroll.csv', "username,ប្រាក់ខែគោល,តម្លើង,មិនឈប់\n".$rows);
            $response = $this->post('/_test/monthly-payroll/import', ['month' => '2026-10', 'branch_id' => 1, 'file' => $file],
                ['Accept' => 'application/json'])->assertRedirect();
            return basename(parse_url($response->headers->get('Location'), PHP_URL_PATH));
        };
        $parts = fn ($token, $id) => array_map('floatval', array_values(array_intersect_key(
            array_replace(['basic_salary' => 0, 'increase' => 0, 'gross_salary' => 0], $this->previewValues($token, $id)),
            ['basic_salary' => 1, 'increase' => 1, 'gross_salary' => 1])));
        // Only a higher basic salary: the difference from the system is this month's increase.
        $this->assertSame([400.0, 50.0, 450.0], $parts($import("ky20,450,,\n"), 20));
        $token = $import("ky50,220,20,20\nky20,380,20,\n");
        $this->assertSame([220.0, 20.0, 260.0], $parts($token, 50));
        $this->assertSame([380.0, 20.0, 400.0], $parts($token, 20));
        $root = sys_get_temp_dir().'/monthly-import-layout-'.bin2hex(random_bytes(5));
        mkdir($root.'/layouts', 0777, true);
        file_put_contents($root.'/layouts/master.blade.php', '@yield("main-content")');
        $this->app['view']->getFinder()->prependLocation($root);
        try {
            $this->get('/_test/monthly-payroll/preview/'.$token)->assertOk()->assertSee('verificationFullModal', false)
                ->assertSee('<td class="text-end text-nowrap">220.00<span class="text-success"> + 20.00</span></td>', false)
                ->assertSee('data-search="ky50  no salary" data-status="ok"', false);
        } finally {
            unlink($root.'/layouts/master.blade.php'); rmdir($root.'/layouts'); rmdir($root);
        }
        $this->postJson('/_test/monthly-payroll/preview/'.$token.'/save')->assertRedirect();
        $history = \App\Models\SalaryReviseHistory::where('employee_id', 50)->sole();
        $this->assertEquals([220, 20, 240], [$history->base_salary, $history->increment_amount, $history->revised_salary]);
    }

    public function test_imported_totals_are_checked_with_the_full_pay_formula(): void
    {
        $verify = fn ($values, $import) => app(\App\Services\Payroll\MonthlyPayrollImportService::class)->verify($values, $import);
        $row = ['basic_salary' => 220, 'increase' => 20, 'attendance_bonus' => 20, 'gross_salary' => 260, 'net_salary' => 260];
        $this->assertTrue($verify($row, ['gross_salary' => 260.0])['ok']);
        // Leave, loan and cut are separate, and the file total is rounded from 135.78.
        $row = ['basic_salary' => 250, 'increase' => 10, 'sell' => 23.25, 'iron' => 7.8, 'material' => 1.5, 'pay' => 16.77,
            'advance_salary' => 100, 'deduction' => 40, 'gross_salary' => 136, 'net_salary' => 136];
        $check = $verify($row, ['deduction' => 40.0, 'gross_salary' => 136.0]);
        $this->assertSame([true, true, 135.78], [$check['ok'], $check['rounded'], $check['expected']]);
        $this->assertFalse($verify(['gross_salary' => 137] + $row, ['deduction' => 40.0, 'gross_salary' => 137.0])['ok']);
        // A loan that is only in the file explains the total and is reported.
        $row = ['basic_salary' => 435, 'increase' => 15, 'advance_salary' => 0, 'gross_salary' => 400, 'net_salary' => 400];
        $this->assertFalse($verify($row, ['gross_salary' => 400.0])['ok']);
        $check = $verify($row, ['gross_salary' => 400.0, 'advance_salary' => 50.0]);
        $this->assertSame([true, 0.0], [$check['ok'], $check['system_loan']]);
        // Calculated totals: the deduction already contains leave and the loan that was deducted.
        $row = ['basic_salary' => 400, 'pay' => 10, 'advance_salary' => 100, 'deduction' => 65, 'gross_salary' => 400, 'net_salary' => 335,
            'deduction_breakdown' => ['salary_advance' => 50]];
        $this->assertTrue($verify($row, ['bonus' => 0.0])['ok']);
    }

    public function test_blank_commission_cells_are_zero_only_beside_an_imported_total(): void
    {
        $this->abilities[] = 'edit_payroll';
        $this->allowMonthlyGeneration(4);
        $token = $this->previewToken();
        // Employee 20 has 3.5 sell and 0.2 iron from the sales reports.
        $this->import($token, [['username', 'លក់', 'bonus', 'net_salary'], ['ky20', '', '12', '']])->assertRedirect();
        $this->assertEquals(3.5, $this->previewValues($token, 20)['sell']);
        $this->import($token, [['username', 'លក់', 'net_salary'], ['ky20', '', '193']])->assertRedirect();
        $values = $this->previewValues($token, 20);
        $this->assertEquals([0, .2, 193], [$values['sell'], $values['iron'], $values['net_salary']]);
        $this->postJson('/_test/monthly-payroll/preview/'.$token.'/save')->assertRedirect();
        $this->assertEquals(193, $this->october(20)->net_salary);
        $this->assertEquals(0, collect(MonthlyPayrollRecord::firstOrFail()->rows)->firstWhere('employee.id', 20)['values']['sell']);
    }

    public function test_imported_cut_is_separate_from_leave_and_the_salary_advance(): void
    {
        // 20 absence and a 100 salary advance are deducted before the import.
        $this->october(20)->update(['advance_salary' => 100, 'net_salary' => 290]);
        $this->abilities[] = 'edit_payroll';
        $this->allowMonthlyGeneration(4);
        $token = $this->previewToken();
        // A cut below the advance is accepted: 400 + 10 bonus - 15 leave - 100 advance - 30 cut.
        $this->import($token, [['username', 'ប្រាក់', 'កាត់'], ['ky20', '15', '30']])->assertRedirect();
        $values = $this->previewValues($token, 20);
        $this->assertEquals([100, 145], [$values['deduction_breakdown']['salary_advance'], $values['deduction']]);
        $this->assertEquals(290 + 120 - 145, $values['net_salary']);
        $row = app(MonthlyPayrollReportService::class)->sheetRow($values, $this->october(20), '$');
        $this->assertSame(['$30.00', '$15.00'], [$row['cut']['text'], $row['leave']['second']]);
        // No cut at all keeps the leave and the advance.
        $this->import($token, [['username', 'ប្រាក់', 'កាត់'], ['ky20', '15', '0']])->assertRedirect();
        $this->assertEquals(115, $this->previewValues($token, 20)['deduction']);
        $this->postJson('/_test/monthly-payroll/preview/'.$token.'/save')->assertRedirect();
        $this->assertEquals(100, $this->october(20)->advance_salary);
    }

    public function test_import_adds_an_employee_that_generation_left_out(): void
    {
        DB::table('users')->insert([
            ['id' => 50, 'name' => 'No attendance', 'username' => 'ky50', 'branch_id' => 1],
            ['id' => 51, 'name' => 'Elsewhere', 'username' => 'ky51', 'branch_id' => 2],
        ]);
        $this->abilities[] = 'edit_payroll';
        $this->allowMonthlyGeneration(3);
        $token = $this->previewToken();
        $this->import($token, [['username', 'basic_salary'], ['ky51', '300']])->assertUnprocessable();
        $this->import($token, [['username', 'bonus'], ['ky50', '10']])->assertUnprocessable();
        $this->import($token, [['username', 'basic_salary', 'bonus', 'penalty'], ['ky50', '300', '10', '4']])->assertRedirect();
        $this->assertEquals(306, $this->previewValues($token, 50)['net_salary']);
        $this->assertDatabaseMissing('employee_payslips', ['employee_id' => 50]);
        $this->postJson('/_test/monthly-payroll/preview/'.$token.'/save')->assertRedirect();
        $this->assertEquals(306, $this->october(50)->net_salary);
        $this->assertSame([50], MonthlyPayrollRecord::firstOrFail()->options['import_created_employee_ids']);
    }

    public function test_employees_without_a_salary_are_listed_with_zero_when_they_worked(): void
    {
        DB::table('users')->insert([
            ['id' => 50, 'name' => 'No salary', 'username' => 'ky50', 'branch_id' => 1, 'joining_date' => '2026-01-01', 'is_active' => 1, 'status' => 'verified'],
            ['id' => 51, 'name' => 'Did not work', 'username' => 'ky51', 'branch_id' => 1, 'joining_date' => '2026-01-01', 'is_active' => 1, 'status' => 'verified'],
            ['id' => 52, 'name' => 'Inactive', 'username' => 'ky52', 'branch_id' => 1, 'joining_date' => '2026-01-01', 'is_active' => 0, 'status' => 'verified'],
            ['id' => 53, 'name' => 'Joined later', 'username' => 'ky53', 'branch_id' => 1, 'joining_date' => '2026-11-01', 'is_active' => 1, 'status' => 'verified'],
            ['id' => 54, 'name' => 'Has salary', 'username' => 'ky54', 'branch_id' => 1, 'joining_date' => '2026-01-01', 'is_active' => 1, 'status' => 'verified'],
        ]);
        DB::table('employee_salaries')->insert(['employee_id' => 54, 'monthly_basic_salary' => 100]);
        foreach ([50, 52, 53, 54] as $id) foreach (['2026-10-05', '2026-10-06', '2026-10-06'] as $date) DB::table('attendances')->insert(['user_id' => $id, 'attendance_date' => $date]);
        $this->abilities[] = 'edit_payroll';
        $this->allowMonthlyGeneration(3);
        $token = $this->previewToken();
        $values = $this->previewValues($token, 50);
        $this->assertEquals([0, 0, 0, 2], [$values['gross_salary'], $values['net_salary'], $values['attendance_bonus'], $values['present_days']]);
        $listed = array_map(fn ($row) => (int) $row['attributes']['employee_id'], Cache::get('monthly-payroll-preview:'.$token)['payloads'][0]['rows']);
        $this->assertSame([50], array_values(array_intersect([50, 51, 52, 53, 54], $listed)));
        // A salary can still be entered for the month with the import.
        $this->import($token, [['username', 'basic_salary'], ['ky50', '300']])->assertRedirect();
        $this->assertEquals(300, $this->previewValues($token, 50)['net_salary']);
        $this->postJson('/_test/monthly-payroll/preview/'.$token.'/save')->assertRedirect();
        $this->assertEquals(300, $this->october(50)->net_salary);
    }

    public function test_import_rejects_the_whole_file_when_any_row_is_invalid_and_skips_paid_payroll(): void
    {
        $this->abilities[] = 'edit_payroll';
        $this->october(101)->update(['status' => 'paid']);
        $this->allowMonthlyGeneration(3);
        $token = $this->previewToken();
        $head = ['username', 'basic_salary', 'deduction'];
        foreach ([
            [$head, ['ky20', 'abc', '']], [$head, ['ky20', '-5', '']], [$head, ['nobody', '5', '']],
            [$head, ['ky20', '5', ''], ['KY20', '6', '']], [$head, ['ky20', '', '']], [['name', 'x'], ['ky20', '5']],
            [['username', 'bonus', 'bonus'], ['ky20', '5', '6']],
        ] as $rows) {
            $this->import($token, $rows)->assertUnprocessable();
        }
        // This reaches the calculation and would make net pay negative.
        $this->import($token, [$head, ['ky20', '400', '5000']])->assertUnprocessable();
        $this->assertArrayNotHasKey('imports', Cache::get('monthly-payroll-preview:'.$token)['payloads'][0]);
        $this->import($token, [$head, ['ky20', '500', ''], ['staff101', '500', '']])->assertRedirect()
            ->assertSessionHas('success', fn ($message) => str_contains($message, '1 employees were skipped'));
        $this->assertEquals(100, $this->previewValues($token, 101)['net_salary']);
        $this->assertEquals(490, $this->previewValues($token, 20)['net_salary']);
    }

    public function test_import_requires_the_edit_permission_and_the_preview_owner(): void
    {
        $this->allowMonthlyGeneration(1);
        $token = $this->previewToken();
        $rows = [['username', 'net_salary'], ['ky20', '1']];
        $this->import($token, $rows)->assertForbidden();
        $this->getJson('/_test/monthly-payroll/preview/'.$token.'/import-template')->assertForbidden();
        $this->abilities[] = 'edit_payroll';
        $this->actingAs(User::findOrFail(20));
        $this->import($token, $rows)->assertForbidden();
    }
}
