<?php

namespace Tests\Feature;

use App\Http\Middleware\Admin;
use App\Http\Middleware\SPAuthGateMW;
use App\Http\Controllers\Web\OfficeTimeController;
use App\Models\User;
use App\Models\OfficeTime;
use App\Models\OfficeTimeSchedule;
use App\Repositories\BranchRepository;
use App\Repositories\OfficeTimeRepository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OfficeTimeBranchSelectionTest extends TestCase
{
    private bool $canListEmployees = true;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Model::clearBootedModels();
        $this->withoutMiddleware([Admin::class, SPAuthGateMW::class]);
        view()->getFinder()->prependLocation(base_path('tests/fixtures/commission-views'));
        Gate::before(fn ($user, $ability) => $ability === 'list_employee'
            ? $this->canListEmployees
            : in_array($ability, ['list_office_time', 'show_office_time', 'create_office_time', 'edit_office_time', 'delete_office_time'], true));

        Schema::create('app_settings', function (Blueprint $table) {
            $table->string('slug');
            $table->boolean('status');
        });
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
        });
        DB::table('companies')->insert([['id' => 1], ['id' => 2]]);
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->json('payment_qr_codes')->nullable();
            $table->timestamps();
        });
        Schema::create('office_times', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained();
            $table->unsignedBigInteger('company_id');
            $table->string('shift');
            $table->string('shift_type');
            $table->string('category');
            $table->time('opening_time');
            $table->time('closing_time');
            $table->integer('holiday_count')->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            foreach (['is_early_check_in', 'is_early_check_out', 'is_late_check_in', 'is_late_check_out'] as $column) {
                $table->boolean($column)->default(false);
            }
            foreach (['checkin_before', 'checkout_before', 'checkin_after', 'checkout_after', 'created_by', 'updated_by'] as $column) {
                $table->integer($column)->nullable();
            }
            $table->timestamps();
        });
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->default('Employee');
            $table->string('employee_code')->nullable();
            $table->unsignedBigInteger('company_id')->default(1);
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->foreignId('office_time_id')->constrained();
            $table->string('status');
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
        });
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->foreignId('office_time_id')->nullable()->constrained();
        });
        Schema::create('transfers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('old_branch_id')->nullable();
            $table->foreignId('office_time_id')->nullable()->constrained();
            $table->foreignId('old_office_time_id')->nullable()->constrained('office_times');
        });

        foreach ([1 => 'Central', 2 => 'North', 3 => 'South', 4 => 'Other company', 5 => 'Different hours'] as $id => $name) {
            $companyId = $id === 4 ? 2 : 1;
            DB::table('branches')->insert(['id' => $id, 'company_id' => $companyId, 'name' => $name]);
            DB::table('office_times')->insert([
                'id' => $id, 'branch_id' => $id, 'company_id' => $companyId,
                'shift' => 'Day shift', 'shift_type' => 'day', 'category' => 'full_timer',
                'opening_time' => $id === 5 ? '10:00:00' : '09:00:00', 'closing_time' => '18:00:00',
            ]);
        }

        DB::table('attendances')->insert(['office_time_id' => 1]);
        (require database_path('migrations/2026_11_30_000001_share_identical_office_time_schedules.php'))->up();
        (require database_path('migrations/2026_11_30_000002_add_rank_to_office_time_schedules.php'))->up();
        $this->assertDatabaseHas('attendances', ['office_time_id' => 1]);
        DB::table('attendances')->delete();
        $this->actingAs((new User())->forceFill(['id' => 99, 'company_id' => 1]));
    }

    public function test_shared_office_time_uses_one_schedule_and_keeps_branch_assignments(): void
    {
        $schedule = DB::table('office_times')->where('id', 1)->first();
        $this->assertSame(3, DB::table(OfficeTimeSchedule::TABLE)->count());
        $this->assertSame([1, 2, 3], DB::table(OfficeTimeSchedule::ASSIGNMENTS)
            ->where('office_time_schedule_id', $schedule->office_time_schedule_id)->orderBy('branch_id')->pluck('branch_id')->all());
        $this->assertFalse(Schema::hasColumn(OfficeTimeSchedule::ASSIGNMENTS, 'opening_time'));

        $index = $this->get(route('admin.office-times.index', ['branch_id' => [1, 2, 3]]))->assertOk();
        $this->assertSame(1, $index->viewData('officeTimes')->total());
        $index->assertSee('data-directory-value="Central, North, South"', false);

        $url = route('admin.office-times.create');
        $fields = [
            'branch_ids' => [1, 2, 3, 5], 'select_branches' => 1,
            'opening_time' => '09:00', 'closing_time' => '18:00', 'shift' => 'Day shift',
            'shift_type' => 'day', 'category' => 'full_timer',
        ];
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->from($url)->post(route('admin.office-times.store'), $fields)
                ->assertRedirect(route('admin.office-times.index'))->assertSessionHas('success');
        }
        $this->assertSame(3, DB::table(OfficeTimeSchedule::TABLE)->count());
        $this->assertSame([1, 2, 3, 5], DB::table(OfficeTimeSchedule::ASSIGNMENTS)
            ->where('office_time_schedule_id', $schedule->office_time_schedule_id)->orderBy('branch_id')->pluck('branch_id')->all());
    }

    public function test_shift_employee_count_and_details_follow_active_assignments_and_branch_access(): void
    {
        foreach ([
            ['name' => 'Central employee', 'employee_code' => 'C001', 'branch_id' => 1, 'office_time_id' => 1],
            ['name' => 'North employee', 'employee_code' => 'N001', 'branch_id' => 2, 'office_time_id' => 2],
            ['name' => 'Inactive person', 'branch_id' => 1, 'office_time_id' => 1, 'is_active' => false],
            ['name' => 'Pending person', 'branch_id' => 2, 'office_time_id' => 2, 'status' => 'pending'],
            ['name' => 'Deleted person', 'branch_id' => 1, 'office_time_id' => 1, 'deleted_at' => now()],
            ['name' => 'Other company person', 'branch_id' => 4, 'office_time_id' => 1, 'company_id' => 2],
            ['name' => 'Other shift employee', 'branch_id' => 5, 'office_time_id' => 5],
        ] as $employee) {
            DB::table('users')->insert($employee + ['status' => 'verified']);
        }

        $url = route('admin.office-times.show', ['office_time' => 1, 'view' => 'employees']);
        $index = $this->get(route('admin.office-times.index'))->assertOk()->assertSee($url);
        $this->assertSame([1 => 2, 5 => 1], $index->viewData('employeeCounts'));
        $this->get($url)->assertOk()->assertSee('Central employee')->assertSee('North employee')
            ->assertSee('N001')->assertDontSee('Inactive person')->assertDontSee('Pending person')
            ->assertDontSee('Deleted person')->assertDontSee('Other company person')->assertDontSee('Other shift employee');

        $filtered = ['branch_id' => [2]];
        $index = $this->get(route('admin.office-times.index', $filtered))->assertOk();
        $this->assertSame([2 => 1], $index->viewData('employeeCounts'));
        $this->get(route('admin.office-times.show', ['office_time' => 2, 'view' => 'employees'] + $filtered))
            ->assertOk()->assertSee('North employee')->assertDontSee('Central employee');

        $this->actingAs((new User())->forceFill(['id' => 99, 'company_id' => 1, 'branch_id' => 1]));
        $index = $this->get(route('admin.office-times.index'))->assertOk();
        $this->assertSame([1 => 1], $index->viewData('employeeCounts'));
        $this->get($url)->assertOk()->assertSee('Central employee')->assertDontSee('North employee');
        $this->get(route('admin.office-times.show', ['office_time' => 2, 'view' => 'employees']))->assertNotFound();

        $this->canListEmployees = false;
        $this->get(route('admin.office-times.index'))->assertOk()->assertDontSee($url);
        $this->get($url)->assertForbidden();
    }

    public function test_shift_employee_link_works_with_an_older_route_cache(): void
    {
        DB::table('users')->insert(['name' => 'Central employee', 'branch_id' => 1, 'office_time_id' => 1, 'status' => 'verified']);
        $routes = app('router')->getRoutes();
        $employeesRoute = $routes->getByName('admin.office-times.employees');
        $employeesRoute->setAction(array_replace($employeesRoute->getAction(), ['as' => 'unused-office-time-employees']));
        $routes->refreshNameLookups();
        $this->assertNull($routes->getByName('admin.office-times.employees'));

        $url = route('admin.office-times.show', ['office_time' => 1, 'view' => 'employees']);
        $this->get(route('admin.office-times.index'))->assertOk()->assertSee($url);
        $this->get($url)->assertOk()->assertSee('Central employee');
        $this->getJson(route('admin.office-times.show', 1))->assertOk()->assertJsonPath('data.shift', 'Day shift');
    }

    public function test_shared_schedule_migration_can_restore_the_original_rows_and_references(): void
    {
        DB::table('users')->insert(['office_time_id' => 2, 'status' => 'verified']);
        DB::table('attendances')->insert(['office_time_id' => 1]);
        DB::table('transfers')->insert(['office_time_id' => 3, 'old_office_time_id' => 2]);
        $migration = require database_path('migrations/2026_11_30_000001_share_identical_office_time_schedules.php');
        (require database_path('migrations/2026_11_30_000002_add_rank_to_office_time_schedules.php'))->down();
        $migration->down();

        $this->assertDatabaseHas('office_times', ['id' => 2, 'branch_id' => 2, 'opening_time' => '09:00:00']);
        $this->assertFalse(Schema::hasTable(OfficeTimeSchedule::TABLE));
        $this->assertDatabaseHas('users', ['office_time_id' => 2]);
        $this->assertDatabaseHas('attendances', ['office_time_id' => 1]);
        $this->assertDatabaseHas('transfers', ['office_time_id' => 3, 'old_office_time_id' => 2]);

        $migration->up();
        $this->assertSame(3, DB::table(OfficeTimeSchedule::TABLE)->count());
        $this->assertDatabaseHas('users', ['office_time_id' => 2]);
        $this->assertDatabaseHas('transfers', ['office_time_id' => 3, 'old_office_time_id' => 2]);
    }

    public function test_employee_office_time_dropdown_loads_active_branch_schedules_in_rank_order(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('dept_name');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('company_id');
            $table->boolean('is_active')->default(true);
        });
        $repo = app(OfficeTimeRepository::class);
        foreach ([6 => 10, 7 => 2, 8 => 2, 9 => 0] as $id => $rank) {
            $repo->store([
                'id' => $id, 'company_id' => 1, 'branch_id' => 1,
                'shift' => 'Ranked shift '.$id, 'shift_type' => 'day', 'category' => 'full_timer',
                'opening_time' => '08:00', 'closing_time' => '17:00',
                'sort_order' => $rank, 'is_active' => $id !== 9,
            ]);
        }

        $response = $this->getJson('/admin/transfer/get-user-transfer-branch-data/1')->assertOk();
        $this->assertSame([7, 8, 6, 1], array_column($response->json('officeTimes'), 'id'));
    }

    public function test_rank_orders_shared_schedules_and_can_be_changed_or_cleared(): void
    {
        $fields = [
            'branch_ids' => [1, 2, 3], 'select_branches' => 1, 'shift' => 'Ranked schedule',
            'opening_time' => '07:00', 'closing_time' => '17:00', 'shift_type' => 'day', 'category' => 'full_timer',
        ];
        $this->from(route('admin.office-times.create'))->post(route('admin.office-times.store'), $fields + ['sort_order' => -1])
            ->assertSessionHasErrors('sort_order');
        $this->post(route('admin.office-times.store'), $fields + ['sort_order' => 10])
            ->assertRedirect(route('admin.office-times.index'))->assertSessionHas('success');

        $ranked = OfficeTime::where('shift', 'Ranked schedule')->firstOrFail();
        $this->assertSame(1, OfficeTime::where('shift', 'Ranked schedule')->distinct()->count('office_time_schedule_id'));
        $list = $this->get(route('admin.office-times.index'))->assertOk();
        $list->assertSee('<th class="text-center">'.__('index.office_time_rank').'</th>', false);
        $this->assertSame(['Ranked schedule', 'Day shift', 'Day shift'], $list->viewData('officeTimes')->pluck('shift')->all());

        $editUrl = route('admin.office-times.edit', 1);
        $version = $this->get($editUrl)->assertOk()->assertSee('id="office_time_rank"', false)->viewData('scheduleVersion');
        $edit = [
            'branch_ids' => [1], 'schedule_version' => $version, 'shift' => 'Day shift',
            'opening_time' => '09:00', 'closing_time' => '18:00', 'shift_type' => 'day', 'category' => 'full_timer',
        ];
        $this->put(route('admin.office-times.update', 1), $edit + ['sort_order' => 2])
            ->assertRedirect(route('admin.office-times.index'))->assertSessionHas('success');
        $this->assertDatabaseHas('office_times', ['id' => 2, 'sort_order' => 2]);
        $this->assertSame([2, 10, null], $this->get(route('admin.office-times.index'))
            ->assertOk()->viewData('officeTimes')->pluck('sort_order')->all());

        $this->actingAs((new User())->forceFill(['id' => 99, 'company_id' => 1, 'branch_id' => 1]));
        $preview = $this->get($editUrl)->assertOk();
        $this->assertFalse($preview->viewData('canSetRank'));
        $edit['schedule_version'] = $preview->viewData('scheduleVersion');
        $this->from($editUrl)->put(route('admin.office-times.update', 1), $edit + ['sort_order' => 7])
            ->assertRedirect($editUrl)->assertSessionHas('danger');
        $this->assertDatabaseHas('office_times', ['id' => 1, 'sort_order' => 2]);

        $this->actingAs((new User())->forceFill(['id' => 99, 'company_id' => 1]));
        $this->put(route('admin.office-times.update', 1), $edit + ['sort_order' => null])
            ->assertRedirect(route('admin.office-times.index'))->assertSessionHas('success');
        $this->assertDatabaseHas('office_times', ['id' => 1, 'sort_order' => null]);
        $this->assertSame($ranked->id, $this->get(route('admin.office-times.index'))
            ->assertOk()->viewData('officeTimes')->first()->id);
    }

    public function test_all_branches_schedule_is_listed_once_and_inherited_by_new_branches(): void
    {
        $branchRepo = app(BranchRepository::class);
        $branchCreatedBeforeSave = $branchRepo->store(['company_id' => 1, 'name' => 'New branch before save']);
        $this->assertDatabaseMissing('office_times', ['branch_id' => $branchCreatedBeforeSave->id]);

        $this->post(route('admin.office-times.store'), [
            'branch_ids' => [1, 2, 3, 5], 'select_branches' => 1, 'select_all_branches' => 1,
            'opening_time' => '08:00', 'closing_time' => '19:00', 'shift' => 'Company day',
            'shift_type' => 'day', 'category' => 'full_timer',
        ])->assertRedirect(route('admin.office-times.index'))->assertSessionHas('success');
        $this->assertDatabaseHas('office_times', ['shift' => 'Company day', 'branch_id' => $branchCreatedBeforeSave->id]);

        $branch = $branchRepo->store(['company_id' => 1, 'name' => 'Future Branch']);
        $result = $this->get(route('admin.office-times.index', ['search' => 'Company day']))->assertOk();
        $this->assertSame(1, $result->viewData('officeTimes')->total());
        $result->assertSee('data-directory-value="'.__('index.all_branches').'"', false);
        $schedules = app(OfficeTimeRepository::class)->getALlActiveOfficeTimeByBranchId($branch->id);
        $this->assertSame(['Company day'], $schedules->pluck('shift')->all());
        $this->assertSame($result->viewData('officeTimes')->first()->office_time_schedule_id, $schedules->first()->office_time_schedule_id);

        DB::table('attendances')->insert(['office_time_id' => $schedules->first()->id]);
        try {
            $branchRepo->delete($branch);
            $this->fail('Deleting an assigned branch should require reassigning its attendance.');
        } catch (\DomainException $exception) {
            $this->assertSame(__('index.office_time_branch_has_references'), $exception->getMessage());
        }
        $this->assertDatabaseHas('branches', ['id' => $branch->id]);
        DB::table('attendances')->where('office_time_id', $schedules->first()->id)->delete();
        $this->assertTrue($branchRepo->delete($branch));
        $this->assertDatabaseMissing('office_times', ['branch_id' => $branch->id]);
        $this->assertDatabaseHas('office_times', ['shift' => 'Company day', 'branch_id' => 1]);
    }

    public function test_directory_toolbar_searches_and_exports_the_filtered_office_times(): void
    {
        $this->updateSchedule(2, ['is_active' => false]);
        $filters = ['branch_id' => [1, 2, 4], 'shift_type' => 'day', 'category' => 'full_timer', 'is_active' => '0'];
        $response = $this->get(route('admin.office-times.index', $filters + ['search' => '09:00 AM', 'per_page' => 'all']))
            ->assertOk()
            ->assertSee('officeTimeFilters" class="collapse show"', false)
            ->assertSee('name="branch_id[]" multiple', false)->assertSee('id="officeTimeSearch"', false)
            ->assertSee('data-directory-export="excel"', false)->assertSee('data-directory-columns')
            ->assertDontSee('Other company');

        $this->assertSame([2], $response->viewData('officeTimes')->pluck('id')->all());
        $this->assertSame(1, $response->viewData('officeTimes')->total());

        $branchSearch = $this->get(route('admin.office-times.index', ['search' => 'North', 'branch_id' => 2]))->assertOk();
        $this->assertSame([2], $branchSearch->viewData('officeTimes')->pluck('id')->all());
    }

    public function test_directory_page_size_and_all_results_respect_branch_access(): void
    {
        for ($id = 6; $id <= 16; $id++) {
            $this->addReplacementSchedule($id, 2, 'Extra shift '.$id);
        }
        $this->actingAs((new User())->forceFill([
            'id' => 99, 'company_id' => 1, 'branch_id' => 1, 'additional_branch_ids' => [2],
        ]));
        $filters = ['search' => 'Extra shift', 'branch_id' => [2, 3], 'per_page' => 10];
        $page = $this->get(route('admin.office-times.index', $filters))->assertOk()->assertDontSee('South')
            ->viewData('officeTimes');
        $this->assertCount(10, $page->items());
        $this->assertSame(11, $page->total());
        $this->assertSame(16, $this->get($page->nextPageUrl())->assertOk()->viewData('officeTimes')->first()->id);

        $all = $this->get(route('admin.office-times.index', array_replace($filters, ['per_page' => 'all'])))
            ->assertOk()->viewData('officeTimes');
        $this->assertSame(range(6, 16), $all->pluck('id')->all());
    }

    public function test_directory_branch_column_shows_matching_branches_within_the_viewers_access(): void
    {
        $this->updateSchedule(2, ['is_late_check_in' => true, 'checkin_after' => 10]);
        $url = route('admin.office-times.index', ['branch_id' => 1]);
        $response = $this->get($url)->assertOk()
            ->assertSee('data-directory-value="Central, South"', false)
            ->assertDontSee('Other company');
        $this->assertSame([1], $response->viewData('officeTimes')->pluck('id')->all());
        $this->assertEqualsCanonicalizing([1, 3], $response->viewData('savedBranchIds')->get(1));

        $this->actingAs((new User())->forceFill([
            'id' => 99, 'company_id' => 1, 'branch_id' => 1, 'additional_branch_ids' => [2],
        ]));
        $this->get($url)->assertOk()
            ->assertSee('data-directory-value="Central"', false)
            ->assertDontSee('South');
    }

    public function test_modal_update_and_delete_refresh_filtered_office_time_results(): void
    {
        $modal = ['office_time_modal' => '1'];
        $editUrl = route('admin.office-times.edit', ['office_time' => 1] + $modal);
        $version = $this->get($editUrl)->assertOk()->assertSee('name="office_time_modal"', false)->viewData('scheduleVersion');
        $fields = $modal + [
            'branch_ids' => [1], 'schedule_version' => $version,
            'opening_time' => '08:00', 'closing_time' => '18:00', 'category' => 'full_timer', 'shift_type' => 'day',
        ];
        $this->from($editUrl)->put(route('admin.office-times.update', 1), $fields)
            ->assertRedirect($editUrl)->assertSessionHasErrors('shift');
        $this->put(route('admin.office-times.update', 1), $fields + ['shift' => 'Updated shift'])
            ->assertOk()->assertSee('data-office-time-saved', false);

        $listUrl = route('admin.office-times.index', ['branch_id' => 1, 'search' => 'Updated shift', 'per_page' => 10]);
        $headers = ['X-Office-Time-Results' => '1'];
        $result = $this->getJson($listUrl, $headers)->assertOk()->assertJsonPath('count', '1')->assertJsonPath('lastPage', 1);
        $this->assertStringContainsString('Updated shift', $result->json('rows'));
        $this->assertStringContainsString('data-open-office-time-action', $result->json('rows'));
        $this->assertStringContainsString('id="officeTimePagination"', $result->json('pagination'));

        DB::table('users')->insert(['office_time_id' => 1, 'status' => 'verified']);
        $this->addReplacementSchedule(6, 1, 'Central replacement');
        $deleteUrl = route('admin.office-times.delete', ['id' => 1] + $modal);
        $version = $this->get($deleteUrl)->assertOk()->assertSee('name="office_time_modal"', false)->viewData('scheduleVersion');
        $fields = $modal + ['branch_ids' => [1], 'schedule_version' => $version];
        $this->delete(route('admin.office-times.destroy', 1), $fields)->assertRedirect($deleteUrl)->assertSessionHas('danger');
        $this->delete(route('admin.office-times.destroy', 1), $fields + ['replacement_ids' => [1 => 6]])
            ->assertOk()->assertSee('data-office-time-saved', false);

        $result = $this->getJson($listUrl, $headers)->assertOk()->assertJsonPath('count', '0')->assertJsonPath('lastPage', 1);
        $this->assertStringNotContainsString('Updated shift', $result->json('rows'));
        $this->assertDatabaseHas('users', ['office_time_id' => 6]);
    }

    public function test_add_shows_select_all_and_creates_a_schedule_in_each_selected_branch(): void
    {
        $form = $this->get(route('admin.office-times.create'))->assertOk()
            ->assertSee('office-time-select-all')->assertSee('North')->assertSee('South')->assertDontSee('Other company');
        foreach (['select-all', 'branch-1', 'branch-2', 'branch-3', 'branch-5'] as $control) {
            $this->assertMatchesRegularExpression('/id="office-time-'.$control.'"[^>]*\bchecked\b/', $form->getContent());
        }

        $this->post(route('admin.office-times.store'), [
            'branch_ids' => [1, 2, 3, 5], 'select_branches' => 1,
            'opening_time' => '08:00', 'closing_time' => '17:00', 'shift' => 'Early day shift',
            'shift_type' => 'day', 'category' => 'full_timer',
        ])->assertRedirect(route('admin.office-times.index'))->assertSessionHas('success');

        $this->assertSame([1, 2, 3, 5], DB::table('office_times')->where('shift', 'Early day shift')
            ->orderBy('branch_id')->pluck('branch_id')->all());
    }

    public function test_add_starts_with_all_accessible_branches_and_preserves_a_subset_after_validation(): void
    {
        $this->actingAs((new User())->forceFill([
            'id' => 99, 'company_id' => 1, 'branch_id' => 1, 'additional_branch_ids' => [2],
        ]));
        $url = route('admin.office-times.create');
        $form = $this->get($url)->assertOk()->assertDontSee('id="office-time-branch-3"', false);
        $this->assertMatchesRegularExpression('/id="office-time-branch-1"[^>]*\bchecked\b/', $form->getContent());
        $this->assertMatchesRegularExpression('/id="office-time-branch-2"[^>]*\bchecked\b/', $form->getContent());

        $this->from($url)->post(route('admin.office-times.store'), ['select_branches' => 1, 'branch_ids' => [2]])
            ->assertRedirect($url)->assertSessionHasErrors('shift');

        $form = $this->get($url)->assertOk();
        $this->assertDoesNotMatchRegularExpression('/id="office-time-branch-1"[^>]*\bchecked\b/', $form->getContent());
        $this->assertMatchesRegularExpression('/id="office-time-branch-2"[^>]*\bchecked\b/', $form->getContent());
    }

    public function test_add_rejects_empty_unavailable_or_conflicting_branch_selections(): void
    {
        $url = route('admin.office-times.create');
        $data = [
            'select_branches' => 1, 'opening_time' => '09:00', 'closing_time' => '18:00',
            'shift' => 'New shift', 'shift_type' => 'day', 'category' => 'full_timer',
        ];

        $this->from($url)->post(route('admin.office-times.store'), $data)
            ->assertRedirect($url)->assertSessionHasErrors('branch_ids');

        foreach ([[5, 4], [5, 1]] as $branchIds) {
            $this->from($url)->post(route('admin.office-times.store'), $data + ['branch_ids' => $branchIds])
                ->assertRedirect($url)->assertSessionHas('danger');
            $this->assertDatabaseMissing('office_times', ['shift' => 'New shift']);
        }
    }

    public function test_edit_updates_selected_matches_and_adds_the_schedule_where_missing(): void
    {
        $edit = $this->get(route('admin.office-times.edit', 1))->assertOk()
            ->assertSee('office-time-select-all')->assertSee('North')->assertSee('South')
            ->assertSee('Different hours')->assertDontSee('Other company');

        $this->put(route('admin.office-times.update', 1), [
            'branch_ids' => ['2', '3', '5'], 'schedule_version' => $edit->viewData('scheduleVersion'),
            'opening_time' => '08:00', 'closing_time' => '18:00', 'shift' => 'Early day shift',
            'shift_type' => 'day', 'category' => 'full_timer',
        ])->assertRedirect(route('admin.office-times.index'))->assertSessionHas('success');

        $this->assertSame([2, 3, 5], DB::table('office_times')->where('shift', 'Early day shift')
            ->orderBy('branch_id')->pluck('branch_id')->all());
        $this->assertDatabaseHas('office_times', ['id' => 5, 'opening_time' => '10:00:00']);
    }

    public function test_edit_reopens_with_all_saved_branches_checked(): void
    {
        $this->updateSchedule(2, ['is_late_check_in' => true, 'checkin_after' => 10]);
        $url = route('admin.office-times.edit', 1);
        $edit = $this->get($url)->assertOk();
        $this->assertEqualsCanonicalizing([1, 3], $edit->viewData('savedBranchIds'));

        $branchIds = [1, 2, 3, 5];
        $this->put(route('admin.office-times.update', 1), [
            'branch_ids' => $branchIds, 'schedule_version' => $edit->viewData('scheduleVersion'),
            'opening_time' => '08:00', 'closing_time' => '18:00', 'shift' => 'Early day shift',
            'shift_type' => 'day', 'category' => 'full_timer',
            'is_late_check_in' => 1, 'checkin_after' => 15,
        ])->assertRedirect(route('admin.office-times.index'))->assertSessionHas('success');

        $saved = DB::table('office_times')->where('shift', 'Early day shift')->orderBy('branch_id')->pluck('id', 'branch_id');
        $this->assertSame($branchIds, $saved->keys()->all());
        $this->get(route('admin.office-times.index', ['branch_id' => 1]))->assertOk()
            ->assertSee('data-directory-value="'.__('index.all_branches').'"', false);

        foreach ($saved as $scheduleId) {
            $page = $this->get(route('admin.office-times.edit', $scheduleId))->assertOk();
            foreach ($branchIds as $branchId) {
                $this->assertMatchesRegularExpression('/id="office-time-branch-'.$branchId.'"[^>]*\bchecked\b/', $page->getContent());
            }
        }
    }

    public function test_delete_preview_is_read_only_and_deletes_all_matching_branches_after_confirmation(): void
    {
        $preview = $this->get(route('admin.office-times.delete', 1))->assertOk()
            ->assertSee('office-time-select-all')->assertSee('North')->assertSee('South')
            ->assertDontSee('Different hours')->assertDontSee('Other company');
        $this->assertDoesNotMatchRegularExpression('/id="office-time-branch-2"[^>]*\bchecked\b/', $preview->getContent());
        $this->assertDatabaseCount('office_times', 5);

        $this->delete(route('admin.office-times.destroy', 1), [
            'branch_ids' => [1, 2, 3], 'schedule_version' => $preview->viewData('scheduleVersion'),
        ])->assertRedirect(route('admin.office-times.index'))->assertSessionHas('success');

        $this->assertSame([4, 5], DB::table('office_times')->orderBy('id')->pluck('id')->all());
    }

    public function test_delete_rolls_back_when_a_branch_has_a_dependency_and_rejects_outside_branches(): void
    {
        $url = route('admin.office-times.delete', 1);
        $version = $this->get($url)->assertOk()->viewData('scheduleVersion');
        DB::table('users')->insert(['office_time_id' => 2, 'status' => 'pending']);

        foreach ([[1, 2], [1, 4], [], [1, 5]] as $branches) {
            $this->from($url)->delete(route('admin.office-times.destroy', 1), [
                'branch_ids' => $branches, 'schedule_version' => $version,
            ])->assertRedirect($url);

            $this->assertDatabaseCount('office_times', 5);
        }
    }

    public function test_delete_reassigns_employee_attendance_and_transfer_references_for_each_selected_branch(): void
    {
        $url = route('admin.office-times.delete', 1);
        $sharedScheduleId = DB::table('office_times')->where('id', 1)->value('office_time_schedule_id');
        $this->addReplacementSchedule(6, 1, 'Central replacement');
        $this->addReplacementSchedule(7, 2, 'North replacement');
        $this->addReplacementSchedule(8, 2, 'Inactive replacement', false);
        DB::table('users')->insert(['office_time_id' => 1, 'status' => 'pending', 'deleted_at' => now()]);
        DB::table('attendances')->insert(['office_time_id' => 2]);
        DB::table('transfers')->insert(['office_time_id' => 2, 'old_office_time_id' => 1]);
        $version = $this->get($url)->assertOk()
            ->assertSee('replacement_ids[1]')->assertSee('replacement_ids[2]')
            ->assertDontSee('replacement_ids[3]')
            ->assertSee('Central replacement')->assertSee('North replacement')->assertDontSee('Inactive replacement')
            ->viewData('scheduleVersion');
        $data = ['branch_ids' => [1, 2], 'schedule_version' => $version];

        // The first branch has a valid replacement. A failure in the second branch must undo that move.
        foreach ([2, 6, 8, 4] as $invalidReplacement) {
            $this->from($url)->delete(route('admin.office-times.destroy', 1), $data + [
                'replacement_ids' => [1 => 6, 2 => $invalidReplacement],
            ])->assertRedirect($url)->assertSessionHas('danger');
            $this->assertDatabaseHas('users', ['office_time_id' => 1]);
            $this->assertDatabaseHas('transfers', ['office_time_id' => 2, 'old_office_time_id' => 1]);
            $this->assertDatabaseHas('office_times', ['id' => 1]);
        }

        $this->delete(route('admin.office-times.destroy', 1), $data + [
            'replacement_ids' => [1 => 6, 2 => 7],
        ])->assertRedirect(route('admin.office-times.index'))->assertSessionHas('success');
        $this->assertDatabaseHas('users', ['office_time_id' => 6]);
        $this->assertDatabaseHas('attendances', ['office_time_id' => 7]);
        $this->assertDatabaseHas('transfers', ['office_time_id' => 7, 'old_office_time_id' => 6]);
        $this->assertSame([3, 4, 5, 6, 7, 8], DB::table('office_times')->orderBy('id')->pluck('id')->all());
        $this->assertDatabaseHas('office_times', ['id' => 3, 'office_time_schedule_id' => $sharedScheduleId]);
    }

    public function test_delete_requires_a_replacement_for_attendance_added_after_the_preview(): void
    {
        $url = route('admin.office-times.delete', 1);
        $version = $this->get($url)->assertOk()->assertDontSee('replacement_ids[1]')->viewData('scheduleVersion');
        DB::table('attendances')->insert(['office_time_id' => 1]);

        $this->from($url)->delete(route('admin.office-times.destroy', 1), [
            'branch_ids' => [1, 2], 'schedule_version' => $version,
        ])->assertRedirect($url)->assertSessionHas('danger');

        $this->assertDatabaseCount('office_times', 5);
        $this->assertDatabaseHas('attendances', ['office_time_id' => 1]);
        $this->get($url)->assertOk()->assertSee('replacement_ids[1]');
    }

    public function test_delete_preselects_a_replacement_only_when_it_is_the_only_eligible_option(): void
    {
        $this->addReplacementSchedule(6, 1, 'Central replacement');
        $this->addReplacementSchedule(7, 2, 'North morning');
        $this->addReplacementSchedule(8, 2, 'North evening');
        DB::table('attendances')->insert([['office_time_id' => 1], ['office_time_id' => 2]]);

        $url = route('admin.office-times.delete', 1);
        $preview = $this->get($url)->assertOk();
        $this->assertMatchesRegularExpression('/<option value="6"\s+selected/', $preview->getContent());
        $this->assertDoesNotMatchRegularExpression('/<option value="[78]"\s+selected/', $preview->getContent());
        $this->assertDatabaseHas('attendances', ['office_time_id' => 1]);

        $preview = $this->withSession(['_old_input' => ['replacement_ids' => [2 => 8]]])->get($url)->assertOk();
        $this->assertMatchesRegularExpression('/<option value="8"\s+selected/', $preview->getContent());
    }

    public function test_delete_lists_shared_replacements_once_and_recommends_the_closest_schedule(): void
    {
        $repo = app(OfficeTimeRepository::class);
        $schedule = ['company_id' => 1, 'shift_type' => 'day', 'category' => 'full_timer'];
        $source = $repo->store($schedule + ['opening_time' => '13:00', 'closing_time' => '20:00', 'shift' => '1:00:00 PM 8:00:00 PM', 'branch_id' => null]);
        $closest = $schedule + ['opening_time' => '13:00', 'closing_time' => '19:00', 'shift' => '1:00 PM - 7:00 PM'];
        $central = $repo->store($closest + ['branch_id' => 1]);
        $north = $repo->store($closest + ['branch_id' => 2]);
        $repo->store($schedule + ['opening_time' => '13:00', 'closing_time' => '20:00', 'shift' => 'Central only', 'branch_id' => 1]);

        DB::table('users')->insert([
            ['id' => 10, 'branch_id' => 1, 'office_time_id' => $source->id, 'status' => 'verified'],
            ['id' => 11, 'branch_id' => 2, 'office_time_id' => $source->id, 'status' => 'verified'],
        ]);
        DB::table('attendances')->insert(['user_id' => 11, 'office_time_id' => $source->id]);
        DB::table('transfers')->insert(['branch_id' => 2, 'old_branch_id' => 1, 'office_time_id' => $source->id, 'old_office_time_id' => $source->id]);

        $preview = $this->get(route('admin.office-times.delete', $source->id))->assertOk()
            ->assertSeeText('1:00 PM – 8:00 PM')->assertSeeText('1:00 PM – 7:00 PM')
            ->assertDontSeeText('1:00:00 PM 8:00:00 PM')->assertDontSeeText('Central only')
            ->assertSee('13:00:00 13:00', false);
        $this->assertMatchesRegularExpression('/<option value="'.$central->id.'"\s+selected/', $preview->getContent());
        $preview->assertDontSee('<option value="'.$north->id.'"', false);

        $this->delete(route('admin.office-times.destroy', $source->id), [
            'schedule_version' => $preview->viewData('scheduleVersion'),
            'replacement_ids' => ['unassigned' => $central->id],
        ])->assertRedirect(route('admin.office-times.index'))->assertSessionHas('success');
        $this->assertDatabaseHas('users', ['id' => 10, 'office_time_id' => $central->id]);
        $this->assertDatabaseHas('users', ['id' => 11, 'office_time_id' => $north->id]);
        $this->assertDatabaseHas('attendances', ['user_id' => 11, 'office_time_id' => $north->id]);
        $this->assertDatabaseHas('transfers', ['office_time_id' => $north->id, 'old_office_time_id' => $central->id]);
    }

    public function test_delete_works_with_the_existing_route_action_and_older_transfer_schema(): void
    {
        Schema::drop('transfers');
        Schema::create('transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_time_id')->nullable()->constrained(OfficeTimeSchedule::ASSIGNMENTS);
        });
        $this->addReplacementSchedule(6, 1, 'Central replacement');
        DB::table('transfers')->insert(['office_time_id' => 1]);
        DB::table('attendances')->insert(['office_time_id' => 1]);

        $route = app('router')->getRoutes()->getByName('admin.office-times.delete');
        $legacyAction = OfficeTimeController::class.'@delete';
        $route->setAction(array_replace($route->getAction(), ['uses' => $legacyAction, 'controller' => $legacyAction]));
        $url = route('admin.office-times.delete', 1);
        $version = $this->get($url)->assertOk()->assertSee('Central replacement')->viewData('scheduleVersion');

        $this->from($url)->delete(route('admin.office-times.destroy', 1), [
            'branch_ids' => [1], 'schedule_version' => $version, 'replacement_ids' => [1 => 6],
        ])->assertRedirect(route('admin.office-times.index'))->assertSessionHas('success');

        $this->assertDatabaseMissing('office_times', ['id' => 1]);
        $this->assertDatabaseHas('attendances', ['office_time_id' => 6]);
        $this->assertDatabaseHas('transfers', ['office_time_id' => 6]);
    }

    public function test_branch_limited_employee_can_only_select_accessible_branches(): void
    {
        $this->actingAs((new User())->forceFill([
            'id' => 99, 'company_id' => 1, 'branch_id' => 1, 'additional_branch_ids' => [2],
        ]));
        $url = route('admin.office-times.edit', 1);
        $edit = $this->get($url)->assertOk()->assertSee('North')->assertDontSee('South');
        $data = [
            'schedule_version' => $edit->viewData('scheduleVersion'),
            'opening_time' => '08:00', 'closing_time' => '18:00', 'shift' => 'Early day shift',
            'shift_type' => 'day', 'category' => 'full_timer',
        ];

        $this->from($url)->put(route('admin.office-times.update', 1), $data)
            ->assertRedirect($url)->assertSessionHasErrors('branch_ids');
        $this->from($url)->put(route('admin.office-times.update', 1), $data + ['branch_ids' => [1, 3]])
            ->assertRedirect($url)->assertSessionHas('danger');
        $this->assertDatabaseMissing('office_times', ['shift' => 'Early day shift']);

        $this->put(route('admin.office-times.update', 1), $data + ['branch_ids' => [1, 2]])
            ->assertRedirect(route('admin.office-times.index'))->assertSessionHas('success');
        $this->assertSame([1, 2], DB::table('office_times')->where('shift', 'Early day shift')->orderBy('id')->pluck('id')->all());
    }

    private function addReplacementSchedule(int $id, int $branchId, string $shift, bool $active = true): void
    {
        app(OfficeTimeRepository::class)->store([
            'id' => $id, 'branch_id' => $branchId, 'company_id' => 1,
            'shift' => $shift, 'shift_type' => 'day', 'category' => 'full_timer',
            'opening_time' => '08:00:00', 'closing_time' => '17:00:00', 'is_active' => $active,
        ]);
    }

    private function updateSchedule(int $id, array $fields): void
    {
        app(OfficeTimeRepository::class)->update(OfficeTime::findOrFail($id), $fields);
    }
}
