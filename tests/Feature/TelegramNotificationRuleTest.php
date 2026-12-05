<?php

namespace Tests\Feature;

use App\Jobs\SendTelegramEventNotification;
use App\Models\Admin;
use App\Models\Branch;
use App\Models\TelegramGroup;
use App\Models\TelegramNotificationRule;
use App\Services\TelegramService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TelegramNotificationRuleTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app_security.enabled' => false]);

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

        if (!Schema::hasTable('telegram_groups')) {
            Schema::create('telegram_groups', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('chat_id')->nullable();
                $table->json('chat_ids')->nullable();
                $table->unsignedBigInteger('topic_id')->nullable();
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
        } elseif (!Schema::hasColumn('telegram_groups', 'topic_id')) {
            Schema::table('telegram_groups', function (Blueprint $table) {
                $table->unsignedBigInteger('topic_id')->nullable();
                $table->timestamp('last_tested_at')->nullable();
                $table->string('last_test_status', 20)->nullable();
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
                $table->boolean('send_tracking_link')->default(true);
                $table->boolean('is_silent')->default(false);
                $table->boolean('is_active')->default(true);
                $table->text('description')->nullable();
                $table->timestamp('last_triggered_at')->nullable();
                $table->timestamp('last_test_at')->nullable();
                $table->string('last_test_status', 20)->nullable();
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

        if (!Schema::hasTable('departments')) {
            Schema::create('departments', function (Blueprint $table) {
                $table->id();
                $table->string('dept_name')->nullable();
                $table->unsignedBigInteger('branch_id')->nullable();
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
    }

    public function test_telegram_notification_rule_crud_and_views(): void
    {
        Gate::before(fn () => true);

        $admin = Admin::firstOrCreate(
            ['id' => 1],
            ['name' => 'Super Admin', 'email' => 'admin@test.com', 'username' => 'superadmin', 'is_active' => true]
        );
        $this->actingAs($admin, 'admin');

        $channelA = TelegramGroup::create([
            'name' => 'HQ Management Group',
            'chat_id' => '-100111222333',
            'topic_id' => null,
            'is_active' => true,
        ]);

        $channelB = TelegramGroup::create([
            'name' => 'Toul Kork Forum Supergroup',
            'chat_id' => '-100444555666',
            'topic_id' => 12,
            'is_active' => true,
        ]);

        // 1. Store rule
        $response = $this->post(route('admin.telegram-rules.store'), [
            'name' => 'Leave Requests to Management & Toul Kork',
            'event_key' => TelegramGroup::EVENT_LEAVE_REQUEST,
            'branch_scope' => 'all',
            'channel_ids' => [$channelA->id, $channelB->id],
            'send_location' => 1,
            'send_selfie' => 1,
            'is_silent' => 0,
            'is_active' => 1,
            'description' => 'Dispatches leave requests across channels',
        ]);

        $response->assertRedirect(route('admin.telegram-rules.index'));
        $response->assertSessionHas('success');

        $rule = TelegramNotificationRule::where('name', 'Leave Requests to Management & Toul Kork')->first();
        $this->assertNotNull($rule);
        $this->assertSame(TelegramGroup::EVENT_LEAVE_REQUEST, $rule->event_key);
        $this->assertCount(2, $rule->channel_ids);

        // 2. Index listing
        $indexResponse = $this->get(route('admin.telegram-rules.index'));
        $indexResponse->assertOk();
        $indexResponse->assertSee('Leave Requests to Management & Toul Kork');
        $indexResponse->assertSee('HQ Management Group');
        $indexResponse->assertSee('#12');

        // 3. Edit view
        $this->withoutExceptionHandling();
        $editResponse = $this->get(route('admin.telegram-rules.edit', $rule->id));
        $editResponse->assertOk();
        $editResponse->assertSee('HQ Management Group');

        // 4. Update rule
        $updateResponse = $this->put(route('admin.telegram-rules.update', $rule->id), [
            'name' => 'Leave Requests to Management (Updated)',
            'event_key' => TelegramGroup::EVENT_LEAVE_REQUEST,
            'branch_scope' => 'all',
            'channel_ids' => [$channelA->id],
            'send_location' => 1,
            'send_selfie' => 0,
            'is_silent' => 1,
            'is_active' => 1,
        ]);
        $updateResponse->assertRedirect(route('admin.telegram-rules.index'));

        $rule->refresh();
        $this->assertSame('Leave Requests to Management (Updated)', $rule->name);
        $this->assertCount(1, $rule->channel_ids);
        $this->assertTrue($rule->is_silent);

        // 5. Toggle status (HTTP Redirect & AJAX JSON)
        $toggleResponse = $this->get(route('admin.telegram-rules.toggle-status', $rule->id));
        $toggleResponse->assertRedirect();
        $rule->refresh();
        $this->assertFalse($rule->is_active);

        $toggleAjaxResponse = $this->getJson(route('admin.telegram-rules.toggle-status', $rule->id));
        $toggleAjaxResponse->assertOk()->assertJson(['status' => true, 'is_active' => true]);
        $rule->refresh();
        $this->assertTrue($rule->is_active);

        // 6. Delete rule (AJAX JSON)
        $deleteAjaxResponse = $this->getJson(route('admin.telegram-rules.delete', $rule->id));
        $deleteAjaxResponse->assertOk()->assertJson(['status' => true]);
        $this->assertNull(TelegramNotificationRule::find($rule->id));
    }

    public function test_telegram_service_routes_recipients_via_notification_rules(): void
    {
        $channel = TelegramGroup::create([
            'name' => 'Sales Alert Channel',
            'chat_id' => '-100888999',
            'topic_id' => 99,
            'is_active' => true,
        ]);

        $rule = TelegramNotificationRule::create([
            'name' => 'Attendance Summary Rule',
            'event_key' => TelegramGroup::EVENT_ATTENDANCE_SUMMARY,
            'branch_scope' => 'all',
            'channel_ids' => [$channel->id],
            'is_active' => true,
        ]);

        $telegramService = app(TelegramService::class);
        $refMethod = new \ReflectionMethod($telegramService, 'resolveConfiguredRecipients');
        $refMethod->setAccessible(true);

        $recipients = $refMethod->invoke(
            $telegramService,
            TelegramGroup::EVENT_ATTENDANCE_SUMMARY,
            'All Branches',
            'All Departments'
        );

        $this->assertNotEmpty($recipients);
        $found = collect($recipients)->first(fn ($r) => $r['chat_id'] === '-100888999' && (int) $r['topic_id'] === 99);
        $this->assertNotNull($found, 'Recipient configured in TelegramNotificationRule was resolved by TelegramService.');
    }

    public function test_go_out_rule_controls_the_selfie_and_pin_independently_of_channel_settings(): void
    {
        Gate::before(fn () => true);
        $admin = Admin::firstOrCreate(
            ['id' => 1],
            ['name' => 'Super Admin', 'email' => 'admin@test.com', 'username' => 'superadmin', 'is_active' => true]
        );
        $this->actingAs($admin, 'admin');

        config(['services.telegram.bot_token' => 'route-test-token']);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.telegram.org/botroute-test-token/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);
        $targetBranchId = DB::table('branches')->insertGetId(['name' => 'Target Branch']);

        foreach ([
            '-100444331' => [true, true],
            '-100444332' => [false, true],
            '-100444333' => [true, false],
            '-100444334' => [false, false],
        ] as $chatId => [$sendSelfie, $sendLocation]) {
            $channel = TelegramGroup::create([
                'name' => 'Go Out',
                'chat_id' => (string) $chatId,
                'topic_id' => 42,
                'send_selfie' => !$sendSelfie,
                'send_location' => !$sendLocation,
                'is_active' => true,
            ]);
            $targetOnly = (string) $chatId === '-100444331';
            $this->post(route('admin.telegram-rules.store'), [
                'name' => 'Go Out',
                'event_key' => TelegramGroup::EVENT_BRANCH_ROUTE_COMPLETED,
                'branch_scope' => $targetOnly ? 'specific' : 'all',
                'branch_ids' => $targetOnly ? [$targetBranchId] : [],
                'channel_ids' => [$channel->id],
                'send_selfie' => (string) (int) $sendSelfie,
                'send_location' => (string) (int) $sendLocation,
                // Live tracking is independent of the map toggle: enable it on the selfie chats only.
                'send_tracking_link' => (string) (int) $sendSelfie,
                'is_active' => '1',
            ])->assertRedirect(route('admin.telegram-rules.index'));
        }

        $job = new SendTelegramEventNotification(
            TelegramGroup::EVENT_BRANCH_ROUTE_COMPLETED,
            '<b>Go Out completed</b>',
            branchName: 'Origin Branch',
            latitude: 11.56,
            longitude: 104.92,
            photoPath: public_path('assets/images/favicon.png'),
            trackingUrl: 'https://hr.test/admin/daily-records/branch-routes?search=route-1',
            additionalBranchNames: ['Target Branch']
        );
        $job->handle(app(TelegramService::class));

        $mapUrl = 'https://www.google.com/maps?q=11.56,104.92';
        $trackUrl = 'https://hr.test/admin/daily-records/branch-routes?search=route-1';
        foreach (['-100444331', '-100444332'] as $chatId) {
            Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sendLocation')
                && $request['chat_id'] === $chatId && $request['latitude'] === 11.56
                && $request['longitude'] === 104.92 && $request['message_thread_id'] === 42);
        }
        foreach (['-100444331', '-100444333'] as $chatId) {
            Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sendPhoto')
                && str_contains($request->body(), "\r\n{$chatId}\r\n")
                && str_contains($request->body(), 'filename="favicon.png"')
                && str_contains($request->body(), 'href="' . $mapUrl . '"') === ($chatId === '-100444331')
                && str_contains($request->body(), 'href="' . $trackUrl . '"')
                && str_contains($request->body(), "\r\n42\r\n"));
        }
        foreach (['-100444332', '-100444334'] as $chatId) {
            Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sendMessage')
                && $request['chat_id'] === $chatId
                && str_contains($request['text'], '<b>Go Out completed</b>')
                && str_contains($request['text'], 'href="' . $mapUrl . '"') === ($chatId === '-100444332')
                && !str_contains($request['text'], 'href="' . $trackUrl . '"'));
        }
        Http::assertSentCount(6);

        $job->messageText = '<b>Go Out without a selfie</b>';
        $job->photoPath = null;
        $job->handle(app(TelegramService::class));
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sendMessage')
            && $request['chat_id'] === '-100444331'
            && str_contains($request['text'], '<b>Go Out without a selfie</b>')
            && str_contains($request['text'], 'href="' . $mapUrl . '"')
            && $request['message_thread_id'] === 42);
        Http::assertSentCount(12);

        $job->messageText = '<b>Go Out without GPS</b>';
        $job->photoPath = public_path('assets/images/favicon.png');
        $job->latitude = null;
        $job->longitude = null;
        $job->handle(app(TelegramService::class));
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sendPhoto')
            && str_contains($request->body(), "\r\n-100444331\r\n")
            && str_contains($request->body(), '<b>Go Out without GPS</b>')
            && !str_contains($request->body(), $mapUrl));
        Http::assertSentCount(16);
    }

    public function test_delivery_job_includes_photos_and_tracking_even_when_optional_media_settings_are_off(): void
    {
        config(['services.telegram.bot_token' => 'delivery-test-token']);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.telegram.org/botdelivery-test-token/sendMediaGroup' => Http::response(['ok' => true, 'result' => [
                ['message_id' => 1], ['message_id' => 2],
            ]]),
        ]);

        $channel = TelegramGroup::create([
            'name' => 'Delivery Topic',
            'chat_id' => '-100444333',
            'topic_id' => 42,
            'send_selfie' => false,
            'send_location' => false,
            'is_active' => true,
        ]);
        TelegramNotificationRule::create([
            'name' => 'Delivery Updates',
            'event_key' => TelegramGroup::EVENT_DELIVERY_CUSTOMER,
            'branch_scope' => 'all',
            'channel_ids' => [$channel->id],
            'send_selfie' => false,
            'send_location' => false,
            'is_active' => true,
        ]);
        $trackingUrl = 'https://delivery.example/track/live/test-token';
        $job = new SendTelegramEventNotification(
            TelegramGroup::EVENT_DELIVERY_CUSTOMER,
            '<b>Delivery started</b>',
            photoPaths: ['assets/images/favicon.png', 'assets/images/favicon2.png'],
            trackingUrl: $trackingUrl
        );

        $job->handle(app(TelegramService::class));
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sendMediaGroup')
            && str_contains($request->body(), 'favicon.png')
            && str_contains($request->body(), 'favicon2.png')
            && str_contains(str_replace('\\/', '/', $request->body()), $trackingUrl)
            && str_contains($request->body(), 'name="message_thread_id"')
            && str_contains($request->body(), "\r\n42\r\n"));

        Http::assertSentCount(1);

        TelegramNotificationRule::query()->update(['send_tracking_link' => false]);
        $job->handle(app(TelegramService::class));
        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sendMediaGroup')
            && !str_contains(str_replace('\\/', '/', $request->body()), $trackingUrl));
    }

    public function test_attendance_scan_during_go_out_sends_the_live_tracking_link_as_plain_text(): void
    {
        config(['services.telegram.bot_token' => 'attendance-go-out-token']);
        Http::preventStrayRequests();
        Http::fake(['https://api.telegram.org/botattendance-go-out-token/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
        $channel = TelegramGroup::create(['name' => 'Attendance', 'chat_id' => '-100555001', 'is_active' => true]);
        $rule = TelegramNotificationRule::create([
            'name' => 'Attendance', 'event_key' => TelegramGroup::EVENT_ATTENDANCE_CHECKIN, 'branch_scope' => 'all',
            'channel_ids' => [$channel->id], 'send_location' => false, 'send_selfie' => false, 'is_active' => true,
        ]);
        $url = 'https://hr.test/track/go-out/22222222-3333-4444-5555-666666666666/' . str_repeat('a', 32);

        $this->assertTrue(app(TelegramService::class)->sendToAction(
            TelegramGroup::EVENT_ATTENDANCE_CHECKIN, '👤 Check-in', null, 'Head Office', trackingUrl: $url
        ));
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sendMessage')
            && str_contains($request['text'], '🧭 តាមដានការងារចេញក្រៅ (Live tracking): ' . $url));

        $rule->update(['send_tracking_link' => false]);
        app(TelegramService::class)->sendToAction(TelegramGroup::EVENT_ATTENDANCE_CHECKIN, '👤 Check-in 2', null, 'Head Office', trackingUrl: $url);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sendMessage')
            && $request['text'] === '👤 Check-in 2');
    }

    public function test_telegram_rate_limit_waits_and_retries_and_a_failed_location_pin_does_not_fail_the_message(): void
    {
        \Illuminate\Support\Sleep::fake();
        config(['services.telegram.bot_token' => 'rate-limit-token']);
        Http::preventStrayRequests();
        $tooMany = ['ok' => false, 'error_code' => 429, 'description' => 'Too Many Requests: retry after 12', 'parameters' => ['retry_after' => 12]];
        Http::fake([
            'https://api.telegram.org/botrate-limit-token/sendMessage' => Http::sequence()
                ->push($tooMany, 429)
                ->push(['ok' => true, 'result' => ['message_id' => 7]]),
            'https://api.telegram.org/botrate-limit-token/sendPhoto' => Http::sequence()
                ->push($tooMany, 429)
                ->push(['ok' => true, 'result' => ['message_id' => 8]]),
            'https://api.telegram.org/botrate-limit-token/sendLocation' => Http::response(
                ['ok' => false, 'error_code' => 429, 'description' => 'Too Many Requests: retry after 99', 'parameters' => ['retry_after' => 99]], 429),
        ]);
        $channel = TelegramGroup::create(['name' => 'Busy group', 'chat_id' => '-100777', 'is_active' => true]);
        TelegramNotificationRule::create([
            'name' => 'Check out', 'event_key' => TelegramGroup::EVENT_ATTENDANCE_CHECKOUT, 'branch_scope' => 'all',
            'channel_ids' => [$channel->id], 'send_location' => true, 'send_selfie' => true, 'is_active' => true,
        ]);
        $service = app(TelegramService::class);

        $this->assertTrue($service->sendToAction(TelegramGroup::EVENT_ATTENDANCE_CHECKOUT, 'Check-out', null, 'HQ', null, 11.5, 104.9));
        $this->assertTrue($service->sendPhotoToAction(TelegramGroup::EVENT_ATTENDANCE_CHECKOUT, public_path('assets/images/favicon.png'), 'Check-out', null, 'HQ', null, 11.5, 104.9));

        // Each 429 waited retry_after (+1s) and resent once; the 99s pin limit is skipped, not retried.
        \Illuminate\Support\Sleep::assertSequence([
            \Illuminate\Support\Sleep::for(13)->seconds(),
            \Illuminate\Support\Sleep::for(13)->seconds(),
        ]);
        Http::assertSentCount(6);
    }

    public function test_delivery_selfie_is_attached_as_a_document_when_telegram_rejects_the_photo(): void
    {
        config(['services.telegram.bot_token' => 'delivery-fallback-token', 'services.telegram.chat_id' => '-100456']);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.telegram.org/botdelivery-fallback-token/sendPhoto' => Http::response(['ok' => false, 'description' => 'PHOTO_INVALID_DIMENSIONS'], 400),
            'https://api.telegram.org/botdelivery-fallback-token/sendDocument' => Http::response(['ok' => true, 'result' => ['message_id' => 10]]),
        ]);

        $sent = app(TelegramService::class)->sendToAction(
            TelegramGroup::EVENT_DELIVERY_CUSTOMER,
            '<b>Return completed</b>',
            'HTML',
            photoPaths: ['assets/images/favicon.png']
        );

        $this->assertTrue($sent);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sendDocument')
            && str_contains($request->body(), 'filename="favicon.png"')
            && str_contains($request->body(), '<b>Return completed</b>'));
        Http::assertSentCount(2);
    }

    public function test_delivery_worker_can_send_the_return_selfie_from_its_url_when_the_file_is_unavailable(): void
    {
        config(['services.telegram.bot_token' => 'delivery-fallback-token', 'services.telegram.chat_id' => '-100456']);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.telegram.org/botdelivery-fallback-token/sendPhoto' => Http::sequence()
                ->push(['ok' => true, 'result' => ['message_id' => 10]])
                ->push(['ok' => false, 'description' => 'Failed to get HTTP URL content'], 400),
            'https://api.telegram.org/botdelivery-fallback-token/sendMessage' => Http::response(['ok' => true, 'result' => ['message_id' => 11]]),
        ]);
        $path = 'uploads/delivery-action-selfies/fe8d86e3-4ac2-4b7b-a35f-dd07f345f652_19_route_complete.jpg';
        $this->assertFileDoesNotExist(public_path($path));
        $telegram = app(TelegramService::class);

        $this->assertTrue($telegram->sendToAction(TelegramGroup::EVENT_DELIVERY_CUSTOMER, 'Return completed', 'HTML', photoPaths: [$path]));
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sendPhoto')
            && $request['photo'] === asset($path) && $request['caption'] === 'Return completed');
        Http::assertSentCount(1);

        $this->assertFalse($telegram->sendToAction(TelegramGroup::EVENT_DELIVERY_CUSTOMER, 'Return completed', 'HTML', photoPaths: [$path]));
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sendMessage')
            && str_contains($request['text'], 'href="' . asset($path) . '"'));
        Http::assertSentCount(3);
    }

    public function test_telegram_rule_test_action_sends_sample_messages(): void
    {
        Gate::before(fn () => true);

        $admin = Admin::firstOrCreate(
            ['id' => 1],
            ['name' => 'Super Admin', 'email' => 'admin@test.com', 'username' => 'superadmin', 'is_active' => true]
        );
        $this->actingAs($admin, 'admin');

        $channel = TelegramGroup::create([
            'name' => 'Test Channel Target',
            'chat_id' => '-100777666',
            'topic_id' => 55,
            'is_active' => true,
        ]);

        $rule = TelegramNotificationRule::create([
            'name' => 'Test Notification Rule',
            'event_key' => TelegramGroup::EVENT_RESIGNATION_REQUEST,
            'branch_scope' => 'all',
            'channel_ids' => [$channel->id],
            'is_active' => true,
        ]);

        $mockTelegram = $this->createMock(TelegramService::class);
        $mockTelegram->expects($this->once())
            ->method('sendMessage')
            ->with('-100777666', $this->stringContains('Test Notification Rule'), 'HTML', 55)
            ->willReturn(true);
        $this->app->instance(TelegramService::class, $mockTelegram);

        $response = $this->get(route('admin.telegram-rules.test', $rule->id));
        $response->assertRedirect();
        $response->assertSessionHas('success');

        $rule->refresh();
        $this->assertSame('success', $rule->last_test_status);
        $this->assertNotNull($rule->last_test_at);
    }

    public function test_branch_route_rule_test_sends_sample_photo_and_map_only_when_enabled(): void
    {
        Gate::before(fn () => true);
        $admin = Admin::firstOrCreate(
            ['id' => 1],
            ['name' => 'Super Admin', 'email' => 'admin@test.com', 'username' => 'superadmin', 'is_active' => true]
        );
        $this->actingAs($admin, 'admin');
        config(['services.telegram.bot_token' => 'branch-route-sample-token']);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.telegram.org/botbranch-route-sample-token/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);
        $channel = TelegramGroup::create([
            'name' => 'Branch Route Test Topic', 'chat_id' => '-100777666', 'topic_id' => 55, 'is_active' => true,
        ]);
        $rule = TelegramNotificationRule::create([
            'name' => 'Go Out & Field Tasks',
            'event_key' => TelegramGroup::EVENT_RESIGNATION_REQUEST,
            'event_keys' => [TelegramGroup::EVENT_RESIGNATION_REQUEST, TelegramGroup::EVENT_BRANCH_ROUTE_CANCELLED],
            'branch_scope' => 'all',
            'channel_ids' => [$channel->id],
            'send_location' => true,
            'send_selfie' => true,
            'is_active' => true,
        ]);

        $testUrl = route('admin.telegram-rules.test', $rule->id);
        $this->getJson($testUrl)->assertOk()->assertJsonPath('status', true);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sendPhoto')
            && str_contains($request->body(), 'filename="kneayerng-app-logo.png"')
            && str_contains($request->body(), 'Go Out &amp; Field Tasks')
            && str_contains($request->body(), __('index.branch_route_test_sample'))
            && str_contains($request->body(), 'href="https://www.google.com/maps?q=11.5564,104.9282"')
            && str_contains($request->body(), "\r\n55\r\n"));
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sendLocation')
            && $request['chat_id'] === '-100777666' && $request['message_thread_id'] === 55
            && $request['latitude'] === 11.5564 && $request['longitude'] === 104.9282);
        Http::assertSentCount(2);

        $rule->update(['send_location' => false, 'send_selfie' => false]);
        $this->getJson($testUrl)->assertOk()->assertJsonPath('status', true);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sendMessage')
            && str_contains($request['text'], 'Go Out &amp; Field Tasks')
            && !str_contains($request['text'], 'google.com/maps'));
        Http::assertSentCount(3);
    }

    public function test_sync_default_rules_from_existing_telegram_groups(): void
    {
        Gate::before(fn () => true);

        $admin = Admin::firstOrCreate(
            ['id' => 1],
            ['name' => 'Super Admin', 'email' => 'admin@test.com', 'username' => 'superadmin', 'is_active' => true]
        );
        $this->actingAs($admin, 'admin');

        // Create legacy channels with chat_ids
        $mgmtChannel = TelegramGroup::create([
            'name' => 'Management HQ',
            'chat_id' => '-1002799577548',
            'action_key' => TelegramGroup::ACTION_ATTENDANCE,
            'event_keys' => [TelegramGroup::EVENT_ATTENDANCE_CHECKIN],
            'is_active' => true,
        ]);

        $leaveChannel = TelegramGroup::create([
            'name' => 'Leave Operations',
            'chat_id' => '-1002727901053',
            'action_key' => TelegramGroup::ACTION_LEAVE,
            'event_keys' => [TelegramGroup::EVENT_LEAVE_REQUEST],
            'is_active' => true,
        ]);

        $response = $this->post(route('admin.telegram-rules.sync-default'));
        $response->assertRedirect(route('admin.telegram-rules.index'));
        $response->assertSessionHas('success');

        // Assert rules were generated automatically
        $leaveRule = TelegramNotificationRule::where('event_key', TelegramGroup::EVENT_LEAVE_REQUEST)->first();
        $this->assertNotNull($leaveRule, 'Leave rule was automatically generated from existing channel');
        $this->assertContains($leaveChannel->id, $leaveRule->channel_ids);

        $summaryRule = TelegramNotificationRule::where('event_key', TelegramGroup::EVENT_ATTENDANCE_SUMMARY)->first();
        $this->assertNotNull($summaryRule, 'Attendance summary digest rule was automatically created');
        $this->assertContains($mgmtChannel->id, $summaryRule->channel_ids);
    }

    public function test_deactivated_notification_rule_strictly_does_not_send_or_fallback(): void
    {
        // 1. Set fallback chat id in config
        config(['services.telegram.chat_id' => '-1009999999999']);

        // 2. Create a legacy group that would previously catch all events
        $legacyGroup = TelegramGroup::create([
            'name' => 'Legacy Catch All Group',
            'chat_id' => '-1001112223334',
            'action_key' => TelegramGroup::ACTION_GENERAL,
            'send_for_all' => true,
            'is_active' => true,
        ]);

        // 3. Create a channel for the rule
        $ruleChannel = TelegramGroup::create([
            'name' => 'Leave Channel',
            'chat_id' => '-100555666777',
            'is_active' => true,
        ]);

        // 4. Create an INACTIVE rule for leave request
        $rule = TelegramNotificationRule::create([
            'name' => 'Disabled Leave Rule',
            'event_key' => TelegramGroup::EVENT_LEAVE_REQUEST,
            'branch_scope' => 'all',
            'channel_ids' => [$ruleChannel->id],
            'is_active' => false, // USER TURNED THIS OFF!
        ]);

        $telegramService = app(TelegramService::class);
        $refMethod = new \ReflectionMethod($telegramService, 'resolveConfiguredRecipients');
        $refMethod->setAccessible(true);

        $recipients = $refMethod->invoke(
            $telegramService,
            TelegramGroup::EVENT_LEAVE_REQUEST,
            'All Branches',
            'All Departments'
        );

        // Strict deactivation: MUST BE EMPTY! No fallback to legacy group, no fallback to .env!
        $this->assertEmpty($recipients, 'When a notification rule for an event is deactivated, recipients must be strictly empty.');
    }

    public function test_active_notification_rule_only_sends_to_assigned_channels_and_ignores_other_groups(): void
    {
        // Legacy group that has send_for_all = true
        $legacyGroup = TelegramGroup::create([
            'name' => 'HQ General Catch-All Group',
            'chat_id' => '-100111111111',
            'action_key' => TelegramGroup::ACTION_GENERAL,
            'send_for_all' => true,
            'is_active' => true,
        ]);

        // Dedicated channel
        $targetChannel = TelegramGroup::create([
            'name' => 'Dedicated Advance Salary Channel',
            'chat_id' => '-100888888888',
            'is_active' => true,
        ]);

        // Active rule configured ONLY for Advance Salary to $targetChannel
        TelegramNotificationRule::create([
            'name' => 'Advance Salary Dedicated Rule',
            'event_key' => TelegramGroup::EVENT_ADVANCE_SALARY_REQUEST,
            'branch_scope' => 'all',
            'channel_ids' => [$targetChannel->id],
            'is_active' => true,
        ]);

        $telegramService = app(TelegramService::class);
        $refMethod = new \ReflectionMethod($telegramService, 'resolveConfiguredRecipients');
        $refMethod->setAccessible(true);

        $recipients = $refMethod->invoke(
            $telegramService,
            TelegramGroup::EVENT_ADVANCE_SALARY_REQUEST,
            'All Branches',
            'All Departments'
        );

        $chatIds = array_column($recipients, 'chat_id');
        $this->assertContains('-100888888888', $chatIds, 'Target channel receives the event.');
        $this->assertNotContains('-100111111111', $chatIds, 'Legacy catch-all group is strictly excluded when rules are active.');
    }

    public function test_branch_route_matching_cleans_auxiliary_text(): void
    {
        $branchId = DB::table('branches')->insertGetId([
            'name' => 'Phnom Penh HQ',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $rule = new TelegramNotificationRule([
            'branch_scope' => 'specific',
            'branch_ids' => [$branchId],
        ]);

        $this->assertTrue(
            $rule->matchesBranch('Phnom Penh HQ ➔ Toul Kork (ការងារចេញក្រៅ)'),
            'Branch route formatted name correctly extracts and matches base branch name.'
        );
        $this->assertTrue(
            $rule->matchesBranch('Phnom Penh HQ'),
            'Exact branch name matches.'
        );
        $this->assertFalse(
            $rule->matchesBranch('Siem Reap Branch'),
            'Different branch does not match.'
        );
    }

    public function test_telegram_rules_paginate_all_returns_all_records_and_resets_page(): void
    {
        Gate::before(fn () => true);

        $admin = Admin::firstOrCreate(
            ['id' => 1],
            ['name' => 'Super Admin', 'email' => 'admin@test.com', 'username' => 'superadmin', 'is_active' => true]
        );
        $this->actingAs($admin, 'admin');

        for ($i = 1; $i <= 15; $i++) {
            TelegramNotificationRule::create([
                'name' => "Rule Pagination {$i}",
                'event_key' => TelegramGroup::EVENT_LEAVE_REQUEST,
                'branch_scope' => 'all',
                'channel_ids' => [1],
                'is_active' => true,
            ]);
        }

        $response = $this->get(route('admin.telegram-rules.index', ['per_page' => 'all', 'page' => 3]));
        $response->assertOk();
        $paginator = $response->viewData('rules');
        $this->assertGreaterThanOrEqual(15, $paginator->total());
        $this->assertSame(1, $paginator->currentPage());
        $this->assertCount($paginator->total(), $paginator->items());
    }

    public function test_telegram_rule_edit_modal_flow(): void
    {
        Gate::before(fn () => true);

        $admin = Admin::firstOrCreate(
            ['id' => 1],
            ['name' => 'Super Admin', 'email' => 'admin@test.com', 'username' => 'superadmin', 'is_active' => true]
        );
        $this->actingAs($admin, 'admin');

        $channel = TelegramGroup::create([
            'name' => 'Channel for Rule Modal',
            'chat_id' => '-100987654321',
            'is_active' => true,
        ]);

        $rule = TelegramNotificationRule::create([
            'name' => 'Rule for Modal Edit',
            'event_key' => TelegramGroup::EVENT_LEAVE_REQUEST,
            'branch_scope' => 'all',
            'channel_ids' => [$channel->id],
            'is_active' => true,
        ]);

        // 1. Index contains trigger and modal markup
        $indexResponse = $this->get(route('admin.telegram-rules.index'));
        $indexResponse->assertOk();
        $indexResponse->assertSee('data-open-telegram-rule-modal', false);
        $indexResponse->assertSee('id="telegramRuleActionModal"', false);

        // 2. Edit with modal query parameter
        $editModalResponse = $this->get(route('admin.telegram-rules.edit', [
            'telegram_rule' => $rule->id,
            'telegram_rule_modal' => '1',
        ]));
        $editModalResponse->assertOk();
        $editModalResponse->assertSee('name="telegram_rule_modal"', false);

        // 3. Update with modal returns modal-saved view
        $updateModalResponse = $this->put(route('admin.telegram-rules.update', $rule->id), [
            'name' => 'Rule Modal Updated',
            'event_key' => TelegramGroup::EVENT_LEAVE_REQUEST,
            'branch_scope' => 'all',
            'channel_ids' => [$channel->id],
            'send_location' => 1,
            'send_selfie' => 1,
            'is_silent' => 0,
            'is_active' => 1,
            'telegram_rule_modal' => '1',
        ]);
        $updateModalResponse->assertOk();
        $updateModalResponse->assertViewIs('admin.telegramRule.common.modal-saved');
        $updateModalResponse->assertSee('telegram-rule-action-saved');

        $rule->refresh();
        $this->assertSame('Rule Modal Updated', $rule->name);
    }

    public function test_telegram_rule_multi_select_events_crud_and_matching(): void
    {
        Gate::before(fn () => true);

        $admin = Admin::firstOrCreate(
            ['id' => 1],
            ['name' => 'Super Admin', 'email' => 'admin@test.com', 'username' => 'superadmin', 'is_active' => true]
        );
        $this->actingAs($admin, 'admin');

        $channel = TelegramGroup::create([
            'name' => 'Multi Event Channel',
            'chat_id' => '-100555666777',
            'is_active' => true,
        ]);

        // 1. Create with multiple events
        $response = $this->post(route('admin.telegram-rules.store'), [
            'name' => 'Combined Attendance and Leave Rule',
            'event_keys' => [TelegramGroup::EVENT_LEAVE_REQUEST, TelegramGroup::EVENT_ATTENDANCE_CHECKIN],
            'branch_scope' => 'all',
            'channel_ids' => [$channel->id],
            'send_location' => 1,
            'send_selfie' => 1,
            'is_silent' => 0,
            'is_active' => 1,
        ]);
        $response->assertRedirect(route('admin.telegram-rules.index'));

        $rule = TelegramNotificationRule::where('name', 'Combined Attendance and Leave Rule')->first();
        $this->assertNotNull($rule);
        $this->assertCount(2, $rule->event_keys_list);
        $this->assertTrue($rule->matchesEvent(TelegramGroup::EVENT_LEAVE_REQUEST));
        $this->assertTrue($rule->matchesEvent(TelegramGroup::EVENT_ATTENDANCE_CHECKIN));
        $this->assertFalse($rule->matchesEvent(TelegramGroup::EVENT_ADVANCE_SALARY_REQUEST));

        // 2. Index renders multi-event badges
        $indexResponse = $this->get(route('admin.telegram-rules.index'));
        $indexResponse->assertOk();
        $indexResponse->assertSee('Combined Attendance and Leave Rule');

        // 3. Edit view shows both events selected
        $editResponse = $this->get(route('admin.telegram-rules.edit', $rule->id));
        $editResponse->assertOk();

        // 4. Update with three events
        $updateResponse = $this->put(route('admin.telegram-rules.update', $rule->id), [
            'name' => 'Combined Three Events Rule',
            'event_keys' => [
                TelegramGroup::EVENT_LEAVE_REQUEST,
                TelegramGroup::EVENT_ATTENDANCE_CHECKIN,
                TelegramGroup::EVENT_ADVANCE_SALARY_REQUEST,
            ],
            'branch_scope' => 'all',
            'channel_ids' => [$channel->id],
            'send_location' => 1,
            'send_selfie' => 1,
            'is_silent' => 0,
            'is_active' => 1,
        ]);
        $updateResponse->assertRedirect(route('admin.telegram-rules.index'));

        $rule->refresh();
        $this->assertSame('Combined Three Events Rule', $rule->name);
        $this->assertCount(3, $rule->event_keys_list);
        $this->assertTrue($rule->matchesEvent(TelegramGroup::EVENT_ADVANCE_SALARY_REQUEST));
    }
}
