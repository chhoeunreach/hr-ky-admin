<?php

namespace App\Services\Attendance;

use App\Models\Attendance;
use App\Models\AttendancePopupVideo;
use App\Models\AttendancePopupVideoLog;
use App\Models\LeaveRequestMaster;
use App\Models\TimeLeave;
use App\Models\User;
use App\Services\Community\UploadedMediaUrl;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;
use Throwable;

class AttendancePopupVideoMatcher
{
    public function __construct(private UploadedMediaUrl $uploadedMediaUrl)
    {
    }

    /**
     * Evaluate whether the employee's punch matches any active attendance popup video rule.
     *
     * @return array<string, mixed>|null
     */
    public function matchForScan(
        User $user,
        Attendance $attendance,
        string $scanType,
        Carbon $receivedAt,
        bool $isBranchRouteAttendance = false,
    ): ?array {
        try {
            if (!Schema::hasTable('attendance_popup_videos')) {
                return null;
            }

            if ($isBranchRouteAttendance) {
                return null;
            }

            $user->loadMissing(['officeTime' => fn ($q) => $q->withoutGlobalScopes()]);
            $shift = $user->officeTime;
            if (!$shift) {
                return null;
            }

            $rawOpening = (string) ($shift->getRawOriginal('opening_time') ?? '');
            $rawClosing = (string) ($shift->getRawOriginal('closing_time') ?? '');
            if ($rawOpening === '' || $rawClosing === '') {
                return null;
            }

            $evaluation = $this->evaluateOffset($attendance, $scanType, $rawOpening, $rawClosing, $receivedAt);
            if ($evaluation === null) {
                return null;
            }

            [$triggerType, $offsetMinutes] = $evaluation;

            // Skip false-positive late check-in / early check-out warnings when approved leave exists.
            if (in_array($triggerType, [AttendancePopupVideo::TRIGGER_LATE_CHECK_IN, AttendancePopupVideo::TRIGGER_EARLY_CHECK_OUT], true)
                && $this->hasApprovedLeave($user, $attendance, $receivedAt)) {
                return null;
            }

            $candidates = AttendancePopupVideo::query()
                ->active()
                ->where('trigger_type', $triggerType)
                ->where('min_minutes', '<=', $offsetMinutes)
                ->where(function ($q) use ($offsetMinutes) {
                    $q->whereNull('max_minutes')->orWhere('max_minutes', '>=', $offsetMinutes);
                })
                ->orderByDesc('priority')
                ->orderByDesc('id')
                ->get();

            $todayDate = ($attendance->attendance_date ? Carbon::parse($attendance->attendance_date) : $receivedAt)->toDateString();

            foreach ($candidates as $rule) {
                if (!$rule->matchesUser($user) || !$rule->matchesMinutes($offsetMinutes)) {
                    continue;
                }

                if (!$this->withinFrequencyCap($rule, $user->id, $todayDate)) {
                    continue;
                }

                $this->recordTrigger($rule, $user->id, $attendance->id, $todayDate, $offsetMinutes, $receivedAt);

                return $this->serializeRule($rule, $offsetMinutes);
            }
        } catch (Throwable $e) {
            report($e);
        }

        return null;
    }

    /**
     * @return array{0: string, 1: int}|null
     */
    public function evaluateOffset(
        Attendance $attendance,
        string $scanType,
        string $rawOpeningTime,
        string $rawClosingTime,
        Carbon $receivedAt,
    ): ?array {
        $baseDate = $attendance->attendance_date
            ? Carbon::parse($attendance->attendance_date)->toDateString()
            : $receivedAt->toDateString();

        $openingAt = Carbon::parse("{$baseDate} {$rawOpeningTime}");
        $closingAt = Carbon::parse("{$baseDate} {$rawClosingTime}");
        if ($closingAt->lessThanOrEqualTo($openingAt)) {
            $closingAt->addDay();
        }

        if ($scanType === 'check_in') {
            $rawPunch = $attendance->night_checkin ?: $attendance->check_in_at;
            if (!$rawPunch) {
                return null;
            }
            $punchAt = $this->parsePunchTime($baseDate, (string) $rawPunch);
            if ($punchAt->lt($openingAt)) {
                return [AttendancePopupVideo::TRIGGER_EARLY_CHECK_IN, (int) $punchAt->diffInMinutes($openingAt)];
            }
            if ($punchAt->gt($openingAt)) {
                return [AttendancePopupVideo::TRIGGER_LATE_CHECK_IN, (int) $openingAt->diffInMinutes($punchAt)];
            }

            return [AttendancePopupVideo::TRIGGER_EARLY_CHECK_IN, 0];
        }

        if ($scanType === 'check_out') {
            $rawPunch = $attendance->night_checkout ?: $attendance->check_out_at;
            if (!$rawPunch) {
                return null;
            }
            $punchAt = $this->parsePunchTime($baseDate, (string) $rawPunch);
            // If overnight shift and checkout time is after midnight while baseDate is yesterday, align forward.
            if ($attendance->night_checkout && $punchAt->lt($openingAt)) {
                $punchAt->addDay();
            }

            if ($punchAt->lt($closingAt)) {
                return [AttendancePopupVideo::TRIGGER_EARLY_CHECK_OUT, (int) $punchAt->diffInMinutes($closingAt)];
            }
            if ($punchAt->gt($closingAt)) {
                return [AttendancePopupVideo::TRIGGER_LATE_CHECK_OUT, (int) $closingAt->diffInMinutes($punchAt)];
            }

            return [AttendancePopupVideo::TRIGGER_LATE_CHECK_OUT, 0];
        }

        return null;
    }

    private function parsePunchTime(string $baseDate, string $rawPunch): Carbon
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', trim($rawPunch))) {
            return Carbon::parse($rawPunch);
        }

        return Carbon::parse("{$baseDate} {$rawPunch}");
    }

    private function withinFrequencyCap(AttendancePopupVideo $rule, int $userId, string $todayDate): bool
    {
        if ($rule->display_frequency === 'always' || !Schema::hasTable('attendance_popup_video_logs')) {
            return true;
        }

        $query = AttendancePopupVideoLog::query()
            ->where('attendance_popup_video_id', $rule->id)
            ->where('user_id', $userId);

        if ($rule->display_frequency === 'once_per_day') {
            return !$query->whereDate('trigger_date', $todayDate)->exists();
        }

        if ($rule->display_frequency === 'once') {
            return !$query->exists();
        }

        return true;
    }

    private function recordTrigger(
        AttendancePopupVideo $rule,
        int $userId,
        int $attendanceId,
        string $todayDate,
        int $offsetMinutes,
        Carbon $receivedAt,
    ): void {
        if (!Schema::hasTable('attendance_popup_video_logs')) {
            return;
        }

        AttendancePopupVideoLog::create([
            'attendance_popup_video_id' => $rule->id,
            'user_id' => $userId,
            'attendance_id' => $attendanceId,
            'trigger_date' => $todayDate,
            'offset_minutes' => $offsetMinutes,
            'triggered_at' => $receivedAt,
        ]);
    }

    private function hasApprovedLeave(User $user, Attendance $attendance, Carbon $receivedAt): bool
    {
        $date = ($attendance->attendance_date ? Carbon::parse($attendance->attendance_date) : $receivedAt)->toDateString();

        $hasTimeLeave = TimeLeave::withoutGlobalScopes()
            ->where('requested_by', $user->id)
            ->whereDate('issue_date', $date)
            ->where('status', 'approved')
            ->exists();

        if ($hasTimeLeave) {
            return true;
        }

        return LeaveRequestMaster::withoutGlobalScopes()
            ->where('requested_by', $user->id)
            ->where('status', 'approved')
            ->whereDate('leave_from', '<=', $date)
            ->whereDate('leave_to', '>=', $date)
            ->exists();
    }

    /**
     * @return array<string, mixed>
     */
    public function serializeRule(AttendancePopupVideo $rule, int $offsetMinutes = 0): array
    {
        $payload = [
            'id' => $rule->id,
            'title' => $rule->title,
            'message' => $rule->message,
            'trigger_type' => $rule->trigger_type,
            'offset_minutes' => $offsetMinutes,
            'delay_seconds' => (int) $rule->delay_seconds,
            'media_type' => $rule->media_type,
            'media_url' => $rule->media_url,
            'playback_url' => $rule->playback_url,
            'thumbnail_url' => $rule->thumbnail_url ?: $rule->adaptive_thumbnail_url,
            'duration_seconds' => $rule->duration_seconds,
            'aspect_ratio' => $rule->aspect_ratio,
            'skip_after_seconds' => (int) $rule->skip_after_seconds,
            'auto_close' => (bool) $rule->auto_close,
        ];

        return $this->uploadedMediaUrl->payload($payload);
    }
}
