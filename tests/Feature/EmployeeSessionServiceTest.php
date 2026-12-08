<?php

namespace Tests\Feature;

use App\Models\EmployeeSessionEvent;
use App\Models\TelegramGroup;
use App\Models\User;
use App\Services\Auth\EmployeeSessionService;
use App\Services\TelegramService;
use Carbon\Carbon;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class EmployeeSessionServiceTest extends TestCase
{
    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'employee_session_test',
            'database.connections.employee_session_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'cache.default' => 'array',
        ]);
        $this->createSchema();

        DB::table('branches')->insert(['id' => 1, 'name' => 'HQ']);
        DB::table('departments')->insert(['id' => 10, 'dept_name' => 'Sales']);

        $this->employee = User::create([
            'name' => 'Sokha',
            'email' => 'sokha@example.test',
            'username' => 'sokha',
            'password' => bcrypt('secret'),
            'employee_code' => 'EMP-042',
            'branch_id' => 1,
            'department_id' => 10,
            'workspace_type' => User::OFFICE,
            'online_status' => User::OFFLINE,
            'is_active' => 1,
            'status' => 'verified',
        ]);
        $this->employee->forceFill(['uuid' => 'Old iPhone:abc'])->save();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        DB::disconnect('employee_session_test');
        parent::tearDown();
    }

    private function service(?TelegramService $telegram = null): EmployeeSessionService
    {
        return new EmployeeSessionService($telegram ?? Mockery::mock(TelegramService::class));
    }

    private function addToken(string $id, string $createdAt, bool $revoked = false, ?string $expiresAt = null, string $device = 'Phone', string $uuid = 'Phone:1'): void
    {
        DB::table('oauth_access_tokens')->insert([
            'id' => $id,
            'user_id' => $this->employee->id,
            'client_id' => 1,
            'name' => 'device-login:'.json_encode(['platform' => 'android', 'device_name' => $device, 'device_key' => hash('sha256', $uuid)]),
            'revoked' => $revoked,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
            'expires_at' => $expiresAt,
        ]);
    }

    private static function jwtFor(string $tokenId): string
    {
        $encode = fn (array $data) => rtrim(strtr(base64_encode(json_encode($data)), '+/', '-_'), '=');

        return $encode(['alg' => 'RS256']).'.'.$encode(['jti' => $tokenId]).'.signature';
    }

    public function test_previous_device_prefers_current_uuid_then_latest_known_phone(): void
    {
        DB::table('user_locations')->insert([
            ['user_id' => $this->employee->id, 'device_key' => hash('sha256', 'Old iPhone:abc'), 'device_name' => 'Old iPhone', 'updated_at' => '2026-12-01 08:00:00'],
            ['user_id' => $this->employee->id, 'device_key' => hash('sha256', 'Samsung:xyz'), 'device_name' => 'Samsung', 'updated_at' => '2026-12-05 08:00:00'],
        ]);

        $this->assertSame(
            ['key' => hash('sha256', 'Old iPhone:abc'), 'name' => 'Old iPhone'],
            $this->service()->previousDevice($this->employee)
        );

        // After an explicit logout users.uuid is empty: use the latest known phone.
        $this->employee->forceFill(['uuid' => null])->save();
        $this->assertSame(
            ['key' => hash('sha256', 'Samsung:xyz'), 'name' => 'Samsung'],
            $this->service()->previousDevice($this->employee->fresh())
        );
    }

    public function test_same_phone_login_is_not_a_switch(): void
    {
        $previous = ['key' => hash('sha256', 'Old iPhone:abc'), 'name' => 'Old iPhone'];

        $this->assertNull($this->service()->recordDeviceSwitch($this->employee, $previous, 'Old iPhone:abc', 'Old iPhone'));
        $this->assertNull($this->service()->recordDeviceSwitch($this->employee, null, 'New:1', 'New'));
        $this->assertSame(0, EmployeeSessionEvent::count());
    }

    public function test_switch_outside_work_hours_is_recorded_but_not_suspicious(): void
    {
        Carbon::setTestNow('2026-12-08 20:00:00');
        $previous = ['key' => hash('sha256', 'Old iPhone:abc'), 'name' => 'Old iPhone'];

        $event = $this->service()->recordDeviceSwitch($this->employee, $previous, 'Samsung:xyz', 'Samsung', '10.0.0.1');

        $this->assertNotNull($event);
        $this->assertFalse($event->is_suspicious);
        $this->assertSame([], $event->reasons);
        $this->assertSame('Old iPhone', $event->from_device_name);
        $this->assertSame('Samsung', $event->to_device_name);
    }

    public function test_switch_during_shift_near_scan_and_repeated_is_suspicious(): void
    {
        Carbon::setTestNow('2026-12-08 08:10:00');
        DB::table('attendances')->insert([
            'user_id' => $this->employee->id,
            'attendance_date' => '2026-12-08',
            'check_in_at' => '08:00:00',
            'check_out_at' => null,
        ]);
        $previous = ['key' => hash('sha256', 'Old iPhone:abc'), 'name' => 'Old iPhone'];

        $first = $this->service()->recordDeviceSwitch($this->employee, $previous, 'Samsung:xyz', 'Samsung');
        $this->assertTrue($first->is_suspicious);
        $this->assertEqualsCanonicalizing(
            [EmployeeSessionEvent::REASON_DURING_SHIFT, EmployeeSessionEvent::REASON_NEAR_ATTENDANCE_SCAN],
            $first->reasons
        );

        Carbon::setTestNow('2026-12-08 11:00:00');
        $second = $this->service()->recordDeviceSwitch(
            $this->employee,
            ['key' => hash('sha256', 'Samsung:xyz'), 'name' => 'Samsung'],
            'Old iPhone:abc',
            'Old iPhone'
        );
        $this->assertContains(EmployeeSessionEvent::REASON_REPEATED_SWITCH, $second->reasons);
        $this->assertNotContains(EmployeeSessionEvent::REASON_NEAR_ATTENDANCE_SCAN, $second->reasons);
    }

    public function test_new_login_never_revokes_other_sessions(): void
    {
        $this->addToken('old', '2026-12-01 08:00:00');
        $this->addToken('new', '2026-12-08 08:00:00');

        $this->service()->recordDeviceSwitch(
            $this->employee,
            ['key' => hash('sha256', 'Old iPhone:abc'), 'name' => 'Old iPhone'],
            'Samsung:xyz',
            'Samsung'
        );

        $this->assertSame(0, DB::table('oauth_access_tokens')->where('revoked', true)->count());
        $this->assertCount(2, $this->service()->activeSessions($this->employee));
    }

    public function test_active_sessions_skip_revoked_and_expired_tokens(): void
    {
        $this->addToken('old', '2026-12-01 08:00:00', device: 'Old iPhone');
        $this->addToken('revoked', '2026-12-02 08:00:00', revoked: true);
        $this->addToken('expired', '2026-12-03 08:00:00', expiresAt: '2020-01-01 00:00:00');
        $this->addToken('new', '2026-12-08 08:00:00', device: 'Samsung');

        $sessions = $this->service()->activeSessions($this->employee);

        $this->assertSame(['new', 'old'], $sessions->pluck('id')->all());
        $this->assertSame('Samsung', $sessions->first()->device_name);
    }

    public function test_admin_keep_latest_signs_out_only_older_phones(): void
    {
        $this->addToken('oldest', '2026-12-01 08:00:00');
        $this->addToken('older', '2026-12-05 08:00:00');
        $this->addToken('latest', '2026-12-08 08:00:00');

        $this->assertSame(2, $this->service()->keepLatestSession($this->employee));
        $this->assertSame(['latest'], $this->service()->activeSessions($this->employee)->pluck('id')->all());

        $request = Request::create('/api/dashboard');
        $request->headers->set('Authorization', 'Bearer '.self::jwtFor('older'));
        $this->assertTrue($this->service()->wasClearedByAdmin($request));

        $request->headers->set('Authorization', 'Bearer '.self::jwtFor('latest'));
        $this->assertFalse($this->service()->wasClearedByAdmin($request));

        // Nothing left to clear.
        $this->assertSame(0, $this->service()->keepLatestSession($this->employee));
    }

    public function test_admin_clear_all_signs_out_every_phone(): void
    {
        $this->addToken('a', '2026-12-01 08:00:00');
        $this->addToken('b', '2026-12-08 08:00:00');

        $this->assertSame(2, $this->service()->clearAllSessions($this->employee));
        $this->assertCount(0, $this->service()->activeSessions($this->employee));
    }

    public function test_cleared_phone_gets_a_specific_401(): void
    {
        $this->addToken('a', '2026-12-01 08:00:00');
        $this->addToken('b', '2026-12-08 08:00:00');
        $this->app->instance(EmployeeSessionService::class, $this->service());
        $this->service()->keepLatestSession($this->employee);

        $request = Request::create('/api/dashboard', 'GET', server: ['HTTP_ACCEPT' => 'application/json']);
        $request->headers->set('Authorization', 'Bearer '.self::jwtFor('a'));
        $response = $this->app->make(ExceptionHandler::class)->render($request, new AuthenticationException());

        $this->assertSame(401, $response->getStatusCode());
        $this->assertSame('1', $response->headers->get(EmployeeSessionService::CLEARED_HEADER));
        $this->assertSame(EmployeeSessionService::CLEARED_ERROR_CODE, $response->getData(true)['data']['error_code']);

        // An ordinary expired token keeps the generic response.
        $request->headers->set('Authorization', 'Bearer '.self::jwtFor('b'));
        $generic = $this->app->make(ExceptionHandler::class)->render($request, new AuthenticationException());
        $this->assertSame(401, $generic->getStatusCode());
        $this->assertNull($generic->headers->get(EmployeeSessionService::CLEARED_HEADER));
    }

    public function test_malformed_tokens_are_ignored(): void
    {
        $this->assertNull(EmployeeSessionService::tokenIdFromJwt('not-a-jwt'));
        $this->assertNull(EmployeeSessionService::tokenIdFromJwt('a.'.base64_encode('{"jti":"../x"}').'.c'));
        $this->assertSame('abc123', EmployeeSessionService::tokenIdFromJwt(self::jwtFor('abc123')));
    }

    public function test_suspicious_switch_is_sent_to_presence_telegram_channel_once(): void
    {
        Carbon::setTestNow('2026-12-08 08:10:00');
        DB::table('attendances')->insert([
            'user_id' => $this->employee->id,
            'attendance_date' => '2026-12-08',
            'check_in_at' => '08:00:00',
            'check_out_at' => null,
        ]);
        $telegram = Mockery::mock(TelegramService::class);
        $telegram->shouldReceive('sendToAction')
            ->once()
            ->withArgs(function ($action, $message, $parseMode, $branch, $department) {
                return $action === TelegramGroup::EVENT_PRESENCE_DEVICE_SWITCH
                    && str_contains($message, 'Sokha (EMP-042)')
                    && str_contains($message, 'Samsung')
                    && $branch === 'HQ'
                    && $department === 'Sales';
            })
            ->andReturn(true);
        $service = $this->service($telegram);

        $event = $service->recordDeviceSwitch(
            $this->employee,
            ['key' => hash('sha256', 'Old iPhone:abc'), 'name' => 'Old iPhone'],
            'Samsung:xyz',
            'Samsung'
        );
        $service->notifySuspiciousSwitch($event);
        $service->notifySuspiciousSwitch($event->fresh());

        $this->assertNotNull($event->fresh()->telegram_sent_at);
    }

    public function test_single_device_toggle_is_off_until_admin_turns_it_on(): void
    {
        $this->assertSame(0, (int) DB::table('app_settings')->where('slug', EmployeeSessionService::SETTING_SLUG)->value('status'));
        $this->assertFalse($this->service()->isSingleDeviceEnabled());

        DB::table('app_settings')->where('slug', EmployeeSessionService::SETTING_SLUG)->update(['status' => 1]);
        $this->assertTrue($this->service()->isSingleDeviceEnabled());
    }

    public function test_other_active_device_ignores_the_same_phone(): void
    {
        $this->assertNull($this->service()->otherActiveDevice($this->employee, 'Old iPhone:abc'));

        $this->addToken('mine', '2026-12-01 08:00:00', device: 'Old iPhone', uuid: 'Old iPhone:abc');
        $this->assertNull($this->service()->otherActiveDevice($this->employee, 'Old iPhone:abc'));

        $other = $this->service()->otherActiveDevice($this->employee, 'Samsung:xyz');
        $this->assertSame('mine', $other->id);
        $this->assertSame('Old iPhone', $other->device_name);

        // A legacy token without a recorded phone never blocks a login.
        DB::table('oauth_access_tokens')->insert([
            'id' => 'legacy', 'user_id' => $this->employee->id, 'client_id' => 1,
            'name' => 'hrms-token', 'revoked' => false,
            'created_at' => '2026-12-07 08:00:00', 'updated_at' => '2026-12-07 08:00:00',
        ]);
        $this->assertSame('mine', $this->service()->otherActiveDevice($this->employee, 'Samsung:xyz')->id);
        $this->assertNull($this->service()->otherActiveDevice($this->employee, 'Old iPhone:abc'));

        // After the first phone logs out (token revoked) the new phone may sign in.
        DB::table('oauth_access_tokens')->update(['revoked' => true]);
        $this->assertNull($this->service()->otherActiveDevice($this->employee, 'Samsung:xyz'));
    }

    public function test_refused_login_is_recorded_and_reported_when_suspicious(): void
    {
        Carbon::setTestNow('2026-12-08 08:05:00');
        DB::table('attendances')->insert([
            'user_id' => $this->employee->id,
            'attendance_date' => '2026-12-08',
            'check_in_at' => '08:00:00',
            'check_out_at' => null,
        ]);
        $this->addToken('mine', '2026-12-01 08:00:00', device: 'Old iPhone', uuid: 'Old iPhone:abc');
        $telegram = Mockery::mock(TelegramService::class);
        $telegram->shouldReceive('sendToAction')
            ->once()
            ->withArgs(fn ($action, $message) => $action === TelegramGroup::EVENT_PRESENCE_DEVICE_SWITCH
                && str_contains($message, 'ត្រូវបានបដិសេធ')
                && str_contains($message, 'Old iPhone')
                && str_contains($message, 'Samsung'))
            ->andReturn(true);
        $service = $this->service($telegram);

        $other = $service->otherActiveDevice($this->employee, 'Samsung:xyz');
        $event = $service->recordBlockedLogin($this->employee, $other, 'Samsung:xyz', 'Samsung');
        $service->notifySuspiciousSwitch($event);

        $this->assertSame(EmployeeSessionEvent::TYPE_BLOCKED_LOGIN, $event->event_type);
        $this->assertTrue($event->is_suspicious);
        $this->assertSame(hash('sha256', 'Old iPhone:abc'), $event->from_device_key);
        // The refused login never touches the signed-in phone.
        $this->assertSame(0, DB::table('oauth_access_tokens')->where('revoked', true)->count());
    }

    public function test_presence_events_belong_to_their_own_telegram_action(): void
    {
        $this->assertSame(
            TelegramGroup::ACTION_ATTENDANCE_PRESENCE,
            TelegramGroup::parentActionForEvent(TelegramGroup::EVENT_PRESENCE_DEVICE_SWITCH)
        );
        $this->assertArrayHasKey(TelegramGroup::ACTION_ATTENDANCE_PRESENCE, TelegramGroup::actionOptions());
    }

    public function test_session_admin_routes_require_admin_login(): void
    {
        foreach (['admin.employee-sessions.index', 'admin.employee-sessions.keep-latest', 'admin.employee-sessions.clear-all'] as $name) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, $name);
            $this->assertContains('admin.auth', $route->gatherMiddleware(), $name);
            $this->assertContains('permission', $route->gatherMiddleware(), $name);
        }
    }

    private function createSchema(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('name');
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
            $table->string('uuid')->nullable();
            $table->string('device_type')->nullable();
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
        Schema::create('user_locations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('device_key', 64)->nullable();
            $table->string('device_name')->nullable();
            $table->timestamp('updated_at')->nullable();
        });
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('attendance_date');
            $table->time('check_in_at')->nullable();
            $table->time('check_out_at')->nullable();
        });
        Schema::create('app_settings', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('slug');
            $table->text('value')->nullable();
            $table->boolean('status');
            $table->timestamps();
        });
        Schema::create('oauth_access_tokens', function (Blueprint $table) {
            $table->string('id', 100)->primary();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('client_id');
            $table->string('name')->nullable();
            $table->boolean('revoked');
            $table->timestamps();
            $table->dateTime('expires_at')->nullable();
        });
        (require base_path('database/migrations/2026_12_08_000001_create_employee_session_events_table.php'))->up();
    }
}
