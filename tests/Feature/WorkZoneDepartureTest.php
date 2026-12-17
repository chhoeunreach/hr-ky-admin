<?php

namespace Tests\Feature;

use App\Http\Controllers\Web\WorkZoneDepartureController;
use App\Http\Middleware\SPAuthGateMW;
use App\Http\Middleware\VerifyAppSecurityAccess;
use App\Models\EmployeePresenceEvent;
use App\Models\Role;
use App\Models\TelegramGroup;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WorkZoneDepartureTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.sqlite.database' => ':memory:', 'cache.default' => 'array']);
        DB::purge('sqlite');
        $this->withoutMiddleware([VerifyAppSecurityAccess::class, SPAuthGateMW::class]);
        Http::fake();

        DB::unprepared(<<<'SQL'
            CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, employee_code TEXT, branch_id INTEGER, deleted_at TEXT);
            CREATE TABLE branches (id INTEGER PRIMARY KEY, name TEXT);
            CREATE TABLE departments (id INTEGER PRIMARY KEY, dept_name TEXT, branch_id INTEGER);
            INSERT INTO departments VALUES (1, 'Sales', 1);
            INSERT INTO branches VALUES (1, 'HQ'), (2, 'Branch B');
            INSERT INTO users VALUES (1, 'Sokha', 'E001', 1, NULL), (2, 'Dara', 'E002', 2, NULL);
            SQL);

        (require database_path('migrations/2026_12_10_000002_create_employee_presence_tables.php'))->up();
        DB::table('employee_presence_events')->insert([
            ['id' => 11, 'user_id' => 1, 'event_type' => TelegramGroup::EVENT_PRESENCE_OUTSIDE_ZONE, 'occurred_at' => '2026-12-10 09:00:00', 'telegram_sent_at' => '2026-12-10 09:01:00'],
            ['id' => 12, 'user_id' => 2, 'event_type' => TelegramGroup::EVENT_PRESENCE_OUTSIDE_ZONE, 'occurred_at' => '2026-12-10 10:00:00', 'telegram_sent_at' => null],
            ['id' => 13, 'user_id' => 1, 'event_type' => TelegramGroup::EVENT_PRESENCE_SIGNAL_LOST, 'occurred_at' => '2026-12-10 11:00:00', 'telegram_sent_at' => null],
        ]);
        (require database_path('migrations/2026_12_10_000007_add_review_to_employee_presence_events.php'))->up();

        $reviewer = new User(['name' => 'HR reviewer', 'branch_id' => 1]);
        $reviewer->id = 99;
        $reviewer->setRelation('role', new Role(['slug' => 'hr']));
        $this->actingAs($reviewer);
        Cache::put('role', ['hr']);
        Gate::define('attendance_setting', fn () => true);
    }

    public function test_existing_departure_can_be_reviewed_independently_of_telegram_delivery(): void
    {
        $controller = app(WorkZoneDepartureController::class);
        $this->assertSame([11], $controller->index(Request::create('/'))->getData()['events']->pluck('id')->all());

        $this->from(route('admin.employee-presence.departures.index'))
            ->put(route('admin.employee-presence.departures.update', 11), [
                'review_status' => 'unnotified',
                'review_note' => 'Confirmed with the supervisor.',
            ])->assertRedirect(route('admin.employee-presence.departures.index'))->assertSessionHasNoErrors()->assertSessionHas('success');

        $event = EmployeePresenceEvent::findOrFail(11);
        $this->assertSame('unnotified', $event->review_status);
        $this->assertSame('Confirmed with the supervisor.', $event->review_note);
        $this->assertSame('HR reviewer', $event->reviewer_name);
        $this->assertNotNull($event->reviewed_at);
        $this->assertNotNull($event->telegram_sent_at);

        $this->assertCount(0, $controller->index(Request::create('/'))->getData()['events']);
        $request = Request::create('/', 'GET', ['status' => 'unnotified', 'employee' => 'E001', 'to' => '2026-12-10']);
        $this->assertSame([11], $controller->index($request)->getData()['events']->pluck('id')->all());
        Http::assertNothingSent();
    }

    public function test_review_rejects_other_branches_other_event_types_and_invalid_outcomes(): void
    {
        foreach ([12, 13] as $event) {
            $this->putJson(route('admin.employee-presence.departures.update', $event), ['review_status' => 'notified'])
                ->assertNotFound();
        }
        $this->put(route('admin.employee-presence.departures.update', 11), ['review_status' => 'pending'])
            ->assertSessionHasErrors('review_status');

        Gate::define('attendance_setting', fn () => false);
        $this->getJson(route('admin.employee-presence.departures.index'))->assertForbidden();
        $this->putJson(route('admin.employee-presence.departures.update', 11), ['review_status' => 'notified'])
            ->assertForbidden();
    }
}
