<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('flash_views', function (Blueprint $table) {
            $table->json('employee_ids')->nullable()->after('department_ids');
        });
    }

    public function down(): void
    {
        Schema::table('flash_views', function (Blueprint $table) {
            $table->dropColumn('employee_ids');
        });
    }
};
