<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\ContractRenewalAppointment;
use App\Models\EmployeeContract;
use App\Models\EmployeeContractHistory;
use App\Models\EmployeeProfile;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class ContractRenewalTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app_security.enabled' => false]);
        // Own in-memory database: other tests leave differently shaped tables
        // (for example users without username) in the shared SQLite file.
        config(['database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');

        if (!Schema::hasTable('admins')) {
            Schema::create('admins', function (Blueprint $table) {
                $table->id();
                $table->string('name')->nullable();
                $table->string('email')->nullable();
                $table->string('username')->nullable();
                $table->string('password')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('companies')) {
            Schema::create('companies', function (Blueprint $table) {
                $table->id();
                $table->string('name')->nullable();
                $table->string('logo')->nullable();
                $table->timestamps();
            });
            DB::table('companies')->insert([
                'id' => 1,
                'name' => 'KY HR',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if (!Schema::hasTable('theme_settings')) {
            Schema::create('theme_settings', function (Blueprint $table) {
                $table->id();
                $table->string('theme_mode')->default('light');
                $table->timestamps();
            });
            DB::table('theme_settings')->insert([
                'theme_mode' => 'light',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if (!Schema::hasTable('branches')) {
            Schema::create('branches', function (Blueprint $table) {
                $table->id();
                $table->string('name')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('departments')) {
            Schema::create('departments', function (Blueprint $table) {
                $table->id();
                $table->string('dept_name')->nullable();
                $table->unsignedBigInteger('branch_id')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('posts')) {
            Schema::create('posts', function (Blueprint $table) {
                $table->id();
                $table->string('post_name')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('english_name')->nullable();
                $table->string('username')->nullable();
                $table->string('email')->nullable();
                $table->string('password')->nullable();
                $table->string('employee_code')->nullable();
                $table->string('phone')->nullable();
                $table->string('employment_type')->nullable();
                $table->date('joining_date')->nullable();
                $table->unsignedBigInteger('branch_id')->nullable();
                $table->unsignedBigInteger('department_id')->nullable();
                $table->unsignedBigInteger('post_id')->nullable();
                $table->unsignedBigInteger('role_id')->nullable();
                $table->boolean('is_active')->default(true);
                $table->softDeletes();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('employee_profiles')) {
            Schema::create('employee_profiles', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('employee_id')->unique();
                $table->string('probation_period')->nullable();
                $table->date('probation_end_date')->nullable();
                $table->date('contract_start_date')->nullable();
                $table->date('contract_end_date')->nullable();
                $table->decimal('current_base_salary', 15, 2)->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('employee_contracts')) {
            Schema::create('employee_contracts', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('employee_id')->unique();
                $table->string('contract_no')->nullable();
                $table->string('contract_type', 30)->nullable();
                $table->date('contract_date')->nullable();
                $table->string('main_contract_period')->nullable();
                $table->date('contract_start_date')->nullable();
                $table->date('contract_end_date')->nullable();
                $table->decimal('monthly_salary', 15, 2)->nullable();
                $table->json('attachments')->nullable();
                $table->string('status')->default('active');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        } elseif (!Schema::hasColumn('employee_contracts', 'contract_type')) {
            Schema::table('employee_contracts', function (Blueprint $table) {
                $table->string('contract_type', 30)->nullable();
            });
        }

        if (!Schema::hasTable('employee_contract_histories')) {
            Schema::create('employee_contract_histories', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('employee_id');
                $table->unsignedBigInteger('employee_contract_id')->nullable();
                $table->string('action');
                $table->json('snapshot')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('contract_renewal_appointments')) {
            Schema::create('contract_renewal_appointments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('employee_id');
                $table->unsignedBigInteger('employee_contract_id')->nullable();
                $table->string('contract_type', 30)->default('fdc');
                $table->date('contract_end_date')->nullable();
                $table->string('status', 30)->default('scheduled');
                $table->dateTime('meeting_at')->nullable();
                $table->dateTime('previous_meeting_at')->nullable();
                $table->string('meeting_location', 255)->nullable();
                $table->string('hr_contact_name', 191)->nullable();
                $table->text('meeting_note')->nullable();
                $table->text('reschedule_reason')->nullable();
                $table->unsignedSmallInteger('reschedule_count')->default(0);
                $table->timestamp('employee_ack_at')->nullable();
                $table->text('employee_note')->nullable();
                $table->dateTime('employee_preferred_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamp('last_reminded_at')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('contract_renewal_appointment_logs')) {
            Schema::create('contract_renewal_appointment_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('appointment_id');
                $table->string('action', 40);
                $table->dateTime('old_meeting_at')->nullable();
                $table->dateTime('new_meeting_at')->nullable();
                $table->text('reason')->nullable();
                $table->string('actor_type', 20)->default('admin');
                $table->unsignedBigInteger('actor_id')->nullable();
                $table->string('actor_name', 191)->nullable();
                $table->timestamps();
            });
        }
    }

    public function test_hr_can_schedule_reschedule_and_complete_contract_renewal_while_employee_views_and_responds(): void
    {
        Gate::before(fn () => true);

        $admin = Admin::firstOrCreate(
            ['id' => 1],
            ['name' => 'HR Manager', 'email' => 'hr@test.com', 'username' => 'hradmin', 'is_active' => true]
        );
        $this->actingAs($admin, 'admin');

        $employee = User::create([
            'name' => 'Sok Dara',
            'username' => 'sokdara',
            'employee_code' => 'EMP-0099',
            'employment_type' => 'contract',
            'joining_date' => Carbon::today()->subMonths(11)->toDateString(),
            'is_active' => true,
        ]);

        $endDate = Carbon::today()->addDays(12);
        $contract = EmployeeContract::create([
            'employee_id' => $employee->id,
            'contract_no' => 'CON-00099',
            'contract_type' => 'fdc',
            'main_contract_period' => '1 Year',
            'contract_start_date' => Carbon::today()->subMonths(11)->toDateString(),
            'contract_end_date' => $endDate->toDateString(),
            'monthly_salary' => 450.00,
            'status' => 'active',
        ]);

        // 1. Admin index shows expiring employee
        $this->get(route('admin.contract-renewals.index'))
            ->assertOk()
            ->assertSee('Sok Dara')
            ->assertSee('CON-00099');

        // 2. HR schedules initial meeting
        $firstMeeting = Carbon::tomorrow()->setTime(10, 0);
        $this->postJson(route('admin.contract-renewals.schedule', $employee->id), [
            'contract_type' => 'fdc',
            'contract_end_date' => $endDate->toDateString(),
            'meeting_at' => $firstMeeting->format('Y-m-d\TH:i'),
            'meeting_location' => 'HQ HR Room 2',
            'hr_contact_name' => 'HR Sophea',
            'meeting_note' => 'Bring original ID card',
        ])
            ->assertOk()
            ->assertJson(['status' => true]);

        $appointment = ContractRenewalAppointment::firstOrFail();
        $this->assertSame(ContractRenewalAppointment::STATUS_SCHEDULED, $appointment->status);
        $this->assertSame(0, $appointment->reschedule_count);

        // 3. HR reschedules the meeting
        $secondMeeting = Carbon::tomorrow()->addDays(2)->setTime(14, 30);
        $this->postJson(route('admin.contract-renewals.reschedule', $appointment->id), [
            'meeting_at' => $secondMeeting->format('Y-m-d\TH:i'),
            'meeting_location' => 'HQ Meeting Room B',
            'reschedule_reason' => 'HR Manager attending branch audit',
        ])
            ->assertOk()
            ->assertJson(['status' => true]);

        $appointment->refresh();
        $this->assertSame(ContractRenewalAppointment::STATUS_RESCHEDULED, $appointment->status);
        $this->assertSame(1, $appointment->reschedule_count);
        $this->assertSame('HR Manager attending branch audit', $appointment->reschedule_reason);
        $this->assertSame($firstMeeting->format('Y-m-d H:i'), $appointment->previous_meeting_at->format('Y-m-d H:i'));
        $this->assertSame($secondMeeting->format('Y-m-d H:i'), $appointment->meeting_at->format('Y-m-d H:i'));

        // 4. Signed URL view for Employee shows expiring warning + rescheduled date + reason
        $signedUrl = URL::temporarySignedRoute('employee.contract.signed', now()->addDay(), ['employee' => $employee->id]);
        $this->get($signedUrl)
            ->assertOk()
            ->assertSee('Sok Dara')
            ->assertSee('CON-00099')
            ->assertSee('HR Manager attending branch audit')
            ->assertSee($secondMeeting->format('d/m/Y H:i'))
            ->assertSee($firstMeeting->format('d/m/Y H:i'));

        // 5. Logged-in Employee web view & Acknowledge + Request Reschedule
        $this->actingAs($employee, 'web');
        $this->get(route('employee.contract.my'))
            ->assertOk()
            ->assertSee('CON-00099');

        $this->post(route('employee.contract.acknowledge'), [
            'appointment_id' => $appointment->id,
        ])->assertRedirect();

        $appointment->refresh();
        $this->assertSame(ContractRenewalAppointment::STATUS_ACKNOWLEDGED, $appointment->status);
        $this->assertNotNull($appointment->employee_ack_at);

        // 6. Mobile API endpoint check
        $this->actingAs($employee, 'api');
        $this->getJson('/api/users/my-contract')
            ->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.contract.contract_no', 'CON-00099')
            ->assertJsonPath('data.appointment.reschedule_count', 1);

        $this->postJson('/api/users/my-contract/request-reschedule', [
            'appointment_id' => $appointment->id,
            'preferred_at' => Carbon::tomorrow()->addDays(3)->setTime(9, 0)->format('Y-m-d H:i:s'),
            'employee_note' => 'Have customer delivery at 14:30',
        ])
            ->assertOk()
            ->assertJsonPath('appointment_status', ContractRenewalAppointment::STATUS_RESCHEDULE_REQUESTED);

        // 7. Admin completes & renews the contract for 1 more year with salary increment
        $this->actingAs($admin, 'admin');
        $newStart = $endDate->copy()->addDay();
        $newEnd = $newStart->copy()->addYear()->subDay();

        $this->postJson(route('admin.contract-renewals.complete', $appointment->id), [
            'renew_contract' => 1,
            'new_contract_type' => 'fdc',
            'new_contract_start_date' => $newStart->toDateString(),
            'new_contract_end_date' => $newEnd->toDateString(),
            'new_contract_period' => '1 Year (Renewed)',
            'new_monthly_salary' => 500,
            'completion_note' => 'Good performance, renewed 1 year',
        ])
            ->assertOk()
            ->assertJson(['status' => true]);

        $appointment->refresh();
        $contract->refresh();
        $this->assertSame(ContractRenewalAppointment::STATUS_COMPLETED, $appointment->status);
        $this->assertSame($newEnd->toDateString(), $contract->contract_end_date->toDateString());
        $this->assertSame('500.00', number_format((float) $contract->monthly_salary, 2, '.', ''));
        $this->assertDatabaseHas('employee_contract_histories', [
            'employee_id' => $employee->id,
            'action' => 'renewed',
        ]);
        $this->assertGreaterThanOrEqual(4, $appointment->logs()->count());

        // 8. Reminder command runs cleanly
        $this->artisan('contract-renewals:send-reminders')->assertExitCode(0);
    }

    public function test_contract_renewal_routes_forbid_unauthorized_users(): void
    {
        Gate::before(fn () => false);

        $admin = Admin::firstOrCreate(
            ['id' => 1],
            ['name' => 'No Perm Admin', 'email' => 'noperm@test.com', 'username' => 'noperm', 'is_active' => true]
        );
        $this->actingAs($admin, 'admin');

        $employee = User::create([
            'name' => 'Restricted Emp',
            'username' => 'restemp',
            'is_active' => true,
        ]);

        $this->get(route('admin.contract-renewals.index'))->assertForbidden();
        $this->postJson(route('admin.contract-renewals.schedule', $employee->id), [])->assertForbidden();

        // Mobile API also enforces role permission
        config(['mobile_permissions' => require __DIR__.'/../../config/mobile_permissions.php']);
        $this->actingAs($employee, 'api');
        $this->getJson('/api/users/my-contract')->assertForbidden();
    }

    public function test_role_permission_catalog_and_migration_register_all_new_functions(): void
    {
        if (!Schema::hasTable('permission_group_types')) {
            Schema::create('permission_group_types', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('slug');
            });
        }
        if (!Schema::hasTable('permission_groups')) {
            Schema::create('permission_groups', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->integer('group_type_id')->default(1);
            });
        }
        if (!Schema::hasTable('permissions')) {
            Schema::create('permissions', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('permission_key')->unique();
                $table->integer('permission_groups_id')->default(1);
            });
        }

        $migration = require __DIR__.'/../../database/migrations/2026_12_13_000002_add_contract_renewal_and_schedule_permissions.php';
        $migration->up();

        $expectedKeys = [
            'contract_renewal.view',
            'contract_renewal.schedule',
            'contract_renewal.manage',
            'list_telegram_schedule',
            'create_telegram_schedule',
            'edit_telegram_schedule',
            'delete_telegram_schedule',
            'send_telegram_schedule',
            'mobile.function.EmployeeContract.show',
            'mobile.function.EmployeeContract.acknowledge',
            'mobile.function.EmployeeContract.requestReschedule',
        ];

        $dbKeys = DB::table('permissions')->pluck('permission_key')->all();
        foreach ($expectedKeys as $key) {
            $this->assertContains($key, $dbKeys, "Missing permission key {$key} in DB migration");
        }

        $mobileFuncs = config('mobile_permissions.functions');
        $this->assertSame(['profile', 'mobile.function.EmployeeContract.show'], $mobileFuncs['EmployeeContractApiController@show']);
        $this->assertSame(['profile', 'mobile.function.EmployeeContract.acknowledge'], $mobileFuncs['EmployeeContractApiController@acknowledge']);
        $this->assertSame(['profile', 'mobile.function.EmployeeContract.requestReschedule'], $mobileFuncs['EmployeeContractApiController@requestReschedule']);
    }
}
