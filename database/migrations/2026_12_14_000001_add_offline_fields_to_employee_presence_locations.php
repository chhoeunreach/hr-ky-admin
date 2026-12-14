<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('employee_presence_locations')) {
            return;
        }

        Schema::table('employee_presence_locations', function (Blueprint $table) {
            if (!Schema::hasColumn('employee_presence_locations', 'client_record_id')) {
                $table->uuid('client_record_id')->nullable()->unique();
            }
            if (!Schema::hasColumn('employee_presence_locations', 'captured_at')) {
                $table->timestamp('captured_at')->nullable();
                $table->index(['user_id', 'captured_at'], 'presence_user_captured_idx');
            }
        });

        DB::table('employee_presence_locations')
            ->whereNull('captured_at')
            ->update(['captured_at' => DB::raw('recorded_at')]);

        if (Schema::hasTable('employee_presence_states')
            && !Schema::hasColumn('employee_presence_states', 'last_location_captured_at')) {
            Schema::table('employee_presence_states', function (Blueprint $table) {
                $table->timestamp('last_location_captured_at')->nullable();
            });
            DB::table('employee_presence_states')
                ->whereNull('last_location_captured_at')
                ->update(['last_location_captured_at' => DB::raw('last_ping_at')]);
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('employee_presence_locations')) {
            return;
        }

        Schema::table('employee_presence_locations', function (Blueprint $table) {
            if (Schema::hasColumn('employee_presence_locations', 'captured_at')) {
                $table->dropIndex('presence_user_captured_idx');
                $table->dropColumn('captured_at');
            }
            if (Schema::hasColumn('employee_presence_locations', 'client_record_id')) {
                $table->dropUnique(['client_record_id']);
                $table->dropColumn('client_record_id');
            }
        });
        if (Schema::hasTable('employee_presence_states')
            && Schema::hasColumn('employee_presence_states', 'last_location_captured_at')) {
            Schema::table('employee_presence_states', function (Blueprint $table) {
                $table->dropColumn('last_location_captured_at');
            });
        }
    }
};
