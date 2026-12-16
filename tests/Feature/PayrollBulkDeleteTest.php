<?php

namespace Tests\Feature;

use App\Http\Controllers\Web\EmployeeSalaryController;
use App\Models\EmployeePayslip;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PayrollBulkDeleteTest extends TestCase
{
    private array $abilities = ['delete_payroll'];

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
        Schema::create('users', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->integer('branch_id')->nullable(); $table->softDeletes();
        });
        Schema::create('employee_payslips', function (Blueprint $table) {
            $table->id();
            foreach ((new EmployeePayslip)->getFillable() as $field) $table->string($field)->nullable();
        });
        foreach (['employee_payslip_details', 'employee_payslip_additional_details'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id(); $table->integer('employee_payslip_id'); $table->integer('salary_component_id'); $table->decimal('amount', 15, 2);
            });
        }
        DB::table('users')->insert(['id' => 1, 'name' => 'Manager']);
        foreach ([1 => 'generated', 2 => 'generated', 3 => 'generated', 4 => 'paid', 5 => 'locked'] as $id => $status) {
            DB::table('employee_payslips')->insert(['id' => $id, 'employee_id' => 1, 'status' => $status]);
            foreach (['employee_payslip_details', 'employee_payslip_additional_details'] as $name) {
                DB::table($name)->insert(['employee_payslip_id' => $id, 'salary_component_id' => 1, 'amount' => 1]);
            }
        }
        $this->actingAs(User::findOrFail(1));
        Gate::before(fn ($user, $ability) => in_array($ability, $this->abilities, true));
        Route::delete('/_test/payroll/bulk-delete', [EmployeeSalaryController::class, 'bulkDeletePayroll']);
    }

    public function test_selected_payslips_and_their_details_are_deleted(): void
    {
        $this->deleteJson('/_test/payroll/bulk-delete', ['payslip_ids' => '1,3,3'])
            ->assertRedirect(route('admin.employee-salary.payroll'))->assertSessionHas('success', '2 payslips deleted successfully.');
        $this->assertSame([2, 4, 5], DB::table('employee_payslips')->pluck('id')->all());
        foreach (['employee_payslip_details', 'employee_payslip_additional_details'] as $name) {
            $this->assertEquals([2, 4, 5], DB::table($name)->pluck('employee_payslip_id')->all());
        }
    }

    public function test_nothing_is_deleted_when_any_payslip_is_paid_or_locked(): void
    {
        foreach (['1,4', '1,5', '999'] as $ids) {
            $this->deleteJson('/_test/payroll/bulk-delete', ['payslip_ids' => $ids])->assertSessionHas('danger');
        }
        $this->assertDatabaseCount('employee_payslips', 5);
        $this->assertDatabaseCount('employee_payslip_details', 5);
    }

    public function test_permission_and_valid_ids_are_required(): void
    {
        foreach (['', 'abc', '1,', '1 or 1'] as $ids) {
            $this->deleteJson('/_test/payroll/bulk-delete', ['payslip_ids' => $ids])->assertUnprocessable();
        }
        $this->abilities = [];
        $this->deleteJson('/_test/payroll/bulk-delete', ['payslip_ids' => '1'])->assertForbidden();
        $this->assertDatabaseCount('employee_payslips', 5);
    }
}
