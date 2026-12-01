<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employee_payslips', function (Blueprint $table) {
            $table->json('queue_payroll_adjustments')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('employee_payslips', function (Blueprint $table) {
            $table->dropColumn('queue_payroll_adjustments');
        });
    }
};
