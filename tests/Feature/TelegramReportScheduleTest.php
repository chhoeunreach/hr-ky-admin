<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Branch;
use App\Models\TelegramGroup;
use App\Models\TelegramReportSchedule;
use App\Services\Telegram\TelegramScheduledReportBuilder;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TelegramReportScheduleTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app_security.enabled' => false,
            'services.telegram.bot_token' => '123456:TEST_TOKEN',
        ]);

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

        if (!Schema::hasTable('branches')) {
            Schema::create('branches', function (Blueprint $table) {
                $table->id();
                $table->string('name')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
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

        if (!Schema::hasTable('telegram_groups')) {
            Schema::create('telegram_groups', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('chat_id')->nullable();
                $table->json('chat_ids')->nullable();
                $table->unsignedBigInteger('topic_id')->nullable();
                $table->string('invite_link')->nullable();
                $table->string('action_key')->nullable();
                $table->json('action_keys')->nullable();
                $table->json('event_keys')->nullable();
                $table->unsignedBigInteger('branch_id')->nullable();
                $table->json('branch_ids')->nullable();
                $table->unsignedBigInteger('department_id')->nullable();
                $table->json('department_ids')->nullable();
                $table->string('branch_name')->nullable();
                $table->string('department_name')->nullable();
                $table->boolean('send_for_all')->default(false);
                $table->boolean('send_location')->default(true);
                $table->boolean('send_selfie')->default(true);
                $table->boolean('is_active')->default(true);
                $table->timestamp('last_tested_at')->nullable();
                $table->string('last_test_status', 20)->nullable();
                $table->text('description')->nullable();
                $table->timestamps();
            });
        } elseif (!Schema::hasColumn('telegram_groups', 'invite_link')) {
            Schema::table('telegram_groups', function (Blueprint $table) {
                $table->string('invite_link')->nullable();
            });
        }

        if (!Schema::hasTable('telegram_notification_rules')) {
            Schema::create('telegram_notification_rules', function (Blueprint $table) {
                $table->id();
                $table->string('name', 191);
                $table->string('event_key', 100);
                $table->json('event_keys')->nullable();
                $table->string('branch_scope', 20)->default('all');
                $table->json('branch_ids')->nullable();
                $table->json('department_ids')->nullable();
                $table->json('channel_ids');
                $table->boolean('send_location')->default(true);
                $table->boolean('send_selfie')->default(true);
                $table->boolean('is_silent')->default(false);
                $table->boolean('is_active')->default(true);
                $table->text('description')->nullable();
                $table->timestamp('last_triggered_at')->nullable();
                $table->timestamp('last_test_at')->nullable();
                $table->string('last_test_status', 20)->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('telegram_report_schedules')) {
            Schema::create('telegram_report_schedules', function (Blueprint $table) {
                $table->id();
                $table->string('name', 191);
                $table->string('report_type', 60);
                $table->string('branch_scope', 20)->default('all');
                $table->json('branch_ids')->nullable();
                $table->json('channel_ids');
                $table->string('schedule_type', 20);
                $table->unsignedTinyInteger('interval_hours')->nullable();
                $table->string('send_time', 5)->default('09:30');
                $table->json('days_of_week')->nullable();
                $table->unsignedTinyInteger('day_of_month')->nullable();
                $table->boolean('is_last_day_of_month')->default(false);
                $table->boolean('is_silent')->default(false);
                $table->boolean('is_active')->default(true);
                $table->timestamp('last_sent_at')->nullable();
                $table->string('last_status', 20)->nullable();
                $table->text('last_error')->nullable();
                $table->text('description')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('general_settings')) {
            Schema::create('general_settings', function (Blueprint $table) {
                $table->id();
                $table->string('key')->unique();
                $table->text('value')->nullable();
                $table->timestamps();
            });
        }
        DB::table('general_settings')->updateOrInsert(
            ['key' => 'telegram_bot_token'],
            ['value' => '123456:TEST_TOKEN', 'created_at' => now(), 'updated_at' => now()]
        );
    }

    public function test_is_due_at_handles_hourly_daily_weekly_and_monthly_schedules(): void
    {
        // 1. Hourly every 2 hours at :15
        $hourly = new TelegramReportSchedule([
            'is_active' => true,
            'channel_ids' => [1],
            'schedule_type' => TelegramReportSchedule::SCHEDULE_HOURLY,
            'interval_hours' => 2,
            'send_time' => '09:15',
            'last_sent_at' => Carbon::parse('2026-12-08 08:15:00'),
        ]);
        $this->assertFalse($hourly->isDueAt(Carbon::parse('2026-12-08 09:15:00')));
        $this->assertFalse($hourly->isDueAt(Carbon::parse('2026-12-08 10:00:00')));
        $this->assertTrue($hourly->isDueAt(Carbon::parse('2026-12-08 10:15:00')));

        // 2. Daily at 09:30, preventing duplicate on same day
        $daily = new TelegramReportSchedule([
            'is_active' => true,
            'channel_ids' => [1],
            'schedule_type' => TelegramReportSchedule::SCHEDULE_DAILY,
            'send_time' => '09:30',
        ]);
        $this->assertFalse($daily->isDueAt(Carbon::parse('2026-12-08 09:29:00')));
        $this->assertTrue($daily->isDueAt(Carbon::parse('2026-12-08 09:30:00')));
        // Grace window: a missed 09:30 run is caught up until 09:39, not after.
        $this->assertTrue($daily->isDueAt(Carbon::parse('2026-12-08 09:39:00')));
        $this->assertFalse($daily->isDueAt(Carbon::parse('2026-12-08 09:40:00')));
        $daily->last_sent_at = Carbon::parse('2026-12-08 09:30:00');
        $this->assertFalse($daily->isDueAt(Carbon::parse('2026-12-08 09:30:00')));

        // 3. Weekly on Saturday (ISO day 6) at 17:30
        $weekly = new TelegramReportSchedule([
            'is_active' => true,
            'channel_ids' => [1],
            'schedule_type' => TelegramReportSchedule::SCHEDULE_WEEKLY,
            'send_time' => '17:30',
            'days_of_week' => [6],
        ]);
        $this->assertFalse($weekly->isDueAt(Carbon::parse('2026-12-08 17:30:00'))); // Tuesday (2)
        $this->assertTrue($weekly->isDueAt(Carbon::parse('2026-12-12 17:30:00'))); // Saturday (6)

        // 4. Monthly on last day of month (Feb 28 in non-leap year, or Dec 31)
        $monthlyLast = new TelegramReportSchedule([
            'is_active' => true,
            'channel_ids' => [1],
            'schedule_type' => TelegramReportSchedule::SCHEDULE_MONTHLY,
            'send_time' => '18:00',
            'is_last_day_of_month' => true,
            'day_of_month' => TelegramReportSchedule::DAY_OF_MONTH_LAST,
        ]);
        $this->assertFalse($monthlyLast->isDueAt(Carbon::parse('2026-12-30 18:00:00')));
        $this->assertTrue($monthlyLast->isDueAt(Carbon::parse('2026-12-31 18:00:00')));
        $this->assertTrue($monthlyLast->isDueAt(Carbon::parse('2026-02-28 18:00:00')));

        // 5. A manual "Send now" earlier must not suppress the scheduled send
        $daily->last_sent_at = Carbon::parse('2026-12-08 08:00:00');
        $this->assertTrue($daily->isDueAt(Carbon::parse('2026-12-08 09:30:00')));

        $monthlyLast->last_sent_at = Carbon::parse('2026-12-05 10:00:00');
        $this->assertTrue($monthlyLast->isDueAt(Carbon::parse('2026-12-31 18:00:00')));
        $monthlyLast->last_sent_at = Carbon::parse('2026-12-31 18:00:20');
        $this->assertFalse($monthlyLast->isDueAt(Carbon::parse('2026-12-31 18:00:40')));
        // Already sent for this slot: no duplicate later in the grace window.
        $this->assertFalse($monthlyLast->isDueAt(Carbon::parse('2026-12-31 18:05:00')));

        // 6. Daily slot near midnight is caught up after midnight for the previous day.
        $lateDaily = new TelegramReportSchedule([
            'is_active' => true,
            'channel_ids' => [1],
            'schedule_type' => TelegramReportSchedule::SCHEDULE_DAILY,
            'send_time' => '23:55',
            'days_of_week' => [2], // Tuesday only
        ]);
        $this->assertTrue($lateDaily->isDueAt(Carbon::parse('2026-12-09 00:02:00'))); // Wed 00:02, slot = Tue 23:55

        // 7. Hourly: late send at :20 does not push the next slot by a whole interval.
        $hourlyLate = new TelegramReportSchedule([
            'is_active' => true,
            'channel_ids' => [1],
            'schedule_type' => TelegramReportSchedule::SCHEDULE_HOURLY,
            'interval_hours' => 1,
            'send_time' => '00:15',
            'last_sent_at' => Carbon::parse('2026-12-08 08:20:00'),
        ]);
        $this->assertTrue($hourlyLate->isDueAt(Carbon::parse('2026-12-08 09:15:00')));
        $this->assertFalse($hourlyLate->isDueAt(Carbon::parse('2026-12-08 09:25:00')));
    }

    public function test_silent_schedule_sends_with_disable_notification(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 7]], 200),
        ]);

        $group = TelegramGroup::create([
            'name' => 'Silent Channel',
            'chat_id' => '-100700800900',
            'is_active' => true,
        ]);

        $schedule = TelegramReportSchedule::create([
            'name' => 'Silent Brief',
            'report_type' => TelegramReportSchedule::REPORT_PENDING_APPROVALS,
            'branch_scope' => 'all',
            'channel_ids' => [$group->id],
            'schedule_type' => TelegramReportSchedule::SCHEDULE_DAILY,
            'send_time' => '09:30',
            'is_silent' => true,
            'is_active' => true,
        ]);

        $result = app(TelegramScheduledReportBuilder::class)->sendSchedule($schedule);
        $this->assertSame(1, $result['sent']);

        Http::assertSent(fn ($request) => ($request['disable_notification'] ?? null) === true);
    }

    public function test_builder_send_schedule_dispatches_to_active_channels_with_topic(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 99]], 200),
        ]);

        $activeGroup = TelegramGroup::create([
            'name' => 'Boss Executive Channel',
            'chat_id' => '-1001234567890',
            'topic_id' => 55,
            'is_active' => true,
        ]);

        $inactiveGroup = TelegramGroup::create([
            'name' => 'Archived Channel',
            'chat_id' => '-1009998887776',
            'is_active' => false,
        ]);

        $schedule = TelegramReportSchedule::create([
            'name' => 'Boss Daily Executive Brief',
            'report_type' => TelegramReportSchedule::REPORT_EXECUTIVE_ALL_IN_ONE,
            'branch_scope' => TelegramReportSchedule::BRANCH_SCOPE_ALL,
            'channel_ids' => [$activeGroup->id, $inactiveGroup->id],
            'schedule_type' => TelegramReportSchedule::SCHEDULE_DAILY,
            'send_time' => '09:30',
            'is_active' => true,
        ]);

        $result = app(TelegramScheduledReportBuilder::class)->sendSchedule($schedule, Carbon::parse('2026-12-08 09:30:00'));

        $this->assertSame(1, $result['sent']);
        $this->assertSame(0, $result['failed']);

        Http::assertSentCount(1);
        Http::assertSent(function ($request) {
            return $request['chat_id'] === '-1001234567890'
                && (int) ($request['message_thread_id'] ?? 0) === 55
                && str_contains((string) ($request['text'] ?? ''), 'Executive Daily Brief');
        });
    }

    public function test_schedule_crud_modal_send_now_and_paginate_all(): void
    {
        Gate::before(fn () => true);

        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 101]], 200),
        ]);

        $admin = Admin::firstOrCreate(
            ['id' => 1],
            ['name' => 'Super Admin', 'email' => 'admin@test.com', 'username' => 'superadmin', 'is_active' => true]
        );
        $this->actingAs($admin, 'admin');

        $channel = TelegramGroup::create([
            'name' => 'Management Digest',
            'chat_id' => '-100555666777',
            'is_active' => true,
        ]);

        $branchId = DB::table('branches')->insertGetId([
            'name' => 'HQ Branch',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Store via modal
        $this->post(route('admin.telegram-schedules.store'), [
            'name' => 'Monthly Management Summary',
            'report_type' => TelegramReportSchedule::REPORT_EXECUTIVE_ALL_IN_ONE,
            'branch_scope' => 'specific',
            'branch_ids' => [$branchId],
            'channel_ids' => [$channel->id],
            'schedule_type' => TelegramReportSchedule::SCHEDULE_MONTHLY,
            'send_time' => '08:30',
            'is_last_day_of_month' => 1,
            'is_active' => 1,
            'telegram_schedule_modal' => '1',
        ])
            ->assertOk()
            ->assertSee('telegram-schedule-action-saved', false);

        $schedule = TelegramReportSchedule::firstOrFail();
        $this->assertSame(TelegramReportSchedule::SCHEDULE_MONTHLY, $schedule->schedule_type);
        $this->assertTrue($schedule->is_last_day_of_month);
        $this->assertSame([$branchId], $schedule->branch_ids);

        // Index shows nav tab, schedule row, and modal shell
        $this->get(route('admin.telegram-schedules.index'))
            ->assertOk()
            ->assertSee('Monthly Management Summary')
            ->assertSee('telegramScheduleActionModal', false)
            ->assertSee('telegram-schedule-action-modal.js', false)
            ->assertSee(route('admin.telegram-schedules.index'), false);

        // Edit modal renders without page chrome
        $this->get(route('admin.telegram-schedules.edit', $schedule->id) . '?telegram_schedule_modal=1')
            ->assertOk()
            ->assertSee('name="telegram_schedule_modal" value="1"', false)
            ->assertDontSee('page-breadcrumb', false);

        // Send Now triggers builder & records status
        $this->postJson(route('admin.telegram-schedules.send-now', $schedule->id))
            ->assertOk()
            ->assertJson(['status' => true]);

        $schedule->refresh();
        $this->assertSame(TelegramReportSchedule::STATUS_SUCCESS, $schedule->last_status);
        $this->assertNotNull($schedule->last_sent_at);

        // Toggle status
        $this->getJson(route('admin.telegram-schedules.toggle-status', $schedule->id))
            ->assertOk()
            ->assertJson(['status' => true, 'is_active' => false]);

        // Paginate all with > 10 schedules
        for ($i = 1; $i <= 12; $i++) {
            TelegramReportSchedule::create([
                'name' => "Schedule {$i}",
                'report_type' => TelegramReportSchedule::REPORT_ATTENDANCE_SUMMARY,
                'branch_scope' => 'all',
                'channel_ids' => [$channel->id],
                'schedule_type' => TelegramReportSchedule::SCHEDULE_DAILY,
                'send_time' => '09:30',
                'is_active' => true,
            ]);
        }

        $res = $this->get(route('admin.telegram-schedules.index', ['per_page' => 'all', 'page' => 2]))
            ->assertOk();
        $paginator = $res->viewData('schedules');
        $this->assertSame(1, $paginator->currentPage());
        $this->assertCount($paginator->total(), $paginator->items());

        // Delete
        $this->getJson(route('admin.telegram-schedules.delete', $schedule->id))
            ->assertOk()
            ->assertJson(['status' => true]);
        $this->assertNull(TelegramReportSchedule::find($schedule->id));
    }

    public function test_artisan_command_respects_force_id_and_records_failure(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'Forbidden'], 403),
        ]);

        $channel = TelegramGroup::create([
            'name' => 'Failing Group',
            'chat_id' => '-100111222333',
            'is_active' => true,
        ]);

        $schedule = TelegramReportSchedule::create([
            'name' => 'Command Failure Test',
            'report_type' => TelegramReportSchedule::REPORT_PENDING_APPROVALS,
            'branch_scope' => 'all',
            'channel_ids' => [$channel->id],
            'schedule_type' => TelegramReportSchedule::SCHEDULE_DAILY,
            'send_time' => '09:30',
            'is_active' => true,
        ]);

        $this->artisan('telegram:run-scheduled-reports', ['--force-id' => $schedule->id])
            ->assertExitCode(1);

        $schedule->refresh();
        $this->assertSame(TelegramReportSchedule::STATUS_FAILED, $schedule->last_status);
        $this->assertNotNull($schedule->last_error);
    }

    public function test_schedule_routes_enforce_permissions(): void
    {
        Gate::before(fn () => false);

        $admin = Admin::firstOrCreate(
            ['id' => 1],
            ['name' => 'Restricted Admin', 'email' => 'restricted@test.com', 'username' => 'restricted', 'is_active' => true]
        );
        $this->actingAs($admin, 'admin');

        $this->get(route('admin.telegram-schedules.index'))->assertForbidden();
        $this->get(route('admin.telegram-schedules.create'))->assertForbidden();
        $this->post(route('admin.telegram-schedules.store'), [])->assertForbidden();
    }
}
