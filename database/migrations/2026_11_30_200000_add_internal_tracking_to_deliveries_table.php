<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('deliveries', 'internal_tracking_active')) {
            Schema::table('deliveries', function (Blueprint $table) {
                $table->boolean('internal_tracking_active')->default(false)->index();
                $table->timestamp('internal_tracking_started_at')->nullable();
                $table->timestamp('internal_tracking_ended_at')->nullable();
            });
            DB::table('deliveries')
                ->whereIn('status', ['pending', 'in_transit', 'arrived'])
                ->update(['internal_tracking_active' => true]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('deliveries', 'internal_tracking_active')) {
            Schema::table('deliveries', function (Blueprint $table) {
                $table->dropIndex(['internal_tracking_active']);
                $table->dropColumn([
                    'internal_tracking_active',
                    'internal_tracking_started_at',
                    'internal_tracking_ended_at',
                ]);
            });
        }
    }
};
