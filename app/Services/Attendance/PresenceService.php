<?php

namespace App\Services\Attendance;

use App\Helpers\AppHelper;
use App\Models\EmployeePresenceEvent;
use App\Models\EmployeePresenceLocation;
use App\Models\EmployeePresenceState;
use App\Models\TelegramGroup;
use App\Models\User;
use App\Services\TelegramService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PresenceService
{
    public const SETTING_SLUG = 'presence-tracking';
    public const DEFAULTS = [
        'grace_minutes' => 0, 'signal_lost_minutes' => 30,
        'ping_interval_seconds' => 120, 'heartbeat_seconds' => 300,
        'min_distance_meters' => 50, 'history_retention_days' => 90,
    ];

    /** Per-request caches to avoid repeating identical lookups for every user on a page. */
    private array $scheduleCache = [];
    private array $weekendCache = [];
    private array $holidayCache = [];
    private array $leaveCache = [];
    private array $timeLeaveCache = [];
    private array $tableCache = [];

    public function __construct(private readonly TelegramService $telegram) {}

    private function hasTable(string $table): bool
    {
        if (! array_key_exists($table, $this->tableCache)) {
            $this->tableCache[$table] = Schema::hasTable($table);
        }
        return $this->tableCache[$table];
    }

    public function settings(): array
    {
        $row = DB::table('app_settings')->where('slug', self::SETTING_SLUG)->first(['status', 'value']);
        $value = $row?->value ? (json_decode($row->value, true) ?: []) : [];
        $settings = array_merge(self::DEFAULTS, $value);
        foreach (['grace_minutes' => [0,240], 'signal_lost_minutes' => [5,240], 'ping_interval_seconds' => [120,600], 'heartbeat_seconds' => [30,1800], 'min_distance_meters' => [50,500], 'history_retention_days' => [1,365]] as $key => [$min,$max]) {
            $settings[$key] = max($min, min($max, (int) $settings[$key]));
        }
        $settings['enabled'] = (int) ($row?->status ?? 0) === 1;
        return $settings;
    }

    public function configFor(User $user, ?Carbon $now = null): array
    {
        $settings = $this->settings();
        $now ??= now();
        [$eligible, $attendance, $branch, $pause, $endsAt] = $this->trackingContext($user, $now, $settings);
        $pingInterval = $settings['ping_interval_seconds'];
        $minDistance = $settings['min_distance_meters'];
        if ($eligible && $attendance) {
            $zoneStatus = EmployeePresenceState::query()
                ->where('user_id', $user->id)
                ->where('attendance_id', $attendance->id)
                ->value('status');
            if ($zoneStatus === 'inside') {
                // Keep a low-power movement watch while inside; use a slower
                // sample rate, then restore normal checks on the next departure.
                $pingInterval = max(300, $pingInterval);
                $minDistance = max(100, $minDistance);
            }
        }

        return ['enabled' => $eligible, 'tracking' => $eligible && $attendance !== null,
            'checked_in' => $attendance !== null, 'attendance_id' => $attendance?->id,
            'tracking_valid_for_seconds' => $eligible && $endsAt ? min(120, max(0, (int) $now->diffInSeconds($endsAt, false))) : 0,
            'tracking_window_ends_at' => $eligible ? $endsAt?->toIso8601String() : null,
            'tracking_paused_reason' => $pause, 'ping_interval_seconds' => $pingInterval,
            'heartbeat_seconds' => $settings['heartbeat_seconds'], 'min_distance_meters' => $minDistance,
            'allowed_radius_meters' => $this->radius($branch)];
    }

    private function trackingContext(User $user, Carbon $now, array $settings): array
    {
        $attendance = $this->openAttendance($user, $now);
        $branch = $this->homeBranch($user);
        [$pause, $endsAt] = $attendance ? $this->workingWindow($user, $attendance, $now) : [null, null];
        $eligible = $settings['enabled'] && (int) $user->is_active === 1
            && (int) $user->workspace_type === User::OFFICE && $branch !== null && $pause === null;

        return [$eligible, $attendance, $branch, $pause, $endsAt];
    }

    public function openAttendance(User $user, Carbon $now): ?object
    {
        $rows = DB::table('attendances')->where('user_id',$user->id)->whereNotNull('check_in_at')->whereNull('check_out_at')
            ->whereDate('attendance_date','>=',$now->copy()->subDay()->toDateString())->whereDate('attendance_date','<=',$now->toDateString())
            ->orderByDesc('attendance_date')->orderByDesc('id')->get(['id','attendance_date','check_in_at','office_time_id']);
        foreach ($rows as $row) {
            $checkin = Carbon::parse(substr((string)$row->attendance_date,0,10).' '.$row->check_in_at);
            if ($checkin->lte($now) && $checkin->gte($now->copy()->subHours(16))) return $row;
        }
        return null;
    }

    /**
     * Batch version of openAttendance(): one query for a whole list of users instead of one per user.
     * Returns a collection keyed by user_id with the same shape as openAttendance().
     */
    public function openAttendancesForUsers(array $userIds, Carbon $now): Collection
    {
        $userIds = array_values(array_unique(array_filter($userIds, static fn ($id) => $id !== null)));
        if ($userIds === []) return collect();

        $rows = DB::table('attendances')->whereIn('user_id', $userIds)->whereNotNull('check_in_at')->whereNull('check_out_at')
            ->whereDate('attendance_date','>=',$now->copy()->subDay()->toDateString())->whereDate('attendance_date','<=',$now->toDateString())
            ->orderByDesc('attendance_date')->orderByDesc('id')
            ->get(['id','user_id','attendance_date','check_in_at','office_time_id']);

        $result = collect();
        foreach ($rows as $row) {
            if ($result->has($row->user_id)) continue;
            $checkin = Carbon::parse(substr((string)$row->attendance_date,0,10).' '.$row->check_in_at);
            if ($checkin->lte($now) && $checkin->gte($now->copy()->subHours(16))) {
                $result->put($row->user_id, $row);
            }
        }
        return $result;
    }

    public function handleHeartbeat(User $user): array
    {
        $now = now();
        $settings = $this->settings();
        [$eligible, $attendance] = $this->trackingContext($user, $now, $settings);
        if (!$eligible || !$attendance) {
            $this->reset($user);

            return ['tracking' => false];
        }

        $state = EmployeePresenceState::firstOrNew(['user_id' => $user->id]);
        if ((int) $state->attendance_id !== (int) $attendance->id) {
            $state->fill([
                'attendance_id' => $attendance->id,
                'status' => 'unknown',
                'outside_since' => null,
                'outside_alerted_at' => null,
                'signal_lost_alerted_at' => null,
            ]);
        }
        $state->last_ping_at = $now;
        $state->signal_lost_alerted_at = null;
        $state->save();

        return ['tracking' => true];
    }

    public function handlePing(User $user, float $latitude, float $longitude, ?float $accuracy, ?Carbon $capturedAt = null, ?string $clientRecordId = null): array
    {
        $now = now();
        $settings = $this->settings();
        [$eligible, $attendance, $branch] = $this->trackingContext($user, $now, $settings);
        if (!$eligible || !$attendance) { $this->reset($user); return ['tracking'=>false]; }
        if ($capturedAt && ($capturedAt->lt($now->copy()->subMinutes(2)) || $capturedAt->gt($now->copy()->addSeconds(15))
            || !$this->workingWindow($user, $attendance, $capturedAt)[1])) {
            return ['tracking' => true, 'recorded' => false, 'status' => 'unknown'];
        }
        if ($clientRecordId && EmployeePresenceLocation::query()
            ->where('user_id', $user->id)->where('client_record_id', $clientRecordId)->exists()) {
            return ['tracking' => true, 'recorded' => true, 'duplicate' => true];
        }
        $radius = $this->radius($branch);
        $measuredDistance = $this->distance($latitude, $longitude, $branch->latitude, $branch->longitude);
        $distance = (int) round($measuredDistance);
        $accuracyMeters = $accuracy === null ? null : (int) ceil($accuracy);
        $zoneStatus = $this->classifyZone($measuredDistance, $radius, $accuracy);
        $state = EmployeePresenceState::firstOrNew(['user_id'=>$user->id]);
        if ((int)$state->attendance_id !== (int)$attendance->id) {
            $state->fill(['attendance_id'=>$attendance->id,'status'=>'unknown','outside_since'=>null,'outside_alerted_at'=>null,'signal_lost_alerted_at'=>null]);
        }
        $state->fill(['last_ping_at'=>$now,'last_location_captured_at'=>$capturedAt ?? $now,
            'last_latitude'=>$latitude,'last_longitude'=>$longitude,'last_distance_m'=>$distance,
            'allowed_radius_m'=>$radius,'signal_lost_alerted_at'=>null]);
        if ($state->last_accuracy_m === null && $state->status === 'outside' && !$state->outside_alerted_at) {
            $state->outside_since = null;
        }
        $state->last_accuracy_m = $accuracyMeters;
        if ($zoneStatus === 'inside') {
            if ($state->outside_since && $state->outside_alerted_at) {
                $minutes = (int)$state->outside_since->diffInMinutes($now);
                $event = $this->event($user,$attendance->id,'presence_returned',$now,$latitude,$longitude,$distance,$minutes);
                $this->notify($event, $user, TelegramGroup::EVENT_PRESENCE_RETURNED, '✅', 'ត្រឡប់ចូលរង្វង់ការងារវិញ', ["⏱ នៅក្រៅ {$minutes} នាទី"]);
            }
            $state->outside_since = null;
            $state->outside_alerted_at = null;
        } elseif ($zoneStatus === 'outside' && !$state->outside_since) {
            $state->outside_since = $now;
        }
        $state->status = $zoneStatus;
        $state->save();
        EmployeePresenceLocation::create([
            'client_record_id' => $clientRecordId,
            'user_id' => $user->id,
            'attendance_id' => $attendance->id,
            'recorded_at' => $now,
            'captured_at' => $capturedAt ?? $now,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'accuracy_m' => $accuracyMeters,
            'distance_m' => $distance,
            'status' => $state->status,
        ]);
        try {
            event(new \App\Events\PresenceLocationUpdated($user, $attendance, $state));
        } catch (\Throwable $exception) {
            logger()->warning('Presence live-map broadcast failed.', [
                'user_id' => $user->id,
                'exception' => class_basename($exception),
            ]);
        }
        if ($zoneStatus === 'outside') {
            $this->sendOutsideAlert($user, $attendance, $state, $now, $settings);
        }
        return ['tracking' => true, 'recorded' => true, 'status' => $state->status, 'distance_meters' => $distance, 'allowed_radius_meters' => $radius];
    }

    /**
     * Persist phone-buffered location samples in one DB write. Older samples
     * are kept as history but never rewind the live state or trigger alerts.
     */
    public function handleBatch(User $user, array $records): array
    {
        $now = now();
        $settings = $this->settings();
        $branch = $this->homeBranch($user);
        $currentAttendance = $this->openAttendance($user, $now);
        $currentlyTracking = $settings['enabled']
            && (int) $user->is_active === 1
            && (int) $user->workspace_type === User::OFFICE
            && $branch !== null
            && $currentAttendance !== null
            && $this->workingWindow($user, $currentAttendance, $now)[1] !== null;

        if (!$settings['enabled'] || (int) $user->is_active !== 1
            || (int) $user->workspace_type !== User::OFFICE || !$branch) {
            return ['tracking' => $currentlyTracking, 'synced_record_ids' => [],
                'rejected' => collect($records)->map(fn ($record) => [
                    'client_record_id' => $record['client_record_id'],
                    'reason' => 'tracking_unavailable',
                ])->values()->all()];
        }

        $clientIds = array_values(array_unique(array_column($records, 'client_record_id')));
        $existingIds = DB::table('employee_presence_locations')
            ->where('user_id', $user->id)
            ->whereIn('client_record_id', $clientIds)
            ->pluck('client_record_id')->all();
        $attendances = DB::table('attendances')
            ->where('user_id', $user->id)
            ->whereNotNull('check_in_at')
            ->whereIn('id', array_unique(array_column($records, 'attendance_id')))
            ->get(['id', 'attendance_date', 'check_in_at', 'check_out_at', 'office_time_id'])
            ->keyBy('id');
        $alreadyStored = array_fill_keys($existingIds, true);
        $accepted = [];
        $rejected = [];
        $historicalRows = [];
        $radius = $this->radius($branch);
        $oldestAllowed = $now->copy()->subDay();

        foreach ($records as $record) {
            $clientId = (string) $record['client_record_id'];
            if (isset($alreadyStored[$clientId])) {
                $accepted[] = $clientId;
                continue;
            }

            $capturedAt = Carbon::parse($record['captured_at'])->timezone($now->timezone);
            if ($capturedAt->lt($oldestAllowed) || $capturedAt->gt($now->copy()->addSeconds(15))) {
                $rejected[] = ['client_record_id' => $clientId, 'reason' => 'timestamp_out_of_range'];
                continue;
            }
            $attendance = $attendances->get((int) $record['attendance_id']);
            if (!$attendance || !$this->attendanceWasActiveAt($attendance, $capturedAt)
                || $this->workingWindow($user, $attendance, $capturedAt)[1] === null) {
                $rejected[] = ['client_record_id' => $clientId, 'reason' => 'outside_working_window'];
                continue;
            }

            $latitude = (float) $record['latitude'];
            $longitude = (float) $record['longitude'];
            $accuracy = isset($record['accuracy']) ? (float) $record['accuracy'] : null;
            $isRecent = $capturedAt->gte($now->copy()->subMinutes(2));
            if ($isRecent && $currentAttendance && (int) $currentAttendance->id === (int) $attendance->id) {
                $result = $this->handlePing(
                    $user, $latitude, $longitude, $accuracy, $capturedAt, $clientId,
                );
                if (($result['recorded'] ?? false) === true) {
                    $accepted[] = $clientId;
                    $alreadyStored[$clientId] = true;
                } else {
                    $rejected[] = ['client_record_id' => $clientId, 'reason' => 'not_recorded'];
                }
                continue;
            }

            $measuredDistance = $this->distance(
                $latitude, $longitude, $branch->latitude, $branch->longitude,
            );
            $zoneStatus = $this->classifyZone($measuredDistance, $radius, $accuracy);
            $historicalRows[] = [
                'client_record_id' => $clientId,
                'user_id' => $user->id,
                'attendance_id' => $attendance->id,
                'recorded_at' => $now,
                'captured_at' => $capturedAt,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'accuracy_m' => $accuracy === null ? null : (int) ceil($accuracy),
                'distance_m' => (int) round($measuredDistance),
                'status' => $zoneStatus,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $accepted[] = $clientId;
            $alreadyStored[$clientId] = true;
        }

        foreach (array_chunk($historicalRows, 100) as $chunk) {
            DB::table('employee_presence_locations')->insertOrIgnore($chunk);
        }

        if ($historicalRows !== []) {
            usort($historicalRows, fn ($a, $b) =>
                $a['captured_at']->getTimestamp() <=> $b['captured_at']->getTimestamp());
            $latest = end($historicalRows);
            $state = EmployeePresenceState::firstOrNew(['user_id' => $user->id]);
            $sameAttendance = $state->attendance_id === null
                || (int) $state->attendance_id === (int) $latest['attendance_id'];
            if ($sameAttendance && (!$state->last_location_captured_at
                || $latest['captured_at']->gt($state->last_location_captured_at))) {
                $state->fill([
                    'attendance_id' => $latest['attendance_id'],
                    'last_location_captured_at' => $latest['captured_at'],
                    'last_latitude' => $latest['latitude'],
                    'last_longitude' => $latest['longitude'],
                    'last_accuracy_m' => $latest['accuracy_m'],
                    'last_distance_m' => $latest['distance_m'],
                    'allowed_radius_m' => $radius,
                    'status' => $latest['status'],
                ])->save();
            }
        }

        return [
            'tracking' => $currentlyTracking,
            'synced_record_ids' => array_values(array_unique($accepted)),
            'rejected' => $rejected,
            'stored_history_count' => count($historicalRows),
        ];
    }

    private function classifyZone(float $distance, int $radius, ?float $accuracy): string
    {
        if ($accuracy === null || $accuracy <= 0 || $accuracy > EmployeePresenceState::MAX_ZONE_ACCURACY_METERS) {
            return 'unknown';
        }
        if ($distance + $accuracy <= $radius) {
            return 'inside';
        }

        return $distance - $accuracy > $radius ? 'outside' : 'unknown';
    }

    private function attendanceWasActiveAt(object $attendance, Carbon $capturedAt): bool
    {
        $day = substr((string) $attendance->attendance_date, 0, 10);
        $checkIn = Carbon::parse($day . ' ' . $attendance->check_in_at, $capturedAt->timezone);
        if ($capturedAt->lt($checkIn)) {
            return false;
        }
        if (!$attendance->check_out_at) {
            return true;
        }
        $checkOut = Carbon::parse($day . ' ' . $attendance->check_out_at, $capturedAt->timezone);
        if ($checkOut->lt($checkIn)) {
            $checkOut->addDay();
        }

        return $capturedAt->lte($checkOut);
    }

    public function sweep(): array
    {
        $settings=$this->settings(); $counts=['outside_alerts'=>0,'signal_lost_alerts'=>0];
        if (!$settings['enabled']) return $counts;
        foreach (EmployeePresenceState::query()->whereNotNull('attendance_id')->with('user')->lazyById() as $state) {
            if (!$state->user) continue;
            $now = now();
            [$eligible, $attendance] = $this->trackingContext($state->user, $now, $settings);
            if (!$eligible || !$attendance || (int) $state->attendance_id !== (int) $attendance->id) continue;
            if ($this->sendOutsideAlert($state->user, $attendance, $state, $now, $settings)) {
                $counts['outside_alerts']++;
            }
            if (!$state->last_ping_at || $state->signal_lost_alerted_at || $state->last_ping_at->gt(now()->subMinutes($settings['signal_lost_minutes']))) continue;
            $state->signal_lost_alerted_at=now(); $state->save();
            $event=$this->event($state->user,$state->attendance_id,'presence_signal_lost',now(),$state->last_latitude,$state->last_longitude,$state->last_distance_m);
            $this->notify($event, $state->user, TelegramGroup::EVENT_PRESENCE_SIGNAL_LOST, '📵', 'បាត់សញ្ញាទីតាំងក្នុងម៉ោងការងារ',
                ['🕑 ទីតាំងចុងក្រោយ ' . $state->last_ping_at->format('H:i')]);
            $counts['signal_lost_alerts']++;
        }
        return $counts;
    }

    private function sendOutsideAlert(User $user, object $attendance, EmployeePresenceState $state, Carbon $now, array $settings): bool
    {
        if ($state->zoneStatus() !== 'outside' || !$state->outside_since
            || $state->outside_since->gt($now->copy()->subMinutes($settings['grace_minutes']))
            || !$state->last_ping_at || $state->last_ping_at->lte($now->copy()->subMinutes($settings['signal_lost_minutes']))) {
            return false;
        }

        $episode = EmployeePresenceState::whereKey($state->id)
            ->where('attendance_id', $attendance->id)
            ->where('status', 'outside')
            ->where('outside_since', $state->outside_since);
        $key = "presence:outside:{$state->id}:{$attendance->id}:{$state->outside_since->timestamp}";
        $lock = Cache::lock($key, 300);
        if (!$lock->get()) {
            return false;
        }

        try {
            $current = (clone $episode)->first();
            if (!$current || $current->zoneStatus() !== 'outside'
                || !$current->last_ping_at || $current->last_ping_at->lte($now->copy()->subMinutes($settings['signal_lost_minutes']))) {
                return false;
            }

            $event = EmployeePresenceEvent::where('user_id', $user->id)
                ->where('attendance_id', $attendance->id)
                ->where('event_type', TelegramGroup::EVENT_PRESENCE_OUTSIDE_ZONE)
                ->where('occurred_at', $current->outside_since)
                ->latest('id')->first();
            if ($event?->telegram_sent_at) {
                // Reconcile the marker if the last send succeeded before the state could be updated.
                $episode->whereNull('outside_alerted_at')->update(['outside_alerted_at' => $event->telegram_sent_at]);
                return false;
            }
            if (!$event) {
                $event = $this->event($user, $attendance->id, TelegramGroup::EVENT_PRESENCE_OUTSIDE_ZONE,
                    $current->outside_since, $current->last_latitude, $current->last_longitude, $current->last_distance_m);
            }
            if (!Cache::add($key . ':attempt', true, 60)) {
                return false;
            }

            $date = $now->toDateString();
            $trackingUrl = route('admin.live-map', [
                'employee_id' => $user->id,
                'date' => AppHelper::ifDateInBsEnabled() ? AppHelper::dateInYmdFormatEngToNep($date) : $date,
            ]);

            if (!$this->notify($event, $user, TelegramGroup::EVENT_PRESENCE_OUTSIDE_ZONE, '⚠️', 'ចេញក្រៅរង្វង់ការងារ',
                ["📏 ចម្ងាយ {$event->distance_m}m / រង្វង់ {$current->allowed_radius_m}m"], $trackingUrl, "presence-event:{$event->id}")) {
                return false;
            }

            $episode->update(['outside_alerted_at' => $event->telegram_sent_at]);
            return true;
        } finally {
            $lock->release();
        }
    }

    public function workingWindow(User $user, object $attendance, Carbon $now): array
    {
        $scheduleId = $attendance->office_time_id ?? $user->office_time_id;
        if (! array_key_exists($scheduleId, $this->scheduleCache)) {
            $this->scheduleCache[$scheduleId] = DB::table('office_times')->where('id', $scheduleId)
                ->first(['opening_time', 'closing_time']);
        }
        $schedule = $this->scheduleCache[$scheduleId];
        if (!$schedule?->opening_time || !$schedule->closing_time || $schedule->opening_time === $schedule->closing_time) {
            return ['outside_working_hours', null, null];
        }
        $attendanceDay = substr((string) $attendance->attendance_date, 0, 10);
        $checkIn = Carbon::parse($attendanceDay . ' ' . $attendance->check_in_at, $now->timezone);
        $start = Carbon::parse($attendanceDay . ' ' . $schedule->opening_time, $now->timezone);
        $end = Carbon::parse($attendanceDay . ' ' . $schedule->closing_time, $now->timezone);
        if ($end->lt($start)) {
            if ($checkIn->lt($end)) {
                $start->subDay();
            } else {
                $end->addDay();
            }
        }
        $end = $end->min($checkIn->copy()->addHours(16));
        if ($now->lt($start) || $now->lt($checkIn) || $now->gte($end)) {
            return ['outside_working_hours', null, $end];
        }
        $scheduledEnd = $end;
        $day = $now->toDateString();
        if ($user->company_id) {
            if (! array_key_exists($user->company_id, $this->weekendCache)) {
                $this->weekendCache[$user->company_id] = json_decode(
                    (string) DB::table('companies')->where('id', $user->company_id)->value('weekend'), true
                ) ?: [];
            }
            $holidayKey = $user->company_id . '|' . $day;
            if (! array_key_exists($holidayKey, $this->holidayCache)) {
                $this->holidayCache[$holidayKey] = DB::table('holidays')
                    ->where('company_id', $user->company_id)->where('event_date', $day)->where('is_active', 1)->exists();
            }
            $weekend = $this->weekendCache[$user->company_id];
            if (in_array($now->dayOfWeek, array_map('intval', $weekend), true) || $this->holidayCache[$holidayKey]) {
                return ['day_off', null, $scheduledEnd];
            }
        }
        $leaveKey = $user->id . '|' . $day;
        if ($this->hasTable('leave_requests_master')) {
            if (! array_key_exists($leaveKey, $this->leaveCache)) {
                $this->leaveCache[$leaveKey] = DB::table('leave_requests_master')->where('requested_by', $user->id)
                    ->where('status', 'approved')->whereDate('leave_from', '<=', $day)->whereDate('leave_to', '>=', $day)->exists();
            }
            if ($this->leaveCache[$leaveKey]) {
                return ['approved_leave', null, $scheduledEnd];
            }
        }
        $end = $end->min($now->copy()->startOfDay()->addDay());
        if ($this->hasTable('time_leaves')) {
            $timeLeaveKey = $leaveKey . '|' . $now->format('H:i:s');
            if (! array_key_exists($timeLeaveKey, $this->timeLeaveCache)) {
                $this->timeLeaveCache[$timeLeaveKey] = DB::table('time_leaves')->where('requested_by', $user->id)
                    ->where('status', 'approved')->whereDate('issue_date', $day)
                    ->where('end_time', '>', $now->format('H:i:s'))->min('start_time');
            }
            $leave = $this->timeLeaveCache[$timeLeaveKey];
            if ($leave !== null) {
                $startOfLeave = Carbon::parse($day . ' ' . $leave, $now->timezone);
                if ($startOfLeave->lte($now)) {
                    return ['approved_leave', null, $scheduledEnd];
                }
                $end = $end->min($startOfLeave);
            }
        }

        return [null, $end, $scheduledEnd];
    }

    protected function homeBranch(User $user): ?object
    {
        if (!$user->branch_id) return null;
        $b=DB::table('branches')->where('id',$user->branch_id)->first(['name','branch_location_latitude','branch_location_longitude','presence_radius_meters']);
        if (!$b || $b->branch_location_latitude === null || $b->branch_location_longitude === null) return null;
        return (object)['name'=>$b->name,'latitude'=>(float)$b->branch_location_latitude,'longitude'=>(float)$b->branch_location_longitude,'presence_radius_meters'=>$b->presence_radius_meters];
    }

    protected function radius(?object $branch): int
    {
        return max(10,(int)($branch?->presence_radius_meters ?: AppHelper::getAttendanceLocationRadius()));
    }

    protected function reset(User $user): void
    {
        EmployeePresenceState::where('user_id',$user->id)->update(['attendance_id'=>null,'status'=>'unknown','outside_since'=>null,'outside_alerted_at'=>null,'signal_lost_alerted_at'=>null]);
    }

    protected function event(User $user, ?int $attendanceId, string $type, Carbon $at, ?float $lat, ?float $lon, ?int $distance, ?int $minutes=null): EmployeePresenceEvent
    {
        return EmployeePresenceEvent::create(['user_id'=>$user->id,'attendance_id'=>$attendanceId,'event_type'=>$type,'occurred_at'=>$at,'latitude'=>$lat,'longitude'=>$lon,'distance_m'=>$distance,'outside_minutes'=>$minutes]);
    }

    /** The map card names the employee; the text version is used when a chat has maps off or the card fails. */
    protected function notify(EmployeePresenceEvent $event, User $user, string $key, string $icon, string $headline, array $details, ?string $trackingUrl = null, ?string $deliveryKey = null): bool
    {
        try {
            if ($user->branch?->name) {
                $details[] = '🏢 ' . $user->branch->name;
            }
            $message = "{$icon} <b>{$headline}</b>\n👤 " . implode("\n", array_map('e', [$user->name, ...$details]));
            $venue = ['title' => "{$icon} {$user->name}", 'address' => implode(' · ', [$headline, ...$details])];
            $sent = $this->telegram->sendToAction($key, $message, 'HTML', $user->branch?->name,
                $user->department?->dept_name, $event->latitude, $event->longitude,
                trackingUrl: $trackingUrl, deliveryKey: $deliveryKey, venue: $venue);
            if ($sent) {
                $event->forceFill(['telegram_sent_at'=>now()])->save();
                return true;
            }
            logger()->warning('Presence alert was not delivered to Telegram.', ['event_id'=>$event->id,'event_key'=>$key]);
        } catch (\Throwable $exception) {
            logger()->warning('Presence alert Telegram delivery failed.', ['event_id'=>$event->id,'event_key'=>$key,'exception'=>class_basename($exception)]);
        }
        return false;
    }

    protected function distance(float $lat1,float $lon1,float $lat2,float $lon2): float
    {
        $r=6371000; $dlat=deg2rad($lat2-$lat1); $dlon=deg2rad($lon2-$lon1);
        $a=min(1, sin($dlat/2)**2+cos(deg2rad($lat1))*cos(deg2rad($lat2))*sin($dlon/2)**2);
        return $r*2*atan2(sqrt($a),sqrt(1-$a));
    }
}
