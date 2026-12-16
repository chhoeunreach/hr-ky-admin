<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // True when an imported increase had no date, so its start date does not say when it was given.
        Schema::table('salary_revise_histories', fn (Blueprint $table) => $table->boolean('date_automatic')->default(false));

        // Increases already imported without a date start on the 1st of the month before the import and have no reason.
        if (!Schema::hasColumn('salary_revise_histories', 'recorded_at')) return;
        $ids = DB::table('salary_revise_histories')->whereNotNull('recorded_at')->whereNull('remark')
            ->get(['id', 'date_from', 'recorded_at'])
            ->filter(fn ($row) => substr((string) $row->date_from, 0, 10) === Carbon::parse($row->recorded_at)->startOfMonth()->subMonth()->toDateString())
            ->pluck('id');
        foreach ($ids->chunk(500) as $chunk) {
            DB::table('salary_revise_histories')->whereIn('id', $chunk)->update(['date_automatic' => true]);
        }
    }

    public function down(): void
    {
        Schema::table('salary_revise_histories', fn (Blueprint $table) => $table->dropColumn('date_automatic'));
    }
};
