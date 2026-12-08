<?php

namespace App\Services\Telegram;

use App\Models\AdvanceSalary;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Delivery;
use App\Models\LeaveRequestMaster;
use App\Models\SellOutReport;
use App\Models\TelegramReportSchedule;
use App\Services\TelegramService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;
use Throwable;

class TelegramScheduledReportBuilder
{
    public function __construct(private readonly TelegramService $telegram)
    {
    }

    /**
     * Send the report to every active channel attached to a schedule.
     * Monthly runs on day one report on the previous month; runs on the last
     * day of a month report on that current month. Other monthly runs are
     * month-to-date.
     *
     * @return array{sent:int,failed:int,errors:array}
     */
    public function sendSchedule(TelegramReportSchedule $schedule, ?Carbon $referenceDate = null): array
    {
        $ref = ($referenceDate ?? now())->copy();
        [$from, $to] = $this->dateRange((string) $schedule->schedule_type, $ref);
        $branchIds = $schedule->branch_scope === 'specific'
            ? collect($schedule->branch_ids ?? [])->filter()->map(fn ($id) => (int) $id)->unique()->values()->all()
            : [];

        $message = $this->buildMessage((string) $schedule->report_type, $from, $to, $branchIds);
        $result = ['sent' => 0, 'failed' => 0, 'errors' => []];

        // channels() already returns a resolved Collection of TelegramGroup models.
        foreach ($schedule->channels()->where('is_active', true) as $channel) {
            $chatIds = $channel->chat_ids ?: [$channel->chat_id];
            foreach (array_values(array_unique(array_filter(array_map('strval', (array) $chatIds)))) as $chatId) {
                try {
                    $sent = $this->telegram->sendMessage(
                        $chatId,
                        $message,
                        'HTML',
                        $channel->topic_id ? (int) $channel->topic_id : null,
                        (bool) $schedule->is_silent
                    );
                    if ($sent) {
                        $result['sent']++;
                    } else {
                        $result['failed']++;
                        $result['errors'][] = [
                            'channel_id' => $channel->id,
                            'chat_id' => $chatId,
                            'error' => method_exists($this->telegram, 'lastError') ? ($this->telegram->lastError() ?: 'Telegram rejected the message.') : 'Telegram rejected the message.',
                        ];
                    }
                } catch (Throwable $exception) {
                    $result['failed']++;
                    $result['errors'][] = [
                        'channel_id' => $channel->id,
                        'chat_id' => $chatId,
                        'error' => $exception->getMessage(),
                    ];
                }
            }
        }

        return $result;
    }

    private function dateRange(string $type, Carbon $ref): array
    {
        if ($type === 'weekly') {
            return [$ref->copy()->startOfWeek(), $ref->copy()];
        }

        if ($type === 'monthly') {
            if ($ref->day === 1) {
                return [$ref->copy()->subMonthNoOverflow()->startOfMonth(), $ref->copy()->subDay()->endOfDay()];
            }
            if ($ref->isLastOfMonth()) {
                return [$ref->copy()->startOfMonth(), $ref->copy()->endOfDay()];
            }
            return [$ref->copy()->startOfMonth(), $ref->copy()];
        }

        // Hourly and daily schedules both summarize the current calendar day.
        return [$ref->copy()->startOfDay(), $ref->copy()->endOfDay()];
    }

    private function buildMessage(string $type, Carbon $from, Carbon $to, array $branchIds): string
    {
        $title = match ($type) {
            'attendance_summary' => '📊 <b>វត្តមាន / Attendance Summary</b>',
            'sell_out_summary' => '💰 <b>របាយការណ៍លក់ / Sell Out Summary</b>',
            'pending_approvals' => '⏳ <b>សំណើរង់ចាំ / Pending Approvals</b>',
            'delivery_branch_route_summary' => '🚚 <b>ការដឹកជញ្ជូន / Delivery & Branch Routes</b>',
            'executive_all_in_one' => '📋 <b>របាយការណ៍គ្រប់គ្រង / Executive Daily Brief</b>',
            default => '📋 <b>របាយការណ៍ / Scheduled Report</b>',
        };
        $lines = [
            $title,
            '<b>រយៈពេល / Period:</b> <code>' . $from->format('d M Y') . ' – ' . $to->format('d M Y') . '</code>',
        ];
        if ($branchIds !== []) {
            $lines[] = '<b>សាខា / Branches:</b> ' . $this->escape(implode(', ', $this->branchNames($branchIds)));
        }

        $sections = match ($type) {
            'attendance_summary' => [$this->attendanceSection($from, $to, $branchIds)],
            'sell_out_summary' => [$this->sellOutSection($from, $to, $branchIds)],
            'pending_approvals' => [$this->pendingSection($from, $to, $branchIds)],
            'delivery_branch_route_summary' => [$this->deliverySection($from, $to, $branchIds)],
            'executive_all_in_one' => [
                $this->attendanceSection($from, $to, $branchIds),
                $this->sellOutSection($from, $to, $branchIds),
                $this->pendingSection($from, $to, $branchIds),
                $this->deliverySection($from, $to, $branchIds),
            ],
            default => ['⚠️ No report type is configured.'],
        };

        return implode("\n", array_merge($lines, [''], $sections));
    }

    private function attendanceSection(Carbon $from, Carbon $to, array $branchIds): string
    {
        if (!$this->hasColumns('attendances', ['attendance_date', 'user_id', 'check_in_at', 'check_in_type', 'attendance_status'])) {
            return "👥 <b>វត្តមាន / Attendance</b>\nData unavailable (attendance table or columns not installed).";
        }

        $query = Attendance::query()->whereBetween('attendance_date', [$from->toDateString(), $to->toDateString()]);
        $this->scopeAttendance($query, $branchIds);
        $total = (clone $query)->count();
        $checkedIn = (clone $query)->whereNotNull('check_in_at')->count();
        $late = (clone $query)->where('attendance_status', 'like', '%late%')->count();
        return "👥 <b>វត្តមាន / Attendance</b>\n"
            . "Records: <code>{$total}</code> · Checked in: <code>{$checkedIn}</code> · Late: <code>{$late}</code>";
    }

    private function sellOutSection(Carbon $from, Carbon $to, array $branchIds): string
    {
        if (!$this->hasColumns('sell_out_reports', ['created_at', 'service_type', 'total_amount', 'commission', 'branch_name'])) {
            return "💰 <b>ការលក់ / Sell Out</b>\nData unavailable (sell out table or columns not installed).";
        }

        $query = SellOutReport::query()->whereBetween('created_at', [$from, $to]);
        if ($branchIds !== [] && Schema::hasTable('branches')) {
            $names = Branch::query()->whereIn('id', $branchIds)->pluck('name')->filter()->all();
            if ($names !== []) $query->whereIn('branch_name', $names);
            else $query->whereRaw('1 = 0');
        } elseif ($branchIds !== []) {
            $query->whereRaw('1 = 0');
        }
        $row = (clone $query)->selectRaw('COUNT(*) as total_count, COALESCE(SUM(total_amount), 0) as amount, COALESCE(SUM(commission), 0) as commission')->first();
        $byType = (clone $query)->selectRaw('service_type, COUNT(*) as total_count')->groupBy('service_type')->orderByDesc('total_count')->limit(4)->get();
        $types = $byType->map(fn ($item) => $this->escape((string) ($item->service_type ?: 'Other')) . ': ' . (int) $item->total_count)->implode(' · ');

        return "💰 <b>ការលក់ / Sell Out</b>\n"
            . 'Reports: <code>' . (int) ($row->total_count ?? 0) . '</code> · Amount: <code>' . number_format((float) ($row->amount ?? 0), 2) . '</code> · Commission: <code>' . number_format((float) ($row->commission ?? 0), 2) . '</code>'
            . ($types !== '' ? "\nBy service: {$types}" : '');
    }

    private function pendingSection(Carbon $from, Carbon $to, array $branchIds): string
    {
        $leaves = 0;
        if ($this->hasColumns('leave_requests_master', ['status', 'leave_from', 'leave_to', 'branch_id'])) {
            $query = LeaveRequestMaster::query()->where('status', 'pending')
                ->whereDate('leave_from', '<=', $to->toDateString())
                ->whereDate('leave_to', '>=', $from->toDateString());
            if ($branchIds !== []) $query->whereIn('branch_id', $branchIds);
            $leaves = $query->count();
        }

        $advances = 0;
        if ($this->hasColumns('advance_salaries', ['status', 'requested_amount', 'employee_id', 'advance_requested_date'])) {
            $query = AdvanceSalary::query()->where('status', 'pending')->whereBetween('advance_requested_date', [$from->toDateString(), $to->toDateString()]);
            $this->scopeAdvanceSalary($query, $branchIds);
            $advances = $query->count();
        }
        $total = $leaves + $advances;
        return "⏳ <b>សំណើរង់ចាំ / Pending approvals</b>\nLeaves: <code>{$leaves}</code> · Advance salaries: <code>{$advances}</code> · Total: <code>{$total}</code>";
    }

    private function deliverySection(Carbon $from, Carbon $to, array $branchIds): string
    {
        if (!$this->hasColumns('deliveries', ['status', 'delivery_type', 'branch_id', 'created_at'])) {
            return "🚚 <b>ដឹកជញ្ជូន / Delivery & Routes</b>\nData unavailable (deliveries table or columns not installed).";
        }
        $query = Delivery::query()->whereBetween('created_at', [$from, $to]);
        if ($branchIds !== []) $query->whereIn('branch_id', $branchIds);
        $groups = (clone $query)->selectRaw('delivery_type, status, COUNT(*) as total_count')->groupBy('delivery_type', 'status')->orderBy('delivery_type')->get();
        if ($groups->isEmpty()) return "🚚 <b>ដឹកជញ្ជូន / Delivery & Routes</b>\nNo deliveries in this period.";
        $lines = $groups->map(fn ($group) => '• ' . $this->escape((string) ($group->delivery_type ?: 'Other')) . ' · ' . $this->escape((string) ($group->status ?: 'unknown')) . ': <code>' . (int) $group->total_count . '</code>')->all();
        return "🚚 <b>ដឹកជញ្ជូន / Delivery & Routes</b>\n" . implode("\n", $lines);
    }

    private function scopeAttendance(Builder $query, array $branchIds): void
    {
        if ($branchIds === []) return;
        if (!Schema::hasTable('users') || !Schema::hasColumn('users', 'branch_id')) {
            $query->whereRaw('1 = 0');
            return;
        }
        $query->whereHas('employee', fn (Builder $employee) => $employee->whereIn('branch_id', $branchIds));
    }

    private function scopeAdvanceSalary(Builder $query, array $branchIds): void
    {
        if ($branchIds === []) return;
        if (!Schema::hasTable('users') || !Schema::hasColumn('users', 'branch_id')) {
            $query->whereRaw('1 = 0');
            return;
        }
        $query->whereHas('requestedBy', fn (Builder $employee) => $employee->whereIn('branch_id', $branchIds));
    }

    private function branchNames(array $branchIds): array
    {
        if (!Schema::hasTable('branches')) return ['Selected branches'];
        return Branch::query()->whereIn('id', $branchIds)->orderBy('name')->pluck('name')->filter()->all() ?: ['Selected branches'];
    }

    private function hasColumns(string $table, array $columns): bool
    {
        if (!Schema::hasTable($table)) return false;
        foreach ($columns as $column) {
            if (!Schema::hasColumn($table, $column)) return false;
        }
        return true;
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
