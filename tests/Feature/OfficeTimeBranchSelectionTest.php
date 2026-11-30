<?php

namespace Tests\Feature;

use App\Http\Middleware\Admin;
use App\Http\Middleware\SPAuthGateMW;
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
        Gate::before(fn ($user, $ability) => in_array($ability, ['edit_office_time', 'delete_office_time'], true));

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
            foreach (['is_early_check_in', 'is_early_check_out', 'is_late_check_in', 'is_late_check_out'] as $column) {
                $table->boolean($column)->default(false);
            }
            foreach (['checkin_before', 'checkout_before', 'checkin_after', 'checkout_after', 'updated_by'] as $column) {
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

    public function test_update_only_changes_the_selected_matching_branches(): void
    {
        $edit = $this->get(route('admin.office-times.edit', 1))->assertOk()
            ->assertSee('office-time-select-all')->assertSee('North')->assertSee('South')
            ->assertDontSee('Different hours')->assertDontSee('Other company');

        $this->put(route('admin.office-times.update', 1), [
            'branch_ids' => ['2', '3'], 'schedule_version' => $edit->viewData('scheduleVersion'),
            'opening_time' => '08:00', 'closing_time' => '18:00', 'shift' => 'Early day shift',
            'shift_type' => 'day', 'category' => 'full_timer',
        ])->assertRedirect(route('admin.office-times.index'))->assertSessionHas('success');

        $this->assertSame([2, 3], DB::table('office_times')->where('shift', 'Early day shift')->orderBy('id')->pluck('id')->all());
    }

    public function test_delete_preview_is_read_only_and_deletes_all_matching_branches_after_confirmation(): void
    {
        $preview = $this->get(route('admin.office-times.delete', 1))->assertOk()
            ->assertSee('office-time-select-all')->assertSee('North')->assertSee('South')
            ->assertDontSee('Different hours')->assertDontSee('Other company');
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
}
