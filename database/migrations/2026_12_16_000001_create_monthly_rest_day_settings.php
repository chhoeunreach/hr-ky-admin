<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('monthly_rest_day_settings', function (Blueprint $table) {
            $table->unsignedInteger('id')->primary();
            $table->boolean('enabled')->default(false);
            $table->unsignedTinyInteger('default_days')->default(2);
            $table->decimal('multiplier', 5, 2)->default(1);
            $table->char('start_month', 7);
            $table->string('updated_by')->nullable();
            $table->timestamps();
        });
        // A row without an employee is a month rule; a row without a month applies every month.
        Schema::create('monthly_rest_day_overrides', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('employee_id')->nullable()->index();
            $table->char('month', 7)->nullable()->index();
            $table->unsignedTinyInteger('days');
            $table->string('updated_by')->nullable();
            $table->timestamps();
        });
        Schema::table('employee_payslips', function (Blueprint $table) {
            $table->json('rest_day_details')->nullable();
        });
        // Off until the trial amounts are reviewed, so existing payroll does not change.
        DB::table('monthly_rest_day_settings')->insert([
            'id' => 1, 'enabled' => false, 'default_days' => 2, 'multiplier' => 1, 'start_month' => '2026-11',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $group = DB::table('permissions')->where('permission_key', 'view_payroll_list')->value('permission_groups_id') ?: 30;
        DB::table('permissions')->updateOrInsert(['permission_key' => 'manage_monthly_rest_days'], [
            'name' => 'Manage Monthly Rest Days', 'permission_groups_id' => $group,
        ]);
    }

    public function down(): void
    {
        $ids = DB::table('permissions')->where('permission_key', 'manage_monthly_rest_days')->pluck('id');
        DB::table('permission_roles')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
        Schema::table('employee_payslips', fn (Blueprint $table) => $table->dropColumn('rest_day_details'));
        Schema::dropIfExists('monthly_rest_day_overrides');
        Schema::dropIfExists('monthly_rest_day_settings');
    }
};
