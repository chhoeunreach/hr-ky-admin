<?php

namespace App\Http\Controllers\Web;

use App\Helpers\AppHelper;
use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\EmployeePresenceState;
use App\Models\User;
use App\Repositories\CompanyRepository;
use App\Services\Attendance\PresenceService;
use App\Traits\CustomAuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LiveMapController extends Controller
{
    use CustomAuthorizesRequests;

    private string $view = 'admin.employees.';

    public function __construct(protected CompanyRepository $companyRepo, protected PresenceService $presence)
    {
    }

    public function index(Request $request)
    {
        $this->authorize('list_employee');

        $filterData = [
            'branch_id' => $request->branch_id ?? null,
            'department_id' => $request->department_id ?? null,
            'employee_id' => $request->employee_id ?? null,
            'date' => $request->date ?? (AppHelper::ifDateInBsEnabled() ? AppHelper::getCurrentDateInBS() : date('Y-m-d')),
        ];

        if (!auth('admin')->check() && auth()->check() && !AppHelper::canAccessAllBranches()) {
            $filterData['branch_id'] = AppHelper::employeeBranchFilter($request->input('branch_id'));
        }

        $companyDetail = $this->companyRepo->getCompanyDetail(['id', 'name'], ['branches:id,name']);
        $presenceBranchIds = auth('admin')->check()
            ? ($companyDetail?->branches?->pluck('id')->map(fn ($id) => (int) $id)->values() ?? collect())
            : AppHelper::accessibleBranchIds();
        $bsEnabled = AppHelper::ifDateInBsEnabled();

        return view($this->view . 'live-map', compact('companyDetail', 'filterData', 'bsEnabled', 'presenceBranchIds'));
    }

    public function locations(Request $request): JsonResponse
    {
        $this->authorize('list_employee');

        $filterData = [
            'branch_id' => $request->branch_id ?? null,
            'department_id' => $request->department_id ?? null,
            'employee_id' => $request->employee_id ?? null,
            'date' => $request->date ?? (AppHelper::ifDateInBsEnabled() ? AppHelper::getCurrentDateInBS() : date('Y-m-d')),
        ];

        if (!auth('admin')->check() && auth()->check() && !AppHelper::canAccessAllBranches()) {
            $filterData['branch_id'] = AppHelper::employeeBranchFilter($request->input('branch_id'));
        }

        if (AppHelper::ifDateInBsEnabled()) {
            $filterData['date'] = AppHelper::dateInYmdFormatNepToEng($filterData['date']);
        }

        $locations = Attendance::with([
                'employee:id,name,email,phone,avatar,branch_id,department_id',
                'employee.branch:id,name',
                'employee.department:id,dept_name',
            ])
            ->whereDate('attendance_date', $filterData['date'])
            ->when(!empty($filterData['branch_id']), function ($query) use ($filterData) {
                $query->whereHas('employee', function ($employeeQuery) use ($filterData) {
                    $employeeQuery->where('branch_id', $filterData['branch_id']);
                });
            })
            ->when(!empty($filterData['department_id']), function ($query) use ($filterData) {
                $query->whereHas('employee', function ($employeeQuery) use ($filterData) {
                    $employeeQuery->where('department_id', $filterData['department_id']);
                });
            })
            ->when(!empty($filterData['employee_id']), function ($query) use ($filterData) {
                $query->where('user_id', $filterData['employee_id']);
            })
            ->orderByDesc('attendance_date')
            ->orderByDesc('check_in_at')
            ->get();

        $presenceStates = EmployeePresenceState::whereIn('attendance_id', $locations->pluck('id'))
            ->whereNotNull('last_ping_at')->get()->keyBy('attendance_id');
        $signalLostMinutes = $this->presence->settings()['signal_lost_minutes'];

        $locations = $locations
            ->map(fn (Attendance $attendance) => $this->formatLocation(
                $attendance,
                $presenceStates->get($attendance->id),
                $signalLostMinutes,
            ))
            ->values();

        return response()->json([
            'success' => true,
            'updated_at' => now()->toIso8601String(),
            'total' => $locations->count(),
            'locations' => $locations,
            'broadcast' => [
                'driver' => config('broadcasting.default'),
                'key' => config('broadcasting.connections.pusher.key'),
                'cluster' => env('PUSHER_APP_CLUSTER', 'mt1'),
                'host' => config('broadcasting.connections.pusher.options.host'),
                'port' => config('broadcasting.connections.pusher.options.port'),
                'scheme' => config('broadcasting.connections.pusher.options.scheme'),
            ],
        ]);
    }

    private function formatLocation(Attendance $attendance, ?EmployeePresenceState $presence = null, int $signalLostMinutes = 30): array
    {
        $user = $attendance->employee;
        $attendanceDateTime = $attendance->attendance_date . ' ' . ($attendance->check_in_at ?? '00:00:00');

        $presenceIsFresh = empty($attendance->check_out_at)
            && ($presence?->last_ping_at?->gte(now()->subMinutes($signalLostMinutes)) ?? false);
        $hasPresenceCoordinates = $presenceIsFresh && $presence->last_latitude !== null && $presence->last_longitude !== null;
        $hasCheckInCoordinates = $attendance->check_in_latitude !== null && $attendance->check_in_longitude !== null;
        $hasLocation = $hasPresenceCoordinates || $hasCheckInCoordinates;
        $latitude = $hasPresenceCoordinates ? $presence->last_latitude : $attendance->check_in_latitude;
        $longitude = $hasPresenceCoordinates ? $presence->last_longitude : $attendance->check_in_longitude;
        $appOnline = (bool) (
            $user?->online_status == User::ONLINE ||
            (!empty($user?->uuid) && (int) $user?->logout_status === (int) User::LOGOUT_STATUS['approve'])
        );

        return [
            'attendance_id' => $attendance->id,
            'user_id' => $user->id,
            'employee_id' => $user->id,
            'name' => ucfirst($user?->name ?? 'User'),
            'email' => $user?->email,
            'phone' => $user?->phone,
            'avatar' => $user?->avatar
                ? asset(User::AVATAR_UPLOAD_PATH . $user->avatar)
                : asset('assets/images/img.png'),
            'branch' => $user?->branch?->name,
            'department' => $user?->department?->dept_name,
            'is_online' => $presenceIsFresh || $appOnline,
            'status_label' => $presenceIsFresh
                ? ($presence->status === 'outside' ? 'Outside work zone' : 'Tracking')
                : ($appOnline ? 'Online' : 'Offline'),
            'attendance_date' => $attendance->attendance_date,
            'check_in_at' => $attendance->check_in_at,
            'check_in_datetime' => $attendanceDateTime,
            'latitude' => $hasLocation ? (float) $latitude : null,
            'longitude' => $hasLocation ? (float) $longitude : null,
            'accuracy' => null,
            'presence_status' => $presenceIsFresh ? $presence->status : null,
            'distance_m' => $presenceIsFresh ? $presence->last_distance_m : null,
            'allowed_radius_m' => $presenceIsFresh ? $presence->allowed_radius_m : null,
            'battery_level' => null,
            'device_name' => null,
            'last_seen_at' => ($presenceIsFresh ? $presence->last_ping_at : $attendance->updated_at)?->toIso8601String(),
            'last_seen_human' => $presenceIsFresh ? $presence->last_ping_at->diffForHumans() : ($attendance->check_in_at ? date('h:i A', strtotime($attendance->check_in_at)) : '-'),
            'last_updated_at' => ($presenceIsFresh ? $presence->last_ping_at : $attendance->updated_at)?->toIso8601String(),
            'last_updated_human' => ($presenceIsFresh ? $presence->last_ping_at : $attendance->updated_at)?->diffForHumans() ?? '-',
            'has_location' => $hasLocation,
            'map_url' => $hasLocation ? 'https://www.google.com/maps?q=' . $latitude . ',' . $longitude : null,
        ];
    }
}
