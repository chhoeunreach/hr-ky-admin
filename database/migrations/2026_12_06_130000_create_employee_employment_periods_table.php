<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('employee_employment_periods')) {
            Schema::create('employee_employment_periods', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_id')->constrained('users')->cascadeOnDelete();
                $table->date('start_date');
                $table->date('end_date')->nullable();
                $table->boolean('is_current')->default(false);
                $table->text('start_reason')->nullable();
                $table->text('end_reason')->nullable();
                $table->string('source', 40)->default('manual');
                $table->text('note')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['employee_id', 'start_date']);
                $table->index(['employee_id', 'is_current']);
            });
        }

        if (!Schema::hasTable('users') || !Schema::hasColumn('users', 'joining_date')) {
            return;
        }

        $hasProfiles = Schema::hasTable('employee_profiles');
        $hasProfileEndDate = $hasProfiles && Schema::hasColumn('employee_profiles', 'last_working_date');
        $hasProfileStatus = $hasProfiles && Schema::hasColumn('employee_profiles', 'employment_status');
        $hasProfileEndReason = $hasProfiles && Schema::hasColumn('employee_profiles', 'employment_end_reason');
        $hasResignations = Schema::hasTable('resignations')
            && Schema::hasColumn('resignations', 'employee_id')
            && Schema::hasColumn('resignations', 'last_working_day')
            && Schema::hasColumn('resignations', 'status');
        $hasTerminations = Schema::hasTable('terminations')
            && Schema::hasColumn('terminations', 'employee_id')
            && Schema::hasColumn('terminations', 'termination_date')
            && Schema::hasColumn('terminations', 'status');

        DB::table('users')->whereNotNull('joining_date')->orderBy('id')->chunkById(500, function ($users) use (
            $hasProfiles,
            $hasProfileEndDate,
            $hasProfileStatus,
            $hasProfileEndReason,
            $hasResignations,
            $hasTerminations
        ) {
            $ids = $users->pluck('id');
            $profiles = $hasProfiles
                ? DB::table('employee_profiles')->whereIn('employee_id', $ids)->get()->keyBy('employee_id')
                : collect();
            $latestApprovedResignations = $hasResignations
                ? DB::table('resignations')->select('employee_id', DB::raw('MAX(last_working_day) as last_working_day'))
                    ->whereIn('employee_id', $ids)->where('status', 'approved')->groupBy('employee_id')->get()->keyBy('employee_id')
                : collect();
            $latestApprovedTerminations = $hasTerminations
                ? DB::table('terminations')->select('employee_id', DB::raw('MAX(termination_date) as termination_date'))
                    ->whereIn('employee_id', $ids)->where('status', 'approved')->groupBy('employee_id')->get()->keyBy('employee_id')
                : collect();

            foreach ($users as $user) {
                $profile = $profiles->get($user->id);
                $profileStatus = $hasProfileStatus ? strtolower((string) ($profile->employment_status ?? '')) : '';
                $userStatus = strtolower((string) ($user->status ?? ''));
                $endedStatuses = ['resigned', 'terminated', 'inactive'];
                $knownEnded = in_array($profileStatus, $endedStatuses, true)
                    || in_array($userStatus, ['resigned', 'terminated'], true)
                    || (int) ($user->is_active ?? 1) === 0
                    || !empty($user->deleted_at);
                $endDate = collect([
                    $hasProfileEndDate ? ($profile->last_working_date ?? null) : null,
                    $latestApprovedResignations->get($user->id)?->last_working_day,
                    $latestApprovedTerminations->get($user->id)?->termination_date,
                ])->filter()->max();
                $isActive = (int) ($user->is_active ?? 1) === 1 && empty($user->deleted_at);
                $stillWorkingNotice = $endDate && $endDate >= now()->toDateString() && $isActive;
                $legacyRehireAfterExit = $endDate && $user->joining_date > $endDate && $isActive;
                if ($legacyRehireAfterExit) {
                    // The legacy joining_date may already contain the rehire date; keep that active period
                    // open and let HR add any older verified periods separately.
                    $endDate = null;
                }
                $reason = $hasProfileEndReason ? ($profile->employment_end_reason ?? null) : null;
                $reason ??= ($knownEnded && !$legacyRehireAfterExit) ? 'Previous employment end date imported during employment history setup; verify if unknown.' : null;

                DB::table('employee_employment_periods')->insert([
                    'employee_id' => $user->id,
                    'start_date' => $user->joining_date,
                    'end_date' => $endDate,
                    'is_current' => !$knownEnded || $stillWorkingNotice || $legacyRehireAfterExit,
                    'end_reason' => $reason,
                    'source' => 'legacy_import',
                    'note' => 'Imported from users.joining_date. Earlier employment cycles may not exist in legacy data.',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_employment_periods');
    }
};
