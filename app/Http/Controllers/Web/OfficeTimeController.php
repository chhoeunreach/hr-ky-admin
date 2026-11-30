<?php

namespace App\Http\Controllers\Web;

use App\Enum\ShiftTypeEnum;
use App\Helpers\AppHelper;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\OfficeTime;
use App\Models\OfficeTimeSchedule;
use App\Repositories\BranchRepository;
use App\Repositories\OfficeTimeRepository;
use App\Repositories\UserRepository;
use App\Requests\OfficeTime\OfficeTimeRequest;
use App\Traits\CustomAuthorizesRequests;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class OfficeTimeController extends Controller
{
    use CustomAuthorizesRequests;

    private $view = 'admin.officeTime.';

    public function __construct(protected OfficeTimeRepository $officeTimeRepo, protected UserRepository $userRepository,
    protected BranchRepository $branchRepository)
    {}

    public function index(Request $request)
    {
        $this->authorize('list_office_time');
        try {
            $filters = array_filter(
                $request->only(['search', 'shift_type', 'category', 'is_active', 'per_page']),
                fn ($value) => is_string($value) && $value !== ''
            );
            $filters['branch_id'] = $this->requestedBranchIds($request);
            $filters['search'] = trim($filters['search'] ?? '');
            if (!in_array($filters['is_active'] ?? null, ['0', '1'], true)) {
                unset($filters['is_active']);
            }
            $shifts = ShiftTypeEnum::cases();
            $category = OfficeTime::CATEGORY;
            $branches = $this->officeTimeBranches();
            $pageSizes = [10, 25, 50, 100, 200, 500, 1000, 'all'];
            $pageSize = $filters['per_page'] ?? '25';
            if (!in_array($pageSize, array_map('strval', $pageSizes), true)) {
                $pageSize = '25';
            }
            $schedules = $this->branchSchedules($branches);
            $officeTimes = $this->officeTimeRepo->getAllCompanyOfficeTime(clone $schedules, $filters, $pageSize);
            $savedBranchIds = $this->officeTimeRepo->savedBranchIdsBySchedule($schedules, $officeTimes->getCollection());
            $companyWideScheduleIds = $this->officeTimeRepo->companyWideScheduleIds(
                AppHelper::getAuthUserCompanyId(),
                $officeTimes->pluck('office_time_schedule_id')->unique()->all()
            );
            $employeeCounts = $this->officeTimeRepo->employeeCounts(
                (clone $schedules)->when($filters['branch_id'], fn ($query, $ids) => $query->whereIn('branch_id', $ids)),
                $officeTimes->getCollection(),
                AppHelper::getAuthUserCompanyId(),
                $filters['branch_id']
            );

            if ($request->header('X-Office-Time-Results') === '1') {
                return response()->json([
                    'rows' => view($this->view.'common.list-rows', compact('officeTimes', 'branches', 'savedBranchIds', 'companyWideScheduleIds', 'employeeCounts', 'filters'))->render(),
                    'pagination' => view($this->view.'common.list-pagination', compact('officeTimes'))->render(),
                    'count' => number_format($officeTimes->total()),
                    'lastPage' => $officeTimes->lastPage(),
                ]);
            }

            return view($this->view . 'index', compact('officeTimes', 'savedBranchIds', 'companyWideScheduleIds', 'employeeCounts', 'filters', 'branches', 'shifts', 'category', 'pageSize', 'pageSizes'));
        } catch (\Exception $exception) {
            if ($request->header('X-Office-Time-Results') === '1') {
                throw $exception;
            }

            return redirect()->back()->with('danger', $exception->getMessage());
        }
    }

    public function employees(Request $request, $id)
    {
        $this->authorize('list_office_time');
        $this->authorize('list_employee');

        $branches = $this->officeTimeBranches();
        $schedules = $this->branchSchedules($branches);
        $officeTime = (clone $schedules)->whereKey($id)->firstOrFail();
        $branchIds = $this->requestedBranchIds($request);
        $schedules->when($branchIds, fn ($query, $ids) => $query->whereIn('branch_id', $ids));
        $employees = $this->officeTimeRepo->employeesForSchedule($schedules, $officeTime, $branchIds);

        return view($this->view.'employees', compact('officeTime', 'employees', 'branches', 'branchIds'));
    }

    private function requestedBranchIds(Request $request): array
    {
        return array_values(array_filter((array) $request->query('branch_id'), function ($id) {
            return is_scalar($id) && filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false;
        }));
    }

    public function create()
    {
        $this->authorize('create_office_time');
        try{

            $shifts = ShiftTypeEnum::cases();
            $category = OfficeTime::CATEGORY;
            $branch = $this->officeTimeBranches();
            return view($this->view.'create',
                compact('shifts','category','branch')
            );
        }catch(\Exception $exception){
            return redirect()->back()->with('danger', $exception->getMessage());
        }
    }

    public function store(OfficeTimeRequest $request)
    {
        $this->authorize('create_office_time');
        try {
            $validatedData = $request->validated();
            $schedule = $this->scheduleFields($validatedData);
            if (!isset($schedule['sort_order'])) {
                unset($schedule['sort_order']);
            }
            $schedule['company_id'] = AppHelper::getAuthUserCompanyId();
            $schedule['opening_time'] .= ':00';
            $schedule['closing_time'] .= ':00';
            DB::transaction(function () use ($validatedData, $schedule) {
                $this->officeTimeRepo->lockCompanySchedules($schedule['company_id']);
                $branches = $this->officeTimeBranches();
                $branchIds = $this->selectedBranchIds($validatedData, $branches);
                $schedules = $this->branchSchedules($branches);
                $this->lockSelectedBranches($branches, $branchIds, $schedule['company_id']);
                $missingBranchIds = $this->officeTimeRepo->unscheduledBranchIds(clone $schedules, $schedule, $branchIds);
                $this->checkDuplicateHours($schedules, $missingBranchIds, $schedule);

                if (!$missingBranchIds && isset($schedule['sort_order'])) {
                    $this->officeTimeRepo->setScheduleRank(OfficeTimeSchedule::resolveId($schedule), $schedule['sort_order']);
                }
                foreach ($missingBranchIds as $branchId) {
                    $this->officeTimeRepo->store($schedule + ['branch_id' => $branchId]);
                }
            }, 3);

            $message = $schedule['shift_type'] === ShiftTypeEnum::night->value
                ? __('message.office_time_added_night_shift')
                : __('message.office_time_added');
            return redirect()->route('admin.office-times.index')
                ->with('success', $message);
        } catch (\Exception $e) {
            return redirect()->back()
                ->with('danger', $e->getMessage())
                ->withInput();
        }
    }

    public function show(Request $request, $id)
    {
        if ($request->query('view') === 'employees') {
            return $this->employees($request, $id);
        }

        try {
            $this->authorize('show_office_time');
            $select = ['opening_time','closing_time','shift','checkin_before','checkout_before','checkin_after','checkout_after'];
            $officeTimes = $this->officeTimeRepo->findCompanyOfficeTimeById($id,$select);
            return response()->json([
                'data' => $officeTimes,
            ]);
        } catch (\Exception $exception) {
            return redirect()->back()->with('danger', $exception->getMessage());
        }
    }


    public function edit($id)
    {
        $this->authorize('edit_office_time');
        try{
            $branch = $this->officeTimeBranches();
            $schedules = $this->branchSchedules($branch);
            $officeTime = $this->findSchedule($schedules, $id);
            $shifts = ShiftTypeEnum::cases();
            $category = OfficeTime::CATEGORY;
            $scheduleVersion = $this->scheduleVersion($officeTime);
            $savedBranchIds = $this->officeTimeRepo->savedBranchIdsBySchedule($schedules, new Collection([$officeTime]))->get($officeTime->id);
            $canSetRank = $this->officeTimeRepo->canSetScheduleRank($officeTime->office_time_schedule_id);

            return view($this->view.'edit', compact('officeTime', 'shifts', 'category', 'branch', 'scheduleVersion', 'savedBranchIds', 'canSetRank'));
        }catch(\Exception $exception){
            return redirect()->back()->with('danger', $exception->getMessage());
        }
    }


    public function update(OfficeTimeRequest $request, $id)
    {
        $this->authorize('edit_office_time');
        try{
            $validatedData = $request->validated();

            $companyId = AppHelper::getAuthUserCompanyId();

            DB::transaction(function () use ($id, $validatedData, $companyId) {
                $this->officeTimeRepo->lockCompanySchedules($companyId);
                $branches = $this->officeTimeBranches();
                $branchIds = $this->selectedBranchIds($validatedData, $branches);
                $schedules = $this->branchSchedules($branches);
                $this->lockSelectedBranches($branches, $branchIds, $companyId);
                $officeTime = $this->findSchedule($schedules, $id, true);
                $changes = $this->scheduleFields($validatedData);

                foreach (['opening_time', 'closing_time'] as $field) {
                    $changes[$field] = strtotime($changes[$field]) === strtotime($officeTime->$field)
                        ? $officeTime->getRawOriginal($field)
                        : $changes[$field].':00';
                }
                $hoursChanged = $changes['opening_time'] !== $officeTime->getRawOriginal('opening_time')
                    || $changes['closing_time'] !== $officeTime->getRawOriginal('closing_time');

                if (!isset($validatedData['branch_ids'])) {
                    $branchId = $validatedData['branch_id'];
                    if ($hoursChanged || $branchId != $officeTime->branch_id) {
                        $this->checkDuplicateHours($schedules, $branchIds, $changes, [$officeTime->id]);
                    }
                    $this->officeTimeRepo->update($officeTime, $changes + ['branch_id' => $branchId]);

                    return;
                }

                $this->checkScheduleVersion($officeTime, $validatedData['schedule_version']);
                $targets = $this->matchingSelectedSchedules($schedules, $officeTime, $branchIds);
                $missingBranchIds = array_diff($branchIds, $targets->pluck('branch_id')->all());
                $this->checkDuplicateHours($schedules, $hoursChanged ? $branchIds : $missingBranchIds, $changes, $targets->modelKeys());

                foreach ($targets as $target) {
                    $this->officeTimeRepo->update($target, $changes);
                }

                if (!$officeTime->branch_id && $missingBranchIds) {
                    $this->officeTimeRepo->update($officeTime, $changes + ['branch_id' => array_shift($missingBranchIds)]);
                }

                $copy = $changes + Arr::only($officeTime->getRawOriginal(), ['is_active', 'holiday_count', 'description', 'sort_order']);
                foreach ($missingBranchIds as $branchId) {
                    $this->officeTimeRepo->store(
                        $copy + ['company_id' => $companyId, 'branch_id' => $branchId],
                        updateExistingRank: array_key_exists('sort_order', $changes)
                    );
                }
            }, 3);

            $message = $validatedData['shift_type'] === ShiftTypeEnum::night->value
                ? __('message.office_time_updated_night_shift')
                : __('message.office_time_updated');
            if ($request->input('office_time_modal') === '1') {
                return view($this->view.'common.modal-saved', compact('message'));
            }

            return redirect()->route('admin.office-times.index')
                ->with('success', $message);
        }catch(\Exception $exception){
            return redirect()->back()->with('danger', $exception->getMessage())
                ->withInput();
        }
    }

    public function toggleStatus($id)
    {
        $this->authorize('edit_office_time');
        try {
            $checkUserOfficeTime = $this->userRepository->checkOfficeTime($id);
            if ($checkUserOfficeTime > 0) {
                return redirect()->back()->with('danger',  __('message.office_time_status_change_error'));
            }
            DB::beginTransaction();
            $companyId = AppHelper::getAuthUserCompanyId();
            $this->officeTimeRepo->lockCompanySchedules($companyId);
            $this->officeTimeRepo->toggleStatus($id, $companyId);
            DB::commit();
            return redirect()->back()->with('success', __('message.status_changed'));
        } catch (\Exception $exception) {
            DB::rollBack();
            return redirect()->back()->with('danger', $exception->getMessage());
        }
    }

    public function delete($id)
    {
        // Older route caches still dispatch the GET confirmation request to this action.
        return $this->confirmDelete($id);
    }

    public function confirmDelete($id)
    {
        $this->authorize('delete_office_time');
        try {
            $branches = $this->officeTimeBranches();
            $schedules = $this->branchSchedules($branches);
            $officeTime = $this->findSchedule($schedules, $id);
            $targets = $officeTime->branch_id
                ? (clone $schedules)->where('office_time_schedule_id', $officeTime->office_time_schedule_id)
                    ->whereNotNull('branch_id')->get()
                : new Collection([$officeTime]);
            $branch = $branches->whereIn('id', $targets->pluck('branch_id'));
            $scheduleVersion = $this->scheduleVersion($officeTime);
            $linkedTargets = $this->linkedSchedulesByBranch($targets);
            $replacementOptions = [];
            $recommendedReplacements = [];
            if ($linkedTargets->isNotEmpty()) {
                $replacements = $this->replacementSchedules($schedules, $targets->modelKeys())
                    ->when($officeTime->branch_id, fn ($query) => $query->whereIn('branch_id', $linkedTargets->keys()))
                    ->orderBy('opening_time')->orderBy('shift')->orderBy('id')->get();

                foreach ($linkedTargets as $branchKey => $linked) {
                    $options = $officeTime->branch_id
                        ? $replacements->where('branch_id', $branchKey)
                        : $this->replacementsCoveringBranches($replacements, $this->officeTimeRepo->referencedBranchIds($linked->modelKeys()));
                    $replacementOptions[$branchKey] = $options->unique('office_time_schedule_id');
                    $recommendedReplacements[$branchKey] = $this->recommendedReplacementId($officeTime, $replacementOptions[$branchKey]);
                }
            }

            return view($this->view.'delete', compact('officeTime', 'branch', 'branches', 'scheduleVersion', 'replacementOptions', 'recommendedReplacements'));
        } catch (QueryException $exception) {
            report($exception);

            return redirect()->route('admin.office-times.index')->with('danger', __('index.office_time_delete_failed'));
        } catch (\DomainException $exception) {
            return redirect()->route('admin.office-times.index')->with('danger', $exception->getMessage());
        }
    }

    public function destroy(Request $request, $id)
    {
        $this->authorize('delete_office_time');
        $validatedData = $request->validate([
            'schedule_version' => 'required|string|size:64',
            'branch_ids' => 'sometimes|required|array',
            'branch_ids.*' => 'required|integer|distinct|min:1',
            'replacement_ids' => 'sometimes|array',
            'replacement_ids.*' => 'nullable|integer|min:1',
        ]);
        $inModal = $request->input('office_time_modal') === '1';
        $confirmParameters = $inModal ? ['id' => $id, 'office_time_modal' => '1'] : ['id' => $id];

        try {
            DB::transaction(function () use ($id, $validatedData) {
                $this->officeTimeRepo->lockCompanySchedules(AppHelper::getAuthUserCompanyId());
                $schedules = $this->branchSchedules($this->officeTimeBranches());
                $officeTime = $this->findSchedule($schedules, $id, true);
                $this->checkScheduleVersion($officeTime, $validatedData['schedule_version']);
                if (!$officeTime->branch_id && isset($validatedData['branch_ids'])) {
                    throw new \DomainException(__('index.office_time_invalid_branches'));
                }
                $targets = $officeTime->branch_id
                    ? $this->selectedSchedules($schedules, $officeTime, $validatedData['branch_ids'] ?? [])
                    : new Collection([$officeTime]);

                foreach ($this->linkedSchedulesByBranch($targets) as $branchKey => $linked) {
                    $replacementId = $validatedData['replacement_ids'][$branchKey] ?? null;
                    $replacement = $this->replacementSchedules($schedules, $targets->modelKeys())
                        ->whereKey($replacementId)
                        ->when($officeTime->branch_id, fn ($query) => $query->where('branch_id', $branchKey))
                        ->lockForUpdate()->first();

                    if (!$replacement) {
                        throw new \DomainException(__('index.office_time_replacement_required'));
                    }

                    if ($officeTime->branch_id) {
                        $this->officeTimeRepo->reassignScheduleReferences($linked->modelKeys(), $replacement->id);
                    } else {
                        $branchIds = $this->officeTimeRepo->referencedBranchIds($linked->modelKeys());
                        $assignments = $this->replacementSchedules($schedules, $targets->modelKeys())
                            ->where('office_time_schedule_id', $replacement->office_time_schedule_id)
                            ->whereIn('branch_id', $branchIds)->orderBy('id')->lockForUpdate()->get()
                            ->unique('branch_id')->pluck('id', 'branch_id');
                        if ($assignments->count() !== count($branchIds)) {
                            throw new \DomainException(__('index.office_time_replacement_required'));
                        }

                        $this->officeTimeRepo->reassignUnassignedScheduleReferences($linked->modelKeys(), $replacement->id, $assignments->all());
                    }
                }

                foreach ($targets as $target) {
                    $this->officeTimeRepo->delete($target);
                }
            }, 3);

            $message = __('message.office_time_deleted');
            if ($inModal) {
                return view($this->view.'common.modal-saved', compact('message'));
            }

            return redirect()->route('admin.office-times.index')->with('success', $message);
        } catch (QueryException $exception) {
            $message = __('index.office_time_referenced');
            if (!str_starts_with((string) $exception->getCode(), '23')) {
                report($exception);
                $message = __('index.office_time_delete_failed');
            }

            return redirect()->route('admin.office-times.delete', $confirmParameters)->withInput()->with('danger', $message);
        } catch (\DomainException $exception) {
            return redirect()->route('admin.office-times.delete', $confirmParameters)->withInput()->with('danger', $exception->getMessage());
        }
    }

    private function officeTimeBranches(): Collection
    {
        $allowedBranchIds = AppHelper::branchIdsForFilter();

        return $this->branchRepository
            ->getLoggedInUserCompanyBranches(AppHelper::getAuthUserCompanyId(), ['id', 'name'])
            ->when($allowedBranchIds !== null, fn ($branches) => $branches->whereIn('id', $allowedBranchIds))
            ->sortBy('name');
    }

    private function branchSchedules(Collection $branches): Builder
    {
        return $this->officeTimeRepo->branchSchedules(AppHelper::getAuthUserCompanyId(), $branches->pluck('id')->all());
    }

    private function findSchedule(Builder $schedules, $id, bool $lock = false): OfficeTime
    {
        $officeTime = (clone $schedules)->whereKey($id)->when($lock, fn ($query) => $query->lockForUpdate())->first();

        return $officeTime ?? throw new \DomainException(__('message.office_time_not_found'));
    }

    private function linkedSchedulesByBranch(Collection $targets): \Illuminate\Support\Collection
    {
        $linkedIds = $this->officeTimeRepo->referencedScheduleIds($targets->modelKeys());

        return $targets->whereIn('id', $linkedIds)
            ->groupBy(fn (OfficeTime $schedule) => $schedule->branch_id ?? 'unassigned');
    }

    private function replacementSchedules(Builder $schedules, array $excludedIds): Builder
    {
        return (clone $schedules)->where('is_active', 1)->whereNotIn('id', $excludedIds);
    }

    private function replacementsCoveringBranches(Collection $replacements, array $branchIds): Collection
    {
        $eligibleSchedules = $replacements->groupBy('office_time_schedule_id')
            ->filter(fn ($assignments) => !array_diff($branchIds, $assignments->pluck('branch_id')->all()))
            ->keys();

        return $replacements->whereIn('office_time_schedule_id', $eligibleSchedules);
    }

    private function recommendedReplacementId(OfficeTime $source, Collection $options): ?int
    {
        $fields = [...array_keys(OfficeTime::ATTENDANCE_RULES), ...array_values(OfficeTime::ATTENDANCE_RULES)];
        $score = function (OfficeTime $option) use ($source, $fields) {
            $openingDifference = abs(strtotime($option->getRawOriginal('opening_time').' UTC') - strtotime($source->getRawOriginal('opening_time').' UTC'));
            $closingDifference = abs(strtotime($option->getRawOriginal('closing_time').' UTC') - strtotime($source->getRawOriginal('closing_time').' UTC'));

            return [
                (int) ($option->category !== $source->category),
                (int) ($option->shift_type !== $source->shift_type),
                min($openingDifference, 86400 - $openingDifference) + min($closingDifference, 86400 - $closingDifference),
                count(array_diff_assoc(Arr::only($option->getRawOriginal(), $fields), Arr::only($source->getRawOriginal(), $fields))),
                (int) ($option->shift !== $source->shift),
            ];
        };
        $ranked = $options->toBase()->map($score)->sort()->take(2);
        if ($ranked->isEmpty() || ($ranked->count() === 2 && $ranked->first() === $ranked->last())) {
            return null;
        }

        return $options->get($ranked->keys()->first())->id;
    }

    private function matchingSelectedSchedules(Builder $schedules, OfficeTime $officeTime, array $branchIds): Collection
    {
        return $this->officeTimeRepo->matchingSchedules(clone $schedules, $officeTime)
            ->whereIn('branch_id', $branchIds)->orderBy('id')->lockForUpdate()->get();
    }

    private function selectedSchedules(Builder $schedules, OfficeTime $officeTime, array $branchIds): Collection
    {
        $targets = (clone $schedules)->where('office_time_schedule_id', $officeTime->office_time_schedule_id)
            ->whereIn('branch_id', $branchIds)->orderBy('id')->lockForUpdate()->get();

        if (!$officeTime->branch_id || !$branchIds || $targets->pluck('branch_id')->unique()->count() !== count($branchIds)) {
            throw new \DomainException(__('index.office_time_invalid_branches'));
        }

        return $targets;
    }

    private function lockSelectedBranches(Collection $branches, array $branchIds, int $companyId): void
    {
        $selected = Branch::where('company_id', $companyId)
            ->whereIn('id', array_intersect($branchIds, $branches->modelKeys()))
            ->orderBy('id')->lockForUpdate()->pluck('id');

        if (!$branchIds || $selected->count() !== count($branchIds)) {
            throw new \DomainException(__('index.office_time_select_branches'));
        }
    }

    private function selectedBranchIds(array $validatedData, Collection $branches): array
    {
        return !empty($validatedData['select_all_branches'])
            ? $branches->modelKeys()
            : ($validatedData['branch_ids'] ?? [$validatedData['branch_id']]);
    }

    private function checkDuplicateHours(Builder $schedules, array $branchIds, array $schedule, array $excludedIds = []): void
    {
        if ($this->officeTimeRepo->validateTime(clone $schedules, $branchIds, $schedule['opening_time'], $schedule['closing_time'], $excludedIds)) {
            throw new \DomainException(__('message.office_time_already_exists', [
                'opening_time' => date('h:i A', strtotime($schedule['opening_time'])),
                'closing_time' => date('h:i A', strtotime($schedule['closing_time'])),
            ]));
        }
    }

    private function scheduleFields(array $data): array
    {
        $schedule = Arr::except($data, ['branch_id', 'branch_ids', 'schedule_version', 'select_all_branches']);
        foreach (OfficeTime::ATTENDANCE_RULES as $flag => $limit) {
            $schedule[$flag] = $schedule[$flag] ?? 0;
            $schedule[$limit] = $schedule[$flag] == 1 ? $schedule[$limit] : null;
        }

        return $schedule;
    }

    private function scheduleVersion(OfficeTime $officeTime): string
    {
        return hash('sha256', json_encode($officeTime->getRawOriginal(), JSON_THROW_ON_ERROR));
    }

    private function checkScheduleVersion(OfficeTime $officeTime, string $version): void
    {
        if (!hash_equals($this->scheduleVersion($officeTime), $version)) {
            throw new \DomainException(__('index.office_time_schedule_changed'));
        }
    }
}
