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
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LiveMapController extends Controller
{
    private const ONLINE_TIMEOUT_SECONDS = 180;

    use CustomAuthorizesRequests;

    public function __construct(protected CompanyRepository $companyRepo, protected PresenceService $presence)
    {
    }

    public function index(Request $request)
    {
        $this->authorize('view_employee_presence');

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
            ? ($companyDetail?->branches?->pluck('id')->map(fn ($id) => (int) $id)->values()->all() ?? [])
            : AppHelper::accessibleBranchIds();

        return view('admin.employees.live-map', compact('companyDetail', 'filterData', 'bsEnabled', 'todayDate', 'presenceBranchIds'));
    }

    public function locations(Request $request): JsonResponse
    {
        $this->authorize('view_employee_presence');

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
            ->when($isToday, fn ($query) => $query->whereNotNull('check_in_at'))
            ->where(function ($query) use ($date, $isToday, $now) {
                $query->whereDate('attendance_date', $date);
                if ($isToday) {
                    $query->orWhereDate('attendance_date', $now->copy()->subDay()->toDateString());
                }
            })
            ->orderByDesc('attendance_date')->orderByDesc('check_in_at')->orderByDesc('id')->get();

        if ($isToday) {
            $settings = $this->presence->settings();
            $freshSince = $now->copy()->subMinutes($settings['signal_lost_minutes']);
            $presenceOnlineSince = $now->copy()->subSeconds(max(
                self::ONLINE_TIMEOUT_SECONDS,
                $settings['heartbeat_seconds'] + 60,
            ));
            $onlineUserIds = DB::table('oauth_access_tokens')
                ->whereIn('user_id', (clone $employees)->select('users.id'))
                ->where('revoked', false)
                ->where('last_activity_at', '>=', $now->copy()->subSeconds(self::ONLINE_TIMEOUT_SECONDS))
                ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', $now))
                ->pluck('user_id')->map(fn ($id) => (int) $id)->flip();
            $states = $settings['enabled']
                ? EmployeePresenceState::whereIn('attendance_id', $attendances->pluck('id'))
                    ->get()->keyBy('attendance_id')
                : collect();
            $latestAttendance = $attendances->unique('user_id')->keyBy('user_id');
            $locations = $employees->with(['branch:id,name,branch_location_latitude,branch_location_longitude', 'department:id,dept_name'])->orderBy('name')->get()
                ->map(function (User $employee) use ($latestAttendance, $states, $onlineUserIds, $now, $settings, $freshSince, $presenceOnlineSince) {
                    $employeeId = (int) $employee->getKey();
                    $attendance = $latestAttendance->get($employeeId);
                    $state = $states->get($attendance?->id);
                    $hasRecentPresenceSignal = $state?->last_ping_at
                        && $state->last_ping_at->gte($presenceOnlineSince);
                    return $this->liveLocation(
                        $employee,
                        $attendance,
                        $state,
                        $now,
                        $freshSince,
                        $settings['enabled'],
                        $onlineUserIds->has($employeeId) || $hasRecentPresenceSignal,
                    );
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
                'cluster' => config('app.pusher_app_cluster', 'mt1'),
                'host' => config('broadcasting.connections.pusher.options.host'),
                'port' => config('broadcasting.connections.pusher.options.port'),
                'scheme' => config('broadcasting.connections.pusher.options.scheme'),
            ],
        ]);
    }

    private function liveLocation(
        User $user,
        ?Attendance $attendance,
        ?EmployeePresenceState $state,
        Carbon $now,
        Carbon $freshSince,
        bool $enabled,
        bool $appOnline,
    ): array
    {
        $fromYesterday = $attendance && substr((string) $attendance->attendance_date, 0, 10) !== $now->toDateString();
        [$pause, $allowedUntil, $scheduledEnd] = $attendance && (!$attendance->check_out_at || $fromYesterday)
            ? $this->presence->workingWindow($user, $attendance, $now)
            : [null, null, null];
        if ($fromYesterday) {
            $continuesToday = $attendance->check_out_at
                ? ($attendance->night_checkout
                    ? substr((string) $attendance->night_checkout, 0, 10) === $now->toDateString()
                    : $scheduledEnd?->isSameDay($now) && $attendance->check_out_at < $attendance->check_in_at)
                : $scheduledEnd?->isSameDay($now);
            if (!$continuesToday) {
                $attendance = null;
            }
        }

        $status = match (true) {
            !$attendance => 'not_checked_in',
            (bool) $attendance->check_out_at, $scheduledEnd?->lte($now) === true => 'work_finished',
            !$allowedUntil => $pause !== 'outside_working_hours' ? $pause : ($scheduledEnd ? 'shift_not_started' : 'shift_missing'),
            !$enabled => 'tracking_disabled',
            (int) $user->workspace_type !== User::OFFICE || $user->branch?->branch_location_latitude === null
                || $user->branch?->branch_location_longitude === null => 'zone_unavailable',
            !$state || !$state->last_ping_at => 'waiting_for_gps',
            $state->last_ping_at->lte($freshSince) => 'signal_lost',
            default => 'tracking',
        };

        return $this->formatLocation(
            $user,
            $attendance,
            $enabled && $attendance ? $state : null,
            $status,
            $appOnline,
        );
    }

    private function formatLocation(
        User $user,
        ?Attendance $attendance,
        ?EmployeePresenceState $presence = null,
        ?string $workStatus = null,
        bool $appOnline = false,
    ): array
    {
        $hasPresenceCoordinates = $presence
            && $presence->last_latitude !== null
            && $presence->last_longitude !== null;
        $latitude = $hasPresenceCoordinates ? $presence->last_latitude : $attendance?->check_in_latitude;
        $longitude = $hasPresenceCoordinates ? $presence->last_longitude : $attendance?->check_in_longitude;
        $hasLocation = $latitude !== null && $longitude !== null;
        $isOnline = $appOnline;
        // A stale ping keeps its last known position on the map, but its zone is
        // not reported as current: HR would read "outside" as happening now.
        $zone = $hasPresenceCoordinates && $workStatus === 'tracking' ? $presence->zoneStatus() : null;
        $updatedAt = $hasPresenceCoordinates
            ? ($presence->last_location_captured_at ?? $presence->last_ping_at)
            : $attendance?->updated_at;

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
            'work_status' => $workStatus,
            'status_label' => $zone === 'outside' ? 'Outside work zone' : ($isOnline ? 'Online' : 'Offline'),
            'attendance_date' => $attendance?->attendance_date,
            'check_in_at' => $attendance?->check_in_at,
            'check_in_datetime' => $attendance ? $attendance->attendance_date . ' ' . ($attendance->check_in_at ?? '00:00:00') : null,
            'latitude' => $hasLocation ? (float) $latitude : null,
            'longitude' => $hasLocation ? (float) $longitude : null,
            'accuracy' => $hasPresenceCoordinates ? $presence->last_accuracy_m : null,
            'presence_status' => $zone,
            // Where latitude/longitude come from: the last GPS ping or the check-in.
            'location_source' => $hasPresenceCoordinates ? 'gps' : 'check_in',
            'distance_m' => $zone ? $presence->last_distance_m : null,
            'allowed_radius_m' => $zone ? $presence->allowed_radius_m : null,
            'battery_level' => null,
            'device_name' => null,
            'last_seen_at' => $updatedAt?->toIso8601String(),
            'last_seen_human' => $updatedAt?->diffForHumans()
                ?? ($attendance?->check_in_at ? date('h:i A', strtotime($attendance->check_in_at)) : null),
            'last_updated_at' => $updatedAt?->toIso8601String(),
            'last_updated_human' => $updatedAt?->diffForHumans(),
            'has_location' => $hasLocation,
            'map_url' => $hasLocation ? 'https://www.google.com/maps?q=' . $latitude . ',' . $longitude : null,
        ];
    }
}
