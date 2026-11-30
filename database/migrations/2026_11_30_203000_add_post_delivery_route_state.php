<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('deliveries', 'internal_tracking_status')) {
            Schema::table('deliveries', function (Blueprint $table) {
                $table->string('internal_tracking_status', 30)->default('delivering');
                $table->unsignedBigInteger('internal_tracking_next_branch_id')->nullable()->index();
            });
            DB::table('deliveries')
                ->where('internal_tracking_active', true)
                ->where('status', 'delivered')
                ->update(['internal_tracking_status' => 'handover_complete']);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('deliveries', 'internal_tracking_status')) {
            Schema::table('deliveries', function (Blueprint $table) {
                $table->dropIndex(['internal_tracking_next_branch_id']);
                $table->dropColumn(['internal_tracking_status', 'internal_tracking_next_branch_id']);
            });
        }
    }
};
