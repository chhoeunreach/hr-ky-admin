<?php

use App\Models\OfficeTimeSchedule;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn(OfficeTimeSchedule::TABLE, 'sort_order')) {
            Schema::table(OfficeTimeSchedule::TABLE, fn (Blueprint $table) => $table->unsignedInteger('sort_order')->nullable());
        }

        $this->replaceOfficeTimeView(true);
    }

    public function down(): void
    {
        $this->replaceOfficeTimeView(false);

        if (DB::getDriverName() === 'sqlite') {
            DB::statement('ALTER TABLE office_time_schedules DROP COLUMN sort_order');

            return;
        }
        Schema::table(OfficeTimeSchedule::TABLE, fn (Blueprint $table) => $table->dropColumn('sort_order'));
    }

    private function replaceOfficeTimeView(bool $includeRank): void
    {
        $columns = implode(', ', array_map(fn ($column) => "schedule.$column", OfficeTimeSchedule::FIELDS));
        $rank = $includeRank ? ', schedule.sort_order' : '';
        $create = 'CREATE OR REPLACE VIEW';
        if (!in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('DROP VIEW IF EXISTS office_times');
            $create = 'CREATE VIEW';
        }

        DB::statement("$create office_times AS
            SELECT assignment.id, assignment.company_id, assignment.branch_id, assignment.office_time_schedule_id,
                   assignment.created_by, assignment.updated_by, assignment.created_at, assignment.updated_at,
                   schedule.fingerprint AS schedule_fingerprint, $columns$rank
            FROM office_time_assignments AS assignment
            INNER JOIN office_time_schedules AS schedule ON schedule.id = assignment.office_time_schedule_id");
    }
};
