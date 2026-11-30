<?php

namespace Tests\Feature;

use App\Http\Middleware\Admin;
use App\Http\Middleware\SPAuthGateMW;
use App\Http\Controllers\Web\OfficeTimeController;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OfficeTimeBranchSelectionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Model::clearBootedModels();
        $this->withoutMiddleware([Admin::class, SPAuthGateMW::class]);
        view()->getFinder()->prependLocation(base_path('tests/fixtures/commission-views'));
        Gate::before(fn ($user, $ability) => in_array($ability, ['list_office_time', 'create_office_time', 'edit_office_time', 'delete_office_time'], true));

        Schema::create('app_settings', function (Blueprint $table) {
            $table->string('slug');
            $table->boolean('status');
        });
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('company_id');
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
            $table->foreignId('office_time_id')->constrained();
            $table->string('status');
            $table->softDeletes();
        });
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_time_id')->nullable()->constrained();
        });
        Schema::create('transfers', function (Blueprint $table) {
            $table->id();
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

        $this->actingAs((new User())->forceFill(['id' => 99, 'company_id' => 1]));
    }

    public function test_directory_toolbar_searches_and_exports_the_filtered_office_times(): void
    {
        DB::table('office_times')->where('id', 2)->update(['is_active' => false]);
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
        DB::table('office_times')->where('id', 2)->update(['is_late_check_in' => true, 'checkin_after' => 10]);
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
        DB::table('office_times')->where('id', 2)->update(['is_late_check_in' => true, 'checkin_after' => 10]);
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
            ->assertSee('data-directory-value="Central, Different hours, North, South"', false);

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

    public function test_delete_works_with_the_existing_route_action_and_older_transfer_schema(): void
    {
        Schema::drop('transfers');
        Schema::create('transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_time_id')->nullable()->constrained();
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
        DB::table('office_times')->insert([
            'id' => $id, 'branch_id' => $branchId, 'company_id' => 1,
            'shift' => $shift, 'shift_type' => 'day', 'category' => 'full_timer',
            'opening_time' => '08:00:00', 'closing_time' => '17:00:00', 'is_active' => $active,
        ]);
    }
}
