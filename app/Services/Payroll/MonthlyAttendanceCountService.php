<?php

namespace App\Services\Payroll;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** How many days each employee came early, came late, left early or scanned out after the shift ended. */
class MonthlyAttendanceCountService
{
    private const EMPTY = ['early' => 0, 'late' => 0, 'early_out' => 0, 'late_scan' => 0];

    public function __construct(private PayrollRuleService $rules) {}

    /** @return array<int, array{early: int, late: int, early_out: int, late_scan: int}> */
    public function counts(string $month, iterable $employeeIds): array
    {
        $employeeIds = collect($employeeIds)->map(fn ($id) => (int) $id)->filter()->unique()->values();
        if ($employeeIds->isEmpty()) return [];
        $start = Carbon::createFromFormat('!Y-m', $month)->startOfMonth();
        $shifts = DB::table('office_times')->get(['id', 'opening_time', 'closing_time'])->keyBy('id');
        $shiftIds = DB::table('users')->whereIn('id', $employeeIds)->pluck('office_time_id', 'id');
        $days = DB::table('attendances')->whereIn('user_id', $employeeIds)->where('attendance_status', 1)
            ->whereBetween('attendance_date', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()])
            ->get(['user_id', 'attendance_date', 'check_in_at', 'check_out_at', 'night_checkin', 'night_checkout', 'office_time_id'])
            ->groupBy(fn ($row) => $row->user_id.'|'.substr($row->attendance_date, 0, 10));

        // A check-in up to this many seconds after opening is not late.
        $grace = $this->rules->get('late_minutes') * 60;
        $counts = array_fill_keys($employeeIds->all(), self::EMPTY);
        foreach ($days as $rows) {
            $first = $last = null;
            foreach ($rows as $row) {
                $shift = $shifts[$row->office_time_id ?: ($shiftIds[$row->user_id] ?? 0)] ?? null;
                if (!$shift?->opening_time || !$shift->closing_time) continue;
                $opening = $this->moment($row->attendance_date, $shift->opening_time);
                $closing = $this->moment($row->attendance_date, $shift->closing_time);
                if ($closing->lte($opening)) $closing->addDay();
                $in = $this->moment($row->attendance_date, $row->check_in_at ?: $row->night_checkin);
                $out = $this->moment($row->attendance_date, $row->check_out_at ?: $row->night_checkout);
                if ($in && $out && $out->lt($in)) $out->addDay();
                // With a split shift, the day starts at the first scan and ends at the last one.
                if ($in && (!$first || $in->lt($first[0]))) $first = [$in, $opening];
                if ($out && (!$last || $out->gt($last[0]))) $last = [$out, $closing];
            }
            $count = &$counts[(int) $rows->first()->user_id];
            if ($first) {
                $seconds = $first[0]->getTimestamp() - $first[1]->getTimestamp();
                if ($seconds < 0) $count['early']++;
                elseif ($seconds > $grace) $count['late']++;
            }
            if ($last) {
                if ($last[0]->lt($last[1])) $count['early_out']++;
                elseif ($last[0]->gt($last[1])) $count['late_scan']++;
            }
            unset($count);
        }
        return $counts;
    }

    private function moment(string $date, ?string $time): ?Carbon
    {
        if (!$time) return null;
        return Carbon::parse(preg_match('/^\d{1,2}:\d{2}/', $time) ? substr($date, 0, 10).' '.$time : $time);
    }
}
