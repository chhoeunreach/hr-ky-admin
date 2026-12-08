<?php

use App\Models\AppSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('employee_session_events')) {
            Schema::create('employee_session_events', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                // device_switch: a login from a different phone than the last one.
                $table->string('event_type', 40)->index();
                $table->string('from_device_key', 64)->nullable();
                $table->string('from_device_name')->nullable();
                $table->string('to_device_key', 64)->nullable();
                $table->string('to_device_name')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->decimal('latitude', 10, 7)->nullable();
                $table->decimal('longitude', 10, 7)->nullable();
                $table->boolean('is_suspicious')->default(false)->index();
                $table->json('reasons')->nullable();
                $table->timestamp('telegram_sent_at')->nullable();
                $table->timestamp('occurred_at')->index();
                $table->timestamps();
            });
        }

        // "One phone per account" toggle, off until an admin turns it on.
        if (Schema::hasTable('app_settings')) {
            AppSetting::firstOrCreate(
                ['slug' => 'single-device-login'],
                ['name' => 'single device login', 'status' => 0]
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_session_events');

        if (Schema::hasTable('app_settings')) {
            AppSetting::where('slug', 'single-device-login')->delete();
        }
    }
};
