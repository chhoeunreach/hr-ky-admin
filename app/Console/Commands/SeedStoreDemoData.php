<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Fills one employee's account with believable demo data for store
 * screenshots and reviewer access: attendance history, approved leave,
 * paid payslips, feed posts with reactions and comments, and an HR chat reply.
 *
 * Every row it inserts is recorded in storage/app/store-demo/{username}.json.
 * Running it again first deletes those rows and then creates them again, so the
 * demo data can be remade at any time. Rows that people created themselves are
 * never touched. Use --purge to delete the demo rows without creating new ones.
 */
class SeedStoreDemoData extends Command
{
    protected $signature = 'demo:seed-store-data
        {username=KY0001 : Username of the demo employee}
        {--months=2 : Months of attendance history and payslips}
        {--purge : Only delete the demo data created earlier}
        {--force : Do not ask for confirmation}';

    protected $description = 'Create (or remake) demo data for one employee, for store screenshots and reviewers';

    private const MARKER_DIR = 'store-demo';

    /** @var array<string, list<int>> Inserted row ids, by table. */
    private array $created = [];

    /** @var array<string, list<string>> */
    private array $columns = [];

    public function handle(): int
    {
        $username = (string) $this->argument('username');
        $user = DB::table('users')->where('username', $username)->first();
        if (!$user) {
            $this->error("No user with username {$username}.");
            return self::FAILURE;
        }

        $purgeOnly = (bool) $this->option('purge');
        $months = max(1, min(6, (int) $this->option('months')));
        $action = $purgeOnly ? 'delete the demo data of' : 'remake the demo data of';
        $this->warn('Database: ' . config('database.connections.' . config('database.default') . '.database')
            . ' (' . config('app.url') . ')');
        if (!$this->option('force')
            && !$this->confirm("This will {$action} {$username} ({$user->name}). Continue?")) {
            return self::FAILURE;
        }

        DB::transaction(function () use ($user, $username, $months, $purgeOnly) {
            $removed = $this->purge($username);
            $this->info("Removed {$removed} earlier demo rows.");
            if ($purgeOnly) {
                return;
            }

            $this->seedAttendanceAndLeave($user, $months);
            $this->seedPayslips($user, $months);
            $this->seedFeed($user);
            $this->seedChat($user);
        });
        // Touch the record file only once the transaction has committed.
        if ($purgeOnly) {
            Storage::delete($this->recordPath($username));
        } else {
            $this->writeRecord($username);
            foreach ($this->created as $table => $ids) {
                $this->line(sprintf('  %-24s %d rows', $table, count($ids)));
            }
        }
        $this->info('Done.');

        return self::SUCCESS;
    }

    // ------------------------------------------------------------------
    // Attendance and leave
    // ------------------------------------------------------------------

    private function seedAttendanceAndLeave(object $user, int $months): void
    {
        $shift = $user->office_time_id
            ? DB::table('office_times')->where('id', $user->office_time_id)->first()
            : null;
        $opening = Carbon::parse($shift->opening_time ?? '08:00:00');
        $closing = Carbon::parse($shift->closing_time ?? '17:00:00');

        $start = now()->startOfMonth()->subMonths($months - 1);
        $end = now()->subDay();
        $workDays = [];
        foreach (CarbonPeriod::create($start, $end) as $day) {
            if (!$day->isWeekend()) {
                $workDays[] = $day->copy();
            }
        }

        $holidays = Schema::hasTable('holidays')
            ? DB::table('holidays')->whereBetween('event_date', [$start->toDateString(), $end->toDateString()])
                ->pluck('event_date')->map(fn ($d) => Carbon::parse($d)->toDateString())->all()
            : [];
        $existing = DB::table('attendances')->where('user_id', $user->id)
            ->whereBetween('attendance_date', [$start->toDateString(), $end->toDateString()])
            ->pluck('attendance_date')->map(fn ($d) => Carbon::parse($d)->toDateString())->all();

        // Fixed, varied pattern: a few late days, one absence, one approved leave.
        $count = count($workDays);
        $leaveDay = $workDays[intdiv($count, 3)] ?? null;
        $absentDay = $workDays[intdiv($count * 2, 3)] ?? null;
        $lateIndexes = [2, 9, 17, 26, 34];

        foreach ($workDays as $index => $day) {
            $date = $day->toDateString();
            if (in_array($date, $holidays, true) || in_array($date, $existing, true)) {
                continue;
            }
            if (($leaveDay && $leaveDay->isSameDay($day)) || ($absentDay && $absentDay->isSameDay($day))) {
                continue;
            }

            $late = in_array($index, $lateIndexes, true);
            $checkIn = $opening->copy()->addMinutes($late ? 8 + ($index % 15) : -15 + ($index % 12));
            $checkOut = $closing->copy()->addMinutes(($index * 7) % 35);
            $worked = $checkIn->diffInMinutes($checkOut);
            $scheduled = $opening->diffInMinutes($closing);

            $this->insert('attendances', [
                'user_id' => $user->id,
                'company_id' => $user->company_id,
                'attendance_date' => $date,
                'check_in_at' => $checkIn->format('H:i:s'),
                'check_out_at' => $checkOut->format('H:i:s'),
                'attendance_status' => 1,
                'check_in_type' => 'qr',
                'check_out_type' => 'qr',
                'worked_hour' => $worked,
                'overtime' => max(0, $worked - $scheduled),
                'undertime' => max(0, $scheduled - $worked),
                'office_time_id' => $user->office_time_id,
                'created_by' => $user->id,
                'created_at' => $day->copy()->setTimeFrom($checkIn),
                'updated_at' => $day->copy()->setTimeFrom($checkOut),
            ]);
        }

        if ($leaveDay) {
            $leaveType = DB::table('leave_types')->where('company_id', $user->company_id)
                ->when(Schema::hasColumn('leave_types', 'is_active'), fn ($q) => $q->where('is_active', 1))
                ->orderBy('id')->first();
            if ($leaveType) {
                $this->insert('leave_requests_master', [
                    'leave_type_id' => $leaveType->id,
                    'no_of_days' => 1,
                    'leave_requested_date' => $leaveDay->copy()->subDays(5)->setTime(9, 15),
                    'leave_from' => $leaveDay->copy()->startOfDay(),
                    'leave_to' => $leaveDay->copy()->endOfDay(),
                    'status' => 'approved',
                    'reasons' => 'Family event.',
                    'admin_remark' => 'Approved. Enjoy your day.',
                    'company_id' => $user->company_id,
                    'requested_by' => $user->id,
                    'branch_id' => $user->branch_id,
                    'department_id' => $user->department_id,
                    'created_at' => $leaveDay->copy()->subDays(5)->setTime(9, 15),
                    'updated_at' => $leaveDay->copy()->subDays(4)->setTime(10, 0),
                ]);
            } else {
                $this->warn('No active leave type for this company: skipped the full-day leave.');
            }
        }

        // A short time leave that HR approved, a week ago.
        $timeLeaveDay = collect($workDays)->last(fn ($d) => $d->lt(now()->subDays(6)));
        if ($timeLeaveDay) {
            $this->insert('time_leaves', [
                'issue_date' => $timeLeaveDay->toDateString(),
                'start_time' => '15:00:00',
                'end_time' => '17:00:00',
                'status' => 'approved',
                'reasons' => 'Doctor appointment.',
                'admin_remark' => 'Approved.',
                'requested_by' => $user->id,
                'branch_id' => $user->branch_id,
                'department_id' => $user->department_id,
                'created_at' => $timeLeaveDay->copy()->subDays(2)->setTime(8, 40),
                'updated_at' => $timeLeaveDay->copy()->subDay()->setTime(9, 5),
            ]);
        }
    }

    // ------------------------------------------------------------------
    // Payslips
    // ------------------------------------------------------------------

    private function seedPayslips(object $user, int $months): void
    {
        $basic = 650.0;
        for ($i = $months; $i >= 1; $i--) {
            $from = now()->startOfMonth()->subMonths($i);
            $to = $from->copy()->endOfMonth();
            $exists = DB::table('employee_payslips')->where('employee_id', $user->id)
                ->whereDate('salary_from', $from->toDateString())->exists();
            if ($exists) {
                continue;
            }

            $totalDays = $from->daysInMonth;
            $weekends = collect(CarbonPeriod::create($from, $to))->filter->isWeekend()->count();
            $bonus = $i === 1 ? 20.0 : 0.0;
            $this->insert('employee_payslips', [
                'employee_id' => $user->id,
                'status' => 'paid',
                'paid_on' => $to->copy()->addDays(3)->toDateString(),
                'salary_cycle' => 'monthly',
                'salary_from' => $from->toDateString(),
                'salary_to' => $to->toDateString(),
                'gross_salary' => $basic + $bonus,
                'tds' => 0,
                'advance_salary' => 0,
                'tada' => 0,
                'bonus' => $bonus,
                'net_salary' => $basic + $bonus,
                'total_days' => $totalDays,
                'present_days' => $totalDays - $weekends - 1,
                'absent_days' => 0,
                'leave_days' => 1,
                'weekends' => $weekends,
                'holidays' => 0,
                'is_bs_enabled' => 0,
                'include_tada' => 0,
                'include_advance_salary' => 0,
                'remark' => 'Monthly salary',
                'created_by' => $user->id,
                'created_at' => $to->copy()->addDays(2)->setTime(10, 0),
                'updated_at' => $to->copy()->addDays(3)->setTime(10, 0),
            ]);
        }
    }

    // ------------------------------------------------------------------
    // Feed and chat
    // ------------------------------------------------------------------

    private function seedFeed(object $user): void
    {
        if (!Schema::hasTable('social_posts')) {
            return;
        }
        $colleagues = DB::table('users')->where('company_id', $user->company_id)->where('id', '!=', $user->id)
            ->when(Schema::hasColumn('users', 'is_active'), fn ($q) => $q->where('is_active', 1))
            ->when(Schema::hasColumn('users', 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))
            ->orderBy('id')->limit(4)->get();
        $authors = $colleagues->isEmpty() ? collect([$user]) : $colleagues;
        $people = $colleagues->concat([$user]);

        $posts = [
            ['Welcome to our new team members in the Sales department! Please say hello and help them settle in.', 'ocean', true, 6],
            ['Reminder: the monthly team meeting is this Friday at 9:00 AM in the main office.', 'midnight', false, 4],
            ['Thank you everyone for the great work on the year-end inventory. We finished two days early!', 'forest', false, 2],
            ['Happy Friday! Remember to submit your expense claims before the end of the month.', 'sunset', false, 1],
        ];
        $comments = ['Welcome aboard!', 'Thanks for the reminder.', 'Great job, team!', 'Noted, thank you.'];
        $reactions = ['like', 'love', 'like', 'wow'];

        foreach ($posts as $n => [$body, $background, $announcement, $daysAgo]) {
            $author = $authors[$n % $authors->count()];
            $at = now()->subDays($daysAgo)->setTime(9 + $n, 10 * $n);
            $postId = $this->insert('social_posts', [
                'user_id' => $author->id,
                'company_id' => $user->company_id,
                'visibility' => 'company',
                'body' => $body,
                'media_type' => 'text',
                'background' => $background,
                'is_announcement' => $announcement ? 1 : 0,
                'created_at' => $at,
                'updated_at' => $at,
            ]);

            foreach ($people as $k => $person) {
                if ($person->id === $author->id) {
                    continue;
                }
                $this->insert('social_reactions', [
                    'social_post_id' => $postId,
                    'user_id' => $person->id,
                    'reaction' => $reactions[($n + $k) % count($reactions)],
                    'created_at' => $at->copy()->addMinutes(15 + $k),
                    'updated_at' => $at->copy()->addMinutes(15 + $k),
                ]);
            }
            $commenter = $people->first(fn ($p) => $p->id !== $author->id);
            if ($commenter) {
                $this->insert('social_comments', [
                    'social_post_id' => $postId,
                    'user_id' => $commenter->id,
                    'body' => $comments[$n],
                    'created_at' => $at->copy()->addMinutes(40),
                    'updated_at' => $at->copy()->addMinutes(40),
                ]);
            }
        }
    }

    private function seedChat(object $user): void
    {
        if (!Schema::hasTable('chat_conversations')) {
            return;
        }
        $conversation = DB::table('chat_conversations')->where('user_id', $user->id)
            ->when(Schema::hasColumn('chat_conversations', 'peer_user_id'), fn ($q) => $q->whereNull('peer_user_id'))
            ->orderBy('id')->first();
        if (!$conversation) {
            $this->warn('No HR chat for this employee yet: send one message from the app first, then run again.');
            return;
        }
        $adminId = $conversation->admin_id ?? null;
        if (!$adminId) {
            return;
        }

        $at = now()->subMinutes(2);
        $this->insert('chat_messages', [
            'conversation_id' => $conversation->id,
            'sender_type' => 'admin',
            'sender_id' => $adminId,
            'message_type' => 'text',
            'message' => 'Hi! Thanks for letting us know. Your time leave request has been received and we will review it today.',
            'is_read_by_admin' => 1,
            'is_read_by_user' => 0,
            'created_at' => $at,
            'updated_at' => $at,
        ]);
        DB::table('chat_conversations')->where('id', $conversation->id)->update(['last_message_at' => $at]);
    }

    // ------------------------------------------------------------------
    // Bookkeeping
    // ------------------------------------------------------------------

    /** Insert the columns that exist on this database and record the new id. */
    private function insert(string $table, array $row): int
    {
        $this->columns[$table] ??= Schema::getColumnListing($table);
        $id = (int) DB::table($table)->insertGetId(array_intersect_key($row, array_flip($this->columns[$table])));
        $this->created[$table][] = $id;

        return $id;
    }

    /** Delete the rows recorded by an earlier run (children before parents). */
    private function purge(string $username): int
    {
        $path = $this->recordPath($username);
        if (!Storage::exists($path)) {
            return 0;
        }
        $record = json_decode((string) Storage::get($path), true) ?: [];
        $order = ['chat_messages', 'social_comments', 'social_reactions', 'social_posts',
            'employee_payslips', 'time_leaves', 'leave_requests_master', 'attendances'];
        $removed = 0;
        foreach ($order as $table) {
            $ids = $record[$table] ?? [];
            if ($ids && Schema::hasTable($table)) {
                $removed += DB::table($table)->whereIn('id', $ids)->delete();
            }
        }

        return $removed;
    }

    private function writeRecord(string $username): void
    {
        Storage::put($this->recordPath($username), json_encode($this->created, JSON_PRETTY_PRINT));
    }

    private function recordPath(string $username): string
    {
        return self::MARKER_DIR . '/' . preg_replace('/[^A-Za-z0-9_-]/', '_', $username) . '.json';
    }
}
