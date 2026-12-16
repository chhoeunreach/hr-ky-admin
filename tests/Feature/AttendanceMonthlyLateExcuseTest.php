<?php

namespace Tests\Feature;

use App\Http\Controllers\Web\AttendanceMonthlyController;
use App\Models\Branch;
use App\Models\OfficeTime;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AttendanceMonthlyLateExcuseTest extends TestCase
{
    private User $employee;

    public function createApplication()
    {
        $app = require __DIR__.'/../../bootstrap/app.php';
        $app->afterBootstrapping(\Illuminate\Foundation\Bootstrap\LoadConfiguration::class, function ($app) {
            $app['config']->set('database.default', 'sqlite');
            $app['config']->set('database.connections.sqlite.database', ':memory:');
        });
        $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp(); DB::purge('sqlite'); app()->setLocale('en');
        $this->travelTo(Carbon::parse('2026-10-30 12:00:00'));
        $this->actingAs((new User())->forceFill(['id' => 1, 'company_id' => 1, 'name' => 'HR']));
        Schema::create('companies', function (Blueprint $table) { $table->id(); $table->string('email'); $table->text('weekend'); });
        DB::table('companies')->insert(['id' => 1, 'email' => 'company@example.test', 'weekend' => '[]']);
        Schema::create('attendance_settings', function (Blueprint $table) { $table->id(); $table->string('slug'); $table->string('value')->nullable(); $table->boolean('status'); });
        Schema::create('attendances', function (Blueprint $table) {
            $table->id(); $table->integer('user_id'); $table->date('attendance_date');
            foreach (['check_in_at', 'check_out_at', 'night_checkin', 'night_checkout'] as $column) $table->string($column)->nullable();
            $table->boolean('attendance_status')->nullable();
        });
        Schema::create('leave_types', function (Blueprint $table) { $table->id(); $table->string('name'); $table->string('slug'); });
        DB::table('leave_types')->insert(['id' => 1, 'name' => 'Paid Leave', 'slug' => 'paid-leave']);
        Schema::create('leave_requests_master', function (Blueprint $table) {
            $table->id(); $table->integer('requested_by'); $table->integer('leave_type_id');
            $table->date('leave_from'); $table->date('leave_to'); $table->boolean('early_exit')->default(false);
            $table->string('status'); $table->string('reasons')->nullable(); $table->string('admin_remark')->nullable();
        });
        Schema::create('time_leaves', function (Blueprint $table) {
            $table->id(); $table->integer('requested_by'); $table->date('issue_date'); $table->string('status');
            foreach (['start_time', 'end_time', 'reasons', 'admin_remark'] as $column) $table->string($column)->nullable();
        });
        Schema::create('holidays', function (Blueprint $table) {
            $table->id(); $table->integer('company_id'); $table->boolean('is_active'); $table->string('event'); $table->date('event_date');
        });
        $this->employee = (new User())->forceFill(['id' => 20, 'name' => 'Employee', 'username' => 'EMP20', 'company_id' => 1]);
        $this->employee->setRelation('branch', (new Branch())->forceFill(['name' => 'Main']));
        $this->employee->setRelation('officeTime', (new OfficeTime())->forceFill(['opening_time' => '09:00:00', 'closing_time' => '17:00:00']));
    }

    private function late(string $date, int $approvedAttendance = 1): void
    {
        DB::table('attendances')->insert(['user_id' => 20, 'attendance_date' => $date, 'check_in_at' => '09:35:00', 'check_out_at' => '17:00:00', 'attendance_status' => $approvedAttendance]);
    }

    private function timeLeave(string $date, string $status, int $employeeId = 20): int
    {
        return DB::table('time_leaves')->insertGetId(['requested_by' => $employeeId, 'issue_date' => $date, 'status' => $status, 'start_time' => '09:00:00', 'end_time' => '10:00:00']);
    }

    private function leave(string $from, string $to, string $status): void
    {
        DB::table('leave_requests_master')->insert(['requested_by' => 20, 'leave_type_id' => 1, 'leave_from' => $from, 'leave_to' => $to, 'status' => $status]);
    }

    private function invoke(string $method, ...$arguments)
    {
        $controller = app(AttendanceMonthlyController::class);
        return (new \ReflectionMethod($controller, $method))->invoke($controller, ...$arguments);
    }

    private function row(): array
    {
        return $this->invoke('buildRows', collect([$this->employee]), Carbon::parse('2026-10-01'))->first();
    }

    public function test_all_rows_are_served_in_chunks_without_gaps_or_duplicates_for_equal_names(): void
    {
        \Illuminate\Support\Facades\Gate::before(fn () => true);
        Schema::create('users', function (Blueprint $table) {
            $table->id(); $table->integer('company_id'); $table->string('status'); $table->boolean('is_active'); $table->string('name'); $table->softDeletes();
            foreach (['email', 'employee_code', 'username', 'avatar', 'phone', 'branch_id', 'department_id', 'post_id', 'office_time_id', 'online_status'] as $column) $table->string($column)->nullable();
        });
        foreach (range(101, 130) as $id) DB::table('users')->insert(['id' => $id, 'company_id' => 1, 'status' => 'verified', 'is_active' => 1, 'name' => 'Same name']);

        $chunk = function (int $offset, int $limit): array {
            $request = \Illuminate\Http\Request::create('/', 'GET', ['month' => '2026-10', 'per_page' => 'all', 'offset' => $offset, 'limit' => $limit]);
            $html = app(AttendanceMonthlyController::class)->index($request)->getContent();
            preg_match_all('/data-monthly-employee-row="(\d+)"/', $html, $ids);
            preg_match_all('/monthly-row-number-value">(\d+)</', $html, $numbers);
            return [array_map('intval', $ids[1]), array_map('intval', $numbers[1])];
        };

        [$firstIds, $firstNumbers] = $chunk(0, 25);
        [$lastIds, $lastNumbers] = $chunk(25, 25);
        $this->assertSame(range(101, 130), [...$firstIds, ...$lastIds]);
        $this->assertSame(range(1, 30), [...$firstNumbers, ...$lastNumbers]);
        $this->assertSame([], $chunk(30, 25)[0]);
    }

    public function test_pending_review_and_approved_time_leave_exclude_only_their_days_from_late(): void
    {
        foreach (['pending', 'review', 'approved'] as $index => $status) {
            $date = '2026-10-0'.($index + 1); $this->late($date); $this->timeLeave($date, $status);
        }
        $row = $this->row();
        $this->assertSame(0, $row['totals']['late']);
        $this->assertSame(3, $row['totals']['present']);
        $this->assertSame(3, $row['excused_late_days']);
        $this->assertSame(1, $row['approved_late_requests']);
        $this->assertFalse($row['days'][0]['approved_late']);
        $this->assertFalse($row['days'][1]['approved_late']);
        $this->assertTrue($row['days'][2]['approved_late']);
        $this->assertSame(0, $row['late_minutes_total']);
        $this->assertSame(0, array_sum($row['late_breakdown']));
        $this->assertSame(0, array_sum($row['count_reduction']));
        foreach (array_slice($row['days'], 0, 3) as $day) {
            $this->assertSame('present', $day['status']);
            $this->assertStringContainsString('09:35', implode(' ', $day['details']));
        }
    }

    public function test_leave_requests_and_multi_day_approved_leave_exclude_late_for_each_matching_date(): void
    {
        foreach (range(1, 4) as $day) $this->late('2026-10-0'.$day);
        $this->leave('2026-09-30', '2026-10-02', 'approved');
        $this->leave('2026-10-03', '2026-10-03', 'pending');
        $this->leave('2026-10-04', '2026-10-04', 'review');
        $row = $this->row();
        $this->assertSame(0, $row['totals']['late']);
        $this->assertSame(4, $row['excused_late_days']);
        $this->assertSame(0, $row['effective_late_count']);
    }

    public function test_requests_on_other_days_do_not_cancel_unexcused_lates_or_reduction_exports(): void
    {
        foreach (range(1, 4) as $day) $this->late('2026-10-0'.$day);
        $this->timeLeave('2026-10-08', 'approved');
        $this->timeLeave('2026-10-08', 'approved');
        $row = $this->row();
        $this->assertSame(4, $row['totals']['late']);
        $this->assertSame(4, $row['effective_late_count']);
        $this->assertSame(0, $row['approved_late_requests']);
        $this->assertSame(140, $row['late_minutes_total']);
        $time = $this->invoke('reductionExportRows', collect([$row]), Carbon::parse('2026-10-01'));
        $count = $this->invoke('countReductionExportRows', collect([$row]), Carbon::parse('2026-10-01'));
        $this->assertCount(1, $time); $this->assertCount(1, $count);
        $this->assertEquals(31.2, $time[0][9]); $this->assertEquals(36, $count[0][9]);
        $this->assertStringContainsString('Over 3 late times: $30 final warning', $time[0][8]);
    }

    public function test_approved_time_leave_keeps_three_unexcused_lates_below_the_warning_threshold(): void
    {
        foreach (range(1, 4) as $day) $this->late('2026-10-0'.$day);
        $this->timeLeave('2026-10-01', 'approved');
        $row = $this->row();

        $this->assertSame(3, $row['effective_late_count']);
        $this->assertSame(105, $row['late_minutes_total']);
        foreach (['reductionExportRows' => 0.9, 'countReductionExportRows' => 4.5] as $method => $payment) {
            $export = $this->invoke($method, collect([$row]), Carbon::parse('2026-10-01'));
            $this->assertCount(1, $export);
            $this->assertEquals($payment, $export[0][9]);
            $this->assertStringNotContainsString('$30 final warning', $export[0][8]);
        }
    }

    public function test_reduction_starts_at_one_unexcused_late_and_excludes_approved_time_leave(): void
    {
        $this->late('2026-10-01');
        $this->late('2026-10-02');
        $this->timeLeave('2026-10-01', 'approved');
        $row = $this->row();
        $this->assertSame(1, $row['effective_late_count']);

        foreach (['reductionExportRows' => 0.3, 'countReductionExportRows' => 1.5] as $method => $payment) {
            $export = $this->invoke($method, collect([$row]), Carbon::parse('2026-10-01'));
            $this->assertCount(1, $export);
            $this->assertEquals($payment, $export[0][9]);
            $this->assertStringNotContainsString('$30 final warning', $export[0][8]);
        }

        $this->timeLeave('2026-10-02', 'approved');
        $row = $this->row();
        $this->assertSame(0, $row['effective_late_count']);
        foreach (['reductionExportRows', 'countReductionExportRows'] as $method) {
            $this->assertCount(0, $this->invoke($method, collect([$row]), Carbon::parse('2026-10-01')));
        }
    }

    public function test_four_unexcused_lates_add_one_warning_charge_after_approved_time_leave_is_excluded(): void
    {
        foreach (range(1, 5) as $day) $this->late('2026-10-0'.$day);
        $this->timeLeave('2026-10-01', 'approved');
        $row = $this->row();

        $this->assertSame(4, $row['effective_late_count']);
        $this->assertSame(140, $row['late_minutes_total']);
        foreach (['reductionExportRows' => 31.2, 'countReductionExportRows' => 36] as $method => $payment) {
            $export = $this->invoke($method, collect([$row]), Carbon::parse('2026-10-01'));
            $this->assertCount(1, $export);
            $this->assertEquals($payment, $export[0][9]);
            $this->assertSame(1, substr_count($export[0][8], '$30 final warning'));
        }
    }

    public function test_multiple_requests_on_one_day_are_excluded_once_without_a_second_monthly_subtraction(): void
    {
        foreach (range(1, 5) as $day) $this->late('2026-10-0'.$day);
        $this->timeLeave('2026-10-01', 'approved'); $this->timeLeave('2026-10-01', 'approved');
        $this->leave('2026-10-01', '2026-10-01', 'approved');
        $row = $this->row();
        $this->assertSame(1, $row['excused_late_days']);
        $this->assertSame(1, $row['approved_late_requests']);
        $this->assertSame(4, $row['totals']['late']);
        $this->assertSame(4, $row['effective_late_count']);
        $this->assertSame(4, array_sum($row['count_reduction']));
        $this->assertSame(1, collect($row['days'])->where('approved_late', true)->count());
    }

    public function test_reduction_other_column_lists_all_monthly_approved_time_leaves(): void
    {
        $this->late('2026-10-01');
        $this->timeLeave('2026-10-08', 'approved');
        $id = $this->timeLeave('2026-10-03', 'approved');
        DB::table('time_leaves')->where('id', $id)->update(['reasons' => '<p>Appointment</p>']);
        $id = $this->timeLeave('2026-10-03', 'approved');
        DB::table('time_leaves')->where('id', $id)->update(['start_time' => '14:00:00', 'end_time' => '15:00:00']);
        $this->timeLeave('2026-10-04', 'pending');
        $this->timeLeave('2026-10-05', 'review');
        $this->timeLeave('2026-10-06', 'rejected');
        $this->timeLeave('2026-10-07', 'approved', 21);
        $this->timeLeave('2026-09-30', 'approved');
        $this->timeLeave('2026-11-01', 'approved');

        $row = $this->row();
        $expected = "2026-10-03 09:00 - 10:00 - Appointment\n2026-10-03 14:00 - 15:00\n2026-10-08 09:00 - 10:00";
        foreach (['reductionExportRows', 'countReductionExportRows'] as $method) {
            $export = $this->invoke($method, collect([$row]), Carbon::parse('2026-10-01'));
            $this->assertCount(1, $export);
            $this->assertSame($expected, $export[0][12]);
            $this->assertSame('Oct-26', $export[0][13]);
        }
    }

    public function test_reduction_other_column_is_blank_without_approved_time_leave(): void
    {
        $this->late('2026-10-01');
        $this->timeLeave('2026-10-03', 'pending');
        $row = $this->row();
        foreach (['reductionExportRows', 'countReductionExportRows'] as $method) {
            $export = $this->invoke($method, collect([$row]), Carbon::parse('2026-10-01'));
            $this->assertCount(1, $export);
            $this->assertSame('', $export[0][12]);
        }
    }

    public function test_display_export_places_approved_time_leave_immediately_after_late(): void
    {
        $this->employee->setRelation('department', null);
        $this->employee->setRelation('post', null);
        $this->late('2026-10-03');
        $this->timeLeave('2026-10-03', 'approved');
        $row = $this->row();
        [$headings, $rows] = $this->invoke('monthlyAttendanceDisplayExportTable', collect([$row]), Carbon::parse('2026-10-01'));
        $lateIndex = array_search(__('index.late'), $headings, true);

        $this->assertSame(__('index.approved_time_leave'), $headings[$lateIndex + 1]);
        $this->assertSame(1, $rows[0][$lateIndex + 1]);
        $this->assertCount(count($headings), $rows[0]);
    }

    public function test_approved_late_button_contains_matching_dates_and_leave_details(): void
    {
        $this->late('2026-10-01');
        $this->late('2026-10-02');
        $this->timeLeave('2026-10-01', 'approved');
        $this->timeLeave('2026-10-02', 'pending');
        $row = $this->row();
        $template = file_get_contents(resource_path('views/admin/attendance/partials/monthly-rows.blade.php'));
        preg_match('/data-approved-late-days="[^"]*"/', $template, $match);
        $html = \Illuminate\Support\Facades\Blade::render($match[0], ['row' => $row]);
        preg_match('/data-approved-late-days="([^"]*)"/', $html, $payload);
        $days = json_decode(html_entity_decode($payload[1], ENT_QUOTES, 'UTF-8'), true, 512, JSON_THROW_ON_ERROR);

        $this->assertCount($row['approved_late_requests'], $days);
        $this->assertSame('2026-10-01', $days[0]['date']);
        $this->assertStringContainsString('Approved time leave', implode(' ', $days[0]['details']));
        $this->assertNotEmpty($days[0]['detail_url']);
    }

    public function test_employee_attendance_detail_renders_tl_for_approved_leave_only(): void
    {
        $template = file_get_contents(resource_path('views/admin/attendance/show.blade.php'));
        $helpersStart = strpos($template, '            $isDayOffLeave =');
        $helpersEnd = strpos($template, '            $detailCardStats =', $helpersStart);
        $helpers = substr($template, $helpersStart, $helpersEnd - $helpersStart);
        $logicStart = strpos($template, "                                        \$totalMinutes += \$attendance['worked_hour'];");
        $logicEnd = strpos($template, '@endphp', $logicStart);
        $logic = substr($template, $logicStart, $logicEnd - $logicStart);
        preg_match('/@if\(\$attendanceLateExcused && !\$attendanceRejected\).*?@endif/s', $template, $badge);
        $fragment = '@php '.$helpers.$logic.' @endphp'.$badge[0];

        foreach (['approved' => 'TL', 'pending' => 'L', 'rejected' => 'L'] as $status => $expected) {
            foreach (['check_in_at', 'night_checkin'] as $checkInColumn) {
                $html = \Illuminate\Support\Facades\Blade::render($fragment, [
                    'leaveRequestsByDate' => [],
                    'timeLeavesByDate' => ['2026-10-03' => (object) ['status' => $status]],
                    'dayData' => ['attendance_date' => '2026-10-03'],
                    'attendance' => ['worked_hour' => 0, $checkInColumn => '09:16:00', 'attendance_status' => 1, 'opening_time' => '09:00:00', 'closing_time' => '17:00:00'],
                    'userDetail' => $this->employee,
                    'totalMinutes' => 0,
                    'printRemark' => null,
                    'formatRuleMinutes' => fn ($minutes) => $minutes.'m',
                    'statusBadge' => fn ($code, ...$unused) => $code,
                ]);
                $this->assertSame('<span class="attendance-overlay-badge">'.$expected.'</span>', trim($html));
            }
        }
    }

    public function test_employee_detail_preserves_approved_leave_when_another_request_is_pending(): void
    {
        $this->timeLeave('2026-10-03', 'approved');
        $this->timeLeave('2026-10-03', 'pending');
        $this->leave('2026-10-03', '2026-10-03', 'approved');
        $this->leave('2026-10-03', '2026-10-03', 'pending');
        $reflection = new \ReflectionClass(\App\Http\Controllers\Web\AttendanceController::class);
        $controller = $reflection->newInstanceWithoutConstructor();
        foreach (['getEmployeeTimeLeavesByDate', 'getEmployeeLeaveRequestsByDate'] as $method) {
            $requests = $reflection->getMethod($method)->invoke($controller, 20, ['date_in_bs' => false, 'year' => 2026, 'month' => 10]);
            $this->assertSame('approved', $requests['2026-10-03']->status);
        }
    }

    public function test_reduction_counts_exactly_sixteen_minutes_after_opening(): void
    {
        foreach (['09:15:59', '09:16:00', '09:16:01'] as $index => $time) {
            $date = '2026-10-0'.($index + 1);
            $this->late($date);
            DB::table('attendances')->where('attendance_date', $date)->update(['check_in_at' => $time]);
        }
        $row = $this->row();
        $this->assertSame('present', $row['days'][0]['status']);
        $this->assertSame('late', $row['days'][1]['status']);
        $this->assertSame('late', $row['days'][2]['status']);
        $this->assertSame(2, $row['effective_late_count']);
        foreach (['reductionExportRows' => 0.2, 'countReductionExportRows' => 1.0] as $method => $expected) {
            $export = $this->invoke($method, collect([$row]), Carbon::parse('2026-10-01'));
            $this->assertCount(1, $export);
            $this->assertEquals($expected, $export[0][9]);
        }
    }

    public function test_employee_detail_reduction_counts_sixteen_minutes_and_excludes_only_approved_dates(): void
    {
        $reflection = new \ReflectionClass(\App\Http\Controllers\Web\AttendanceController::class);
        $controller = $reflection->newInstanceWithoutConstructor();
        $details = collect(range(1, 4))->map(fn ($day) => [
            'attendance_date' => '2026-10-0'.$day,
            'data' => [['check_in_at' => '09:16:00', 'attendance_status' => 1]],
        ]);
        $method = $reflection->getMethod('buildCountReductionWarning');
        $result = $method->invoke($controller, $details, $this->employee, []);
        $this->assertSame(4, $result['effective_late_count']);
        $this->assertSame(32.0, $result['amount']);

        $result = $method->invoke($controller, $details, $this->employee, [
            '2026-10-01' => (object) ['status' => 'approved'],
            '2026-10-08' => (object) ['status' => 'approved'],
        ]);
        $this->assertSame(3, $result['total_late']);
        $this->assertSame(3, $result['effective_late_count']);
        $this->assertSame(1.5, $result['amount']);
    }

    public function test_rejected_cancelled_and_other_employees_requests_do_not_excuse_lateness(): void
    {
        $this->late('2026-10-01'); $this->late('2026-10-02');
        $this->timeLeave('2026-10-01', 'rejected'); $this->timeLeave('2026-10-02', 'cancelled');
        $this->leave('2026-10-01', '2026-10-02', 'rejected');
        $this->timeLeave('2026-10-01', 'approved', 21);
        $row = $this->row();
        $this->assertSame(2, $row['totals']['late']);
        $this->assertSame(0, $row['excused_late_days']);
        $this->assertSame(2, $row['effective_late_count']);
    }

    public function test_rejected_request_makes_the_day_count_as_late_again(): void
    {
        $this->late('2026-10-01'); $id = $this->timeLeave('2026-10-01', 'pending');
        $this->assertSame(0, $this->row()['totals']['late']);
        DB::table('time_leaves')->where('id', $id)->update(['status' => 'rejected']);
        $this->assertSame(1, $this->row()['totals']['late']);
    }

    public function test_a_request_does_not_create_present_attendance_or_override_rejected_attendance(): void
    {
        $this->leave('2026-10-01', '2026-10-01', 'pending');
        $this->leave('2026-10-02', '2026-10-02', 'approved');
        $this->late('2026-10-03', 0); $this->timeLeave('2026-10-03', 'approved');
        $row = $this->row();
        $this->assertSame('absent', $row['days'][0]['status']);
        $this->assertSame('leave', $row['days'][1]['status']);
        $this->assertSame('absent', $row['days'][2]['status']);
        $this->assertSame(0, $row['totals']['present']);
    }
}
