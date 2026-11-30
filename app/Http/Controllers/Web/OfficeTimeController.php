<?php

namespace App\Http\Controllers\Web;

use App\Enum\ShiftTypeEnum;
use App\Helpers\AppHelper;
use App\Http\Controllers\Controller;
use App\Models\OfficeTime;
use App\Repositories\BranchRepository;
use App\Repositories\CompanyRepository;
use App\Repositories\OfficeTimeRepository;
use App\Repositories\UserRepository;
use App\Requests\OfficeTime\OfficeTimeRequest;
use App\Traits\CustomAuthorizesRequests;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OfficeTimeController extends Controller
{
    use CustomAuthorizesRequests;
    private $view = 'admin.officeTime.';

    public function __construct(protected OfficeTimeRepository $officeTimeRepo, protected CompanyRepository $companyRepo, protected UserRepository $userRepository,
    protected BranchRepository $branchRepository)
    {}

    public function index(Request $request)
    {
        $this->authorize('list_office_time');
        try {
            $filterParameters = [
                'company_id' => AppHelper::getAuthUserCompanyId(),
                'branch_id' => $request->branch_id ?? null,
                'shift_type' => $request->shift_type ?? null,
                'category' => $request->category ?? null,
            ];

            if(!auth('admin')->check() && auth()->check() && !AppHelper::canAccessAllBranches()){
                $filterParameters['branch_id'] = AppHelper::employeeBranchFilter($request->input('branch_id'));
            }
            $shifts = ShiftTypeEnum::cases();
            $category = OfficeTime::CATEGORY;

            $with = ['branch:id,name'];
            $officeTimes = $this->officeTimeRepo->getAllCompanyOfficeTime($filterParameters,$with);
            $with = ['branches:id,name'];
            $select = ['id', 'name'];
            $companyDetail = $this->companyRepo->getCompanyDetail($select, $with);
            return view($this->view . 'index', compact('officeTimes','filterParameters','companyDetail','shifts','category'));
        } catch (\Exception $exception) {
            return redirect()->back()->with('danger', $exception->getMessage());
        }
    }

    public function create()
    {
        $this->authorize('create_office_time');
        try{

            $shifts = ShiftTypeEnum::cases();
            $category = OfficeTime::CATEGORY;
            $companyId = AppHelper::getAuthUserCompanyId();
            $selectBranch = ['id','name'];
            $branch = $this->branchRepository->getLoggedInUserCompanyBranches($companyId,$selectBranch);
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

            $officeTimeCheck = $this->officeTimeRepo->validateTime($validatedData['opening_time'],$validatedData['closing_time']);

            if($officeTimeCheck){
                return redirect()->back()
                    ->with('danger',
                        __('message.office_time_already_exists', [
                            'opening_time' => date('h:i A', strtotime($validatedData['opening_time'])),
                            'closing_time' => date('h:i A', strtotime($validatedData['closing_time']))
                        ])
//                        'Office Schedule with the start time '.date('h:i A',strtotime($validatedData['opening_time'])).
//                        ' and closing time '. date('h:i A',strtotime($validatedData['closing_time'])).' already exists'
                    );

            }

            $validatedData['is_early_check_in'] = $validatedData['is_early_check_in'] ?? 0;
            $validatedData['is_early_check_out'] = $validatedData['is_early_check_out'] ?? 0;
            $validatedData['is_late_check_in'] = $validatedData['is_late_check_in'] ?? 0;
            $validatedData['is_late_check_out'] = $validatedData['is_late_check_out'] ?? 0;

            $validatedData['checkin_before'] = $validatedData['is_early_check_in'] == 1 ? $validatedData['checkin_before'] : null;
            $validatedData['checkout_before'] = $validatedData['is_early_check_out'] == 1 ? $validatedData['checkout_before'] : null;
            $validatedData['checkin_after'] = $validatedData['is_late_check_in'] == 1 ? $validatedData['checkin_after'] : null;
            $validatedData['checkout_after'] = $validatedData['is_late_check_out'] == 1 ? $validatedData['checkout_after'] : null;
            $validatedData['company_id'] = AppHelper::getAuthUserCompanyId();

            $message = __('message.office_time_added');
            if($validatedData['shift_type'] == ShiftTypeEnum::night->value){

                $message = __('message.office_time_added_night_shift');
            }
            DB::beginTransaction();
            $this->officeTimeRepo->store($validatedData);
            DB::commit();
            return redirect()->route('admin.office-times.index')
                ->with('success', $message);
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()
                ->with('danger', $e->getMessage())
                ->withInput();
        }
    }

    public function show($id)
    {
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
            $branches = $this->officeTimeBranches();
            $schedules = $this->branchSchedules($branches);
            $officeTime = $this->findSchedule($schedules, $id);
            $shifts = ShiftTypeEnum::cases();
            $category = OfficeTime::CATEGORY;
            $branch = $officeTime->branch_id ? $this->matchingBranches($branches, $schedules, $officeTime) : $branches;
            $scheduleVersion = $this->scheduleVersion($officeTime);

            return view($this->view.'edit', compact('officeTime','shifts','category','branch','scheduleVersion'));
        }catch(\Exception $exception){
            return redirect()->back()->with('danger', $exception->getMessage());
        }
    }


    public function update(OfficeTimeRequest $request, $id)
    {
        $this->authorize('edit_office_time');
        try{
            $validatedData = $request->validated();

            $validatedData['is_early_check_in'] = $validatedData['is_early_check_in'] ?? 0;
            $validatedData['is_early_check_out'] = $validatedData['is_early_check_out'] ?? 0;
            $validatedData['is_late_check_in'] = $validatedData['is_late_check_in'] ?? 0;
            $validatedData['is_late_check_out'] = $validatedData['is_late_check_out'] ?? 0;

            $validatedData['checkin_before'] = $validatedData['is_early_check_in'] == 1 ? $validatedData['checkin_before'] : null;
            $validatedData['checkout_before'] = $validatedData['is_early_check_out'] == 1 ? $validatedData['checkout_before'] : null;
            $validatedData['checkin_after'] = $validatedData['is_late_check_in'] == 1 ? $validatedData['checkin_after'] : null;
            $validatedData['checkout_after'] = $validatedData['is_late_check_out'] == 1 ? $validatedData['checkout_after'] : null;

            $message = __('message.office_time_updated');
            if($validatedData['shift_type'] == ShiftTypeEnum::night->value){

                $message = __('message.office_time_updated_night_shift');
            }
            $branches = $this->officeTimeBranches();
            $schedules = $this->branchSchedules($branches);
            DB::transaction(function () use ($id, $validatedData, $branches, $schedules) {
                $officeTime = $this->findSchedule($schedules, $id, true);
                $branchIds = $validatedData['branch_ids'] ?? null;
                $changes = $validatedData;
                unset($changes['branch_ids'], $changes['schedule_version']);

                if ($branchIds !== null) {
                    $this->checkScheduleVersion($officeTime, $validatedData['schedule_version']);
                    $targets = $this->selectedSchedules($schedules, $officeTime, $branchIds);
                } else {
                    $branchIds = [$changes['branch_id']];
                    if (!$branches->contains('id', $changes['branch_id'])) {
                        throw new \DomainException(__('index.office_time_invalid_branches'));
                    }
                    $targets = collect([$officeTime]);
                }

                $timeChanged = false;
                foreach (['opening_time', 'closing_time'] as $field) {
                    if (strtotime($changes[$field]) === strtotime($officeTime->$field)) {
                        $changes[$field] = $officeTime->getRawOriginal($field);
                    } else {
                        $changes[$field] .= ':00';
                        $timeChanged = true;
                    }
                }
                if ($timeChanged || (isset($changes['branch_id']) && $changes['branch_id'] != $officeTime->branch_id)) {
                    $duplicate = (clone $schedules)->whereIn('branch_id', $branchIds)
                        ->whereNotIn('id', $targets->pluck('id'))
                        ->where('opening_time', $changes['opening_time'])
                        ->where('closing_time', $changes['closing_time'])
                        ->exists();

                    if ($duplicate) {
                        throw new \DomainException(__('message.office_time_already_exists', [
                            'opening_time' => date('h:i A', strtotime($changes['opening_time'])),
                            'closing_time' => date('h:i A', strtotime($changes['closing_time'])),
                        ]));
                    }
                }

                foreach ($targets as $target) {
                    $this->officeTimeRepo->update($target, $changes);
                }
            }, 3);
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
            $this->officeTimeRepo->toggleStatus($id);
            DB::commit();
            return redirect()->back()->with('success', __('message.status_changed'));
        } catch (\Exception $exception) {
            DB::rollBack();
            return redirect()->back()->with('danger', $exception->getMessage());
        }
    }

    public function confirmDelete($id)
    {
        $this->authorize('delete_office_time');
        try {
            $branches = $this->officeTimeBranches();
            $schedules = $this->branchSchedules($branches);
            $officeTime = $this->findSchedule($schedules, $id);
            $branch = $this->matchingBranches($branches, $schedules, $officeTime);
            $scheduleVersion = $this->scheduleVersion($officeTime);

            return view($this->view.'delete', compact('officeTime', 'branch', 'scheduleVersion'));
        } catch (\Exception $exception) {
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
        ]);

        try {
            $schedules = $this->branchSchedules($this->officeTimeBranches());
            DB::transaction(function () use ($schedules, $id, $validatedData) {
                $officeTime = $this->findSchedule($schedules, $id, true);
                $this->checkScheduleVersion($officeTime, $validatedData['schedule_version']);
                if (!$officeTime->branch_id && isset($validatedData['branch_ids'])) {
                    throw new \DomainException(__('index.office_time_invalid_branches'));
                }
                $targets = $officeTime->branch_id
                    ? $this->selectedSchedules($schedules, $officeTime, $validatedData['branch_ids'] ?? [])
                    : collect([$officeTime]);

                if ($this->userRepository->checkOfficeTime($targets->pluck('id')->all()) > 0) {
                    throw new \DomainException(__('message.office_time_delete_error'));
                }

                foreach ($targets as $target) {
                    $this->officeTimeRepo->delete($target);
                }
            }, 3);

            return redirect()->route('admin.office-times.index')->with('success', __('message.office_time_deleted'));
        } catch (QueryException $exception) {
            if (str_starts_with((string) $exception->getCode(), '23')) {
                return redirect()->back()->withInput()->with('danger', __('index.office_time_referenced'));
            }

            throw $exception;
        } catch (\DomainException $exception) {
            return redirect()->back()->withInput()->with('danger', $exception->getMessage());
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

    private function matchingBranches(Collection $branches, Builder $schedules, OfficeTime $officeTime): Collection
    {
        $branchIds = $this->officeTimeRepo->matchingSchedules(clone $schedules, $officeTime)
            ->whereNotNull('branch_id')->distinct()->pluck('branch_id');

        return $branches->whereIn('id', $branchIds);
    }

    private function selectedSchedules(Builder $schedules, OfficeTime $officeTime, array $branchIds): Collection
    {
        $targets = $this->officeTimeRepo->matchingSchedules(clone $schedules, $officeTime)
            ->whereIn('branch_id', $branchIds)->orderBy('id')->lockForUpdate()->get();

        if (!$officeTime->branch_id || !$branchIds || $targets->pluck('branch_id')->unique()->count() !== count($branchIds)) {
            throw new \DomainException(__('index.office_time_invalid_branches'));
        }

        return $targets;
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
