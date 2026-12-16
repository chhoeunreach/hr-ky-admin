<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Empty until somebody changes a condition; the defaults are in PayrollRuleService.
        Schema::table('monthly_rest_day_settings', fn (Blueprint $table) => $table->json('rules')->nullable());
    }

    public function down(): void
    {
        Schema::table('monthly_rest_day_settings', fn (Blueprint $table) => $table->dropColumn('rules'));
    }
};
