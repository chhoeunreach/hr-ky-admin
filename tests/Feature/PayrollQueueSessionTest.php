<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Branch;
use App\Models\Department;
use App\Models\PayrollQueueSession;
use App\Models\PayrollQueueTicket;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class PayrollQueueSessionTest extends TestCase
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
        parent::setUp();

        DB::purge('sqlite');

        Schema::create('admins', function (Blueprint $t) {
            $t->id();
            $t->string('name')->default('Admin');
            $t->string('email')->default('admin@example.com');
            $t->string('username')->default('admin');
            $t->string('password')->default('password');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name')->default('Default Company');
            $t->timestamps();
        });

        Schema::create('theme_settings', function (Blueprint $t) {
            $t->id();
            $t->timestamps();
        });

        Schema::create('branches', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('departments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('branch_id')->nullable();
            $t->string('dept_name');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('branch_id')->nullable();
            $t->unsignedBigInteger('department_id')->nullable();
            $t->string('name')->default('User');
            $t->string('english_name')->nullable();
            $t->string('username')->default('user1');
            $t->string('employee_code')->nullable();
            $t->string('fcm_token')->nullable();
            $t->string('status')->default('verified');
            $t->boolean('is_active')->default(true);
            $t->softDeletes();
            $t->timestamps();
        });

        Schema::create('general_settings', function (Blueprint $t) {
            $t->id();
            $t->string('key');
            $t->string('value');
            $t->timestamps();
        });

        Schema::create('payroll_queue_sessions', function (Blueprint $t) {
            $t->id();
            $t->string('session_code', 50)->unique();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('branch_id')->nullable();
            $t->unsignedBigInteger('department_id')->nullable();
            $t->unsignedBigInteger('target_employee_id')->nullable();
            $t->string('month', 7);
            $t->string('title');
            $t->string('qr_token', 100)->unique();
            $t->string('status')->default('open');
            $t->unsignedInteger('max_active_serving')->default(5);
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });

        Schema::create('payroll_queue_tickets', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('session_id');
            $t->unsignedBigInteger('employee_id');
            $t->unsignedBigInteger('payslip_id')->nullable();
            $t->json('manual_payroll')->nullable();
            $t->string('ticket_number', 20);
            $t->unsignedInteger('counter_number')->nullable();
            $t->string('status')->default('waiting');
            $t->timestamp('joined_at')->nullable();
            $t->timestamp('called_at')->nullable();
            $t->timestamp('served_at')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->unsignedBigInteger('payment_method_id')->nullable();
            $t->decimal('net_amount_paid', 12, 2)->nullable();
            $t->unsignedBigInteger('disbursed_by')->nullable();
            $t->text('remarks')->nullable();
            $t->timestamps();
        });

        DB::table('branches')->insert([
            'id' => 1,
            'name' => 'Main Branch',
            'is_active' => true,
        ]);

        DB::table('departments')->insert([
            'id' => 1,
            'branch_id' => 1,
            'dept_name' => 'IT Department',
            'is_active' => true,
        ]);

        DB::table('users')->insert([
            'id' => 1,
            'company_id' => 1,
            'branch_id' => 1,
            'name' => 'Admin User',
            'username' => 'admin_test',
            'employee_code' => 'EMP001',
            'status' => 'verified',
            'is_active' => true,
        ]);

        $this->actingAs((new Admin)->forceFill(['id' => 1]), 'admin');
        Gate::before(fn () => true);
        $this->withoutExceptionHandling();
    }

    public function test_can_render_sessions_list_page(): void
    {
        $response = $this->get(route('admin.payroll-queue.sessions.index'));

        $response->assertOk();
        $response->assertSee('Payday Queue', false);
        $response->assertSee('payrollQueueTable', false);
        $response->assertSee('data-bs-toggle="modal" data-bs-target="#createSessionModal"', false);
        $response->assertSee('data-directory-live="false"', false);
    }

    public function test_can_create_new_payroll_queue_session(): void
    {
        $response = $this->post(route('admin.payroll-queue.sessions.store'), [
            'month' => '2026-11',
            'title' => 'Test Payday Session November',
            'branch_id' => 1,
            'max_active_serving' => 3,
            'status' => 'open',
        ]);

        $session = PayrollQueueSession::where('title', 'Test Payday Session November')->first();
        $this->assertNotNull($session);
        $this->assertSame('2026-11', $session->month);
        $this->assertSame(3, $session->max_active_serving);

        $response->assertRedirect(route('admin.payroll-queue.index', ['sessionId' => $session->id]));
    }

    public function test_list_filter_keeps_other_branches_available_in_the_create_form(): void
    {
        DB::table('branches')->insert(['id' => 2, 'name' => 'Second Branch']);
        DB::table('departments')->insert(['id' => 2, 'branch_id' => 2, 'dept_name' => 'Second Department']);
        $list = route('admin.payroll-queue.sessions.index', ['branch_id' => 1, 'search' => 'Existing']);

        $this->get($list)->assertOk()->assertSee('data-branch="2"', false);

        $this->withExceptionHandling()->from($list)->post(route('admin.payroll-queue.sessions.store'), [
            'month' => '2026-11',
            'title' => 'Retain this title',
            'branch_id' => 2,
            'department_id' => 2,
            'employee_code' => 'UNKNOWN',
            'max_active_serving' => 7,
            'status' => 'paused',
        ])->assertRedirect($list)->assertSessionHasErrorsIn('createPaydayQueue', 'employee_code');

        $this->get($list)->assertOk()
            ->assertSee('No active employee was found with that code.')
            ->assertSee('value="Retain this title"', false)
            ->assertSee('value="UNKNOWN"', false)
            ->assertSee("bootstrap.Modal.getOrCreateInstance(document.getElementById('createSessionModal')).show()", false);
        $this->assertDatabaseCount('payroll_queue_sessions', 0);

        $this->post(route('admin.payroll-queue.sessions.store'), [
            'month' => '2026-11',
            'title' => 'Retain this title',
            'branch_id' => 2,
            'department_id' => 2,
            'max_active_serving' => 7,
            'status' => 'paused',
        ])->assertRedirect();
        $this->get(route('admin.payroll-queue.sessions.index', ['branch_id' => 2, 'status' => 'paused']))
            ->assertOk()->assertSee('Retain this title');
        $this->get(route('admin.payroll-queue.sessions.index', ['branch_id' => 1]))
            ->assertOk()->assertDontSee('Retain this title');
    }

    public function test_can_render_dashboard_for_specific_session(): void
    {
        $session = PayrollQueueSession::create([
            'session_code' => 'PQS-TEST-SPECIFIC',
            'company_id' => 1,
            'month' => '2026-11',
            'title' => 'Specific Session For Dashboard Test',
            'qr_token' => Str::random(32),
            'status' => 'open',
            'max_active_serving' => 4,
            'created_by' => 1,
            'updated_by' => 1,
        ]);

        $response = $this->get(route('admin.payroll-queue.index', ['sessionId' => $session->id]));

        $response->assertOk();
        $response->assertSee('Specific Session For Dashboard Test');
        $response->assertSee('PQS-TEST-SPECIFIC');
    }

    public function test_can_view_session_details_via_ajax(): void
    {
        $session = PayrollQueueSession::create([
            'session_code' => 'PQS-TEST-AJAX',
            'company_id' => 1,
            'month' => '2026-11',
            'title' => 'AJAX Detail Test',
            'qr_token' => Str::random(32),
            'status' => 'open',
            'max_active_serving' => 5,
            'created_by' => 1,
            'updated_by' => 1,
        ]);

        $response = $this->getJson(route('admin.payroll-queue.sessions.show', ['sessionId' => $session->id]));

        $response->assertOk();
        $response->assertJson([
            'success' => true,
            'session' => [
                'id' => $session->id,
                'session_code' => 'PQS-TEST-AJAX',
                'title' => 'AJAX Detail Test',
            ],
        ]);
        $this->assertNotEmpty($response->json('qr_svg'));
        $this->assertNotEmpty($response->json('join_url'));
    }

    public function test_can_delete_payroll_queue_session_and_tickets(): void
    {
        $session = PayrollQueueSession::create([
            'session_code' => 'PQS-TEST-DELETE',
            'company_id' => 1,
            'month' => '2026-11',
            'title' => 'Session To Be Deleted',
            'qr_token' => Str::random(32),
            'status' => 'open',
            'max_active_serving' => 3,
            'created_by' => 1,
            'updated_by' => 1,
        ]);

        PayrollQueueTicket::create([
            'session_id' => $session->id,
            'employee_id' => 1,
            'ticket_number' => 'A-001',
            'status' => 'waiting',
            'joined_at' => now(),
        ]);

        $this->assertSame(1, PayrollQueueTicket::where('session_id', $session->id)->count());

        $response = $this->delete(route('admin.payroll-queue.sessions.destroy', ['sessionId' => $session->id]));

        $response->assertRedirect(route('admin.payroll-queue.sessions.index'));
        $this->assertNull(PayrollQueueSession::find($session->id));
        $this->assertSame(0, PayrollQueueTicket::where('session_id', $session->id)->count());
    }

    public function test_can_delete_payroll_queue_session_via_get_route(): void
    {
        $session = PayrollQueueSession::create([
            'session_code' => 'PQS-TEST-GET-DEL',
            'company_id' => 1,
            'month' => '2026-11',
            'title' => 'Session To Be Deleted via GET',
            'qr_token' => Str::random(32),
            'status' => 'open',
            'max_active_serving' => 3,
            'created_by' => 1,
            'updated_by' => 1,
        ]);

        $response = $this->get(route('admin.payroll-queue.sessions.delete', ['sessionId' => $session->id]));

        $response->assertRedirect(route('admin.payroll-queue.sessions.index'));
        $this->assertNull(PayrollQueueSession::find($session->id));
    }

    public function test_can_render_tv_display_page_with_single_line_counters_and_four_panels(): void
    {
        $session = PayrollQueueSession::create([
            'session_code' => 'PQS-TV-TEST',
            'company_id' => 1,
            'branch_id' => 1,
            'month' => '2026-11',
            'title' => 'Payday TV Display Screen',
            'qr_token' => Str::random(32),
            'status' => 'open',
            'max_active_serving' => 4,
            'created_by' => 1,
            'updated_by' => 1,
        ]);

        PayrollQueueTicket::create([
            'session_id' => $session->id,
            'employee_id' => 1,
            'ticket_number' => 'A-001',
            'status' => 'waiting',
            'joined_at' => now(),
        ]);

        $response = $this->get(route('admin.payroll-queue.display', ['sessionId' => $session->id]));

        $response->assertOk();
        $response->assertSee('tvCountersBar');
        $response->assertSee('SCAN QR');
        $response->assertSee('PENDING');
        $response->assertSee('WAITING');
        $response->assertSee('IN ROOM');
        $response->assertSee('DONE');
        $response->assertSee('A-001');
    }

    public function test_live_status_api_returns_structured_panels_data(): void
    {
        $session = PayrollQueueSession::create([
            'session_code' => 'PQS-LIVE-TEST',
            'company_id' => 1,
            'branch_id' => 1,
            'month' => '2026-11',
            'title' => 'Live Status Test',
            'qr_token' => Str::random(32),
            'status' => 'open',
            'max_active_serving' => 3,
            'created_by' => 1,
            'updated_by' => 1,
        ]);

        PayrollQueueTicket::create([
            'session_id' => $session->id,
            'employee_id' => 1,
            'ticket_number' => 'A-001',
            'counter_number' => 1,
            'status' => 'calling',
            'joined_at' => now(),
            'called_at' => now(),
        ]);

        $response = $this->getJson(route('admin.payroll-queue.live-status', ['sessionId' => $session->id]));

        $response->assertOk();
        $response->assertJson([
            'success' => true,
            'calling_ticket' => [
                'ticket_number' => 'A-001',
                'counter_number' => 1,
            ],
        ]);
        $this->assertNotEmpty($response->json('counters'));
        $this->assertArrayHasKey('in_room_tickets', $response->json());
        $this->assertArrayHasKey('waiting_tickets', $response->json());
        $this->assertArrayHasKey('done_tickets', $response->json());
        $this->assertArrayHasKey('pending_employees', $response->json());
    }

    public function test_dashboard_calls_the_selected_ticket_and_protects_busy_counters(): void
    {
        $session = PayrollQueueSession::create([
            'session_code' => 'PQS-COUNTERS',
            'month' => '2026-11',
            'title' => 'Counter test',
            'qr_token' => Str::random(32),
            'max_active_serving' => 8,
        ]);
        $first = $session->tickets()->create(['employee_id' => 1, 'ticket_number' => 'A-001', 'joined_at' => now()->subMinute()]);
        $selected = $session->tickets()->create(['employee_id' => 2, 'ticket_number' => 'A-002', 'joined_at' => now()]);

        $this->get(route('admin.payroll-queue.dashboard', ['sessionId' => $session->id]))
            ->assertOk()->assertSee('data-counter="8"', false);

        $callUrl = route('admin.payroll-queue.call-next', $session->id);
        $this->postJson($callUrl, ['counter_number' => 8, 'ticket_id' => $selected->id])
            ->assertOk()->assertJsonPath('ticket.id', $selected->id);
        $this->postJson($callUrl, ['counter_number' => 8])->assertUnprocessable();
        $this->postJson($callUrl, ['counter_number' => 9])->assertUnprocessable();
        $this->assertSame('waiting', $first->fresh()->status);
        $this->assertSame('calling', $selected->fresh()->status);

        $this->postJson(route('admin.payroll-queue.skip', $selected->id))->assertOk();
        $this->postJson(route('admin.payroll-queue.recall', $selected->id))->assertUnprocessable();
        $this->postJson($callUrl, ['counter_number' => 8, 'ticket_id' => $selected->id])->assertUnprocessable();
        $this->postJson($callUrl, ['counter_number' => 8])
            ->assertOk()->assertJsonPath('ticket.id', $first->id);

        $session->update(['status' => 'paused']);
        $this->postJson($callUrl, ['counter_number' => 1])->assertUnprocessable();
    }

    public function test_qr_join_review_and_payment_use_the_session_month(): void
    {
        $this->createPayrollPaymentTables();
        DB::table('employee_payslips')->insert([
            ['id' => 1, 'employee_id' => 1, 'salary_from' => '2026-10-01'],
            ['id' => 2, 'employee_id' => 1, 'salary_from' => '2026-11-01'],
        ]);
        DB::table('employee_payslips')->where('id', 2)->update([
            'gross_salary' => 380, 'absent_deduction' => 318.71, 'net_salary' => 61.29,
        ]);
        $session = PayrollQueueSession::create([
            'session_code' => 'PQS-PAYMENT',
            'branch_id' => 1,
            'month' => '2026-11',
            'title' => 'November payroll',
            'qr_token' => Str::random(32),
        ]);

        $join = route('payroll-queue.submit-join', $session->qr_token);
        $this->actingAs(User::findOrFail(1))->postJson($join)
            ->assertOk()->assertJsonPath('ticket.payslip_id', 2);
        $ticket = $session->tickets()->sole();
        $this->postJson($join)->assertOk()->assertJsonPath('ticket.id', $ticket->id);

        $this->actingAs((new Admin)->forceFill(['id' => 1]), 'admin');
        $call = route('admin.payroll-queue.call-next', $session->id);
        $this->postJson($call, ['counter_number' => 1])->assertOk();
        $this->postJson(route('admin.payroll-queue.skip', $ticket->id))->assertOk();
        $this->actingAs(User::findOrFail(1))->postJson($join)
            ->assertOk()->assertJsonPath('ticket.id', $ticket->id)->assertJsonPath('ticket.status', 'waiting');

        $this->actingAs((new Admin)->forceFill(['id' => 1]), 'admin');
        $this->postJson($call, ['counter_number' => 1])->assertOk();
        $ticket->update(['payslip_id' => 1]);
        $this->getJson(route('admin.payroll-queue.breakdown', $ticket->id))
            ->assertOk()->assertJsonPath('data.payslip.id', 2);
        $this->postJson(route('admin.payroll-queue.recall', $ticket->id))
            ->assertOk()->assertJsonPath('ticket.status', 'serving');

        $quickUpdate = route('admin.payroll-queue.quick-update', $ticket->id);
        $bonusChange = ['bonus' => 5, 'expected_bonus' => 0, 'expected_net' => 61.29];
        $this->postJson($quickUpdate, $bonusChange)->assertOk()->assertJsonPath('data.net_salary', 66.29);
        $this->postJson($quickUpdate, $bonusChange)->assertStatus(400);

        $breakdownUrl = route('admin.payroll-queue.breakdown', $ticket->id);
        $savedSummary = json_encode(['gross' => 380, 'net' => 66.29]);
        DB::table('monthly_payroll_records')->insert([
            'month' => '2026-11', 'branch_id' => 1, 'summary' => $savedSummary,
        ]);
        $revision = $this->getJson($breakdownUrl)
            ->assertJsonPath('data.can_quick_update', true)
            ->assertJsonPath('data.has_saved_monthly_report', true)
            ->assertJsonPath('data.deductions.leave', 318.71)
            ->assertJsonPath('data.earnings.basic_salary', 380)
            ->json('data.revision');
        $changes = ['expected_revision' => $revision, 'amounts' => ['leave' => 300, 'basic_salary' => 390, 'sell' => 10]];
        DB::table('employee_payslips')->where('id', 2)->update(['status' => 'locked']);
        $this->getJson($breakdownUrl)->assertJsonPath('data.can_quick_update', false);
        $this->postJson($quickUpdate, $changes)->assertStatus(400);
        DB::table('employee_payslips')->where('id', 2)->update(['status' => 'generated']);
        $updatedRevision = $this->postJson($quickUpdate, $changes)
            ->assertOk()
            ->assertJsonPath('data.deductions.leave', 300)
            ->assertJsonPath('data.earnings.sell', 10)
            ->assertJsonPath('data.earnings.basic_salary', 390)
            ->assertJsonPath('data.earnings.gross_total', 405)
            ->assertJsonPath('data.net_salary', 105)
            ->json('data.revision');
        $this->assertSame($savedSummary, DB::table('monthly_payroll_records')->value('summary'));
        $this->postJson($quickUpdate, $changes)->assertStatus(400);
        $this->withExceptionHandling();
        $this->postJson($quickUpdate, ['expected_revision' => $updatedRevision, 'amounts' => ['net_salary' => 1]])
            ->assertUnprocessable();
        $this->getJson($breakdownUrl)->assertJsonPath('data.revision', $updatedRevision);

        $payment = route('admin.payroll-queue.disburse', $ticket->id);
        $data = ['payment_method_id' => 1, 'paid_on' => '2026-11-20'];
        $this->postJson($payment, $data + ['expected_net' => 61.29])
            ->assertStatus(400)->assertJsonPath('success', false);
        $next = $session->tickets()->create(['employee_id' => 2, 'ticket_number' => 'A-002', 'joined_at' => now()]);
        $this->postJson($payment, $data + ['expected_net' => 105, 'expected_revision' => $revision])->assertStatus(400);
        $this->postJson($payment, $data + ['expected_net' => 105, 'expected_revision' => $updatedRevision])
            ->assertOk()
            ->assertJsonPath('ticket.status', 'paid')
            ->assertJsonPath('ticket.payslip_id', 2)
            ->assertJsonPath('next_ticket.id', $next->id)
            ->assertJsonPath('next_ticket.counter_number', 1);
        $this->postJson($payment, $data)->assertStatus(400)->assertJsonPath('success', false);
        $this->assertDatabaseHas('employee_payslips', ['id' => 1, 'status' => 'generated']);
        $this->assertDatabaseHas('employee_payslips', ['id' => 2, 'status' => 'paid']);
        $this->get(route('admin.payroll-queue.print-slip', $ticket->id))->assertOk()->assertSee('A-001');
    }

    public function test_imported_salary_rows_add_up_to_net_pay(): void
    {
        $this->createPayrollPaymentTables();
        $session = PayrollQueueSession::create(['session_code' => 'PQS-IMPORT', 'branch_id' => 1, 'month' => '2026-12',
            'title' => 'December payroll', 'qr_token' => Str::random(32)]);
        DB::table('employee_payslips')->insert(['id' => 1, 'employee_id' => 1, 'salary_from' => '2026-12-01',
            'gross_salary' => 430, 'net_salary' => 430,
            'queue_payroll_adjustments' => json_encode(['report' => ['increase' => 30], 'earnings' => ['basic_salary' => 400], 'gross_delta' => 430])]);
        $ticket = $session->tickets()->create(['employee_id' => 1, 'ticket_number' => 'A-001', 'joined_at' => now(),
            'status' => 'serving', 'counter_number' => 1]);
        $this->actingAs((new Admin)->forceFill(['id' => 1]), 'admin');
        $url = route('admin.payroll-queue.breakdown', $ticket->id);
        $update = route('admin.payroll-queue.quick-update', $ticket->id);
        $revision = $this->getJson($url)->assertOk()->assertJsonPath('data.earnings.basic_salary', 400)
            ->assertJsonPath('data.earnings.increase', 30)->assertJsonPath('data.earnings.gross_total', 430)
            ->assertJsonPath('data.difference', 0)->json('data.revision');
        $this->postJson($update, ['amounts' => ['increase' => 50], 'expected_revision' => $revision])->assertOk()
            ->assertJsonPath('data.earnings.increase', 50)->assertJsonPath('data.earnings.basic_salary', 400)
            ->assertJsonPath('data.net_salary', 450);
        $this->assertEquals(50, json_decode(DB::table('employee_payslips')->value('queue_payroll_adjustments'), true)['report']['increase']);

        // The imported total 136 is the pay after leave, loan and cut: 292.55 - 156.77 = 135.78.
        DB::table('employee_payslips')->update(['gross_salary' => 136, 'net_salary' => 136, 'advance_salary' => 100,
            'queue_payroll_adjustments' => json_encode(['report' => ['increase' => 10, 'pay' => 16.77],
                'earnings' => ['basic_salary' => 250, 'sell' => 23.25, 'iron' => 7.8, 'material' => 1.5],
                'deductions' => ['leave' => 16.77, 'other' => 40], 'gross_delta' => 136])]);
        $this->getJson($url)->assertJsonPath('data.earnings.gross_total', 292.55)->assertJsonPath('data.deductions.total', 156.77)
            ->assertJsonPath('data.net_salary', 136)->assertJsonPath('data.difference', 0.22);
        $ticket->update(['status' => 'paid', 'paid_at' => now()]);
        $this->get(route('admin.payroll-queue.print-slip', $ticket->id))->assertOk()->assertSee('Salary Increase')->assertSee('+$0.22');
        $ticket->update(['status' => 'serving', 'paid_at' => null]);

        // An increase entered in the system is part of the generated gross and is shown apart too.
        DB::table('employee_salaries')->insert(['employee_id' => 1, 'monthly_basic_salary' => 420]);
        DB::table('salary_revise_histories')->insert(['employee_id' => 1, 'date_from' => '2026-12-05', 'increment_amount' => 240]);
        DB::table('employee_payslips')->update(['gross_salary' => 420, 'net_salary' => 420, 'advance_salary' => 0, 'queue_payroll_adjustments' => null]);
        $this->getJson($url)->assertJsonPath('data.earnings.basic_salary', 400)->assertJsonPath('data.earnings.increase', 20)
            ->assertJsonPath('data.earnings.gross_total', 420)->assertJsonPath('data.difference', 0);
    }

    public function test_employee_can_join_and_be_paid_without_a_preexisting_payslip(): void
    {
        $this->createPayrollPaymentTables();
        $sessionAttributes = [
            'target_employee_id' => 1,
            'branch_id' => 1,
            'month' => '2026-12',
            'title' => 'December payroll',
        ];
        $session = PayrollQueueSession::create($sessionAttributes + [
            'session_code' => 'PQS-MANUAL',
            'qr_token' => Str::random(32),
        ]);
        $secondSession = PayrollQueueSession::create($sessionAttributes + [
            'session_code' => 'PQS-MANUAL-2',
            'qr_token' => Str::random(32),
        ]);
        $employee = User::findOrFail(1);
        $join = route('payroll-queue.submit-join', $session->qr_token);
        $this->actingAs($employee)->postJson($join)
            ->assertOk()->assertJsonPath('ticket.payslip_id', null);
        $ticket = $session->tickets()->sole();

        $this->actingAs((new Admin)->forceFill(['id' => 1]), 'admin');
        $this->postJson(route('admin.payroll-queue.call-next', $session->id), ['counter_number' => 1])->assertOk();
        $breakdown = route('admin.payroll-queue.breakdown', $ticket->id);
        $update = route('admin.payroll-queue.quick-update', $ticket->id);
        $payment = route('admin.payroll-queue.disburse', $ticket->id);
        $paymentDetails = ['payment_method_id' => 1, 'paid_on' => '2026-12-01'];
        $revision = $this->getJson($breakdown)->assertOk()
            ->assertJsonPath('data.manual_entry', true)
            ->assertJsonPath('data.payslip', null)
            ->assertJsonPath('data.can_disburse', false)
            ->json('data.revision');
        $this->postJson($payment, $paymentDetails + ['expected_revision' => $revision])->assertStatus(400);

        $entered = $this->postJson($update, ['amounts' => ['basic_salary' => 380, 'leave' => 318.71], 'expected_revision' => $revision])
            ->assertOk()->assertJsonPath('data.net_salary', 61.29)->assertJsonPath('data.can_disburse', true);
        $updatedRevision = $entered->json('data.revision');
        $this->assertDatabaseCount('employee_payslips', 0);
        $this->getJson($breakdown)->assertJsonPath('data.revision', $updatedRevision);
        $this->postJson($payment, $paymentDetails + ['expected_revision' => $revision])->assertStatus(400);
        $this->postJson($payment, $paymentDetails + ['expected_revision' => $updatedRevision])
            ->assertOk()->assertJsonPath('ticket.status', 'paid')->assertJsonPath('ticket.net_amount_paid', '61.29');
        $this->assertDatabaseHas('employee_payslips', [
            'employee_id' => 1, 'status' => 'paid', 'salary_from' => '2026-12-01',
            'salary_to' => '2026-12-31', 'net_salary' => 61.29,
        ]);
        $this->get(route('admin.payroll-queue.print-slip', $ticket->id))->assertOk()->assertSee('61.29');
        $this->postJson($payment, $paymentDetails + ['expected_revision' => $updatedRevision])->assertStatus(400);
        $this->actingAs($employee)->postJson(route('payroll-queue.submit-join', $secondSession->qr_token))
            ->assertOk()->assertJsonPath('status', 'already_paid');
    }

    private function createPayrollPaymentTables(): void
    {
        Schema::create('employee_payslips', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('employee_id');
            $table->string('salary_cycle')->default('monthly');
            $table->date('salary_from');
            $table->date('salary_to')->nullable();
            $table->decimal('tds')->default(0);
            $table->decimal('advance_salary')->default(0);
            $table->decimal('tada')->default(0);
            $table->boolean('attendance')->default(true);
            $table->boolean('include_tada')->default(true);
            $table->boolean('include_advance_salary')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('status')->default('generated');
            $table->decimal('gross_salary')->default(150);
            $table->decimal('bonus')->default(0);
            $table->decimal('absent_deduction')->default(0);
            $table->json('queue_payroll_adjustments')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->decimal('net_salary')->default(125);
            $table->date('paid_on')->nullable();
            $table->unsignedBigInteger('payment_method_id')->nullable();
            $table->timestamps();
        });
        foreach (['employee_payslip_details', 'employee_payslip_additional_details'] as $tableName) {
            Schema::create($tableName, fn (Blueprint $table) => $table->unsignedBigInteger('employee_payslip_id'));
        }
        Schema::create('sell_out_reports', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id');
            $table->string('service_type');
            $table->decimal('commission');
            $table->timestamps();
        });
        Schema::create('employee_salaries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('employee_id');
            $table->decimal('monthly_basic_salary')->default(0);
            $table->decimal('monthly_fixed_allowance')->default(0);
        });
        Schema::create('salary_revise_histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('employee_id');
            $table->date('date_from')->nullable();
            $table->boolean('date_automatic')->default(false);
            $table->decimal('increment_amount')->default(0);
            $table->decimal('base_monthly_salary')->nullable();
            $table->decimal('base_monthly_allowance')->nullable();
        });
        Schema::create('monthly_payroll_records', function (Blueprint $table) {
            $table->string('month');
            $table->unsignedBigInteger('branch_id');
            $table->json('summary')->nullable();
        });
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('status');
        });
        DB::table('payment_methods')->insert(['id' => 1, 'name' => 'Cash', 'status' => true]);
    }

    public function test_can_update_session_active_serving_counters_flexibly(): void
    {
        $this->actingAs((new Admin)->forceFill(['id' => 1]), 'admin');
        Gate::define('view_monthly_payroll', fn () => true);
        Gate::define('view_payroll_list', fn () => true);

        $session = PayrollQueueSession::create([
            'session_code' => 'PQS-FLEX-COUNTERS',
            'branch_id' => 1,
            'month' => '2026-11',
            'title' => 'Flex Counters Session',
            'qr_token' => Str::random(32),
            'max_active_serving' => 5,
        ]);

        $url = route('admin.payroll-queue.sessions.update-counters', ['sessionId' => $session->id]);

        // 1. Switch flexibly to ONLY ONE counter
        $res1 = $this->postJson($url, ['max_active_serving' => 1]);
        $res1->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('max_active_serving', 1);
        $this->assertCount(1, $res1->json('counters'));
        $this->assertEquals(1, $session->fresh()->max_active_serving);

        // 2. Switch flexibly to 3 counters
        $res2 = $this->postJson($url, ['max_active_serving' => 3]);
        $res2->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('max_active_serving', 3);
        $this->assertCount(3, $res2->json('counters'));
        $this->assertEquals(3, $session->fresh()->max_active_serving);

        // 3. Put an active ticket on counter 3
        $ticket = PayrollQueueTicket::create([
            'session_id' => $session->id,
            'employee_id' => 1,
            'ticket_number' => 'A-099',
            'counter_number' => 3,
            'status' => 'serving',
            'joined_at' => now(),
        ]);

        // Attempt to reduce to 2 counters while counter 3 is busy should be prevented (422)
        $res3 = $this->postJson($url, ['max_active_serving' => 2]);
        $res3->assertStatus(422)
            ->assertJsonPath('success', false);
        $this->assertEquals(3, $session->fresh()->max_active_serving);
    }

    public function test_admin_can_choose_an_employee_who_is_not_in_the_waiting_list(): void
    {
        Schema::create('employee_payslips', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('employee_id');
            $t->string('salary_cycle')->default('monthly');
            $t->date('salary_from');
            $t->string('status');
            $t->timestamps();
        });
        foreach ([2, 3, 4] as $id) {
            DB::table('users')->insert(['id' => $id, 'branch_id' => 1, 'name' => "Employee $id", 'username' => "emp$id"]);
        }
        DB::table('employee_payslips')->insert([
            'employee_id' => 4, 'salary_from' => '2026-11-01', 'status' => 'paid',
        ]);
        $session = PayrollQueueSession::create([
            'session_code' => 'PQS-CHOOSE', 'company_id' => 1, 'branch_id' => 1, 'month' => '2026-11',
            'title' => 'Choose', 'qr_token' => Str::random(32), 'status' => 'open', 'max_active_serving' => 2,
        ]);
        $url = route('admin.payroll-queue.choose-employee', ['sessionId' => $session->id]);

        $this->get(route('admin.payroll-queue.index', ['sessionId' => $session->id]))->assertOk()
            ->assertSee('id="chooseEmployeeModal"', false)->assertSee('data-employee-id="2"', false);

        $page = $this->get(route('admin.payroll-queue.index', ['sessionId' => $session->id]))->getContent();
        $this->assertStringContainsString('data-directory-table="queueInviteTable"', $page);
        $this->assertStringContainsString('<tbody id="inviteEmployeesContainer">', $page);

        // Straight to a counter, ahead of anyone waiting.
        $this->postJson($url, ['employee_id' => 1])->assertOk()->assertJsonPath('ticket.status', 'waiting');
        $this->postJson($url, ['employee_id' => 2, 'counter_number' => 1])->assertOk()
            ->assertJsonPath('ticket.status', 'calling')->assertJsonPath('ticket.counter_number', 1);

        // A busy or unknown counter must not leave a ticket behind.
        $this->postJson($url, ['employee_id' => 3, 'counter_number' => 1])->assertStatus(422);
        $this->postJson($url, ['employee_id' => 3, 'counter_number' => 9])->assertStatus(422);
        $this->assertDatabaseMissing('payroll_queue_tickets', ['employee_id' => 3]);

        // Already at a counter, or already paid.
        $this->postJson($url, ['employee_id' => 2])->assertStatus(422);
        $this->postJson($url, ['employee_id' => 4])->assertStatus(422);

        $html = $this->getJson(route('admin.payroll-queue.live-status', ['sessionId' => $session->id]))
            ->assertOk()->json('choose_employees_html');
        $rows = $this->getJson(route('admin.payroll-queue.live-status', ['sessionId' => $session->id]))->json('invite_employees_html');
        $this->assertStringStartsWith('<tr data-directory-key=', trim($rows));
        $this->assertStringNotContainsString('<table', $rows);
        $this->assertStringContainsString('data-employee-id="3"', $html);
        $this->assertStringNotContainsString('data-employee-id="1"', $html);
        $this->assertStringNotContainsString('data-employee-id="2"', $html);

        // Skipped employees can be chosen again.
        PayrollQueueTicket::where('employee_id', 2)->update(['status' => 'skipped', 'counter_number' => null]);
        $this->postJson($url, ['employee_id' => 2, 'counter_number' => 2])->assertOk()->assertJsonPath('ticket.counter_number', 2);

        $session->update(['status' => 'paused']);
        $this->postJson($url, ['employee_id' => 3])->assertStatus(422);
    }

    public function test_excel_columns_give_the_net_salary_payable_for_the_session_month(): void
    {
        Schema::create('employee_payslips', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('employee_id');
            $t->string('salary_cycle')->default('monthly');
            $t->date('salary_from');
            $t->string('status');
            $t->decimal('net_salary', 12, 2);
        });
        foreach (range(2, 5) as $id) {
            DB::table('users')->insert(['id' => $id, 'branch_id' => 1, 'name' => "Employee $id", 'username' => "emp$id"]);
        }
        $slip = fn ($id, $employee, $from, $status, $net) => DB::table('employee_payslips')->insert([
            'id' => $id, 'employee_id' => $employee, 'salary_from' => $from, 'status' => $status, 'net_salary' => $net,
        ]);
        $slip(1, 1, '2026-10-01', 'generated', 999);
        $slip(2, 1, '2026-11-01', 'generated', 450.25);
        $slip(3, 2, '2026-11-01', 'generated', 100);
        $slip(4, 2, '2026-11-01', 'paid', 200);
        $slip(5, 3, '2026-11-01', 'generated', 300);
        $slip(6, 3, '2026-11-01', 'review', 350);
        $session = PayrollQueueSession::create([
            'session_code' => 'PQS-NET', 'company_id' => 1, 'branch_id' => 1, 'month' => '2026-11',
            'title' => 'Net', 'qr_token' => Str::random(32), 'status' => 'open', 'max_active_serving' => 2,
        ]);
        $ticket = ['session_id' => $session->id, 'status' => 'waiting'];
        PayrollQueueTicket::create($ticket + ['employee_id' => 3, 'ticket_number' => 'A-001', 'payslip_id' => 6]);
        PayrollQueueTicket::create($ticket + ['employee_id' => 4, 'ticket_number' => 'A-002', 'manual_payroll' => ['net_salary' => 75.5]]);

        $columns = $this->getJson(route('admin.payroll-queue.employees.export-columns', ['sessionId' => $session->id]))
            ->assertOk()->json('columns');
        $this->assertSame(__('index.net_salary_payable'), $columns[0]['label']);
        // Employee 5 has no payroll yet, so is left out rather than exported as zero.
        $this->assertEquals([1 => 450.25, 2 => 200, 3 => 350, 4 => 75.5], $columns[0]['values']);

        $this->get(route('admin.payroll-queue.index', ['sessionId' => $session->id]))->assertOk()
            ->assertSee('data-directory-key="1"', false)->assertDontSee('450.25');
    }

    public function test_paid_list_has_a_toolbar_and_holds_every_paid_employee(): void
    {
        $session = PayrollQueueSession::create([
            'session_code' => 'PQS-PAID', 'company_id' => 1, 'branch_id' => 1, 'month' => '2026-11',
            'title' => 'Paid', 'qr_token' => Str::random(32), 'status' => 'open', 'max_active_serving' => 2,
        ]);
        Schema::create('payment_methods', fn (Blueprint $t) => $t->id());
        foreach (range(1, 60) as $i) {
            PayrollQueueTicket::create([
                'session_id' => $session->id, 'employee_id' => 1, 'ticket_number' => sprintf('A-%03d', $i),
                'status' => 'paid', 'paid_at' => now()->addMinutes($i), 'net_amount_paid' => 1000 + $i,
            ]);
        }

        $page = $this->get(route('admin.payroll-queue.index', ['sessionId' => $session->id]))->assertOk()
            ->assertSee('data-directory-table="queuePaidTable"', false)
            ->assertSee('<tbody id="paidEmployeesContainer">', false)->getContent();
        $this->assertSame(60, substr_count($page, 'btn-print-slip"'));

        $live = $this->getJson(route('admin.payroll-queue.live-status', ['sessionId' => $session->id]))->assertOk();
        $this->assertSame(60, substr_count($live->json('paid_employees_html'), 'btn-print-slip"'));
        $this->assertStringNotContainsString('<table', $live->json('paid_employees_html'));
        $this->assertStringContainsString('queueWaitingTable', $live->json('panels_html'));
        $this->assertStringNotContainsString('queuePaidTable', $live->json('panels_html'));

        $this->get(route('admin.payroll-queue.display', ['sessionId' => $session->id]))->assertOk()
            ->assertViewHas('done_tickets', fn ($tickets) => $tickets->count() === 50);
    }

    public function test_voice_stream_endpoint(): void
    {
        // 1. Without text returns 400
        $resNoText = $this->get('/api/v1/hr-queue/voice-stream');
        $resNoText->assertStatus(400);

        // 2. Pre-create cache file to test serving
        $text = 'សូមអញ្ជើញ';
        $hash = md5($text);
        $cacheDir = storage_path('app/queue_tts');
        if (!file_exists($cacheDir)) {
            mkdir($cacheDir, 0755, true);
        }
        $cacheFile = $cacheDir . '/' . $hash . '.mp3';
        file_put_contents($cacheFile, 'dummy-mp3-audio-content-more-than-500-bytes-' . str_repeat('A', 600));

        $resWithText = $this->get('/api/v1/hr-queue/voice-stream?text=' . urlencode($text));
        $resWithText->assertOk()
            ->assertHeader('Content-Type', 'audio/mpeg');

        if (file_exists($cacheFile)) {
            unlink($cacheFile);
        }
    }
}
