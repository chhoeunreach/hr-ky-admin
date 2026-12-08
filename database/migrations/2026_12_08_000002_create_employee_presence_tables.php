<?php

use App\Models\AppSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Current work-hours presence of each employee (one row per employee).
        if (! Schema::hasTable('employee_presence_states')) {
            Schema::create('employee_presence_states', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->unique();
                $table->unsignedBigInteger('attendance_id')->nullable();
                // inside | outside | unknown
                $table->string('status', 20)->default('unknown');
                $table->timestamp('outside_since')->nullable();
                $table->timestamp('outside_alerted_at')->nullable();
                $table->string('exempt_reason', 40)->nullable();
                $table->timestamp('signal_lost_alerted_at')->nullable();
                $table->timestamp('last_ping_at')->nullable()->index();
                $table->decimal('last_latitude', 10, 7)->nullable();
                $table->decimal('last_longitude', 10, 7)->nullable();
                $table->float('last_accuracy')->nullable();
                $table->unsignedInteger('last_distance_m')->nullable();
                $table->unsignedInteger('allowed_radius_m')->nullable();
                $table->timestamps();
            });
        }

        // History: left zone, returned, signal lost / restored.
        if (! Schema::hasTable('employee_presence_events')) {
            Schema::create('employee_presence_events', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->unsignedBigInteger('attendance_id')->nullable();
                $table->string('event_type', 30)->index();
                $table->timestamp('occurred_at')->index();
                $table->decimal('latitude', 10, 7)->nullable();
                $table->decimal('longitude', 10, 7)->nullable();
                $table->unsignedInteger('distance_m')->nullable();
                $table->unsignedInteger('outside_minutes')->nullable();
                $table->string('exempt_reason', 40)->nullable();
                $table->timestamp('telegram_sent_at')->nullable();
                $table->timestamps();
            });
        }

        // Off until an admin turns it on (after telling employees).
        if (Schema::hasTable('app_settings')) {
            AppSetting::firstOrCreate(
                ['slug' => 'presence-tracking'],
                [
                    'name' => 'work hours presence tracking',
                    'status' => 0,
                    'value' => json_encode(['grace_minutes' => 10, 'signal_lost_minutes' => 15]),
                ]
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_presence_events');
        Schema::dropIfExists('employee_presence_states');

        if (Schema::hasTable('app_settings')) {
            AppSetting::where('slug', 'presence-tracking')->delete();
        }
    }
};
