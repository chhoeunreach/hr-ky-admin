<?php

namespace Tests\Feature;

use App\Http\Middleware\SPAuthGateMW;
use App\Http\Middleware\VerifyAppSecurityAccess;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Laravel\Passport\Passport;
use Laravel\Passport\Token;
use Tests\TestCase;

class LiveMapStatusTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.sqlite.database' => ':memory:', 'cache.default' => 'array']);
        DB::purge('sqlite');
        $this->withoutMiddleware([VerifyAppSecurityAccess::class, SPAuthGateMW::class]);
        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(0, 10));

        DB::unprepared(<<<'SQL'
            CREATE TABLE app_settings (slug TEXT PRIMARY KEY, name TEXT, status INTEGER, value TEXT, created_at TEXT, updated_at TEXT);
            CREATE TABLE branches (id INTEGER PRIMARY KEY, name TEXT, branch_location_latitude REAL, branch_location_longitude REAL);
            CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, branch_id INTEGER, department_id INTEGER, is_active INTEGER, status TEXT, online_status INTEGER, deleted_at TEXT, office_time_id INTEGER DEFAULT 1, workspace_type INTEGER DEFAULT 1);
            CREATE TABLE attendances (id INTEGER PRIMARY KEY, user_id INTEGER, attendance_date TEXT, check_in_at TEXT, check_out_at TEXT, check_in_latitude REAL, check_in_longitude REAL, updated_at TEXT);
            CREATE TABLE office_times (id INTEGER PRIMARY KEY, opening_time TEXT, closing_time TEXT);
            CREATE TABLE oauth_access_tokens (id TEXT PRIMARY KEY, user_id INTEGER, revoked INTEGER, expires_at TEXT, created_at TEXT, updated_at TEXT);
            INSERT INTO office_times VALUES (1, '21:00:00', '05:00:00');
            INSERT INTO branches VALUES (1, 'HQ', 11.55, 104.92), (2, 'Branch B', 11.56, 104.92);
            INSERT INTO users (id, name, branch_id, department_id, is_active, status, online_status, deleted_at) VALUES
                (1, 'Outside', 1, NULL, 1, 'verified', 0, NULL),
                (2, 'Inside', 1, NULL, 1, 'verified', 0, NULL),
                (3, 'Stale', 1, NULL, 1, 'verified', 1, NULL),
                (4, 'Offline without attendance', 1, NULL, 1, 'verified', 0, NULL),
                (5, 'Online without attendance', 1, NULL, 1, 'verified', 1, NULL),
                (6, 'Other branch', 2, NULL, 1, 'verified', 1, NULL),
                (7, 'Inactive', 1, NULL, 0, 'verified', 1, NULL);
            INSERT INTO attendances VALUES
                (11, 1, '2026-12-09', '21:00:00', NULL, 11.55, 104.92, '2026-12-09 21:00:00'),
                (12, 2, '2026-12-10', '00:01:00', NULL, 11.55, 104.92, '2026-12-10 00:01:00'),
                (13, 3, '2026-12-09', '21:00:00', NULL, 11.55, 104.92, '2026-12-09 21:00:00'),
                (14, 1, '2026-12-09', '08:00:00', '12:00:00', 11.55, 104.92, '2026-12-09 12:00:00');
            SQL);

        (require database_path('migrations/2026_12_11_140000_add_last_activity_at_to_oauth_access_tokens.php'))->up();
        DB::table('oauth_access_tokens')->insert([
            ['id' => 'recent-1', 'user_id' => 1, 'revoked' => 0, 'expires_at' => '2026-12-10 01:10:00', 'last_activity_at' => '2026-12-10 00:09:00'],
            ['id' => 'recent-2', 'user_id' => 2, 'revoked' => 0, 'expires_at' => '2026-12-10 01:10:00', 'last_activity_at' => '2026-12-10 00:09:00'],
            ['id' => 'stale-3', 'user_id' => 3, 'revoked' => 0, 'expires_at' => '2026-12-10 01:10:00', 'last_activity_at' => '2026-12-09 23:00:00'],
            ['id' => 'revoked-4', 'user_id' => 4, 'revoked' => 1, 'expires_at' => '2026-12-10 01:10:00', 'last_activity_at' => '2026-12-10 00:09:00'],
            ['id' => 'expired-5', 'user_id' => 5, 'revoked' => 0, 'expires_at' => '2026-12-10 00:09:00', 'last_activity_at' => '2026-12-10 00:09:00'],
        ]);
        (require database_path('migrations/2026_12_10_000002_create_employee_presence_tables.php'))->up();
        (require database_path('migrations/2026_12_10_000008_add_accuracy_to_employee_presence_states.php'))->up();
        DB::table('app_settings')->where('slug', 'presence-tracking')->update(['status' => 1]);
        DB::unprepared(<<<'SQL'
            INSERT INTO employee_presence_states (user_id, attendance_id, status, last_ping_at, last_latitude, last_longitude, last_accuracy_m) VALUES
                (1, 11, 'outside', '2026-12-10 00:09:00', 11.56, 104.92, 10),
                (2, 12, 'inside', '2026-12-10 00:08:00', 11.55, 104.92, 15),
                (3, 13, 'outside', '2026-12-09 23:39:00', 11.56, 104.92, 20);
            SQL);

        $reviewer = new User(['name' => 'HR reviewer', 'branch_id' => 1]);
        $reviewer->id = 99;
        $reviewer->setRelation('role', new Role(['slug' => 'hr']));
        $this->actingAs($reviewer);
        Cache::put('role', ['hr']);
        Gate::define('list_employee', fn () => true);
        Gate::define('view_employee_presence', fn () => true);
    }

    public function test_live_map_lists_each_authorized_employee_once_and_uses_fresh_zone_data(): void
    {
        $payload = $this->getJson(route('admin.live-map.locations'))->assertOk()
            ->assertJsonPath('is_live', true)->assertJsonCount(5, 'locations')->json('locations');
        $locations = collect($payload)->keyBy('employee_id');

        $this->assertSame('outside', $locations[1]['presence_status']);
        $this->assertSame(10, $locations[1]['accuracy']);
        $this->assertSame(11.56, $locations[1]['latitude']);
        $this->assertSame('inside', $locations[2]['presence_status']);
        $this->assertNull($locations[3]['presence_status']);
        // A stale ping keeps its last GPS position, labelled as GPS, without a current zone.
        $this->assertSame('gps', $locations[3]['location_source']);
        $this->assertSame(11.56, $locations[3]['latitude']);
        $this->assertSame('gps', $locations[1]['location_source']);
        $this->assertSame('signal_lost', $locations[3]['work_status']);
        $this->assertSame('not_checked_in', $locations[4]['work_status']);
        $this->assertFalse($locations[4]['is_online']);
        $this->assertFalse($locations[3]['is_online']);
        $this->assertFalse($locations[5]['is_online']);
        $this->assertTrue($locations[1]['is_online']);
        $this->assertSame(2, $locations->where('is_online', true)->count());

        $this->getJson(route('admin.live-map.locations', ['branch_id' => 2]))->assertOk()->assertJsonCount(0, 'locations');

        DB::table('employee_presence_states')->where('user_id', 2)->update(['last_accuracy_m' => null]);
        $this->getJson(route('admin.live-map.locations', ['employee_id' => 2]))->assertOk()
            ->assertJsonPath('locations.0.presence_status', 'unknown');

        DB::table('attendances')->where('id', 11)->update(['check_out_at' => '00:10:00']);
        $this->getJson(route('admin.live-map.locations', ['employee_id' => 1]))->assertOk()
            ->assertJsonPath('locations.0.presence_status', null)
            ->assertJsonPath('locations.0.work_status', 'work_finished');
    }

    public function test_live_map_distinguishes_waiting_for_gps_from_a_finished_shift(): void
    {
        DB::table('employee_presence_states')->where('user_id', 1)->delete();
        $this->getJson(route('admin.live-map.locations', ['employee_id' => 1]))->assertOk()
            ->assertJsonPath('locations.0.work_status', 'waiting_for_gps')
            ->assertJsonPath('locations.0.presence_status', null);

        $this->travelTo(now()->setTime(5, 0));
        $this->getJson(route('admin.live-map.locations', ['employee_id' => 1]))->assertOk()
            ->assertJsonPath('locations.0.work_status', 'work_finished')
            ->assertJsonPath('locations.0.presence_status', null);
        $this->getJson(route('admin.live-map.locations', ['employee_id' => 4]))->assertOk()
            ->assertJsonPath('locations.0.work_status', 'not_checked_in');
    }

    public function test_app_heartbeat_updates_the_current_api_token(): void
    {
        DB::table('oauth_access_tokens')->insert([
            'id' => 'heartbeat-token',
            'user_id' => 99,
            'revoked' => 0,
            'expires_at' => now()->addHour(),
            'last_activity_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $user = auth()->user();
        $token = Token::query()->findOrFail('heartbeat-token');
        Passport::actingAs($user);
        $user->withAccessToken($token);

        $this->postJson('/api/app/heartbeat')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertNotNull(DB::table('oauth_access_tokens')->where('id', 'heartbeat-token')->value('last_activity_at'));
    }

    public function test_historical_check_in_pins_do_not_inherit_live_gps_status(): void
    {
        $this->getJson(route('admin.live-map.locations', ['date' => '2026-12-09', 'employee_id' => 1]))->assertOk()
            ->assertJsonPath('is_live', false)->assertJsonCount(2, 'locations')
            ->assertJsonPath('locations.0.presence_status', null)->assertJsonPath('locations.0.latitude', 11.55);
    }
}
