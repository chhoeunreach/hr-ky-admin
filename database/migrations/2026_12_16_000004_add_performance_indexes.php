<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Live presence page: users with an open attendance in the last 24h.
        Schema::table('attendances', function (Blueprint $table) {
            $table->index(['company_id', 'check_out_at', 'attendance_date'], 'att_perf_open_idx');
        });

        // Attendance log filters by employee and newest-first ordering.
        Schema::table('attendance_logs', function (Blueprint $table) {
            $table->index(['employee_id', 'id'], 'att_logs_perf_employee_idx');
        });

        // Presence event history filters by user + time and by review queue + time.
        Schema::table('employee_presence_events', function (Blueprint $table) {
            $table->index(['user_id', 'occurred_at'], 'presence_user_time_idx');
            $table->index(['review_status', 'occurred_at', 'id'], 'presence_review_time_idx');
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropIndex('att_perf_open_idx');
        });
        Schema::table('attendance_logs', function (Blueprint $table) {
            $table->dropIndex('att_logs_perf_employee_idx');
        });
        Schema::table('employee_presence_events', function (Blueprint $table) {
            $table->dropIndex('presence_user_time_idx');
            $table->dropIndex('presence_review_time_idx');
        });
    }
};
