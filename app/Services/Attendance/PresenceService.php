<?php

namespace App\Services\Attendance;

use App\Helpers\AppHelper;
use App\Models\EmployeePresenceEvent;
use App\Models\EmployeePresenceState;
use App\Models\TelegramGroup;
use App\Models\User;
use App\Services\TelegramService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Work-hours presence: between check-in and check-out the app reports its
 * location; the server decides inside/outside the branch radius, waits a grace
 * period, and alerts the Telegram "Work-hours Presence" channel when an
 * employee is outside without an approved request, or when the phone stops
 * reporting. Nothing is tracked outside an open attendance.
 */
class PresenceService
{
    public const SETTING_SLUG = 'presence-tracking';

    public const DEFAULT_GRACE_MINUTES = 10;
    public const DEFAULT_SIGNAL_LOST_MINUTES = 15;

    /** Seconds between location reports while moving, and while still. */
    public const PING_INTERVAL_SECONDS = 60;
    public const HEARTBEAT_SECONDS = 300;

    /** Fixes less accurate than this never change inside/outside. */
    public const MAX_RELIABLE_ACCURACY_METERS = 100;
    /** GPS noise allowance added to the branch radius (capped). */
    public const MAX_ACCURACY_BUFFER_METERS = 50;

    /** A night shift opened yesterday still counts for this long. */
    public const OPEN_ATTENDANCE_MAX_HOURS = 16;

    public const EXEMPT_FIELD_STAFF = 'field_staff';
    public const EXEMPT_TIME_LEAVE = 'time_leave';
    public const EXEMPT_BRANCH_ROUTE = 'branch_route';
    public const EXEMPT_DELIVERY = 'delivery';

    public function __construct(private readonly TelegramService $telegram)
    {
    }

    /** @return array{enabled: bool, grace_minutes: int, signal_lost_minutes: int, ping_interval_seconds: int, heartbeat_seconds: int, min_distance_meters: int} */
    public function settings(): array
    {
        $row = Schema::hasTable('app_settings')
            ? DB::table('app_settings')->where('slug', self::SETTING_SLUG)->first(['status', 'value'])
            : null;
        $value = $row && $row->value ? (json_decode((string) $row->value, true) ?: []) : [];

        return [
            'enabled' => $row !== null && (int) $row->status === 1,
            'grace_minutes' => max(1, min(240, (int) ($value['grace_minutes'] ?? self::DEFAULT_GRACE_MINUTES))),
            'signal_lost_minutes' => max(5, min(240, (int) ($value['signal_lost_minutes'] ?? self::DEFAULT_SIGNAL_LOST_MINUTES))),
            'ping_interval_seconds' => max(15, min(600, (int) ($value['ping_interval_seconds'] ?? self::PING_INTERVAL_SECONDS))),
            'heartbeat_seconds' => max(30, min(1800, (int) ($value['heartbeat_seconds'] ?? self::HEARTBEAT_SECONDS))),
            'min_distance_meters' => max(5, min(500, (int) ($value['min_distance_meters'] ?? 50))),
            'respect_approved_leave' => (bool) ($value['respect_approved_leave'] ?? true),
            'respect_days_off' => (bool) ($value['respect_days_off'] ?? true),
            'working_hours_only' => (bool) ($value['working_hours_only'] ?? true),
        ];
    }

    /** What the app needs to decide whether to track this employee now. */
    public function configFor(User $user, ?Carbon $now = null): array
    {
        $now ??= now();
        $settings = $this->settings();
        $attendance = $this->openAttendance($user, $now);
        $blockedBySchedule = $attendance && $this->trackingExclusionReason($user, $attendance, $now, $settings);
        $trackable = $settings['enabled']
            && (int) $user->workspace_type !== User::FIELD
            && $this->homeBranch($user) !== null
            && ! $blockedBySchedule;

        return [
            'enabled' => $settings['enabled'] && $trackable,
            'tracking' => $settings['enabled'] && $trackable && $attendance !== null,
            'ping_interval_seconds' => $settings['ping_interval_seconds'],
            'heartbeat_seconds' => $settings['heartbeat_seconds'],
            'min_distance_meters' => $settings['min_distance_meters'],
            'allowed_radius_meters' => $this->radius($this->homeBranch($user)),
            'tracking_paused_reason' => $blockedBySchedule ?: null,
        ];
    }

    /**
     * Handles one location report. Returns whether the app should keep
     * tracking (false once checked out, disabled, or not trackable).
     */
    public function handlePing(User $user, float $latitude, float $longitude, ?float $accuracy, ?Carbon $now = null): array
    {
        $now ??= now();
        $config = $this->configFor($user, $now);
        if (! $config['tracking']) {
            $this->resetState($user);

            return ['tracking' => false];
        }

        $attendance = $this->openAttendance($user, $now);
        $branch = $this->homeBranch($user);
        $radius = $this->radius($branch);
        $distance = (int) round($this->distanceMeters($latitude, $longitude, $branch->latitude, $branch->longitude));

        $state = EmployeePresenceState::firstOrNew(['user_id' => $user->id]);
        if ((int) $state->attendance_id !== (int) $attendance->id) {
            // New shift: start clean.
            $state->fill([
                'attendance_id' => $attendance->id,
                'status' => EmployeePresenceState::STATUS_UNKNOWN,
                'outside_since' => null,
                'outside_alerted_at' => null,
                'exempt_reason' => null,
                'signal_lost_alerted_at' => null,
            ]);
        }

        if ($state->signal_lost_alerted_at !== null) {
            $this->recordEvent($user, $attendance->id, EmployeePresenceEvent::TYPE_SIGNAL_RESTORED, $now, $latitude, $longitude, $distance);
            $state->signal_lost_alerted_at = null;
        }

        $state->fill([
            'last_ping_at' => $now,
            'last_latitude' => $latitude,
            'last_longitude' => $longitude,
            'last_accuracy' => $accuracy,
            'last_distance_m' => $distance,
            'allowed_radius_m' => $radius,
        ]);

        $reliable = $accuracy === null || $accuracy <= self::MAX_RELIABLE_ACCURACY_METERS;
        if ($reliable) {
            $buffer = min(self::MAX_ACCURACY_BUFFER_METERS, (int) ceil($accuracy ?? 0));
            $inside = $distance <= $radius + $buffer;

            if ($inside) {
                $this->markInside($state, $user, $now, $latitude, $longitude, $distance);
            } elseif ($state->status !== EmployeePresenceState::STATUS_OUTSIDE) {
                $state->status = EmployeePresenceState::STATUS_OUTSIDE;
                $state->outside_since = $now;
                $state->outside_alerted_at = null;
                $state->exempt_reason = null;
            }
        }

        $state->save();
        $this->evaluateOutside($state, $user, $now);

        return ['tracking' => true, 'status' => $state->status, 'distance_meters' => $distance, 'allowed_radius_meters' => $radius];
    }

    /**
     * Periodic check (scheduler): outside past the grace period even when the
     * phone went quiet, lost signal, and closed shifts.
     */
    public function sweep(?Carbon $now = null): array
    {
        $now ??= now();
        $settings = $this->settings();
        $counts = ['outside_alerts' => 0, 'signal_lost_alerts' => 0, 'closed' => 0];
        if (! $settings['enabled'] || ! Schema::hasTable('employee_presence_states')) {
            return $counts;
        }

        $states = EmployeePresenceState::query()->whereNotNull('attendance_id')->with('user')->get();
        foreach ($states as $state) {
            $user = $state->user;
            $attendance = $user ? $this->openAttendance($user, $now) : null;
            if (! $user || ! $attendance || (int) $attendance->id !== (int) $state->attendance_id) {
                $this->resetState($user ?? new User(['id' => $state->user_id]), $state);
                $counts['closed']++;
                continue;
            }

            if ($this->trackingExclusionReason($user, $attendance, $now, $settings) !== null) {
                $this->resetState($user, $state);
                $counts['closed']++;
                continue;
            }

            if ($this->evaluateOutside($state, $user, $now)) {
                $counts['outside_alerts']++;
            }

            $quietSince = $state->last_ping_at;
            if ($quietSince !== null
                && $state->signal_lost_alerted_at === null
                && $quietSince->lte($now->copy()->subMinutes($settings['signal_lost_minutes']))) {
                $state->signal_lost_alerted_at = $now;
                $state->save();
                $event = $this->recordEvent(
                    $user,
                    $attendance->id,
                    EmployeePresenceEvent::TYPE_SIGNAL_LOST,
                    $now,
                    $state->last_latitude !== null ? (float) $state->last_latitude : null,
                    $state->last_longitude !== null ? (float) $state->last_longitude : null,
                    $state->last_distance_m,
                );
                $this->notify($event, $user, TelegramGroup::EVENT_PRESENCE_SIGNAL_LOST, $this->signalLostMessage($user, $state, $now));
                $counts['signal_lost_alerts']++;
            }
        }

        return $counts;
    }

    /** Alerts once when outside longer than the grace period. */
    private function evaluateOutside(EmployeePresenceState $state, User $user, Carbon $now): bool
    {
        if ($state->status !== EmployeePresenceState::STATUS_OUTSIDE
            || $state->outside_since === null
            || $state->outside_alerted_at !== null) {
            return false;
        }

        $grace = $this->settings()['grace_minutes'];
        if ($state->outside_since->gt($now->copy()->subMinutes($grace))) {
            return false;
        }

        $exemptReason = $this->exemptReason($user, $now);
        $state->outside_alerted_at = $now;
        $state->exempt_reason = $exemptReason;
        $state->save();

        $event = $this->recordEvent(
            $user,
            $state->attendance_id,
            EmployeePresenceEvent::TYPE_LEFT_ZONE,
            $state->outside_since,
            $state->last_latitude !== null ? (float) $state->last_latitude : null,
            $state->last_longitude !== null ? (float) $state->last_longitude : null,
            $state->last_distance_m,
            null,
            $exemptReason,
        );

        if ($exemptReason !== null) {
            return false;
        }

        $this->notify($event, $user, TelegramGroup::EVENT_PRESENCE_OUTSIDE_ZONE, $this->outsideMessage($user, $state));

        return true;
    }

    private function markInside(EmployeePresenceState $state, User $user, Carbon $now, float $latitude, float $longitude, int $distance): void
    {
        if ($state->status === EmployeePresenceState::STATUS_OUTSIDE && $state->outside_since !== null) {
            $minutes = (int) $state->outside_since->diffInMinutes($now);
            $wasAlerted = $state->outside_alerted_at !== null;
            $wasExempt = $state->exempt_reason !== null;

            if ($wasAlerted) {
                $event = $this->recordEvent(
                    $user,
                    $state->attendance_id,
                    EmployeePresenceEvent::TYPE_RETURNED,
                    $now,
                    $latitude,
                    $longitude,
                    $distance,
                    $minutes,
                    $state->exempt_reason,
                );
                if (! $wasExempt) {
                    $this->notify($event, $user, TelegramGroup::EVENT_PRESENCE_RETURNED, $this->returnedMessage($user, $state, $now, $minutes));
                }
            }
        }

        $state->status = EmployeePresenceState::STATUS_INSIDE;
        $state->outside_since = null;
        $state->outside_alerted_at = null;
        $state->exempt_reason = null;
    }

    private function resetState(User $user, ?EmployeePresenceState $state = null): void
    {
        if (! Schema::hasTable('employee_presence_states')) {
            return;
        }
        $state ??= EmployeePresenceState::query()->where('user_id', $user->id)->first();
        if ($state && ($state->attendance_id !== null || $state->status !== EmployeePresenceState::STATUS_UNKNOWN)) {
            $state->fill([
                'attendance_id' => null,
                'status' => EmployeePresenceState::STATUS_UNKNOWN,
                'outside_since' => null,
                'outside_alerted_at' => null,
                'exempt_reason' => null,
                'signal_lost_alerted_at' => null,
            ])->save();
        }
    }

    /** Checked in and not yet checked out (night shifts included). */
    public function openAttendance(User $user, Carbon $now): ?object
    {
        if (! Schema::hasTable('attendances')) {
            return null;
        }

        $rows = DB::table('attendances')
            ->where('user_id', $user->id)
            ->whereNotNull('check_in_at')
            ->whereNull('check_out_at')
            ->whereDate('attendance_date', '>=', $now->copy()->subDay()->toDateString())
            ->whereDate('attendance_date', '<=', $now->toDateString())
            ->orderByDesc('attendance_date')
            ->orderByDesc('id')
            ->get(['id', 'attendance_date', 'check_in_at', 'office_time_id']);

        foreach ($rows as $row) {
            $checkIn = Carbon::parse(substr((string) $row->attendance_date, 0, 10).' '.$row->check_in_at);
            if ($checkIn->lte($now) && $checkIn->gte($now->copy()->subHours(self::OPEN_ATTENDANCE_MAX_HOURS))) {
                return $row;
            }
        }

        return null;
    }

    /** Return a pause reason when the admin enabled a non-working-time exclusion. */
    protected function trackingExclusionReason(User $user, object $attendance, Carbon $now, array $settings): ?string
    {
        if ($settings['respect_approved_leave'] && $this->hasApprovedLeaveNow($user, $now)) {
            return 'approved_leave';
        }

        if ($settings['respect_days_off'] && $this->isCompanyDayOff($user, $now)) {
            return 'day_off';
        }

        if ($settings['working_hours_only'] && ! $this->isWithinWorkingHours($user, $attendance, $now)) {
            return 'outside_working_hours';
        }

        return null;
    }

    protected function hasApprovedLeaveNow(User $user, Carbon $now): bool
    {
        if (Schema::hasTable('time_leaves') && DB::table('time_leaves')
            ->where('requested_by', $user->id)
            ->whereDate('issue_date', $now->toDateString())
            ->where('status', 'approved')
            ->where('start_time', '<=', $now->format('H:i:s'))
            ->where('end_time', '>=', $now->format('H:i:s'))
            ->exists()) {
            return true;
        }

        if (! Schema::hasTable('leave_requests_master')) {
            return false;
        }

        $requests = DB::table('leave_requests_master')
            ->where('requested_by', $user->id)
            ->where('status', 'approved')
            ->whereDate('leave_from', '<=', $now->toDateString())
            ->whereDate('leave_to', '>=', $now->toDateString())
            ->get(['leave_from', 'leave_to', 'start_time', 'end_time']);

        foreach ($requests as $request) {
            $fromDate = Carbon::parse($request->leave_from)->toDateString();
            $toDate = Carbon::parse($request->leave_to)->toDateString();
            if ($fromDate !== $toDate || ! $request->start_time || ! $request->end_time) {
                return true;
            }
            $time = $now->format('H:i:s');
            if ($time >= (string) $request->start_time && $time <= (string) $request->end_time) {
                return true;
            }
        }

        return false;
    }

    protected function isCompanyDayOff(User $user, Carbon $now): bool
    {
        if ($user->company_id && Schema::hasTable('companies')) {
            $weekend = DB::table('companies')->where('id', $user->company_id)->value('weekend');
            $weekendDays = is_array($weekend) ? $weekend : (json_decode((string) $weekend, true) ?: []);
            if (in_array($now->dayOfWeek, array_map('intval', $weekendDays), true)) {
                return true;
            }
        }

        return $user->company_id && Schema::hasTable('holidays')
            && DB::table('holidays')->where('company_id', $user->company_id)
                ->where('event_date', $now->toDateString())->where('is_active', 1)->exists();
    }

    protected function isWithinWorkingHours(User $user, object $attendance, Carbon $now): bool
    {
        $officeTimeId = $attendance->office_time_id ?? $user->office_time_id;
        if (! $officeTimeId || ! Schema::hasTable('office_times')) {
            return false;
        }

        $schedule = DB::table('office_times')->where('id', $officeTimeId)->first(['opening_time', 'closing_time', 'is_active']);
        if (! $schedule || (isset($schedule->is_active) && ! (bool) $schedule->is_active)) {
            return false;
        }

        $time = $now->format('H:i:s');
        $opens = (string) $schedule->opening_time;
        $closes = (string) $schedule->closing_time;

        // Support overnight shifts where the closing time falls on the next day.
        return $opens <= $closes
            ? $time >= $opens && $time <= $closes
            : $time >= $opens || $time <= $closes;
    }

    /** Approved request or mission that explains being outside right now. */
    public function exemptReason(User $user, Carbon $now): ?string
    {
        if ((int) $user->workspace_type === User::FIELD) {
            return self::EXEMPT_FIELD_STAFF;
        }

        if (Schema::hasTable('time_leaves')) {
            $time = $now->format('H:i:s');
            $hasTimeLeave = DB::table('time_leaves')
                ->where('requested_by', $user->id)
                ->whereDate('issue_date', $now->toDateString())
                ->where('status', 'approved')
                ->where('start_time', '<=', $time)
                ->where('end_time', '>=', $time)
                ->exists();
            if ($hasTimeLeave) {
                return self::EXEMPT_TIME_LEAVE;
            }
        }

        if ($this->hasActiveBranchRoute($user, $now)) {
            return self::EXEMPT_BRANCH_ROUTE;
        }

        if (Schema::hasTable('deliveries')
            && DB::table('deliveries')
                ->where('user_id', $user->id)
                ->whereIn('status', ['in_transit', 'arrived'])
                ->exists()) {
            return self::EXEMPT_DELIVERY;
        }

        return null;
    }

    protected function hasActiveBranchRoute(User $user, Carbon $now): bool
    {
        try {
            return app(AttendanceService::class)->getActiveBranchRouteForEmployee($user->id, $now) !== null;
        } catch (\Throwable) {
            return false;
        }
    }

    /** @return object{name: ?string, latitude: float, longitude: float}|null */
    public function homeBranch(User $user): ?object
    {
        if (! $user->branch_id || ! Schema::hasTable('branches')) {
            return null;
        }
        $branch = DB::table('branches')
            ->where('id', $user->branch_id)
            ->first(['name', 'branch_location_latitude', 'branch_location_longitude', 'presence_radius_meters']);
        if (! $branch || $branch->branch_location_latitude === null || $branch->branch_location_longitude === null) {
            return null;
        }

        return (object) [
            'name' => $branch->name,
            'latitude' => (float) $branch->branch_location_latitude,
            'longitude' => (float) $branch->branch_location_longitude,
            'presence_radius_meters' => $branch->presence_radius_meters,
        ];
    }

    protected function radius(?object $branch = null): int
    {
        if ($branch && isset($branch->presence_radius_meters) && (int) $branch->presence_radius_meters > 0) {
            return (int) $branch->presence_radius_meters;
        }

        try {
            return max(10, AppHelper::getAttendanceLocationRadius());
        } catch (\Throwable) {
            return 100;
        }
    }

    public function distanceMeters(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;

        return $earthRadius * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    private function recordEvent(
        User $user,
        ?int $attendanceId,
        string $type,
        Carbon $at,
        ?float $latitude,
        ?float $longitude,
        ?int $distance,
        ?int $outsideMinutes = null,
        ?string $exemptReason = null,
    ): EmployeePresenceEvent {
        return EmployeePresenceEvent::create([
            'user_id' => $user->id,
            'attendance_id' => $attendanceId,
            'event_type' => $type,
            'occurred_at' => $at,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'distance_m' => $distance,
            'outside_minutes' => $outsideMinutes,
            'exempt_reason' => $exemptReason,
        ]);
    }

    /** Sends one Telegram alert. Never throws. */
    private function notify(EmployeePresenceEvent $event, User $user, string $eventKey, string $message): void
    {
        try {
            $user->loadMissing(['branch:id,name', 'department:id,dept_name']);
            $sent = $this->telegram->sendToAction(
                $eventKey,
                $message,
                null,
                (string) ($user->branch?->name ?? ''),
                (string) ($user->department?->dept_name ?? ''),
                $event->latitude !== null ? (float) $event->latitude : null,
                $event->longitude !== null ? (float) $event->longitude : null,
            );
            if ($sent) {
                $event->forceFill(['telegram_sent_at' => now()])->save();
            }
        } catch (\Throwable $exception) {
            Log::warning('Presence Telegram alert failed.', [
                'event_id' => $event->id,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    private function employeeLine(User $user): string
    {
        $user->loadMissing(['branch:id,name']);
        $name = trim($user->name.($user->employee_code ? ' ('.$user->employee_code.')' : ''));

        return '👤 '.$name.($user->branch?->name ? ' – '.$user->branch->name : '');
    }

    private function time(?Carbon $at): string
    {
        return $at ? $at->copy()->timezone(config('app.timezone'))->format('H:i') : '-';
    }

    public function outsideMessage(User $user, EmployeePresenceState $state): string
    {
        return implode("\n", [
            '⚠️ ចេញក្រៅរង្វង់ការងារ ដោយមិនមានការស្នើ',
            $this->employeeLine($user),
            '🕐 ចេញពី '.$this->time($state->outside_since),
            '📏 ចម្ងាយពីសាខា '.number_format((int) $state->last_distance_m).'m (រង្វង់ '.(int) $state->allowed_radius_m.'m)',
            'គ្មាន Time Leave / បេសកកម្ម ដែលបានអនុម័តសម្រាប់ម៉ោងនេះទេ។',
        ]);
    }

    public function returnedMessage(User $user, EmployeePresenceState $state, Carbon $now, int $minutes): string
    {
        return implode("\n", [
            '✅ ត្រឡប់ចូលរង្វង់ការងារវិញ',
            $this->employeeLine($user),
            '🕐 '.$this->time($state->outside_since).' → '.$this->time($now).' (នៅក្រៅ '.$minutes.' នាទី)',
        ]);
    }

    public function signalLostMessage(User $user, EmployeePresenceState $state, Carbon $now): string
    {
        $minutes = $state->last_ping_at ? (int) $state->last_ping_at->diffInMinutes($now) : null;

        return implode("\n", array_filter([
            '📵 បាត់សញ្ញាទីតាំងក្នុងម៉ោងការងារ',
            $this->employeeLine($user),
            '🕐 សញ្ញាចុងក្រោយ '.$this->time($state->last_ping_at).($minutes !== null ? ' ('.$minutes.' នាទីមុន)' : ''),
            $state->status === EmployeePresenceState::STATUS_OUTSIDE ? '📍 ទីតាំងចុងក្រោយនៅក្រៅរង្វង់' : null,
            'អាចមកពី បិទ GPS / បិទ app / គ្មានអ៊ីនធឺណិត / ថ្មអស់។',
        ]));
    }
}
