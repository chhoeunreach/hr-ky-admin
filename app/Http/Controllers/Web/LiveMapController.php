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

    public function __construct(protected CompanyRepository $companyRepo, protected PresenceService $presence)
    {
    }

    public function index(Request $request)
    {
        $this->authorize('list_employee');

        $bsEnabled = AppHelper::ifDateInBsEnabled();
        $todayDate = $bsEnabled ? AppHelper::getCurrentDateInBS() : now()->toDateString();
        $filterData = [
            'branch_id' => $request->input('branch_id'),
            'department_id' => $request->input('department_id'),
            'employee_id' => $request->input('employee_id'),
            'date' => $request->input('date') ?: $todayDate,
        ];
        $companyDetail = $this->companyRepo->getCompanyDetail(['id', 'name'], ['branches:id,name']);
        $presenceBranchIds = AppHelper::canAccessAllBranches()
            ? ($companyDetail?->branches?->pluck('id')->map(fn ($id) => (int) $id)->values() ?? collect())
            : AppHelper::accessibleBranchIds();

        return view('admin.employees.live-map', compact('companyDetail', 'filterData', 'bsEnabled', 'todayDate', 'presenceBranchIds'));
    }

    public function locations(Request $request): JsonResponse
    {
        $this->authorize('list_employee');

        $bsEnabled = AppHelper::ifDateInBsEnabled();
        $filters = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'employee_id' => ['nullable', 'integer'],
            'date' => ['nullable', $bsEnabled ? 'regex:/^\d{4}-\d{2}-\d{2}$/' : 'date_format:Y-m-d'],
        ]);
        $now = now();
        $date = $filters['date'] ?? null;
        if ($date !== null && $bsEnabled) {
            $date = AppHelper::dateInYmdFormatNepToEng($date);
        }
        $date ??= $now->toDateString();
        $isToday = $date === $now->toDateString();
        $branches = AppHelper::branchIdsForFilter($filters['branch_id'] ?? null);

        $employees = User::query()
            ->when($branches !== null, fn ($query) => $query->whereIn('branch_id', $branches))
            ->when(isset($filters['department_id']), fn ($query) => $query->where('department_id', $filters['department_id']))
            ->when(isset($filters['employee_id']), fn ($query) => $query->whereKey($filters['employee_id']));
        if ($isToday) {
            $employees->where('is_active', 1)->where('status', 'verified');
        }

        $attendances = Attendance::whereIn('user_id', (clone $employees)->select('users.id'))
            ->where(function ($query) use ($date, $isToday, $now) {
                $query->whereDate('attendance_date', $date);
                if ($isToday) {
                    $query->orWhere(function ($overnight) use ($now) {
                        $overnight->whereDate('attendance_date', $now->copy()->subDay()->toDateString())
                            ->whereNotNull('check_in_at')->whereNull('check_out_at');
                    });
                }
            })
            ->orderByDesc('attendance_date')->orderByDesc('check_in_at')->orderByDesc('id')->get();

        if ($isToday) {
            $settings = $this->presence->settings();
            $freshSince = $now->copy()->subMinutes($settings['signal_lost_minutes']);
            $states = $settings['enabled']
                ? EmployeePresenceState::whereIn('attendance_id', $attendances->pluck('id'))
                    ->where('last_ping_at', '>', $freshSince)->get()->keyBy('attendance_id')
                : collect();
            $latestAttendance = $attendances->filter(function (Attendance $attendance) use ($date, $states) {
                return substr((string) $attendance->attendance_date, 0, 10) === $date || $states->has($attendance->id);
            })->unique('user_id')->keyBy('user_id');
            $locations = $employees->with(['branch:id,name', 'department:id,dept_name'])->orderBy('name')->get()
                ->map(function (User $employee) use ($latestAttendance, $states, $now) {
                    $attendance = $latestAttendance->get($employee->id);
                    $state = $states->get($attendance?->id);
                    if ($state && ((int) $employee->workspace_type !== User::OFFICE || !$this->presence->workingWindow($employee, $attendance, $now)[1])) {
                        $state = null;
                    }

                    return $this->formatLocation($employee, $attendance, $state, true);
                });
        } else {
            $staff = $employees->whereIn('id', $attendances->pluck('user_id'))
                ->with(['branch:id,name', 'department:id,dept_name'])->get()->keyBy('id');
            $locations = $attendances->filter(fn (Attendance $attendance) => $staff->has($attendance->user_id))
                ->map(fn (Attendance $attendance) => $this->formatLocation($staff->get($attendance->user_id), $attendance))
                ->values();
        }

        return response()->json([
            'success' => true,
            'updated_at' => $now->toIso8601String(),
            'is_live' => $isToday,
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

    private function formatLocation(User $user, ?Attendance $attendance, ?EmployeePresenceState $presence = null, bool $isToday = false): array
    {
        $presenceIsFresh = $presence && $attendance?->check_in_at && !$attendance->check_out_at;
        $hasPresenceCoordinates = $presenceIsFresh && $presence->last_latitude !== null && $presence->last_longitude !== null;
        $latitude = $hasPresenceCoordinates ? $presence->last_latitude : $attendance?->check_in_latitude;
        $longitude = $hasPresenceCoordinates ? $presence->last_longitude : $attendance?->check_in_longitude;
        $hasLocation = $latitude !== null && $longitude !== null;
        $isOnline = $isToday && ($presenceIsFresh || (int) $user->online_status === User::ONLINE);
        $zone = $hasPresenceCoordinates ? $presence->zoneStatus() : null;
        $updatedAt = $presenceIsFresh ? $presence->last_ping_at : $attendance?->updated_at;

        return [
            'attendance_id' => $attendance?->id,
            'user_id' => $user->id,
            'employee_id' => $user->id,
            'name' => ucfirst($user->name),
            'email' => $user->email,
            'phone' => $user->phone,
            'avatar' => $user->avatar ? asset(User::AVATAR_UPLOAD_PATH . $user->avatar) : asset('assets/images/img.png'),
            'branch' => $user->branch?->name,
            'department' => $user->department?->dept_name,
            'is_online' => $isOnline,
            'status_label' => $zone === 'outside' ? 'Outside work zone' : ($isOnline ? 'Online' : 'Offline'),
            'attendance_date' => $attendance?->attendance_date,
            'check_in_at' => $attendance?->check_in_at,
            'check_in_datetime' => $attendance ? $attendance->attendance_date . ' ' . ($attendance->check_in_at ?? '00:00:00') : null,
            'latitude' => $hasLocation ? (float) $latitude : null,
            'longitude' => $hasLocation ? (float) $longitude : null,
            'accuracy' => $hasPresenceCoordinates ? $presence->last_accuracy_m : null,
            'presence_status' => $zone,
            'distance_m' => $zone ? $presence->last_distance_m : null,
            'allowed_radius_m' => $zone ? $presence->allowed_radius_m : null,
            'battery_level' => null,
            'device_name' => null,
            'last_seen_at' => $updatedAt?->toIso8601String(),
            'last_seen_human' => $presenceIsFresh ? $updatedAt->diffForHumans() : ($attendance?->check_in_at ? date('h:i A', strtotime($attendance->check_in_at)) : null),
            'last_updated_at' => $updatedAt?->toIso8601String(),
            'last_updated_human' => $updatedAt?->diffForHumans(),
            'has_location' => $hasLocation,
            'map_url' => $hasLocation ? 'https://www.google.com/maps?q=' . $latitude . ',' . $longitude : null,
        ];
    }
}
