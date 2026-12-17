<?php

namespace Tests\Feature;

use App\Events\PresenceLocationUpdated;
use App\Events\LocationUpdated;
use App\Http\Middleware\MobileFunctionPermission;
use App\Http\Middleware\SPAuthGateMW;
use App\Http\Middleware\VerifyAppSecurityAccess;
use App\Models\EmployeePresenceEvent;
use App\Models\EmployeePresenceState;
use App\Models\TelegramGroup;
use App\Models\User;
use App\Services\Attendance\PresenceService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PresenceTelegramTest extends TestCase
{
    private PresenceService $presence;
    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
            'logging.default' => 'null',
            'services.telegram.bot_token' => 'fixture-bot-token',
        ]);
        DB::purge('sqlite');
        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(10, 0));
        Event::fake([PresenceLocationUpdated::class, LocationUpdated::class]);
        Http::preventStrayRequests();

        DB::unprepared(<<<'SQL'
            CREATE TABLE app_settings (slug TEXT PRIMARY KEY, name TEXT, status INTEGER, value TEXT, created_at TEXT, updated_at TEXT);
            CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, workspace_type INTEGER, branch_id INTEGER, deleted_at TEXT, is_active INTEGER DEFAULT 1);
            CREATE TABLE branches (id INTEGER PRIMARY KEY, name TEXT, branch_location_latitude REAL, branch_location_longitude REAL, presence_radius_meters INTEGER);
            CREATE TABLE attendances (id INTEGER PRIMARY KEY, user_id INTEGER, attendance_date TEXT, check_in_at TEXT, check_out_at TEXT, office_time_id INTEGER);
            CREATE TABLE office_times (id INTEGER PRIMARY KEY, opening_time TEXT, closing_time TEXT);
            CREATE TABLE employee_locations (id INTEGER PRIMARY KEY AUTOINCREMENT, employee_id INTEGER, latitude REAL, longitude REAL, created_at TEXT, updated_at TEXT);
            CREATE TABLE telegram_groups (id INTEGER PRIMARY KEY, chat_ids TEXT, event_keys TEXT, send_for_all INTEGER, send_location INTEGER, is_active INTEGER);
            SQL);

        foreach ([
            '2026_12_10_000002_create_employee_presence_tables.php',
            '2026_12_10_000005_create_employee_presence_locations_table.php',
            '2026_12_10_000008_add_accuracy_to_employee_presence_states.php',
        ] as $migration) {
            (require database_path('migrations/' . $migration))->up();
        }

        DB::table('app_settings')->where('slug', PresenceService::SETTING_SLUG)->update(['status' => 1]);
        DB::table('users')->insert(['id' => 9, 'name' => 'Test employee', 'workspace_type' => User::OFFICE, 'branch_id' => 1]);
        DB::table('branches')->insert([
            'id' => 1, 'name' => 'Office', 'branch_location_latitude' => 11.55,
            'branch_location_longitude' => 104.92, 'presence_radius_meters' => 100,
        ]);
        DB::table('attendances')->insert([
            'id' => 10, 'user_id' => 9, 'attendance_date' => '2026-12-10',
            'check_in_at' => '08:00:00', 'office_time_id' => 1,
        ]);
        DB::table('office_times')->insert(['id' => 1, 'opening_time' => '08:00:00', 'closing_time' => '17:00:00']);
        DB::table('telegram_groups')->insert([
            'chat_ids' => json_encode(['-1001', '-1002']),
            'event_keys' => json_encode([TelegramGroup::EVENT_PRESENCE_OUTSIDE_ZONE]),
            'send_for_all' => 1, 'send_location' => 1, 'is_active' => 1,
        ]);

        $this->employee = User::findOrFail(9);
        $this->presence = app(PresenceService::class);
    }

    /**
     * PresenceService caches lookups for one request, so each call here gets a
     * fresh instance, as a new request or sweep run would.
     */
    private function presence(): PresenceService
    {
        return $this->presence = app(PresenceService::class);
    }

    public function test_outside_alert_is_one_named_map_and_only_retries_the_chat_that_failed(): void
    {
        $secondChatFails = true;
        Http::fake(function (Request $request) use (&$secondChatFails) {
            return $secondChatFails && (string) $request['chat_id'] === '-1002'
                ? Http::response(['ok' => false, 'description' => 'Temporary failure'], 500)
                : Http::response(['ok' => true, 'result' => ['message_id' => 1]]);
        });

        $result = $this->presence()->handlePing($this->employee, 11.56, 104.92, 10);
        $this->assertSame('outside', $result['status']);
        $this->assertNull(EmployeePresenceEvent::sole()->telegram_sent_at);
        $this->assertNull(EmployeePresenceState::sole()->outside_alerted_at);
        // One map for the first chat; a map and its text fallback for the failing chat.
        $this->assertSame([['sendVenue', '-1001'], ['sendVenue', '-1002'], ['sendMessage', '-1002']], $this->sentCalls());
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/sendVenue')
            && $request['title'] === '⚠️ Test employee'
            && str_contains($request['address'], '1112m / រង្វង់ 100m')
            && str_contains($request['address'], 'Office')
            && $request['reply_markup']['inline_keyboard'][0][0]['url'] === route('admin.live-map', ['employee_id' => 9, 'date' => '2026-12-10']));

        $secondChatFails = false;
        $this->travel(61)->seconds();
        $this->assertSame(1, $this->presence()->sweep()['outside_alerts']);
        $this->assertNotNull(EmployeePresenceEvent::sole()->telegram_sent_at);
        $this->assertNotNull(EmployeePresenceState::sole()->outside_alerted_at);
        $this->assertSame(['sendVenue', '-1002'], $this->sentCalls()[3]);

        $this->presence()->handlePing($this->employee, 11.57, 104.92, 10);
        $this->assertSame(0, $this->presence()->sweep()['outside_alerts']);
        Http::assertSentCount(4);
    }

    public function test_returned_and_signal_lost_alerts_are_single_maps_naming_the_employee(): void
    {
        Http::fake(['*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
        $this->subscribeOneChat();

        $this->presence()->handlePing($this->employee, 11.56, 104.92, 10);
        $this->travel(25)->minutes();
        $this->presence()->handlePing($this->employee, 11.55, 104.92, 10);
        $this->travel(31)->minutes();
        $this->assertSame(1, $this->presence()->sweep()['signal_lost_alerts']);

        $this->assertSame(array_fill(0, 3, ['sendVenue', '-1001']), $this->sentCalls());
        Http::assertSent(fn (Request $request) => $request['title'] === '✅ Test employee'
            && str_contains($request['address'], 'នៅក្រៅ 25 នាទី'));
        Http::assertSent(fn (Request $request) => $request['title'] === '📵 Test employee'
            && str_contains($request['address'], 'ទីតាំងចុងក្រោយ 10:25'));
    }

    public function test_rejected_map_falls_back_to_one_text_message_with_a_map_link(): void
    {
        $this->subscribeOneChat();
        DB::table('users')->update(['name' => 'A & <B>']);
        Http::fake(fn (Request $request) => str_ends_with($request->url(), '/sendVenue')
            ? Http::response(['ok' => false, 'description' => 'Bad Request: BUTTON_URL_INVALID'], 400)
            : Http::response(['ok' => true, 'result' => ['message_id' => 1]]));

        $this->presence()->handlePing($this->employee->fresh(), 11.56, 104.92, 10);

        $this->assertSame([['sendVenue', '-1001'], ['sendMessage', '-1001']], $this->sentCalls());
        $this->assertNotNull(EmployeePresenceEvent::sole()->telegram_sent_at);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/sendMessage')
            && str_contains($request['text'], 'A &amp; &lt;B&gt;')
            && str_contains($request['text'], 'maps?q=11.56,104.92')
            && str_contains($request['text'], e(route('admin.live-map', ['employee_id' => 9, 'date' => '2026-12-10']))));
    }

    public function test_chat_with_locations_turned_off_receives_only_text(): void
    {
        Http::fake(['*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
        $this->subscribeOneChat(sendLocation: 0);

        $this->presence()->handlePing($this->employee, 11.56, 104.92, 10);

        $this->assertSame([['sendMessage', '-1001']], $this->sentCalls());
        Http::assertNotSent(fn (Request $request) => str_contains($request['text'], 'maps?q='));
    }

    private function subscribeOneChat(int $sendLocation = 1): void
    {
        DB::table('telegram_groups')->update([
            'chat_ids' => json_encode(['-1001']),
            'event_keys' => json_encode([
                TelegramGroup::EVENT_PRESENCE_OUTSIDE_ZONE,
                TelegramGroup::EVENT_PRESENCE_RETURNED,
                TelegramGroup::EVENT_PRESENCE_SIGNAL_LOST,
            ]),
            'send_location' => $sendLocation,
        ]);
    }

    private function sentCalls(): array
    {
        return Http::recorded()->map(fn (array $call) => [basename($call[0]->url()), (string) $call[0]['chat_id']])->values()->all();
    }

    public function test_sweep_skips_an_open_attendance_after_working_hours(): void
    {
        Http::fake();
        DB::table('office_times')->where('id', 1)->update(['closing_time' => '10:01:00']);
        DB::table('app_settings')->where('slug', PresenceService::SETTING_SLUG)
            ->update(['value' => json_encode(['grace_minutes' => 2, 'signal_lost_minutes' => 5])]);

        $this->presence()->handlePing($this->employee, 11.56, 104.92, 10);
        $this->travel(3)->minutes();
        $this->assertSame(['outside_alerts' => 0, 'signal_lost_alerts' => 0], $this->presence()->sweep());

        $this->travel(3)->minutes();
        $this->assertSame(['outside_alerts' => 0, 'signal_lost_alerts' => 0], $this->presence()->sweep());
        $this->assertSame(0, EmployeePresenceEvent::count());
        Http::assertNothingSent();
    }

    public function test_zone_requires_the_gps_accuracy_range_to_be_entirely_on_one_side_of_the_boundary(): void
    {
        Http::fake();
        $ping = fn (float $meters, ?float $accuracy) => $this->presence()->handlePing(
            $this->employee, 11.55 + rad2deg($meters / 6371000), 104.92, $accuracy
        );

        $this->assertSame('inside', $ping(0, 100)['status']);
        $this->assertSame('inside', $ping(85, 10)['status']);
        $this->assertSame('unknown', $ping(95, 10)['status']);
        $this->assertSame('unknown', $ping(105, 10)['status']);
        $this->assertSame('unknown', $ping(300, null)['status']);
        $this->assertSame('unknown', $ping(300, 0)['status']);
        $this->assertSame('unknown', $ping(300, 101)['status']);
        $this->assertSame(0, $this->presence()->sweep()['outside_alerts']);
        $this->assertSame(0, EmployeePresenceEvent::count());
        Http::assertNothingSent();

        $nearBoundary = $ping(100.3, 0.1);
        $this->assertSame('outside', $nearBoundary['status']);
        $this->assertSame(100, $nearBoundary['distance_meters']);
        $this->assertSame(1, EmployeePresenceEvent::count());
        $this->assertSame('unknown', $ping(105, 10)['status']);
        $this->assertSame('unknown', EmployeePresenceState::sole()->zoneStatus());
        $this->assertSame(1, EmployeePresenceEvent::count());
    }

    public function test_tracking_window_is_mandatory_and_stale_or_out_of_shift_locations_are_not_stored(): void
    {
        Http::fake();
        DB::table('app_settings')->where('slug', PresenceService::SETTING_SLUG)
            ->update(['value' => json_encode(['working_hours_only' => false, 'respect_approved_leave' => false])]);
        $this->assertSame(120, $this->presence()->configFor($this->employee)['tracking_valid_for_seconds']);

        $result = $this->presence()->handlePing($this->employee, 11.56, 104.92, 10, now()->subMinutes(3));
        $this->assertSame('unknown', $result['status']);
        $this->assertSame(0, DB::table('employee_presence_locations')->count());

        DB::unprepared("CREATE TABLE time_leaves (requested_by INTEGER, status TEXT, issue_date TEXT, start_time TEXT, end_time TEXT)");
        DB::table('time_leaves')->insert(['requested_by' => 9, 'status' => 'approved', 'issue_date' => now()->toDateString(), 'start_time' => '10:01:00', 'end_time' => '10:02:00']);
        $this->assertSame(60, $this->presence()->configFor($this->employee)['tracking_valid_for_seconds']);
        $this->travel(1)->minutes();
        $this->assertFalse($this->presence()->configFor($this->employee)['tracking']);
        $this->assertFalse($this->presence()->handlePing($this->employee, 11.56, 104.92, 10)['tracking']);
        $this->travel(1)->minutes();
        $this->assertTrue($this->presence()->configFor($this->employee)['tracking']);

        $this->travelTo(now()->setTime(17, 0));
        $this->assertFalse($this->presence()->configFor($this->employee)['tracking']);
        $this->assertFalse($this->presence()->handlePing($this->employee, 11.56, 104.92, 10)['tracking']);
        $this->assertSame(0, DB::table('employee_presence_locations')->count());
        Http::assertNothingSent();
    }

    public function test_overnight_shift_stops_on_a_holiday_and_at_the_scheduled_end(): void
    {
        $this->employee->company_id = 1;
        DB::unprepared(<<<'SQL'
            CREATE TABLE companies (id INTEGER PRIMARY KEY, weekend TEXT);
            CREATE TABLE holidays (company_id INTEGER, event_date TEXT, is_active INTEGER);
            INSERT INTO companies VALUES (1, '[]');
            INSERT INTO holidays VALUES (1, '2026-12-11', 1);
            SQL);
        DB::table('office_times')->where('id', 1)->update(['opening_time' => '21:00:00', 'closing_time' => '05:00:00']);
        DB::table('attendances')->where('id', 10)->update(['check_in_at' => '21:00:00']);

        $this->travelTo(now()->setTime(23, 59));
        $this->assertSame(60, $this->presence()->configFor($this->employee)['tracking_valid_for_seconds']);
        $this->travel(1)->minutes();
        $this->assertSame('day_off', $this->presence()->configFor($this->employee)['tracking_paused_reason']);

        DB::table('holidays')->update(['is_active' => 0]);
        $this->assertTrue($this->presence()->configFor($this->employee)['tracking']);
        $this->travelTo(now()->setTime(5, 0));
        $this->assertFalse($this->presence()->configFor($this->employee)['tracking']);
    }

    public function test_mobile_presence_endpoints_exchange_a_work_window_and_enforce_it_on_every_report(): void
    {
        Http::fake();
        $this->withoutMiddleware([VerifyAppSecurityAccess::class, SPAuthGateMW::class, MobileFunctionPermission::class]);
        $endpoint = '/api/employees/attendance/presence';
        $this->getJson($endpoint . '/config')->assertUnauthorized();
        $this->actingAs($this->employee, 'api');
        $this->travelTo(now()->setTime(16, 59));

        $this->getJson($endpoint . '/config')->assertOk()
            ->assertJsonPath('data.checked_in', true)
            ->assertJsonPath('data.attendance_id', 10)
            ->assertJsonPath('data.tracking', true)
            ->assertJsonPath('data.tracking_valid_for_seconds', 60);

        $report = ['latitude' => '11.55', 'longitude' => '104.92', 'accuracy' => '10.0'];
        $this->postJson($endpoint . '/ping', $report + ['captured_at' => now()->subMinutes(3)->utc()->toIso8601String()])
            ->assertOk()->assertJsonPath('data.status', 'unknown');
        $this->assertDatabaseCount('employee_presence_locations', 0);

        $freshReport = $report + ['captured_at' => now()->utc()->toIso8601String()];
        $this->postJson($endpoint . '/ping', $freshReport)->assertOk()->assertJsonPath('data.status', 'inside');
        $this->postJson('/api/users/location', $freshReport)->assertOk()
            ->assertJsonPath('data.presence_status', 'inside');
        $this->assertDatabaseCount('employee_presence_locations', 2);
        $this->assertDatabaseCount('employee_locations', 1);
        $outsideReport = [
            'latitude' => '11.56', 'longitude' => '104.92', 'accuracy' => '10.0',
            'captured_at' => now()->utc()->toIso8601String(),
        ];
        $this->postJson('/api/users/location', $outsideReport)->assertOk()
            ->assertJsonPath('data.presence_status', 'outside');
        $this->assertDatabaseCount('employee_presence_locations', 3);
        $this->assertDatabaseCount('employee_locations', 2);
        $this->postJson('/api/users/location', $report + ['captured_at' => now()->subMinutes(3)->utc()->toIso8601String()])
            ->assertUnprocessable();
        $this->assertDatabaseCount('employee_presence_locations', 3);
        $this->assertDatabaseCount('employee_locations', 2);

        $this->travel(1)->minutes();
        $this->getJson($endpoint . '/config')->assertOk()->assertJsonPath('data.checked_in', true)
            ->assertJsonPath('data.tracking', false)->assertJsonPath('data.tracking_valid_for_seconds', 0);
        $this->postJson($endpoint . '/ping', $freshReport)->assertOk()->assertJsonPath('data.tracking', false);
        DB::table('attendances')->where('id', 10)->update(['check_out_at' => '16:59:00']);
        $this->getJson($endpoint . '/config')->assertOk()->assertJsonPath('data.checked_in', false)
            ->assertJsonPath('data.tracking_valid_for_seconds', 0);
        $this->postJson($endpoint . '/ping', $freshReport)->assertOk()->assertJsonPath('data.tracking', false);
        $this->postJson('/api/location/update', $report + ['user_id' => $this->employee->id])->assertForbidden();
        $this->postJson('/api/users/location', $report)->assertForbidden();
        $this->postJson('/api/users/location', $report + ['captured_at' => now()->utc()->toIso8601String()])->assertForbidden();
        $this->assertDatabaseCount('employee_presence_locations', 3);
        $this->assertDatabaseCount('employee_locations', 2);
    }
}
