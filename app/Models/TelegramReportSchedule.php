<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class TelegramReportSchedule extends Model
{
    protected $table = 'telegram_report_schedules';

    // Report types
    public const REPORT_ATTENDANCE_SUMMARY = 'attendance_summary';
    public const REPORT_SELL_OUT_SUMMARY = 'sell_out_summary';
    public const REPORT_PENDING_APPROVALS = 'pending_approvals';
    public const REPORT_DELIVERY_BRANCH_ROUTE_SUMMARY = 'delivery_branch_route_summary';
    public const REPORT_EXECUTIVE_ALL_IN_ONE = 'executive_all_in_one';

    public const REPORT_TYPES = [
        self::REPORT_ATTENDANCE_SUMMARY => ['km' => 'សង្ខេបវត្តមាន', 'en' => 'Attendance Summary'],
        self::REPORT_SELL_OUT_SUMMARY => ['km' => 'សង្ខេបការលក់ចេញ', 'en' => 'Sell-out Summary'],
        self::REPORT_PENDING_APPROVALS => ['km' => 'សំណើរង់ចាំការអនុម័ត', 'en' => 'Pending Approvals'],
        self::REPORT_DELIVERY_BRANCH_ROUTE_SUMMARY => ['km' => 'សង្ខេបការដឹកជញ្ជូន និងការងារចេញក្រៅ', 'en' => 'Delivery & Branch Route Summary'],
        self::REPORT_EXECUTIVE_ALL_IN_ONE => ['km' => 'របាយការណ៍សរុបសម្រាប់ថ្នាក់ដឹកនាំ', 'en' => 'Executive All-in-One'],
    ];

    // Schedule types
    public const SCHEDULE_HOURLY = 'hourly';
    public const SCHEDULE_DAILY = 'daily';
    public const SCHEDULE_WEEKLY = 'weekly';
    public const SCHEDULE_MONTHLY = 'monthly';

    public const SCHEDULE_TYPES = [
        self::SCHEDULE_HOURLY => ['km' => 'រៀងរាល់ម៉ោង', 'en' => 'Hourly'],
        self::SCHEDULE_DAILY => ['km' => 'រៀងរាល់ថ្ងៃ', 'en' => 'Daily'],
        self::SCHEDULE_WEEKLY => ['km' => 'រៀងរាល់សប្តាហ៍', 'en' => 'Weekly'],
        self::SCHEDULE_MONTHLY => ['km' => 'រៀងរាល់ខែ', 'en' => 'Monthly'],
    ];

    public const BRANCH_SCOPE_ALL = 'all';
    public const BRANCH_SCOPE_SPECIFIC = 'specific';

    public const STATUS_SUCCESS = 'success';
    public const STATUS_FAILED = 'failed';

    /** day_of_month value meaning "last day of month". */
    public const DAY_OF_MONTH_LAST = 31;

    /** Minutes after send_time during which a missed slot is still sent (catch-up). */
    public const GRACE_MINUTES = 10;

    protected $fillable = [
        'name',
        'report_type',
        'branch_scope',
        'branch_ids',
        'channel_ids',
        'schedule_type',
        'interval_hours',
        'send_time',
        'days_of_week',
        'day_of_month',
        'is_last_day_of_month',
        'is_silent',
        'is_active',
        'last_sent_at',
        'last_status',
        'last_error',
        'description',
    ];

    protected $casts = [
        'branch_ids' => 'array',
        'channel_ids' => 'array',
        'days_of_week' => 'array',
        'interval_hours' => 'integer',
        'day_of_month' => 'integer',
        'is_last_day_of_month' => 'boolean',
        'is_silent' => 'boolean',
        'is_active' => 'boolean',
        'last_sent_at' => 'datetime',
    ];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Resolve the Telegram groups referenced by channel_ids.
     */
    public function channels(): Collection
    {
        $ids = $this->normalizedIds($this->channel_ids);

        if (empty($ids)) {
            return collect();
        }

        return TelegramGroup::query()->whereIn('id', $ids)->get();
    }

    public function reportTypeLabel(string $locale = 'km'): string
    {
        return self::REPORT_TYPES[$this->report_type][$locale] ?? (string) $this->report_type;
    }

    public function scheduleTypeLabel(string $locale = 'km'): string
    {
        return self::SCHEDULE_TYPES[$this->schedule_type][$locale] ?? (string) $this->schedule_type;
    }

    /**
     * Whether this schedule should fire at the given moment (minute precision).
     */
    public function isDueAt(Carbon $now): bool
    {
        if (!$this->is_active || empty($this->normalizedIds($this->channel_ids))) {
            return false;
        }

        $now = $now->copy()->startOfMinute();
        $lastSent = $this->last_sent_at
            ? $this->last_sent_at->copy()->setTimezone($now->getTimezone())->startOfMinute()
            : null;

        // Never fire twice within the same minute.
        if ($lastSent && $lastSent->equalTo($now)) {
            return false;
        }

        [$hour, $minute] = $this->parsedSendTime();

        if ($this->schedule_type === self::SCHEDULE_HOURLY) {
            // Slot = the latest hh:{send_time minute} at or before now (minute 00 by default).
            $slot = $now->copy()->setTime($now->hour, $minute);
            if ($slot->greaterThan($now)) {
                $slot->subHour();
            }

            if (!$this->withinGraceWindow($slot, $now) || $this->alreadySentForSlot($lastSent, $slot)) {
                return false;
            }

            $interval = max(1, (int) ($this->interval_hours ?: 1));

            // Tolerance = grace window, so a send that was itself late (e.g. :20 for a :15 slot)
            // does not push the next one back by a whole interval.
            return $lastSent === null
                || $lastSent->diffInMinutes($slot) >= ($interval * 60) - self::GRACE_MINUTES;
        }

        if (!in_array($this->schedule_type, [self::SCHEDULE_DAILY, self::SCHEDULE_WEEKLY, self::SCHEDULE_MONTHLY], true)) {
            return false;
        }

        // Slot = the latest send_time at or before now; day rules are checked on the slot's
        // date so a 23:55 slot caught up at 00:02 still counts for the previous day.
        $slot = $now->copy()->setTime($hour, $minute);
        if ($slot->greaterThan($now)) {
            $slot->subDay();
        }

        if (!$this->withinGraceWindow($slot, $now) || !$this->slotDayMatches($slot)) {
            return false;
        }

        return !$this->alreadySentForSlot($lastSent, $slot);
    }

    /**
     * Whether the slot's calendar day is a send day for this schedule type.
     */
    protected function slotDayMatches(Carbon $slot): bool
    {
        $days = $this->normalizedIds($this->days_of_week);

        switch ($this->schedule_type) {
            case self::SCHEDULE_DAILY:
                // days_of_week is an optional filter for daily schedules.
                return empty($days) || in_array($slot->dayOfWeekIso, $days, true);

            case self::SCHEDULE_WEEKLY:
                return in_array($slot->dayOfWeekIso, $days, true);

            case self::SCHEDULE_MONTHLY:
                $wantsLastDay = $this->is_last_day_of_month
                    || (int) $this->day_of_month === self::DAY_OF_MONTH_LAST;

                if ($wantsLastDay) {
                    return $slot->isLastOfMonth();
                }

                return $this->day_of_month && $slot->day === (int) $this->day_of_month;
        }

        return false;
    }

    /**
     * A slot may still be sent up to GRACE_MINUTES after its time, so a skipped
     * or overlapped scheduler minute does not lose the report.
     */
    protected function withinGraceWindow(Carbon $slot, Carbon $now): bool
    {
        return $now->greaterThanOrEqualTo($slot)
            && $slot->diffInMinutes($now) < self::GRACE_MINUTES;
    }

    /**
     * True when a send already happened at or after this run's slot (today at send_time).
     * A manual "Send now" earlier in the day/month must NOT suppress the scheduled send,
     * so a plain isSameDay()/isSameMonth() check is not used here.
     */
    protected function alreadySentForSlot(?Carbon $lastSent, Carbon $slot): bool
    {
        return $lastSent !== null && $lastSent->greaterThanOrEqualTo($slot);
    }

    /**
     * @return array{0:int,1:int} [hour, minute]
     */
    protected function parsedSendTime(): array
    {
        $time = trim((string) ($this->send_time ?: '09:30'));

        if (!preg_match('/^(\d{1,2}):(\d{2})$/', $time, $m)) {
            return [9, 30];
        }

        return [min(23, (int) $m[1]), min(59, (int) $m[2])];
    }

    /**
     * @return int[]
     */
    protected function normalizedIds($value): array
    {
        if (!is_array($value)) {
            return [];
        }

        return array_values(array_unique(array_filter(
            array_map('intval', $value),
            fn (int $v) => $v > 0
        )));
    }
}
