<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('branches') && ! Schema::hasColumn('branches', 'presence_radius_meters')) {
            Schema::table('branches', function (Blueprint $table) {
                $table->unsignedInteger('presence_radius_meters')->nullable()->after('branch_location_longitude');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('branches') && Schema::hasColumn('branches', 'presence_radius_meters')) {
            Schema::table('branches', function (Blueprint $table) {
                $table->dropColumn('presence_radius_meters');
            });
        }
    }
};
