<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('employee_presence_states')) {
            Schema::create('employee_presence_states', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->unique();
                $table->unsignedBigInteger('attendance_id')->nullable();
                $table->string('status', 20)->default('unknown');
                $table->timestamp('outside_since')->nullable();
                $table->timestamp('outside_alerted_at')->nullable();
                $table->timestamp('last_ping_at')->nullable();
                $table->double('last_latitude')->nullable();
                $table->double('last_longitude')->nullable();
                $table->unsignedInteger('last_distance_m')->nullable();
                $table->unsignedInteger('allowed_radius_m')->nullable();
                $table->timestamp('signal_lost_alerted_at')->nullable();
                $table->timestamps();
                $table->index(['status', 'last_ping_at']);
            });
        }
        if (!Schema::hasTable('employee_presence_events')) {
            Schema::create('employee_presence_events', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('attendance_id')->nullable();
                $table->string('event_type', 40);
                $table->timestamp('occurred_at');
                $table->double('latitude')->nullable();
                $table->double('longitude')->nullable();
                $table->unsignedInteger('distance_m')->nullable();
                $table->unsignedInteger('outside_minutes')->nullable();
                $table->timestamp('telegram_sent_at')->nullable();
                $table->timestamps();
                $table->index(['occurred_at', 'event_type']);
            });
        }
        if (Schema::hasTable('app_settings')) {
            DB::table('app_settings')->updateOrInsert(
                ['slug' => 'presence-tracking'],
                ['name' => 'Work-hours presence tracking', 'status' => 0,
                 'value' => json_encode(['grace_minutes' => 0, 'signal_lost_minutes' => 30,
                     'ping_interval_seconds' => 180, 'heartbeat_seconds' => 900,
                     'min_distance_meters' => 100, 'respect_approved_leave' => true,
                     'respect_days_off' => true, 'working_hours_only' => true]),
                 'updated_at' => now(), 'created_at' => now()]
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_presence_events');
        Schema::dropIfExists('employee_presence_states');
        if (Schema::hasTable('app_settings')) DB::table('app_settings')->where('slug', 'presence-tracking')->delete();
    }
};
