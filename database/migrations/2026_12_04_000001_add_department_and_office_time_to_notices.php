<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notices', function (Blueprint $table) {
            if (!Schema::hasColumn('notices', 'department_id')) {
                $table->unsignedBigInteger('department_id')->nullable();
                $table->foreign('department_id', 'notices_department_id_fk')->references('id')->on('departments')->nullOnDelete();
            }
            if (!Schema::hasColumn('notices', 'office_time_id')) {
                $table->unsignedBigInteger('office_time_id')->nullable();
                $table->foreign('office_time_id', 'notices_office_time_id_fk')->references('id')->on('office_times')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('notices', function (Blueprint $table) {
            if (Schema::hasColumn('notices', 'department_id')) {
                $table->dropForeign('notices_department_id_fk');
                $table->dropColumn('department_id');
            }
            if (Schema::hasColumn('notices', 'office_time_id')) {
                $table->dropForeign('notices_office_time_id_fk');
                $table->dropColumn('office_time_id');
            }
        });
    }
};
