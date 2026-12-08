<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Restore the notice department pivot when the original setup migration
     * was recorded as complete but the table is missing from the database.
     */
    public function up(): void
    {
        if (Schema::hasTable('notice_departments')) {
            return;
        }

        Schema::create('notice_departments', function (Blueprint $table) {
            $table->foreignId('notice_id')->constrained('notices')->cascadeOnDelete();
            $table->foreignId('department_id')->constrained('departments')->cascadeOnDelete();
            $table->primary(['notice_id', 'department_id']);
        });

        // Preserve valid legacy single-department selections on existing notices.
        if (Schema::hasColumn('notices', 'department_id')) {
            DB::table('notices')
                ->join('departments', 'departments.id', '=', 'notices.department_id')
                ->whereNotNull('department_id')
                ->select('notices.id', 'notices.department_id')
                ->orderBy('notices.id')
                ->chunkById(500, function ($notices): void {
                    DB::table('notice_departments')->insertOrIgnore(
                        $notices->map(fn ($notice) => [
                            'notice_id' => $notice->id,
                            'department_id' => $notice->department_id,
                        ])->all()
                    );
                }, 'notices.id', 'id');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('notice_departments');
    }
};
