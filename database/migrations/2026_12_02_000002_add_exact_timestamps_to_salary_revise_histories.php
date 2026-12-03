<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $hasEffectiveAt = Schema::hasColumn('salary_revise_histories', 'effective_at');
        $hasRecordedAt = Schema::hasColumn('salary_revise_histories', 'recorded_at');
        Schema::table('salary_revise_histories', function (Blueprint $table) use ($hasEffectiveAt, $hasRecordedAt) {
            if (!$hasEffectiveAt) $table->dateTime('effective_at')->nullable();
            if (!$hasRecordedAt) $table->dateTime('recorded_at')->nullable();
        });
    }

    public function down(): void
    {
        $columns = [];
        if (Schema::hasColumn('salary_revise_histories', 'effective_at')) $columns[] = 'effective_at';
        if (Schema::hasColumn('salary_revise_histories', 'recorded_at')) $columns[] = 'recorded_at';
        if ($columns) {
            Schema::table('salary_revise_histories', function (Blueprint $table) use ($columns) {
                $table->dropColumn($columns);
            });
        }
    }
};
