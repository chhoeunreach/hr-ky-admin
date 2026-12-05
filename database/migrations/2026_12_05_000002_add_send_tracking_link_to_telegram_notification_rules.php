<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('telegram_notification_rules') && !Schema::hasColumn('telegram_notification_rules', 'send_tracking_link')) {
            Schema::table('telegram_notification_rules', function (Blueprint $table) {
                $table->boolean('send_tracking_link')->default(true)->after('send_selfie');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('telegram_notification_rules', 'send_tracking_link')) {
            Schema::table('telegram_notification_rules', function (Blueprint $table) {
                $table->dropColumn('send_tracking_link');
            });
        }
    }
};
