<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileFunctionPermission;
use App\Http\Middleware\SPAuthGateMW;
use App\Http\Middleware\VerifyAppSecurityAccess;
use App\Jobs\SendTelegramEventNotification;
use App\Models\Admin;
use App\Models\Branch;
use App\Models\Delivery;
use App\Models\DeliveryLocationPoint;
use App\Models\TelegramGroup;
use App\Models\User;
use App\Services\TelegramService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Laravel\Passport\Passport;
use Tests\TestCase;

class DeliveryAdminManagementTest extends TestCase
{
    private Admin $admin;
    private User $driver;
    private Branch $branch;

    public function createApplication()
    {
        $app = require __DIR__ . '/../../bootstrap/app.php';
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

        Schema::create('admins', function (Blueprint $t) {
            $t->id();
            $t->string('name')->default('Admin');
            $t->string('username')->default('admin');
            $t->string('email')->default('admin@test.com');
            $t->string('password');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name')->default('Default Co');
            $t->string('logo')->nullable();
            $t->timestamps();
        });

        Schema::create('branches', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name')->default('Central Branch');
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name')->default('Courier Sok');
            $t->string('email')->default('courier@test.com');
            $t->string('phone')->nullable()->default('012888999');
            $t->string('avatar')->nullable();
            $t->string('username')->default('courier');
            $t->string('password')->default('secret');
            $t->unsignedBigInteger('role_id')->default(1);
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('branch_id')->default(1);
            $t->unsignedBigInteger('department_id')->nullable();
            $t->boolean('status')->default(true);
            $t->boolean('is_active')->default(true);
            $t->softDeletes();
            $t->timestamps();
        });

        Schema::create('deliveries', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('branch_id')->nullable();
            $t->unsignedBigInteger('destination_branch_id')->nullable();
            $t->string('delivery_type', 30)->default('customer');
            $t->string('tracking_token', 64)->unique();
            $t->string('tracking_code', 50)->nullable();
            $t->string('invoice_number', 100)->nullable();
            $t->string('customer_name', 255);
            $t->string('customer_phone', 50);
            $t->string('destination_address', 500)->nullable();
            $t->decimal('destination_latitude', 10, 7)->nullable();
            $t->decimal('destination_longitude', 10, 7)->nullable();
            $t->string('origin_address', 500)->nullable();
            $t->decimal('origin_latitude', 10, 7)->nullable();
            $t->decimal('origin_longitude', 10, 7)->nullable();
            $t->decimal('current_latitude', 10, 7)->nullable();
            $t->decimal('current_longitude', 10, 7)->nullable();
            $t->decimal('heading', 6, 2)->nullable();
            $t->decimal('speed', 6, 2)->nullable();
            $t->timestamp('last_ping_at')->nullable();
            $t->string('status', 30)->default('pending');
            $t->timestamp('started_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->string('proof_photo_path', 500)->nullable();
            $t->string('driver_selfie', 255)->nullable();
            $t->json('product_photos')->nullable();
            $t->text('notes')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamps();
        });

        Schema::create('theme_settings', function (Blueprint $t) {
            $t->id();
            $t->timestamps();
        });

        (require database_path('migrations/2026_12_02_000001_create_delivery_location_points_table.php'))->up();
        (require database_path('migrations/2026_12_03_000001_create_delivery_commission_tables.php'))->up();

        $this->admin = Admin::create([
            'name' => 'System Admin',
            'username' => 'sysadmin',
            'email' => 'sysadmin@test.com',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        $this->branch = Branch::create([
            'name' => 'Phnom Penh Main Branch',
        ]);

        $this->driver = User::create([
            'name' => 'Driver Rathana',
            'email' => 'rathana@test.com',
            'phone' => '098112233',
            'username' => 'rathana',
            'password' => bcrypt('password'),
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);

        Gate::before(fn () => true);
    }

    public function test_deliveries_index_page_loads_with_kpis_and_records(): void
    {
        $this->withoutExceptionHandling();
        $delivery = Delivery::create([
            'user_id' => $this->driver->id,
            'branch_id' => $this->branch->id,
            'tracking_token' => 'test-token-12345',
            'tracking_code' => 'DEL-261125-ABCD',
            'invoice_number' => 'INV-2026-0042',
            'customer_name' => 'Chan Borey',
            'customer_phone' => '012345678',
            'destination_address' => 'Russian Blvd, Phnom Penh',
            'destination_latitude' => 11.5600,
            'destination_longitude' => 104.9000,
            'current_latitude' => 11.5550,
            'current_longitude' => 104.9100,
            'speed' => 32.5,
            'status' => Delivery::STATUS_IN_TRANSIT,
            'started_at' => now(),
            'last_ping_at' => now(),
        ]);

        $response = $this->actingAs($this->admin, 'admin')->get(route('admin.deliveries.index'));
        $response->assertOk();

        // Check for KPIs
        $response->assertSee('DEL-261125-ABCD');
        $response->assertSee('INV-2026-0042');
        $response->assertSee('Chan Borey');
        $response->assertSee('Driver Rathana');
        $response->assertSee('012345678');

        // Check for Map and Modals
        $response->assertSee('fleetMap');
        $response->assertSee('modalDeliveryDetails');
        $response->assertSee('modalCreateDelivery');
    }

    public function test_admin_can_export_trip_counts_per_driver(): void
    {
        foreach (['DEL-A', 'DEL-B'] as $i => $code) {
            Delivery::create([
                'user_id' => $this->driver->id,
                'branch_id' => $this->branch->id,
                'delivery_type' => 'customer',
                'tracking_token' => 'token-export-' . $i,
                'tracking_code' => $code,
                'customer_name' => 'Customer ' . $i,
                'customer_phone' => '01200000' . $i,
                'status' => $i === 0 ? Delivery::STATUS_DELIVERED : Delivery::STATUS_CANCELLED,
            ]);
        }

        $index = $this->actingAs($this->admin, 'admin')->get(route('admin.deliveries.index'));
        $index->assertOk()->assertSee('deliveryPerPage')->assertSee(route('admin.deliveries.export', ['group' => 'driver']), false);

        foreach (['driver', 'branch', 'day', 'list'] as $group) {
            $response = $this->actingAs($this->admin, 'admin')
                ->get(route('admin.deliveries.export', ['group' => $group, 'branch_id' => $this->branch->id]));
            $response->assertOk();
            $csv = $response->streamedContent();
            if ($group === 'driver') {
                $this->assertStringContainsString('Driver Rathana', $csv);
                $this->assertMatchesRegularExpression('/"?Driver Rathana"?,[^,]*,2,1,0,1,2,0/', $csv);
            }
            if ($group === 'list') {
                $this->assertStringContainsString('DEL-A', $csv);
                $this->assertStringContainsString('DEL-B', $csv);
            }
        }
    }

    public function test_admin_can_dispatch_new_delivery(): void
    {
        $payload = [
            'user_id' => $this->driver->id,
            'branch_id' => $this->branch->id,
            'delivery_type' => 'customer',
            'invoice_number' => 'INV-DISPATCH-101',
            'customer_name' => 'Kosal Seng',
            'customer_phone' => '077998877',
            'destination_address' => 'St. 271, Sangkat Toul Tompoung',
            'destination_latitude' => 11.5350,
            'destination_longitude' => 104.9150,
            'notes' => 'Fragile items inside box',
        ];

        $response = $this->actingAs($this->admin, 'admin')->post(route('admin.deliveries.store'), $payload);
        $response->assertRedirect(route('admin.deliveries.index'));

        $this->assertDatabaseHas('deliveries', [
            'user_id' => $this->driver->id,
            'invoice_number' => 'INV-DISPATCH-101',
            'customer_name' => 'Kosal Seng',
            'status' => Delivery::STATUS_PENDING,
        ]);
    }

    public function test_admin_can_update_delivery_status(): void
    {
        $delivery = Delivery::create([
            'user_id' => $this->driver->id,
            'branch_id' => $this->branch->id,
            'tracking_token' => 'token-to-update-123',
            'tracking_code' => 'DEL-STATUS-UPDATE',
            'customer_name' => 'Keo Vanna',
            'customer_phone' => '015112233',
            'status' => Delivery::STATUS_IN_TRANSIT,
            'started_at' => now(),
        ]);

        $response = $this->actingAs($this->admin, 'admin')->post(route('admin.deliveries.status', $delivery->id), [
            'status' => Delivery::STATUS_DELIVERED,
            'notes' => 'Handed to customer safely',
        ]);

        $response->assertRedirect();

        $delivery->refresh();
        $this->assertEquals(Delivery::STATUS_DELIVERED, $delivery->status);
        $this->assertNotNull($delivery->completed_at);
        $this->assertStringContainsString('Handed to customer safely', $delivery->notes);
    }

    public function test_live_locations_endpoint_returns_active_drivers_json(): void
    {
        Delivery::create([
            'user_id' => $this->driver->id,
            'branch_id' => $this->branch->id,
            'tracking_token' => 'live-loc-token-999',
            'tracking_code' => 'DEL-LIVE-999',
            'customer_name' => 'Live Customer',
            'customer_phone' => '012111222',
            'current_latitude' => 11.5580,
            'current_longitude' => 104.9220,
            'heading' => 90.0,
            'speed' => 25.0,
            'status' => Delivery::STATUS_IN_TRANSIT,
            'last_ping_at' => now(),
        ]);

        $response = $this->actingAs($this->admin, 'admin')->get(route('admin.deliveries.live-locations'));
        $response->assertOk();
        $response->assertJsonPath('status', true);
        $response->assertJsonPath('count', 1);
        $response->assertJsonPath('deliveries.0.tracking_code', 'DEL-LIVE-999');
        $response->assertJsonPath('deliveries.0.driver_name', 'Driver Rathana');
        $response->assertJsonPath('deliveries.0.speed', 25);
    }

    public function test_show_endpoint_returns_delivery_details_json(): void
    {
        $delivery = Delivery::create([
            'user_id' => $this->driver->id,
            'branch_id' => $this->branch->id,
            'tracking_token' => 'detail-token-888',
            'tracking_code' => 'DEL-DETAIL-888',
            'customer_name' => 'Detail Customer',
            'customer_phone' => '012999000',
            'status' => Delivery::STATUS_PENDING,
        ]);

        $response = $this->actingAs($this->admin, 'admin')->get(route('admin.deliveries.show', $delivery->id));
        $response->assertOk();
        $response->assertJsonPath('status', true);
        $response->assertJsonPath('delivery.tracking_code', 'DEL-DETAIL-888');
        $response->assertJsonPath('delivery.customer_name', 'Detail Customer');
    }

    public function test_customer_public_tracking_page_renders(): void
    {
        $delivery = Delivery::create([
            'user_id' => $this->driver->id,
            'branch_id' => $this->branch->id,
            'tracking_token' => 'pub-live-token-555',
            'tracking_code' => 'DEL-PUB-555',
            'customer_name' => 'Public Customer Test',
            'customer_phone' => '012555666',
            'status' => Delivery::STATUS_IN_TRANSIT,
        ]);

        $response = $this->get(route('delivery.track.live', 'pub-live-token-555'));
        $response->assertOk();
        $response->assertSee('Public Customer Test');
        $response->assertSee('Driver Rathana');
    }

    public function test_completed_public_tracking_page_excludes_return_trip_coordinates(): void
    {
        $completedAt = now()->subMinutes(2);
        $delivery = Delivery::create([
            'user_id' => $this->driver->id,
            'tracking_token' => 'finished-delivery-token',
            'customer_name' => 'Delivery Customer',
            'customer_phone' => '012555666',
            'status' => Delivery::STATUS_DELIVERED,
            'completed_at' => $completedAt,
            'current_latitude' => 11.6667,
            'current_longitude' => 104.6667,
        ]);
        foreach ([[$completedAt->copy()->subMinute(), 11.5556], [now(), 11.6667]] as [$recordedAt, $latitude]) {
            DeliveryLocationPoint::create([
                'delivery_id' => $delivery->id,
                'latitude' => $latitude,
                'longitude' => 104.5556,
                'recorded_at' => $recordedAt,
            ]);
        }
        $key = "delivery_loc_{$delivery->id}";
        Cache::put($key, ['lat' => 11.7778, 'lng' => 104.7778], 60);

        try {
            $this->get($delivery->tracking_url)
                ->assertOk()
                ->assertSee('let driverLat = 11.5556', false)
                ->assertDontSee('11.6667')
                ->assertDontSee('11.7778');
        } finally {
            Cache::forget($key);
        }
    }

    public function test_driver_gps_batches_use_phone_time_and_skip_jitter_while_the_marker_stays_live(): void
    {
        $this->withoutMiddleware([VerifyAppSecurityAccess::class, SPAuthGateMW::class, MobileFunctionPermission::class]);
        $delivery = Delivery::create([
            'user_id' => $this->driver->id, 'branch_id' => $this->branch->id, 'tracking_token' => 'gps-batch-token',
            'customer_name' => 'GPS Customer', 'customer_phone' => '012000111', 'status' => Delivery::STATUS_IN_TRANSIT,
        ]);
        Passport::actingAs($this->driver);
        $url = '/api/v1/delivery/' . $delivery->id . '/ping-location';
        $t = now()->subMinutes(10);

        $this->postJson($url, ['points' => [
            ['recorded_at' => $t->toIso8601String(), 'latitude' => 11.5564, 'longitude' => 104.9282, 'accuracy' => 8],
            ['recorded_at' => $t->copy()->addSeconds(10)->toIso8601String(), 'latitude' => 11.55641, 'longitude' => 104.9282, 'accuracy' => 8],
            ['recorded_at' => $t->copy()->addSeconds(30)->toIso8601String(), 'latitude' => 11.5584, 'longitude' => 104.9282, 'accuracy' => 8],
        ]])->assertOk()
            ->assertJsonPath('data.received_points', 3)
            ->assertJsonPath('data.stored_points', 2)
            ->assertJsonPath('data.tracking_config.upload_interval_s', config('tracking.client.delivery.upload_interval_s'));

        // Legacy single ping still works; standing still is not stored but moves nothing.
        $this->postJson($url, ['latitude' => 11.55841, 'longitude' => 104.9282, 'recorded_at' => $t->copy()->addSeconds(40)->toIso8601String()])->assertOk()
            ->assertJsonPath('data.stored_points', 0);

        $stored = \App\Models\DeliveryLocationPoint::where('delivery_id', $delivery->id)->orderBy('recorded_at')->get();
        $this->assertSame([11.5564, 11.5584], $stored->pluck('latitude')->all());
        $this->assertSame($t->copy()->addSeconds(30)->format('Y-m-d H:i:s'), $stored->last()->recorded_at->format('Y-m-d H:i:s'));
        $this->assertSame(11.55841, (float) $delivery->fresh()->current_latitude);
    }

    public function test_each_internal_delivery_selfie_submission_queues_its_own_telegram_update(): void
    {
        (require database_path('migrations/2026_11_30_200000_add_internal_tracking_to_deliveries_table.php'))->up();
        (require database_path('migrations/2026_11_30_203000_add_post_delivery_route_state.php'))->up();

        config([
            'services.telegram.bot_token' => 'test-delivery-action-token',
            'services.telegram.chat_id' => '-100456',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.telegram.org/bottest-delivery-action-token/sendPhoto' => Http::response(['ok' => true, 'result' => ['message_id' => 10]]),
        ]);
        Queue::fake([SendTelegramEventNotification::class]);
        $this->withoutMiddleware([VerifyAppSecurityAccess::class, SPAuthGateMW::class, MobileFunctionPermission::class]);

        $destination = Branch::create(['name' => 'Next Branch']);
        $delivery = Delivery::create([
            'user_id' => $this->driver->id,
            'branch_id' => $this->branch->id,
            'tracking_token' => 'internal-test-token',
            'customer_name' => 'Delivery Customer',
            'customer_phone' => '012555666',
            'status' => Delivery::STATUS_DELIVERED,
            'internal_tracking_active' => true,
        ]);
        Passport::actingAs($this->driver);

        $publicPath = public_path();
        $temp = sys_get_temp_dir() . '/delivery-action-selfies-' . uniqid();
        app()->usePublicPath($temp);

        try {
            $url = '/api/v1/delivery/' . $delivery->id;
            $headers = ['Accept' => 'application/json'];
            $this->post($url . '/internal-route', ['action' => 'return_to_origin'], $headers)->assertUnprocessable();
            Queue::assertNothingPushed();

            $this->post($url . '/internal-route', [
                'action' => 'depart_branch',
                'destination_branch_id' => $destination->id,
                'action_selfie' => UploadedFile::fake()->image('depart.jpg'),
            ], $headers)->assertOk();
            $this->post($url . '/internal-route', [
                'action' => 'return_to_origin',
                'action_selfie' => UploadedFile::fake()->image('return.jpg'),
            ], $headers)->assertOk();
            $this->post($url . '/internal-stop', [
                'completion_selfie' => UploadedFile::fake()->image('stop.png', 1800, 1200),
            ], $headers)->assertOk();

            Queue::assertPushed(SendTelegramEventNotification::class, 3);
            foreach ([
                'depart_branch' => $destination->name,
                'return_to_origin' => $this->branch->name,
                'route_complete' => $this->branch->name,
            ] as $action => $branchName) {
                Queue::assertPushed(SendTelegramEventNotification::class, fn ($job) =>
                    $job->eventKey === TelegramGroup::EVENT_DELIVERY_CUSTOMER
                    && $job->branchName === $branchName
                    && $job->trackingUrl === url('/track/live/internal-test-token')
                    && count($job->photoPaths) === 1
                    && str_ends_with($job->photoPaths[0], '_' . $action . '.jpg')
                    && is_file(public_path($job->photoPaths[0])));
            }

            $job = Queue::pushed(SendTelegramEventNotification::class)
                ->sole(fn ($job) => str_ends_with($job->photoPaths[0], '_route_complete.jpg'));
            $image = getimagesize(public_path($job->photoPaths[0]));
            $this->assertSame('image/jpeg', $image['mime']);
            $this->assertSame(1600, $image[0]);

            $job->handle(app(TelegramService::class));
            Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sendPhoto')
                && str_contains($request->body(), '_route_complete.jpg')
                && str_contains($request->body(), 'បញ្ចប់ដំណើរត្រឡប់')
                && str_contains($request->body(), "\r\n-100456\r\n"));
            Http::assertSentCount(1);
        } finally {
            app()->usePublicPath($publicPath);
            File::deleteDirectory($temp);
        }
    }
}
