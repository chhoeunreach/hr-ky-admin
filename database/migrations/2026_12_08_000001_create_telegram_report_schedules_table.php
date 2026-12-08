<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('telegram_report_schedules')) {
            return;
        }

        Schema::create('telegram_report_schedules', function (Blueprint $table) {
            $table->id();
            $table->string('name', 191);
            // attendance_summary | sell_out_summary | pending_approvals | delivery_branch_route_summary | executive_all_in_one
            $table->string('report_type', 60);
            $table->string('branch_scope', 20)->default('all'); // 'all' | 'specific'
            $table->json('branch_ids')->nullable();
            $table->json('channel_ids'); // array of telegram_groups.id
            $table->string('schedule_type', 20); // 'hourly' | 'daily' | 'weekly' | 'monthly'
            $table->unsignedTinyInteger('interval_hours')->nullable(); // e.g. 1, 2, 4, 6
            $table->string('send_time', 5)->default('09:30'); // HH:MM
            $table->json('days_of_week')->nullable(); // ISO-8601: 1=Mon .. 7=Sun
            $table->unsignedTinyInteger('day_of_month')->nullable(); // 1..28, or 31 = last day of month
            $table->boolean('is_last_day_of_month')->default(false);
            $table->boolean('is_silent')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_sent_at')->nullable();
            $table->string('last_status', 20)->nullable(); // 'success' | 'failed'
            $table->text('last_error')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();

            $table->index(['is_active', 'schedule_type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('telegram_report_schedules');
    }
};
