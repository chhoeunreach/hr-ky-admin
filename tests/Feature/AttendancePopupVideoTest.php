<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileFunctionPermission;
use App\Http\Middleware\SPAuthGateMW;
use App\Http\Middleware\VerifyAppSecurityAccess;
use App\Models\Attendance;
use App\Models\AttendancePopupVideo;
use App\Models\User;
use App\Services\Attendance\AttendancePopupVideoMatcher;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AttendancePopupVideoTest extends TestCase
{
    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'popup_video_test',
            'database.connections.popup_video_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);
        $this->withoutMiddleware([VerifyAppSecurityAccess::class, SPAuthGateMW::class, MobileFunctionPermission::class]);

        $this->createSchema();

        DB::table('branches')->insert([
            ['id' => 1, 'name' => 'HQ', 'branch_location_latitude' => 11.55, 'branch_location_longitude' => 104.92],
            ['id' => 2, 'name' => 'Branch B', 'branch_location_latitude' => 11.56, 'branch_location_longitude' => 104.93],
        ]);
        DB::table('office_times')->insert([
            'id' => 1,
            'branch_id' => 1,
            'is_active' => true,
            'opening_time' => '09:00:00',
            'closing_time' => '17:00:00',
            'shift_type' => 'day',
        ]);
        DB::table('companies')->insert([
            'id' => 1,
            'email' => 'company@example.test',
            'weekend' => '["5"]',
        ]);

        $this->employee = User::create([
            'name' => 'Sokha',
            'email' => 'sokha@example.test',
            'username' => 'sokha',
            'password' => bcrypt('secret'),
            'company_id' => 1,
            'branch_id' => 1,
            'department_id' => 10,
            'role_id' => 3,
            'office_time_id' => 1,
            'workspace_type' => User::OFFICE,
            'online_status' => User::OFFLINE,
            'allow_holiday_check_in' => true,
            'is_active' => 1,
            'status' => 'verified',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        DB::disconnect('popup_video_test');
        parent::tearDown();
    }

    public function test_matches_flexible_minute_intervals_and_open_ended_rules(): void
    {
        AttendancePopupVideo::create([
            'title' => 'Early bird',
            'trigger_type' => AttendancePopupVideo::TRIGGER_EARLY_CHECK_IN,
            'min_minutes' => 10,
            'max_minutes' => 30,
            'delay_seconds' => 5,
            'media_type' => 'video',
            'media_url' => 'https://cdn.example.test/early.mp4',
            'display_frequency' => 'always',
            'skip_after_seconds' => 2,
            'auto_close' => true,
            'priority' => 5,
            'is_active' => true,
        ]);

        AttendancePopupVideo::create([
            'title' => 'Late over 15 min',
            'trigger_type' => AttendancePopupVideo::TRIGGER_LATE_CHECK_IN,
            'min_minutes' => 15,
            'max_minutes' => null,
            'delay_seconds' => 120,
            'media_type' => 'youtube',
            'media_url' => 'https://www.youtube.com/embed/dQw4w9WgXcQ?playsinline=1',
            'display_frequency' => 'always',
            'skip_after_seconds' => 0,
            'auto_close' => false,
            'priority' => 10,
            'is_active' => true,
        ]);

        $matcher = app(AttendancePopupVideoMatcher::class);
        $now = Carbon::parse('2026-12-07 08:45:00');

        $earlyAttendance = Attendance::create([
            'user_id' => $this->employee->id,
            'company_id' => 1,
            'attendance_date' => '2026-12-07',
            'check_in_at' => '08:45:00',
            'office_time_id' => 1,
        ]);
        $matchEarly = $matcher->matchForScan($this->employee, $earlyAttendance, 'check_in', $now);
        $this->assertNotNull($matchEarly);
        $this->assertSame('Early bird', $matchEarly['title']);
        $this->assertSame(15, $matchEarly['offset_minutes']);
        $this->assertSame(5, $matchEarly['delay_seconds']);

        $tooSmallEarly = Attendance::create([
            'user_id' => $this->employee->id,
            'company_id' => 1,
            'attendance_date' => '2026-12-08',
            'check_in_at' => '08:55:00',
            'office_time_id' => 1,
        ]);
        $this->assertNull($matcher->matchForScan($this->employee, $tooSmallEarly, 'check_in', Carbon::parse('2026-12-08 08:55:00')));

        $lateAttendance = Attendance::create([
            'user_id' => $this->employee->id,
            'company_id' => 1,
            'attendance_date' => '2026-12-09',
            'check_in_at' => '09:45:00',
            'office_time_id' => 1,
        ]);
        $matchLate = $matcher->matchForScan($this->employee, $lateAttendance, 'check_in', Carbon::parse('2026-12-09 09:45:00'));
        $this->assertNotNull($matchLate);
        $this->assertSame('Late over 15 min', $matchLate['title']);
        $this->assertSame(45, $matchLate['offset_minutes']);
        $this->assertSame(120, $matchLate['delay_seconds']);
    }

    public function test_matches_early_and_late_checkout_and_respects_approved_leave_and_frequency(): void
    {
        AttendancePopupVideo::create([
            'title' => 'Early checkout reminder',
            'trigger_type' => AttendancePopupVideo::TRIGGER_EARLY_CHECK_OUT,
            'min_minutes' => 10,
            'max_minutes' => 120,
            'delay_seconds' => 0,
            'media_type' => 'video',
            'media_url' => 'https://cdn.example.test/early-out.mp4',
            'display_frequency' => 'once_per_day',
            'priority' => 1,
            'is_active' => true,
        ]);

        AttendancePopupVideo::create([
            'title' => 'Thank you OT',
            'trigger_type' => AttendancePopupVideo::TRIGGER_LATE_CHECK_OUT,
            'min_minutes' => 30,
            'max_minutes' => null,
            'delay_seconds' => 0,
            'media_type' => 'video',
            'media_url' => 'https://cdn.example.test/ot.mp4',
            'display_frequency' => 'once',
            'priority' => 1,
            'is_active' => true,
        ]);

        $matcher = app(AttendancePopupVideoMatcher::class);

        $earlyOut = Attendance::create([
            'user_id' => $this->employee->id,
            'company_id' => 1,
            'attendance_date' => '2026-12-07',
            'check_in_at' => '09:00:00',
            'check_out_at' => '16:40:00',
            'office_time_id' => 1,
        ]);
        $this->assertNotNull($matcher->matchForScan($this->employee, $earlyOut, 'check_out', Carbon::parse('2026-12-07 16:40:00')));
        $this->assertNull($matcher->matchForScan($this->employee, $earlyOut, 'check_out', Carbon::parse('2026-12-07 16:45:00')));

        DB::table('time_leaves')->insert([
            'requested_by' => $this->employee->id,
            'branch_id' => 1,
            'issue_date' => '2026-12-08',
            'status' => 'approved',
        ]);
        $earlyOutLeave = Attendance::create([
            'user_id' => $this->employee->id,
            'company_id' => 1,
            'attendance_date' => '2026-12-08',
            'check_in_at' => '09:00:00',
            'check_out_at' => '16:30:00',
            'office_time_id' => 1,
        ]);
        $this->assertNull($matcher->matchForScan($this->employee, $earlyOutLeave, 'check_out', Carbon::parse('2026-12-08 16:30:00')));

        $lateOut = Attendance::create([
            'user_id' => $this->employee->id,
            'company_id' => 1,
            'attendance_date' => '2026-12-09',
            'check_in_at' => '09:00:00',
            'check_out_at' => '17:40:00',
            'office_time_id' => 1,
        ]);
        $matchedOt = $matcher->matchForScan($this->employee, $lateOut, 'check_out', Carbon::parse('2026-12-09 17:40:00'));
        $this->assertNotNull($matchedOt);
        $this->assertSame(40, $matchedOt['offset_minutes']);

        $lateOutNextDay = Attendance::create([
            'user_id' => $this->employee->id,
            'company_id' => 1,
            'attendance_date' => '2026-12-10',
            'check_in_at' => '09:00:00',
            'check_out_at' => '17:50:00',
            'office_time_id' => 1,
        ]);
        $this->assertNull($matcher->matchForScan($this->employee, $lateOutNextDay, 'check_out', Carbon::parse('2026-12-10 17:50:00')));
    }

    public function test_audience_filtering_and_active_popup_videos_api(): void
    {
        AttendancePopupVideo::create([
            'title' => 'Only Branch 2',
            'trigger_type' => AttendancePopupVideo::TRIGGER_LATE_CHECK_IN,
            'min_minutes' => 1,
            'max_minutes' => 60,
            'media_type' => 'video',
            'media_url' => 'https://cdn.example.test/b2.mp4',
            'branch_ids' => [2],
            'is_active' => true,
        ]);

        AttendancePopupVideo::create([
            'title' => 'For HQ Branch 1',
            'trigger_type' => AttendancePopupVideo::TRIGGER_EARLY_CHECK_IN,
            'min_minutes' => 5,
            'max_minutes' => null,
            'media_type' => 'video',
            'media_url' => 'https://cdn.example.test/hq.mp4',
            'branch_ids' => [1],
            'is_active' => true,
        ]);

        AttendancePopupVideo::create([
            'title' => 'How to enable GPS',
            'trigger_type' => AttendancePopupVideo::TRIGGER_ISSUE_LOCATION_DISABLED,
            'min_minutes' => 0,
            'max_minutes' => null,
            'media_type' => 'video',
            'media_url' => 'https://cdn.example.test/gps-guide.mp4',
            'branch_ids' => [1],
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->employee, 'api')
            ->getJson('/api/employees/attendance/popup-videos');

        $response->assertOk()->assertJsonPath('status', true);
        $titles = collect($response->json('data'))->pluck('title')->all();
        $this->assertEqualsCanonicalizing(['For HQ Branch 1', 'How to enable GPS'], $titles);
    }

    public function test_employee_attendance_api_includes_matched_popup_video_payload(): void
    {
        Bus::fake();
        DB::table('routers')->insert(['id' => 1, 'branch_id' => 1, 'router_ssid' => 'AA:BB:CC:DD:EE:FF']);
        DB::table('attendance_settings')->insert([
            ['slug' => 'attendance_limit', 'status' => 1, 'value' => '1', 'values' => null],
            ['slug' => 'attendance_method', 'status' => 1, 'value' => null, 'values' => json_encode(['default', 'wifi'])],
            ['slug' => 'attendance_note', 'status' => 0, 'value' => '0', 'values' => null],
        ]);
        DB::table('app_settings')->insert([
            ['slug' => 'attendance_selfie', 'status' => 0],
            ['slug' => 'attendance_location', 'status' => 0],
        ]);

        AttendancePopupVideo::create([
            'title' => 'Late check-in encouragement',
            'message' => 'Drive safely!',
            'trigger_type' => AttendancePopupVideo::TRIGGER_LATE_CHECK_IN,
            'min_minutes' => 10,
            'max_minutes' => 60,
            'delay_seconds' => 3,
            'media_type' => 'video',
            'media_url' => 'https://cdn.example.test/late-checkin.mp4',
            'skip_after_seconds' => 2,
            'auto_close' => true,
            'is_active' => true,
        ]);

        Carbon::setTestNow('2026-12-07 09:20:00');
        $response = $this->actingAs($this->employee, 'api')->postJson('/api/employees/attendance', [
            'attendance_type' => 'wifi',
            'attendance_status_type' => 'checkIn',
            'router_bssid' => 'AA:BB:CC:DD:EE:FF',
            'latitude' => 11.55,
            'longitude' => 104.92,
        ]);

        $response->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.popup_video.title', 'Late check-in encouragement')
            ->assertJsonPath('data.popup_video.trigger_type', 'late_check_in')
            ->assertJsonPath('data.popup_video.offset_minutes', 20)
            ->assertJsonPath('data.popup_video.delay_seconds', 3)
            ->assertJsonPath('data.popup_video.skip_after_seconds', 2)
            ->assertJsonPath('data.popup_video.auto_close', true);
    }

    private function createSchema(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->double('branch_location_latitude')->nullable();
            $table->double('branch_location_longitude')->nullable();
        });
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('email')->nullable();
            $table->text('weekend')->nullable();
        });
        Schema::create('routers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('router_ssid')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('attendance_settings', function (Blueprint $table) {
            $table->string('slug')->primary();
            $table->string('value')->nullable();
            $table->json('values')->nullable();
            $table->boolean('status');
        });
        Schema::create('app_settings', function (Blueprint $table) {
            $table->id();
            $table->string('slug');
            $table->boolean('status');
        });
        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('event_date')->nullable();
            $table->boolean('is_active')->default(true);
        });
        Schema::create('office_times', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->time('opening_time');
            $table->time('closing_time');
            $table->string('shift_type')->default('day');
            foreach (['early_check_in', 'late_check_in', 'early_check_out', 'late_check_out'] as $rule) {
                $table->boolean("is_$rule")->default(false);
            }
            foreach (['checkin_before', 'checkin_after', 'checkout_before', 'checkout_after'] as $window) {
                $table->integer($window)->default(30);
            }
            $table->timestamps();
        });
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('username')->nullable();
            $table->string('password')->nullable();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->unsignedBigInteger('role_id')->nullable();
            $table->unsignedBigInteger('office_time_id')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->boolean('workspace_type')->default(User::OFFICE);
            $table->boolean('online_status')->default(User::OFFLINE);
            $table->boolean('allow_holiday_check_in')->default(true);
            $table->boolean('is_active')->default(true);
            $table->string('status')->default('verified');
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->foreignId('company_id')->nullable();
            $table->foreignId('office_time_id')->nullable();
            $table->foreignId('created_by')->nullable();
            $table->foreignId('updated_by')->nullable();
            $table->date('attendance_date');
            foreach (['in', 'out'] as $direction) {
                $table->time("check_{$direction}_at")->nullable();
                $table->double("check_{$direction}_latitude")->nullable();
                $table->double("check_{$direction}_longitude")->nullable();
                $table->string("check_{$direction}_note")->nullable();
                $table->string("check_{$direction}_type")->nullable();
                $table->string("check_{$direction}_selfie")->nullable();
                $table->string("check_{$direction}_offline_request_id")->nullable()->unique();
            }
            $table->dateTime('night_checkin')->nullable();
            $table->dateTime('night_checkout')->nullable();
            foreach (['worked_hour', 'overtime', 'undertime'] as $column) {
                $table->double($column)->nullable();
            }
            $table->timestamps();
        });
        Schema::create('attendance_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id');
            $table->foreignId('attendance_id');
            $table->foreignId('created_by');
            foreach (['attendance_type', 'identifier', 'action', 'note', 'source'] as $column) {
                $table->string($column)->nullable();
            }
            $table->double('latitude')->nullable();
            $table->double('longitude')->nullable();
            $table->timestamps();
        });
        Schema::create('employee_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id');
            $table->double('latitude')->nullable();
            $table->double('longitude')->nullable();
            $table->timestamps();
        });
        Schema::create('qr_attendances', function (Blueprint $table) {
            $table->id();
            $table->string('identifier');
            $table->foreignId('branch_id');
        });
        Schema::create('nfc_attendances', function (Blueprint $table) {
            $table->id();
            $table->string('identifier');
            $table->foreignId('created_by');
        });
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('permission_key');
        });
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_active');
        });
        Schema::create('permission_roles', function (Blueprint $table) {
            $table->foreignId('role_id');
            $table->foreignId('permission_id');
        });
        Schema::create('daily_entries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('employee_id');
            $table->string('kind', 16);
            $table->string('title', 180)->nullable();
            $table->text('details')->nullable();
            $table->dateTime('occurred_at')->nullable();
            $table->dateTime('archived_at')->nullable();
            $table->timestamps();
        });
        Schema::create('time_leaves', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('requested_by');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->date('issue_date');
            $table->string('status');
            $table->timestamps();
        });
        Schema::create('leave_requests_master', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('requested_by');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->date('leave_from');
            $table->date('leave_to');
            $table->string('status');
            $table->timestamps();
        });
        Schema::create('attendance_popup_videos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('title', 180);
            $table->text('message')->nullable();
            $table->string('trigger_type', 32);
            $table->unsignedInteger('min_minutes')->default(0);
            $table->unsignedInteger('max_minutes')->nullable();
            $table->unsignedInteger('delay_seconds')->default(0);
            $table->string('media_type', 24)->default('video');
            $table->string('media_url', 4096);
            $table->string('thumbnail_url', 4096)->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->decimal('aspect_ratio', 6, 4)->nullable();
            $table->string('display_frequency', 24)->default('always');
            $table->unsignedInteger('skip_after_seconds')->default(0);
            $table->boolean('auto_close')->default(true);
            $table->json('branch_ids')->nullable();
            $table->json('department_ids')->nullable();
            $table->json('role_ids')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->integer('priority')->default(0);
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
        Schema::create('attendance_popup_video_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_popup_video_id')->constrained('attendance_popup_videos')->cascadeOnDelete();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('attendance_id')->nullable();
            $table->date('trigger_date');
            $table->integer('offset_minutes')->default(0);
            $table->timestamp('triggered_at');
            $table->timestamps();
        });
    }
}
