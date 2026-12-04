<?php

namespace App\Http\Controllers\Web;

use App\Helpers\AppHelper;
use App\Helpers\AttendanceHelper;
use App\Helpers\SMPush\SMPushHelper;
use App\Http\Controllers\Controller;
use App\Models\MeetingParticipatorDetail;
use App\Models\TeamMeeting;
use App\Models\User;
use App\Repositories\BranchRepository;
use App\Repositories\CompanyRepository;
use App\Repositories\DepartmentRepository;
use App\Repositories\UserRepository;
use App\Requests\TeamMeeting\TeamMeetingRequest;
use App\Services\TeamMeeting\TeamMeetingService;
use App\Traits\CustomAuthorizesRequests;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TeamMeetingController extends Controller
{
    use CustomAuthorizesRequests;
    private $view = 'admin.teamMeeting.';

    public function __construct(protected CompanyRepository  $companyRepo,
                                protected UserRepository     $userRepo,
                                protected TeamMeetingService $teamMeetingService,
                                protected DepartmentRepository $departmentRepository,
    protected BranchRepository $branchRepository)
    {}

    public function index(Request $request)
    {
        $this->authorize('list_team_meeting');
        try {
            $filterParameters = [
                'company_id' => AppHelper::getAuthUserCompanyId(),
                'participator' => $request->participator ?? null,
                'meeting_from' => $request->meeting_from ?? null,
                'meeting_to' => $request->meeting_to ?? null,
                'branch_id' => $request->branch_id ?? null,
                'department_id' => $request->department_id ?? null,
                'attendance_status' => $request->attendance_status ?? null,
            ];
            if(!auth('admin')->check() && auth()->check() && !AppHelper::canAccessAllBranches()){
                $filterParameters['branch_id'] = AppHelper::employeeBranchFilter($request->input('branch_id'));
            }
            $select = ['*'];
            $with = ['teamMeetingParticipator.participator', 'meetingAttendances.user'];

            $teamMeetings = $this->teamMeetingService->getCompanyTeamMeetingList($filterParameters, $select, $with);

            $with = ['branches:id,name'];
            $select = ['id', 'name'];
            $companyDetail = $this->companyRepo->getCompanyDetail($select, $with);

            return view($this->view . 'index', compact('teamMeetings','filterParameters','companyDetail'));
        } catch (Exception $exception) {
            return redirect()->back()->with('danger', $exception->getMessage());
        }
    }

    public function employeeJoin(Request $request)
    {
        $this->authorize('list_team_meeting');
        try {
            $filterParameters = [
                'company_id' => AppHelper::getAuthUserCompanyId(),
                'meeting_from' => $request->filled('meeting_from') ? $request->input('meeting_from') : null,
                'meeting_to' => $request->filled('meeting_to') ? $request->input('meeting_to') : null,
                'branch_id' => $request->branch_id ?? null,
                'attendance_status' => $request->attendance_status ?? null,
                'department_id' => $request->department_id ?? [],
                'participator' => $request->participator ?? [],
            ];
            if(!auth('admin')->check() && auth()->check() && !AppHelper::canAccessAllBranches()){
                $filterParameters['branch_id'] = AppHelper::employeeBranchFilter($request->input('branch_id'));
            }

            $meetingFilterParameters = $filterParameters;
            unset($meetingFilterParameters['department_id'], $meetingFilterParameters['participator']);

            $joinMeetings = $this->teamMeetingService->getCompanyTeamMeetingJoinRecords(
                $meetingFilterParameters,
                ['id', 'title', 'meeting_date', 'branch_id'],
                ['teamMeetingParticipator.participator:id,name,department_id', 'meetingAttendances.user:id,name,department_id', 'branch:id,name']
            );

            $departmentFilter = array_map('intval', array_filter((array) ($filterParameters['department_id'] ?? [])));
            $participatorFilter = array_map('intval', array_filter((array) ($filterParameters['participator'] ?? [])));

            $joinRecords = collect();
            foreach ($joinMeetings as $joinMeeting) {
                $attendanceByUser = $joinMeeting->meetingAttendances->keyBy('user_id');
                $employees = $joinMeeting->teamMeetingParticipator->pluck('participator')->filter()
                    ->merge($joinMeeting->meetingAttendances->pluck('user')->filter())
                    ->unique('id');

                foreach ($employees as $employee) {
                    if (!empty($departmentFilter) && !in_array((int) $employee->department_id, $departmentFilter, true)) {
                        continue;
                    }
                    if (!empty($participatorFilter) && !in_array((int) $employee->id, $participatorFilter, true)) {
                        continue;
                    }

                    $attendance = $attendanceByUser->get($employee->id);
                    $isJoined = (bool) $attendance;

                    if (($filterParameters['attendance_status'] ?? null) === 'joined' && !$isJoined) {
                        continue;
                    }
                    if (($filterParameters['attendance_status'] ?? null) === 'pending' && $isJoined) {
                        continue;
                    }

                    $joinRecords->push([
                        'employee' => ucfirst($employee->name),
                        'meeting' => ucfirst($joinMeeting->title),
                        'meeting_date' => AppHelper::formatDateForView($joinMeeting->meeting_date),
                        'meeting_date_value' => $joinMeeting->meeting_date,
                        'branch' => ucfirst($joinMeeting->branch->name ?? 'N/A'),
                        'joined' => $isJoined,
                        'checked_in_at' => $attendance?->checked_in_at,
                    ]);
                }
            }

            $with = ['branches:id,name'];
            $select = ['id', 'name'];
            $companyDetail = $this->companyRepo->getCompanyDetail($select, $with);

            return view($this->view . 'employee-join', compact('filterParameters','companyDetail','joinRecords'));
        } catch (Exception $exception) {
            return redirect()->back()->with('danger', $exception->getMessage());
        }
    }

    public function create()
    {
        $this->authorize('create_team_meeting');
        try{
            $with = ['branches:id,name'];
            $select = ['id', 'name'];
            $companyDetail = $this->companyRepo->getCompanyDetail($select, $with);

            return view($this->view . 'create',
                compact('companyDetail')
            );
        } catch (Exception $exception) {
            return redirect()->back()->with('danger', $exception->getMessage());
        }
    }

    public function store(TeamMeetingRequest $request)
    {
        $this->authorize('create_team_meeting');
        try {
            $validatedData = $request->validated();
            DB::beginTransaction();
            $teamMeeting = $this->teamMeetingService->store($validatedData);
            DB::commit();
            if ($teamMeeting && $validatedData['notification'] == 1) {
                $userIds = $this->getUserIdsForTeamMeetingNotification($validatedData['participator']);
                $this->sendTeamMeetingNotification(
                    ucfirst($validatedData['title']),
                    'You are invited for team meeting at '. ($validatedData['venue']).' on '.
                    ( \App\Helpers\AppHelper::formatDateForView($validatedData['meeting_date']) .' at ' .AttendanceHelper::changeTimeFormatForAttendanceView($validatedData['meeting_start_time'])),
                    $userIds,
                    $teamMeeting->id
                );
            }
            $message = __('message.team_meeting_create');
            if ($request->query('request_modal') === '1') {
                session()->flash('success', $message);
                return view($this->view . 'modal-saved', [
                    'redirectUrl' => route('admin.team-meetings.index'),
                    'message' => $message,
                ]);
            }
            return redirect()
                ->route('admin.team-meetings.index')
                ->with('success', $message);
        } catch (Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('danger', $e->getMessage())->withInput();
        }
    }

    public function show($id)
    {
        try {
            $this->authorize('show_team_meeting');
            $select = ['*'];
            $teamMeeting = $this->teamMeetingService->findOrFailTeamMeetingDetailById($id, $select);

            $teamMeeting->title = ucfirst($teamMeeting->title);
            $teamMeeting->venue = ucfirst($teamMeeting->venue);
            $teamMeeting->meeting_date = AppHelper::formatDateForView($teamMeeting->meeting_date);
            $teamMeeting->image = $teamMeeting->image ? asset(TeamMeeting::UPLOAD_PATH.$teamMeeting->image):'';
            $teamMeeting->time = AttendanceHelper::changeTimeFormatForAttendanceView($teamMeeting->meeting_start_time);
            $teamMeeting->description = removeHtmlTags($teamMeeting->description);
            $teamMeeting->meeting_published_at = convertDateTimeFormat($teamMeeting->meeting_published_at);
            $teamMeeting->creator = $teamMeeting->createdBy->name ?? 'Admin';

            return response()->json([
                'data' => $teamMeeting,
            ]);
        } catch (Exception $exception) {
            return AppHelper::sendErrorResponse($exception->getMessage(), $exception->getCode());
        }
    }

    public function edit($id)
    {
        $this->authorize('edit_team_meeting');
        try {
            $departmentIds = [];
            $with = ['teamMeetingParticipator'];
            $selectMeeting = ['*'];
            $teamMeetingDetail = $this->teamMeetingService->findOrFailTeamMeetingDetailById($id, $selectMeeting, $with);
            if((AppHelper::ifDateInBsEnabled())){
                $teamMeetingDetail->meeting_date =  AppHelper::dateInYmdFormatEngToNep($teamMeetingDetail->meeting_date);
            }
            $participatorIds = [];
            foreach ($teamMeetingDetail->teamMeetingParticipator as $key => $value) {
                $participatorIds[] = $value->meeting_participator_id ;
            }

            $with = ['branches:id,name'];
            $select = ['id', 'name'];
            $companyDetail = $this->companyRepo->getCompanyDetail($select, $with);

            foreach ($teamMeetingDetail->meetingDepartment as $key => $value) {
                $departmentIds[] = $value->department_id;
            }
            // Fetch users by selected departments
            $filteredDepartment = isset($teamMeetingDetail->branch_id)
                ? $this->departmentRepository->getAllActiveDepartmentsByBranchId($teamMeetingDetail->branch_id,[], ['id','dept_name'])
                : [];
            return view($this->view . 'edit', compact('teamMeetingDetail', 'participatorIds','companyDetail','filteredDepartment','departmentIds'));
        } catch (Exception $exception) {
            return redirect()->back()->with('danger', $exception->getMessage());
        }
    }

    public function update(TeamMeetingRequest $request, $id)
    {
        $this->authorize('edit_team_meeting');
        try {
            $validatedData = $request->validated();

            $teamMeetingDetail = $this->teamMeetingService->findOrFailTeamMeetingDetailById($id);
            $previousEmployee = MeetingParticipatorDetail::where('team_meeting_id',$id)->get('meeting_participator_id')->toArray();

            DB::beginTransaction();
                $updateTeamMeeting = $this->teamMeetingService->update($teamMeetingDetail, $validatedData);
            DB::commit();

            $previousEmployeeIds = array_column($previousEmployee, 'meeting_participator_id');
            $userIds = $this->getUserIdsForTeamMeetingNotification($validatedData['participator']);

            $removedIds = array_diff($previousEmployeeIds, $userIds);
            $addedEmployeeIds = array_diff($userIds, $previousEmployeeIds);

            $remainingEmployeeIds = array_intersect($previousEmployeeIds, $userIds);

            if($updateTeamMeeting && $validatedData['notification'] == 1){

                $today = date('Y-m-d H:i');
                $start = $updateTeamMeeting['meeting_date'].' '. $updateTeamMeeting['meeting_start_time'] ;

                if(strtotime($today) <= strtotime($start)) {

                    // for invitation
                    $this->sendTeamMeetingNotification(
                        ucfirst($teamMeetingDetail->title),
                        'You are invited for team meeting at '. ($teamMeetingDetail->venue).' on '.
                        ( \App\Helpers\AppHelper::formatDateForView($teamMeetingDetail->meeting_date) .' at ' .AttendanceHelper::changeTimeFormatForAttendanceView($teamMeetingDetail->meeting_start_time)),
                        $addedEmployeeIds,
                        $updateTeamMeeting->id
                    );


                    // remove notification
                    $this->sendTeamMeetingNotification(
                        ucfirst($teamMeetingDetail->title),
                        'Sorry, we have cancelled your participation in team meeting at '. ($teamMeetingDetail->venue).' on '.
                        ( \App\Helpers\AppHelper::formatDateForView($teamMeetingDetail->meeting_date) .' at ' .AttendanceHelper::changeTimeFormatForAttendanceView($teamMeetingDetail->meeting_start_time)),
                        $removedIds,
                        $updateTeamMeeting->id
                    );

                    // change notification
                    $this->sendTeamMeetingNotification(
                        ucfirst($teamMeetingDetail->title),
                        '"The team meeting in which you are participating has been updated"',
                        $remainingEmployeeIds,
                        $updateTeamMeeting->id
                    );

                }
            }

            $message = __('message.team_meeting_update');
            if ($request->query('request_modal') === '1') {
                session()->flash('success', $message);
                return view($this->view . 'modal-saved', [
                    'redirectUrl' => route('admin.team-meetings.index'),
                    'message' => $message,
                ]);
            }
            return redirect()->route('admin.team-meetings.index')->with('success', $message);
        } catch (Exception $exception) {
            DB::rollBack();
            return redirect()->back()->with('danger', $exception->getMessage())
                ->withInput();
        }
    }

    public function delete($id)
    {
        $this->authorize('delete_team_meeting');
        try {
            DB::beginTransaction();
            $this->teamMeetingService->deleteTeamMeeting($id);
            DB::commit();
            return redirect()->back()->with('success', __('message.team_meeting_delete'));
        } catch (Exception $exception) {
            DB::rollBack();
            return redirect()->back()->with('danger', $exception->getMessage());
        }
    }

    public function removeImage($id)
    {
        $this->authorize('delete_team_meeting');
        try {
            DB::beginTransaction();
                $this->teamMeetingService->removeMeetingImage($id);
            DB::commit();
            return redirect()->back()->with('success',  __('message.image_delete'));
        } catch (Exception $exception) {
            DB::rollBack();
            return redirect()->back()->with('danger', $exception->getMessage());
        }
    }

    private function getUserIdsForTeamMeetingNotification($validatedData): array
    {
        $userIds = [];
        foreach ($validatedData as $key => $value) {

            $userIds[] = $value['meeting_participator_id'];
        }
        return $userIds;
    }

    private function sendTeamMeetingNotification($title,$message,$userIds,$teamMeetingId)
    {
        SMPushHelper::sendNoticeNotification($title,$message,$userIds,true,$teamMeetingId);
    }
}
