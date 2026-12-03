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
                // office_times is a view backed by office_time_assignments in
                // current installations, so MySQL cannot reference it as an FK.
                $table->unsignedBigInteger('office_time_id')->nullable();
            }
        });

        if (!Schema::hasTable('notice_departments')) {
            Schema::create('notice_departments', function (Blueprint $table) {
                $table->foreignId('notice_id')->constrained('notices')->cascadeOnDelete();
                $table->foreignId('department_id')->constrained('departments')->cascadeOnDelete();
                $table->primary(['notice_id', 'department_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('notice_departments');
        Schema::table('notices', function (Blueprint $table) {
            if (Schema::hasColumn('notices', 'department_id')) {
                $table->dropForeign('notices_department_id_fk');
                $table->dropColumn('department_id');
            }
            if (Schema::hasColumn('notices', 'office_time_id')) {
                $table->dropColumn('office_time_id');
            }
        });
    }
};
