<?php

namespace App\Http\Controllers\Api;

use App\Helpers\AppHelper;
use App\Helpers\AttendanceHelper;
use App\Http\Controllers\Controller;
use App\Models\Holiday;
use App\Repositories\FeatureRepository;
use App\Repositories\UserRepository;
use App\Resources\award\RecentAwardResource;
use App\Resources\Dashboard\CompanyWeekendResource;
use App\Resources\Dashboard\EmployeeTodayAttendance;
use App\Resources\Dashboard\EmployeeWeeklyReport;
use App\Resources\Dashboard\FeatureCollection;
use App\Resources\Dashboard\FeatureResource;
use App\Resources\Dashboard\OfficeTimeResource;
use App\Resources\Dashboard\OverviewResource;
use App\Resources\Dashboard\ThemeSettingResource;
use App\Resources\Dashboard\UserReportResource;
use App\Resources\Event\EventResource;
use App\Resources\Holiday\HolidayCollection;
use App\Resources\Notice\NoticeResource;
use App\Resources\Training\TrainingResource;
use App\Resources\User\CompanyResource;
use App\Resources\User\HolidayResource;
use App\Resources\User\TeamSheetCollection;
use App\Services\AwardManagement\AwardService;
use App\Services\EventManagement\EventService;
use App\Services\Holiday\HolidayService;
use App\Services\Notice\NoticeService;
use App\Services\ThemeSetting\ThemeSettingService;
use App\Services\TrainingManagement\TrainingService;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class DashboardApiController extends Controller
{
    public function attendanceSummary(Request $request): JsonResponse
    {
        return response()->json(['data' => app(\App\Services\Attendance\EmployeeMonthlyAttendanceSummary::class)
            ->forEmployee($request->user())]);
    }

    public function __construct(protected UserRepository $userRepo, protected HolidayService $holidayService, protected FeatureRepository $featureRepository,
                                protected AwardService $awardService, protected EventService $eventService, protected TrainingService $trainingService, protected ThemeSettingService $themeSettingService,
                                protected NoticeService $noticeService)
    {}

    public function userDashboardDetail(Request $request): JsonResponse
    {
        try {
            $fcmToken =  $request->header('fcm_token');
            $nfc_key = 'create_nfc';
            $userId = getAuthUserCode();
            $with = [
                'branch:id,name,payment_qr_codes,branch_location_latitude,branch_location_longitude',
                'company:id,name,weekend',
                'post:id,post_name',
                'department:id,dept_name',
                'role:id,name',
                'officeTime',
                'employeeTodayAttendance:user_id,check_in_at,check_out_at,attendance_date,night_checkin,night_checkout',
                'employeeWeeklyAttendance:user_id,check_in_at,check_out_at,attendance_date,night_checkin,night_checkout'
            ];
            $dashboard = [];
            $select = ['users.*', 'branch_id', 'company_id', 'department_id', 'post_id', 'role_id'];
            $date = AppHelper::yearDetailToFilterData();

            $userDetail = $this->userRepo->findUserDetailById($userId, $select, $with);

            if(isset($fcmToken) && !empty($fcmToken)){
                $this->userRepo->updateUserFcmToken($userDetail,$fcmToken);
            }

            $teamMembers = $this->userRepo->getAllActiveEmployeeOfDepartment($userDetail->department_id,['*'],['branch:id,name', 'post:id,post_name', 'department:id,dept_name']);

            $holiday = $this->holidayService->getCurrentActiveHoliday();

            $overview = $this->userRepo->getEmployeeOverviewDetail($userId, $date) ?? (object) [
                'total_present_day' => 0,
                'total_leave_taken' => 0,
                'total_holidays' => 0,
                'total_paid_leaves' => 0,
                'total_pending_leaves' => 0,
                'total_projects' => 0,
                'total_pending_tasks' => 0,
                'total_awards' => 0,
                'upcoming_events' => 0,
                'upcoming_training' => 0,
            ];

            $trainingOverView = $this->trainingService->getSummary($userId);
            $overview->upcoming_training = $trainingOverView->upcoming_training ?? 0;
            $shiftDates = $this->getAllDatesForShiftNotification($userDetail);
            $features = $this->featureRepository->getAllFeatures();
            $isAttendanceMapFeatured = $features->where('key', 'attendance-map')->where('status', 1)->first() !== null;
            $features = app(\App\Services\Authorization\MobilePermissions::class)->features($features);
            $homeCards = $this->getHomeCards($features);
            $features = $this->appendHomeCardFeatureAliases($features);


            $isAwardFeatured = $features->where('key', 'award')->where('status', 1)->first() !== null;
            $isTrainingFeatured = $features->where('key', 'training')->where('status', 1)->first() !== null;
            $isEventFeatured = $features->where('key', 'event')->where('status', 1)->first() !== null;


            $recentAward = $isAwardFeatured ? $this->awardService->getRecentEmployeeAward(['*'],['employee:id,name,avatar', 'type:id,title']) : null;
            $recentEvent = $isEventFeatured ? $this->eventService->getRecentEvents() : null;
            $withTraining = ['trainingType:id,title','employeeTraining.employee:id,name','branch:id,name','trainingDepartment.department:id,dept_name','trainingDepartment.department:id,dept_name'];
            $recentTraining = $isTrainingFeatured ? $this->trainingService->getRecentEmployeeTraining(['*'],$withTraining,$userId) : null;

            $themeSetting = $this->themeSettingService->getAllThemes();

            $dashboard['user'] = new UserReportResource($userDetail);
            $dashboard['employee_today_attendance'] = new EmployeeTodayAttendance($userDetail);
            $dashboard['monthly_attendance_summary'] = app(\App\Services\Attendance\EmployeeMonthlyAttendanceSummary::class)->forEmployee($userDetail);
            $dashboard['top_bonus_employees'] = app(\App\Services\Attendance\DepartmentMonthlyBonusLeaderboard::class)
                ->forEmployeeDepartment($userDetail);
            $dashboard['overview'] = new OverviewResource($overview);
            $dashboard['office_time'] = new OfficeTimeResource($userDetail);
            $dashboard['company'] = new CompanyWeekendResource($userDetail);
            $dashboard['employee_weekly_report'] = new EmployeeWeeklyReport($userDetail);

            $dashboard['date_in_ad'] = !AppHelper::ifDateInBsEnabled();
            $dashboard['attendance_note'] = AppHelper::ifAttendanceNoteEnabled();
            $dashboard['attendance_selfie'] = AppHelper::ifAttendanceSelfieEnabled();
            $dashboard['attendance_map'] = $isAttendanceMapFeatured;
            $dashboard['attendance_map_url'] = AppHelper::getAttendanceMapUrl();
            $dashboard['attendance_location_radius_enabled'] = AppHelper::isAttendanceLocationRadiusEnabled();
            $dashboard['attendance_method'] = array_values(array_diff(AppHelper::attendanceMethod(),['biometric']));
            $dashboard['employee_location'] = AppHelper::isEmployeeLocationRequired();
            $activeBranchRoute = app(\App\Services\Attendance\AttendanceService::class)->getActiveBranchRouteForEmployee($userDetail->id);
            $workspaceLocation = [
                'latitude' => $userDetail->branch?->branch_location_latitude,
                'longitude' => $userDetail->branch?->branch_location_longitude,
                'radius_in_meters' => AppHelper::getAttendanceLocationRadius(),
                'radius_enabled' => AppHelper::isAttendanceLocationRadiusEnabled(),
                'branch_id' => $userDetail->branch_id,
                'branch_name' => $userDetail->branch?->name,
                'is_branch_route' => false,
            ];

            if ($activeBranchRoute && !empty($activeBranchRoute['target_branches'])) {
                $targetWithCoords = null;
                foreach ($activeBranchRoute['target_branches'] as $tb) {
                    if (isset($tb['latitude'], $tb['longitude']) && $tb['latitude'] !== null && $tb['longitude'] !== null) {
                        $targetWithCoords = $tb;
                        break;
                    }
                }

                if ($targetWithCoords) {
                    $workspaceLocation['latitude'] = $targetWithCoords['latitude'];
                    $workspaceLocation['longitude'] = $targetWithCoords['longitude'];
                    $workspaceLocation['is_branch_route'] = true;
                    $workspaceLocation['target_branch_id'] = $targetWithCoords['id'] ?? null;
                    $workspaceLocation['target_branch_name'] = $targetWithCoords['name'] ?? null;
                    $workspaceLocation['home_branch'] = [
                        'latitude' => $userDetail->branch?->branch_location_latitude,
                        'longitude' => $userDetail->branch?->branch_location_longitude,
                        'branch_id' => $userDetail->branch_id,
                        'name' => $userDetail->branch?->name,
                    ];
                }
                $dashboard['active_branch_route'] = $activeBranchRoute;
            }

            $dashboard['workspace_location'] = $workspaceLocation;
            $dashboard['shift_dates'] = $shiftDates;
            $dashboard['features'] = new FeatureCollection($features);
            $dashboard['home_cards'] = $homeCards;
            $dashboard['teamMembers'] = new TeamSheetCollection($teamMembers);
            $dashboard['add_nfc'] = AppHelper::checkRoleIdWithGivenPermission($userDetail->role_id, $nfc_key);
            $dashboard['theme'] = new ThemeSettingResource($themeSetting);
            $currentAppVersion = $request->header('X-App-Version')
                ?? $request->header('App-Version')
                ?? $request->get('app_version')
                ?? $userDetail->latestDeviceLocation?->app_version;

            $dashboard['app_version'] = AppHelper::getAppVersionCheckData($currentAppVersion);

            try {
                if ($userDetail instanceof \App\Models\User) {
                    $contractSnapshot = app(\App\Services\ContractRenewalService::class)->resolveEmployeeContractSnapshot($userDetail);
                    $activeApt = $contractSnapshot['active_appointment'];
                    $hasContractAlert = $contractSnapshot['is_expiring'] || $activeApt !== null;

                    $dashboard['contract_renewal_alert'] = [
                        'has_alert' => $hasContractAlert,
                        'contract_no' => $contractSnapshot['contract_no'],
                        'contract_type' => $contractSnapshot['contract_type'],
                        'contract_type_label' => $contractSnapshot['contract_type_label'],
                        'contract_end_date' => $contractSnapshot['effective_end_date']?->format('Y-m-d'),
                        'days_remaining' => $contractSnapshot['days_remaining'],
                        'is_expiring' => $contractSnapshot['is_expiring'],
                        'is_urgent' => $contractSnapshot['is_urgent'],
                        'is_expired' => $contractSnapshot['is_expired'],
                        'appointment' => $activeApt ? [
                            'id' => $activeApt->id,
                            'status' => $activeApt->status,
                            'status_label' => $activeApt->statusLabel(),
                            'meeting_at' => $activeApt->meeting_at?->toIso8601String(),
                            'meeting_at_formatted' => $activeApt->meeting_at?->format('d/m/Y H:i'),
                            'previous_meeting_at_formatted' => $activeApt->previous_meeting_at?->format('d/m/Y H:i'),
                            'meeting_location' => $activeApt->meeting_location,
                            'reschedule_reason' => $activeApt->reschedule_reason,
                            'reschedule_count' => $activeApt->reschedule_count,
                            'employee_ack_at' => $activeApt->employee_ack_at?->toIso8601String(),
                        ] : null,
                    ];
                }
            } catch (\Throwable $e) {
                $dashboard['contract_renewal_alert'] = null;
            }

            if (isset($holiday)) {
                $dashboard['recent_holiday'] = new HolidayResource($holiday);
            } else {
                $dashboard['recent_holiday'] = null;
            }
            if (isset($recentAward)) {
                $date = Carbon::createFromFormat('Y-m-d', $recentAward->awarded_date);
                $daysAdd = AppHelper::getAwardDisplayLimit();
                $endDate = $date->copy()->addDays($daysAdd);

                if (strtotime(date('Y-m-d')) >= strtotime($date->format('Y-m-d')) &&
                    strtotime(date('Y-m-d')) <= strtotime($endDate->format('Y-m-d'))) {
                    $dashboard['recent_award'] = new RecentAwardResource($recentAward);
                } else {
                    $dashboard['recent_award'] = null;
                }
            } else {
                $dashboard['recent_award'] = null;
            }
            if (isset($recentTraining)) {

                $dashboard['recent_training'] =  new TrainingResource($recentTraining);

            } else {
                $dashboard['recent_training'] = null;
            }
            if (isset($recentEvent)) {

                $dashboard['recent_event'] =  new EventResource($recentEvent);

            } else {
                $dashboard['recent_event'] = null;
            }

            $recentNotice = $this->noticeService->getRecentNoticeForEmployee($userId);
            if ($recentNotice) {
                $dashboard['recent_notice'] = new NoticeResource($recentNotice);
                $dashboard['notice_alert'] = [
                    'has_alert' => true,
                    'show_alert' => true,
                    'notice_id' => $recentNotice->id,
                    'id' => $recentNotice->id,
                    'alert_title' => ucfirst($recentNotice->title),
                    'alert_message' => removeHtmlTags($recentNotice->description),
                    'alert_message_html' => $recentNotice->description,
                    'notice_title' => ucfirst($recentNotice->title),
                    'description' => removeHtmlTags($recentNotice->description),
                    'description_html' => $recentNotice->description,
                    'publish_date' => $recentNotice->notice_publish_date,
                    'type' => 'notice',
                ];
            } else {
                $dashboard['recent_notice'] = null;
                $dashboard['notice_alert'] = null;
            }

            return AppHelper::sendSuccessResponse(__('index.data_found'), $dashboard);
        } catch (Exception $exception) {
            Log::error('Dashboard API failed', [
                'user_id' => getAuthUserCode(),
                'message' => $exception->getMessage(),
                'exception' => $exception,
            ]);
            return AppHelper::sendErrorResponse($exception->getMessage(), 400);
        }
    }

    public function mobileFeatures(): JsonResponse
    {
        $features = app(\App\Services\Authorization\MobilePermissions::class)
            ->features($this->featureRepository->getAllFeatures());

        return response()->json(['data' => FeatureResource::collection(
            $this->appendHomeCardFeatureAliases($features)
        )->resolve()])->header('Cache-Control', 'private, no-store');
    }

    public function mobileLayout(Request $request): JsonResponse
    {
        $user = $request->user();
        $roleId = (int) ($user?->role_id ?? 0);
        $layoutService = app(\App\Services\Authorization\MobileRoleLayout::class);
        $configured = $layoutService->isConfigured($roleId);
        $layout = $configured ? $layoutService->forRole($roleId) : [];
        $features = app(\App\Services\Authorization\MobilePermissions::class)
            ->features($this->featureRepository->getAllFeatures())
            ->keyBy('key');
        $allowedMenus = array_keys(config('mobile_permissions.menus', []));

        $visibleLayout = collect($layout)
                ->filter(fn ($placement, $menu) => in_array($menu, $allowedMenus, true)
                    && (string) ($features->get($menu)->status ?? '0') === '1');
        $data = $visibleLayout->map(fn ($placement) => $placement['zones'])->all();
        $positions = $visibleLayout->map(fn ($placement) => $placement['positions'] ?? [])->all();
        $initialTab = $layoutService->initialTab($roleId);

        return response()->json([
            'configured' => $configured,
            'data' => (object) $data,
            'positions' => (object) $positions,
            'initial_tab' => $initialTab,
        ])->header('Cache-Control', 'private, no-store');
    }

    private function getAllDatesForShiftNotification($userDetail)
    {
        try{
            $dates = [];
            $numberOfDays = AppHelper::getDaysToFindDatesForShiftNotification();
            $holidaysDetail = $this->holidayService->getAllActiveHolidaysFromNowToGivenNumberOfDays($numberOfDays);
            $weekendWeekDays = $userDetail->company->weekend;
            $nowDate = Carbon::now();
            $endDate = Carbon::now()->addDay($numberOfDays);

            while ($nowDate <= $endDate) {
                $isHoliday = in_array($nowDate->format('Y-m-d'), $holidaysDetail);
                $isWeekend = in_array($nowDate->dayOfWeek, $weekendWeekDays);
                if( !$isHoliday && !$isWeekend){
                  $dates[] = $nowDate->format('Y-m-d');
                }
                $nowDate->addDay();
            }
           return $dates;
        }catch(Exception $exception){
            throw $exception;
        }
    }

    private function getHomeCards(Collection $features): array
    {
        $featuresByKey = $features->keyBy('key');

        return collect($this->homeCardDefinitions())
            ->map(function (array $card) use ($featuresByKey) {
                $feature = $featuresByKey->get($card['feature_key']);

                return [
                    'name' => $card['name'],
                    'key' => $card['key'],
                    'feature_key' => $card['feature_key'],
                    'status' => (string) ((int) ($feature->status ?? 0)),
                    'aliases' => $card['aliases'],
                ];
            })
            ->values()
            ->all();
    }

    private function appendHomeCardFeatureAliases(Collection $features): Collection
    {
        $featuresByKey = $features->keyBy('key');

        foreach ($this->homeCardDefinitions() as $card) {
            $feature = $featuresByKey->get($card['feature_key']);

            if (!$feature) {
                continue;
            }

            foreach ($card['aliases'] as $alias) {
                if ($featuresByKey->has($alias)) {
                    continue;
                }

                $aliasFeature = (object) [
                    'name' => $feature->name,
                    'key' => $alias,
                    'status' => (string) ((int) $feature->status),
                ];

                $features->push($aliasFeature);
                $featuresByKey->put($alias, $aliasFeature);
            }
        }

        return $features;
    }

    private function homeCardDefinitions(): array
    {
        return [
            [
                'name' => 'Attendance',
                'key' => 'attendance',
                'feature_key' => 'attendance',
                'aliases' => ['employee-attendance'],
            ],
            [
                'name' => 'Leave Request',
                'key' => 'leave-request',
                'feature_key' => 'leave-request',
                'aliases' => ['leave', 'leave-requests'],
            ],
            [
                'name' => 'Time Leave',
                'key' => 'time-leave',
                'feature_key' => 'time-leave',
                'aliases' => ['time_leave', 'time-leave-request', 'time-leave-requests'],
            ],
            [
                'name' => 'Holiday',
                'key' => 'holiday',
                'feature_key' => 'holiday',
                'aliases' => ['holidays'],
            ],
            [
                'name' => 'Notice',
                'key' => 'notice',
                'feature_key' => 'notice',
                'aliases' => ['notices'],
            ],
            [
                'name' => 'Sell Staff Report',
                'key' => 'sell-staff-report',
                'feature_key' => 'sell-staff-report',
                'aliases' => ['sell-out-report', 'sell-staff', 'service-sell'],
            ],
            [
                'name' => 'NFC & QR',
                'key' => 'nfc-qr',
                'feature_key' => 'nfc-qr',
                'aliases' => ['nfc', 'qr'],
            ],
            [
                'name' => 'Project Management',
                'key' => 'project-management',
                'feature_key' => 'project-management',
                'aliases' => ['project', 'projects'],
            ],
            [
                'name' => 'Meeting',
                'key' => 'meeting',
                'feature_key' => 'meeting',
                'aliases' => ['team-meeting', 'team-meetings'],
            ],
            [
                'name' => 'TADA',
                'key' => 'tada',
                'feature_key' => 'tada',
                'aliases' => [],
            ],
            [
                'name' => 'Payroll Management',
                'key' => 'payroll-management',
                'feature_key' => 'payroll-management',
                'aliases' => ['payroll', 'payslip', 'salary'],
            ],
            [
                'name' => 'Advance Salary',
                'key' => 'advance-salary',
                'feature_key' => 'advance-salary',
                'aliases' => ['advance_salary'],
            ],
            [
                'name' => 'Support',
                'key' => 'support',
                'feature_key' => 'support',
                'aliases' => ['ticket', 'tickets'],
            ],
            [
                'name' => 'Training',
                'key' => 'training',
                'feature_key' => 'training',
                'aliases' => ['trainings'],
            ],
            [
                'name' => 'Award',
                'key' => 'award',
                'feature_key' => 'award',
                'aliases' => ['awards'],
            ],
            [
                'name' => 'Event',
                'key' => 'event',
                'feature_key' => 'event',
                'aliases' => ['events'],
            ],
            [
                'name' => 'Complaint',
                'key' => 'complaint',
                'feature_key' => 'complaint',
                'aliases' => ['complaints'],
            ],
            [
                'name' => 'Warning',
                'key' => 'warning',
                'feature_key' => 'warning',
                'aliases' => ['warnings'],
            ],
            [
                'name' => 'Resignation',
                'key' => 'resignation',
                'feature_key' => 'resignation',
                'aliases' => ['resignations'],
            ],
            [
                'name' => 'Assets',
                'key' => 'assets',
                'feature_key' => 'assets',
                'aliases' => ['asset'],
            ],
            [
                'name' => 'Store Phones & SIMs',
                'key' => 'store-phone-numbers',
                'feature_key' => 'store-phone-numbers',
                'aliases' => ['store-phone', 'store-phones', 'sim-cards', 'store-sims'],
            ],
            [
                'name' => 'Company Documents',
                'key' => 'company-documents',
                'feature_key' => 'company-documents',
                'aliases' => ['documents', 'company-doc', 'enterprise-documents'],
            ],
            [
                'name' => 'Payday Queue',
                'key' => 'payroll-queue',
                'feature_key' => 'payroll-queue',
                'aliases' => ['payday-queue', 'queue'],
            ],
            [
                'name' => 'Social Media Marketing',
                'key' => 'social-media-marketing',
                'feature_key' => 'social-media-marketing',
                'aliases' => ['social', 'social-media', 'social-marketing', 'social-media-reward', 'social-reward', 'social-rewards'],
            ],
        ];
    }


    public function appVersion(Request $request): JsonResponse
    {
        $currentAppVersion = $request->header('X-App-Version')
            ?? $request->header('App-Version')
            ?? $request->get('app_version');

        $data = AppHelper::getAppVersionCheckData($currentAppVersion);
        $data['server_fallback_url'] = \App\Helpers\MobileServerConfiguration::fallbackUrl();

        return AppHelper::sendSuccessResponse(__('index.data_found'), $data);
    }
}
