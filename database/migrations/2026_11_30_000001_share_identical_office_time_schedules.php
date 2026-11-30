<?php

use App\Models\OfficeTimeSchedule;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable(OfficeTimeSchedule::TABLE)) {
            Schema::create(OfficeTimeSchedule::TABLE, function (Blueprint $table) {
                $table->id();
                $table->char('fingerprint', 64)->unique();
                $table->unsignedBigInteger('company_id');
                $this->scheduleColumns($table);
            });
        }

        if (!Schema::hasTable(OfficeTimeSchedule::ASSIGNMENTS)) {
            $sqlite = DB::getDriverName() === 'sqlite';
            if (!Schema::hasColumn('office_times', 'office_time_schedule_id')) {
                if ($sqlite) {
                    DB::statement('ALTER TABLE office_times ADD COLUMN office_time_schedule_id INTEGER REFERENCES office_time_schedules (id)');
                } else {
                    Schema::table('office_times', fn (Blueprint $table) => $table->foreignId('office_time_schedule_id')->nullable());
                }
            }
            if (!Schema::hasIndex('office_times', 'office_time_assignment_schedule_idx')) {
                Schema::table('office_times', fn (Blueprint $table) => $table->index('office_time_schedule_id', 'office_time_assignment_schedule_idx'));
            }
            if (!$sqlite && !collect(Schema::getForeignKeys('office_times'))->contains('name', 'office_time_assignment_schedule_fk')) {
                Schema::table('office_times', function (Blueprint $table) {
                    $table->foreign('office_time_schedule_id', 'office_time_assignment_schedule_fk')
                        ->references('id')->on(OfficeTimeSchedule::TABLE);
                });
            }

            DB::table('office_times')->whereNull('office_time_schedule_id')->chunkById(500, function ($rows) {
                DB::transaction(function () use ($rows) {
                    foreach ($rows as $row) {
                        DB::table('office_times')->where('id', $row->id)
                            ->update(['office_time_schedule_id' => OfficeTimeSchedule::resolveId((array) $row)]);
                    }
                });
            });

            Schema::rename('office_times', OfficeTimeSchedule::ASSIGNMENTS);
        }

        $columns = implode(', ', array_map(fn ($field) => "schedule.$field", OfficeTimeSchedule::FIELDS));
        DB::statement('DROP VIEW IF EXISTS office_times');
        DB::statement("CREATE VIEW office_times AS
            SELECT assignment.id, assignment.company_id, assignment.branch_id, assignment.office_time_schedule_id,
                   assignment.created_by, assignment.updated_by, assignment.created_at, assignment.updated_at,
                   schedule.fingerprint AS schedule_fingerprint, $columns
            FROM office_time_assignments AS assignment
            INNER JOIN office_time_schedules AS schedule ON schedule.id = assignment.office_time_schedule_id");

        $legacyColumns = array_intersect(OfficeTimeSchedule::FIELDS, Schema::getColumnListing(OfficeTimeSchedule::ASSIGNMENTS));
        $this->dropAssignmentColumns(array_values($legacyColumns));
    }

    public function down(): void
    {
        $assignments = OfficeTimeSchedule::ASSIGNMENTS;
        Schema::table($assignments, fn (Blueprint $table) => $this->scheduleColumns($table, true));

        DB::table('office_times')->chunkById(500, function ($rows) use ($assignments) {
            DB::transaction(function () use ($rows, $assignments) {
                foreach ($rows as $row) {
                    DB::table($assignments)->where('id', $row->id)->update(Arr::only((array) $row, OfficeTimeSchedule::FIELDS));
                }
            });
        });

        DB::statement('DROP VIEW office_times');
        Schema::table($assignments, function (Blueprint $table) {
            if (DB::getDriverName() !== 'sqlite') {
                $table->dropForeign('office_time_assignment_schedule_fk');
            }
            $table->dropIndex('office_time_assignment_schedule_idx');
        });
        $this->dropAssignmentColumns(['office_time_schedule_id']);
        Schema::rename($assignments, 'office_times');
        Schema::drop(OfficeTimeSchedule::TABLE);
    }

    private function dropAssignmentColumns(array $columns): void
    {
        if (!$columns) {
            return;
        }
        if (DB::getDriverName() === 'sqlite') {
            foreach ($columns as $column) {
                DB::statement("ALTER TABLE office_time_assignments DROP COLUMN $column");
            }

            return;
        }

        Schema::table(OfficeTimeSchedule::ASSIGNMENTS, fn (Blueprint $table) => $table->dropColumn($columns));
    }

    private function scheduleColumns(Blueprint $table, bool $restoring = false): void
    {
        $table->time('opening_time')->nullable($restoring);
        $table->time('closing_time')->nullable($restoring);
        $table->string('shift')->nullable($restoring);
        $table->string('category')->nullable($restoring);
        $table->string('shift_type')->nullable();
        $table->integer('holiday_count')->nullable();
        $table->longText('description')->nullable();
        $table->boolean('is_active')->default(true);
        foreach (OfficeTimeSchedule::FIELDS as $field) {
            if ($field !== 'is_active' && str_starts_with($field, 'is_')) {
                $table->boolean($field)->default(false);
            }
            if (str_starts_with($field, 'check')) {
                $table->integer($field)->nullable();
            }
        }
    }
};
