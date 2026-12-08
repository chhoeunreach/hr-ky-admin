<?php

namespace Tests\Feature;

use App\Models\EmployeePresenceEvent;
use App\Models\EmployeePresenceState;
use App\Models\TelegramGroup;
use App\Models\User;
use App\Services\Attendance\PresenceService;
use App\Services\TelegramService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class PresenceServiceTest extends TestCase
{
    private const BRANCH_LAT = 11.55;
    private const BRANCH_LNG = 104.92;

    private User $employee;
    /** @var list<array{0: string, 1: string}> */
    private array $telegramSent = [];
    private bool $onBranchRoute = false;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'presence_test',
            'database.connections.presence_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);
        $this->createSchema();

        DB::table('branches')->insert([
            'id' => 1, 'name' => 'HQ',
            'branch_location_latitude' => self::BRANCH_LAT,
            'branch_location_longitude' => self::BRANCH_LNG,
        ]);
        DB::table('attendance_settings')->insert(['slug' => 'attendance_location_radius', 'value' => '100', 'status' => 1]);
        DB::table('app_settings')->where('slug', PresenceService::SETTING_SLUG)->update(['status' => 1]);

        $this->employee = User::create([
            'name' => 'Sokha',
            'email' => 'sokha@example.test',
            'username' => 'sokha',
            'password' => bcrypt('secret'),
            'employee_code' => 'EMP-042',
            'branch_id' => 1,
            'workspace_type' => User::OFFICE,
            'online_status' => User::OFFLINE,
            'is_active' => 1,
            'status' => 'verified',
        ]);

        Carbon::setTestNow('2026-12-08 08:00:00');
        DB::table('attendances')->insert([
            'id' => 500,
            'user_id' => $this->employee->id,
            'attendance_date' => '2026-12-08',
            'check_in_at' => '07:55:00',
            'check_out_at' => null,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        DB::disconnect('presence_test');
        parent::tearDown();
    }

    private function service(): PresenceService
    {
        $telegram = Mockery::mock(TelegramService::class);
        $telegram->shouldReceive('sendToAction')->andReturnUsing(function ($event, $message) {
            $this->telegramSent[] = [$event, $message];

            return true;
        });
        $test = $this;

        return new class($telegram, $test) extends PresenceService {
            public function __construct(TelegramService $telegram, private readonly PresenceServiceTest $test)
            {
                parent::__construct($telegram);
            }

            protected function hasActiveBranchRoute(User $user, Carbon $now): bool
            {
                return $this->test->onBranchRoute();
            }
        };
    }

    public function onBranchRoute(): bool
    {
        return $this->onBranchRoute;
    }

    /** Ping [metersNorth] of the branch at [time]. */
    private function ping(string $time, float $metersNorth, ?float $accuracy = 10): array
    {
        Carbon::setTestNow('2026-12-08 '.$time);

        return $this->service()->handlePing(
            $this->employee->fresh(),
            self::BRANCH_LAT + $metersNorth / 111195,
            self::BRANCH_LNG,
            $accuracy,
        );
    }

    private function state(): EmployeePresenceState
    {
        return EmployeePresenceState::query()->where('user_id', $this->employee->id)->firstOrFail();
    }

    private function events(): array
    {
        return EmployeePresenceEvent::query()->orderBy('id')->pluck('event_type')->all();
    }

    private function sentEvents(): array
    {
        return array_column($this->telegramSent, 0);
    }

    public function test_config_tracks_only_checked_in_office_staff_when_enabled(): void
    {
        $config = $this->service()->configFor($this->employee);
        $this->assertTrue($config['enabled']);
        $this->assertTrue($config['tracking']);
        $this->assertSame(60, $config['ping_interval_seconds']);

        DB::table('attendances')->update(['check_out_at' => '17:00:00']);
        $this->assertFalse($this->service()->configFor($this->employee)['tracking']);
        $this->assertTrue($this->service()->configFor($this->employee)['enabled']);

        $this->employee->forceFill(['workspace_type' => User::FIELD])->save();
        $this->assertFalse($this->service()->configFor($this->employee)['enabled']);

        DB::table('app_settings')->update(['status' => 0]);
        $this->assertFalse($this->service()->configFor($this->employee->fresh())['enabled']);
    }

    public function test_inside_the_zone_records_nothing(): void
    {
        $result = $this->ping('08:01:00', 40);

        $this->assertTrue($result['tracking']);
        $this->assertSame(EmployeePresenceState::STATUS_INSIDE, $result['status']);
        $this->assertSame([], $this->events());
        $this->assertSame([], $this->telegramSent);
    }

    public function test_gps_noise_near_the_edge_counts_as_inside(): void
    {
        // 120 m away with 30 m accuracy: within 100 m radius + 30 m buffer.
        $this->assertSame(EmployeePresenceState::STATUS_INSIDE, $this->ping('08:01:00', 120, 30)['status']);
    }

    public function test_unreliable_fix_never_flips_inside_to_outside(): void
    {
        $this->ping('08:01:00', 10);
        $this->ping('08:02:00', 2000, 500);

        $this->assertSame(EmployeePresenceState::STATUS_INSIDE, $this->state()->status);
        $this->assertNotNull($this->state()->last_ping_at);
    }

    public function test_outside_past_grace_alerts_admin_once_then_returned(): void
    {
        $this->ping('08:01:00', 10);
        $this->ping('09:00:00', 1500);
        $this->ping('09:05:00', 1600);
        $this->assertSame([], $this->telegramSent, 'still within the 10 minute grace period');

        $this->ping('09:10:00', 1700);
        $this->ping('09:20:00', 1700);
        $this->assertSame([TelegramGroup::EVENT_PRESENCE_OUTSIDE_ZONE], $this->sentEvents());
        $this->assertStringContainsString('Sokha (EMP-042)', $this->telegramSent[0][1]);
        $this->assertStringContainsString('09:00', $this->telegramSent[0][1]);

        $this->ping('09:43:00', 20);
        $this->assertSame(
            [TelegramGroup::EVENT_PRESENCE_OUTSIDE_ZONE, TelegramGroup::EVENT_PRESENCE_RETURNED],
            $this->sentEvents()
        );
        $this->assertStringContainsString('43 នាទី', $this->telegramSent[1][1]);
        $this->assertSame([EmployeePresenceEvent::TYPE_LEFT_ZONE, EmployeePresenceEvent::TYPE_RETURNED], $this->events());
        $this->assertSame(EmployeePresenceState::STATUS_INSIDE, $this->state()->status);
    }

    public function test_short_trip_inside_grace_is_not_reported(): void
    {
        $this->ping('09:00:00', 1500);
        $this->ping('09:06:00', 30);

        $this->assertSame([], $this->events());
        $this->assertSame([], $this->telegramSent);
    }

    public function test_approved_time_leave_is_recorded_without_alert(): void
    {
        DB::table('time_leaves')->insert([
            'requested_by' => $this->employee->id,
            'issue_date' => '2026-12-08',
            'start_time' => '08:55:00',
            'end_time' => '10:00:00',
            'status' => 'approved',
        ]);

        $this->ping('09:00:00', 1500);
        $this->ping('09:15:00', 1500);
        $this->ping('09:50:00', 30);

        $this->assertSame([], $this->telegramSent);
        $this->assertSame([EmployeePresenceEvent::TYPE_LEFT_ZONE, EmployeePresenceEvent::TYPE_RETURNED], $this->events());
        $this->assertSame(
            PresenceService::EXEMPT_TIME_LEAVE,
            EmployeePresenceEvent::query()->where('event_type', EmployeePresenceEvent::TYPE_LEFT_ZONE)->value('exempt_reason')
        );
    }

    public function test_pending_time_leave_does_not_exempt(): void
    {
        DB::table('time_leaves')->insert([
            'requested_by' => $this->employee->id,
            'issue_date' => '2026-12-08',
            'start_time' => '08:55:00',
            'end_time' => '10:00:00',
            'status' => 'pending',
        ]);

        $this->ping('09:00:00', 1500);
        $this->ping('09:15:00', 1500);

        $this->assertSame([TelegramGroup::EVENT_PRESENCE_OUTSIDE_ZONE], $this->sentEvents());
    }

    public function test_branch_route_mission_is_exempt(): void
    {
        $this->onBranchRoute = true;
        $this->ping('09:00:00', 1500);
        $this->ping('09:15:00', 1500);

        $this->assertSame([], $this->telegramSent);
        $this->assertSame(PresenceService::EXEMPT_BRANCH_ROUTE, $this->state()->exempt_reason);
    }

    public function test_sweep_alerts_when_phone_goes_quiet_outside_and_on_signal_loss(): void
    {
        $this->ping('09:00:00', 1500);

        Carbon::setTestNow('2026-12-08 09:11:00');
        $counts = $this->service()->sweep();
        $this->assertSame(1, $counts['outside_alerts']);
        $this->assertSame(0, $counts['signal_lost_alerts']);

        Carbon::setTestNow('2026-12-08 09:16:00');
        $this->assertSame(1, $this->service()->sweep()['signal_lost_alerts']);
        Carbon::setTestNow('2026-12-08 09:30:00');
        $this->assertSame(0, $this->service()->sweep()['signal_lost_alerts'], 'signal lost is reported once');

        $this->assertSame(
            [TelegramGroup::EVENT_PRESENCE_OUTSIDE_ZONE, TelegramGroup::EVENT_PRESENCE_SIGNAL_LOST],
            $this->sentEvents()
        );

        $this->ping('09:31:00', 20);
        $this->assertContains(EmployeePresenceEvent::TYPE_SIGNAL_RESTORED, $this->events());
        $this->assertNull($this->state()->signal_lost_alerted_at);
    }

    public function test_phone_without_presence_support_is_never_reported_as_lost(): void
    {
        // An old app version never pings: there is no state row to sweep.
        Carbon::setTestNow('2026-12-08 12:00:00');
        $counts = $this->service()->sweep();

        $this->assertSame(0, $counts['signal_lost_alerts']);
        $this->assertSame([], $this->telegramSent);
    }

    public function test_check_out_stops_tracking_and_clears_state(): void
    {
        $this->ping('09:00:00', 1500);
        DB::table('attendances')->update(['check_out_at' => '09:05:00']);

        $this->assertFalse($this->ping('09:06:00', 1500)['tracking']);
        $this->assertSame(EmployeePresenceState::STATUS_UNKNOWN, $this->state()->status);
        $this->assertNull($this->state()->attendance_id);

        Carbon::setTestNow('2026-12-08 10:00:00');
        $this->assertSame(0, $this->service()->sweep()['outside_alerts']);
        $this->assertSame([], $this->telegramSent);
    }

    public function test_sweep_closes_state_after_checkout_without_ping(): void
    {
        $this->ping('09:00:00', 20);
        DB::table('attendances')->update(['check_out_at' => '17:00:00']);

        Carbon::setTestNow('2026-12-08 17:30:00');
        $counts = $this->service()->sweep();

        $this->assertSame(1, $counts['closed']);
        $this->assertSame(0, $counts['signal_lost_alerts']);
        $this->assertNull($this->state()->attendance_id);
    }

    public function test_disabled_feature_never_tracks_or_alerts(): void
    {
        DB::table('app_settings')->update(['status' => 0]);

        $this->assertFalse($this->ping('09:00:00', 1500)['tracking']);
        Carbon::setTestNow('2026-12-08 10:00:00');
        $this->service()->sweep();

        $this->assertSame([], $this->telegramSent);
        $this->assertSame(0, EmployeePresenceState::count());
    }

    public function test_custom_grace_minutes_from_admin_settings(): void
    {
        DB::table('app_settings')->update(['value' => json_encode(['grace_minutes' => 30, 'signal_lost_minutes' => 20])]);

        $this->ping('09:00:00', 1500);
        $this->ping('09:15:00', 1500);
        $this->assertSame([], $this->telegramSent);

        $this->ping('09:30:00', 1500);
        $this->assertSame([TelegramGroup::EVENT_PRESENCE_OUTSIDE_ZONE], $this->sentEvents());
    }

    public function test_admin_can_change_presence_settings(): void
    {
        $this->actingAs($this->employee);
        \Illuminate\Support\Facades\Gate::before(fn () => true);
        $request = \Illuminate\Http\Request::create('/admin/employee-presence/settings', 'POST', [
            'enabled' => '0',
            'grace_minutes' => '20',
            'signal_lost_minutes' => '30',
        ]);
        $this->app->instance('request', $request);

        app(\App\Http\Controllers\Web\EmployeePresenceController::class)->updateSettings($request);

        $settings = $this->service()->settings();
        $this->assertFalse($settings['enabled']);
        $this->assertSame(20, $settings['grace_minutes']);
        $this->assertSame(30, $settings['signal_lost_minutes']);
    }

    public function test_presence_routes_are_protected(): void
    {
        foreach (['admin.employee-presence.index', 'admin.employee-presence.settings'] as $name) {
            $route = \Illuminate\Support\Facades\Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, $name);
            $this->assertContains('admin.auth', $route->gatherMiddleware(), $name);
        }
        $ping = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())
            ->first(fn ($route) => $route->uri() === 'api/employees/attendance/presence/ping');
        $this->assertContains('auth:api', $ping->gatherMiddleware());
    }

    private function createSchema(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->double('branch_location_latitude')->nullable();
            $table->double('branch_location_longitude')->nullable();
        });
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('dept_name');
            $table->unsignedBigInteger('branch_id')->nullable();
        });
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('username')->nullable();
            $table->string('password')->nullable();
            $table->string('employee_code')->nullable();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->unsignedBigInteger('role_id')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->boolean('workspace_type')->default(User::OFFICE);
            $table->boolean('online_status')->default(User::OFFLINE);
            $table->boolean('is_active')->default(true);
            $table->string('status')->default('verified');
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('attendance_date');
            $table->time('check_in_at')->nullable();
            $table->time('check_out_at')->nullable();
        });
        Schema::create('time_leaves', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('requested_by');
            $table->date('issue_date');
            $table->time('start_time');
            $table->time('end_time');
            $table->string('status');
        });
        Schema::create('deliveries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('status');
        });
        Schema::create('attendance_settings', function (Blueprint $table) {
            $table->string('slug')->primary();
            $table->string('value')->nullable();
            $table->json('values')->nullable();
            $table->boolean('status')->default(true);
        });
        Schema::create('app_settings', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('slug');
            $table->text('value')->nullable();
            $table->boolean('status');
            $table->timestamps();
        });
        (require base_path('database/migrations/2026_12_08_000002_create_employee_presence_tables.php'))->up();
    }
}
