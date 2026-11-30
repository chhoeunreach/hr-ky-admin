<?php

namespace App\Repositories;

use App\Helpers\AppHelper;
use App\Models\Branch;
use App\Models\OfficeTime;
use App\Models\OfficeTimeSchedule;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OfficeTimeRepository
{
    private const SCHEDULE_FIELDS = ['shift', 'shift_type', 'category', 'opening_time', 'closing_time'];

    private ?array $scheduleReferences = null;

    public function lockCompanySchedules(int $companyId): void
    {
        DB::table('companies')->where('id', $companyId)->lockForUpdate()->first(['id']);
    }

    public function companyWideScheduleIds(int $companyId, array $visibleScheduleIds): array
    {
        if (!$visibleScheduleIds) {
            return [];
        }

        return $this->companyWideSchedules($companyId)
            ->whereIntegerInRaw('office_time_schedule_id', $visibleScheduleIds)
            ->pluck('office_time_schedule_id')->map(fn ($id) => (int) $id)->all();
    }

    public function inheritCompanySchedules(Branch $branch): void
    {
        $now = now();
        $assignments = $this->companyWideSchedules($branch->company_id, $branch->id)
            ->selectRaw('? AS company_id, ? AS branch_id, ? AS created_by, ? AS updated_by, ? AS created_at, ? AS updated_at', [
                $branch->company_id, $branch->id, $branch->created_by, $branch->updated_by, $now, $now,
            ]);

        DB::table(OfficeTimeSchedule::ASSIGNMENTS)->insertUsing([
            'office_time_schedule_id', 'company_id', 'branch_id', 'created_by', 'updated_by', 'created_at', 'updated_at',
        ], $assignments);
    }

    public function removeUnusedBranchAssignments(Branch $branch): void
    {
        $assignments = OfficeTime::withoutGlobalScopes()->where('company_id', $branch->company_id)
            ->where('branch_id', $branch->id)->orderBy('id')->lockForUpdate()->get();

        if ($this->referencedScheduleIds($assignments->modelKeys())) {
            throw new \DomainException(__('index.office_time_branch_has_references'));
        }

        foreach ($assignments as $assignment) {
            $this->delete($assignment);
        }
    }

    private function companyWideSchedules(int $companyId, ?int $exceptBranchId = null): QueryBuilder
    {
        $branches = DB::table('branches')->where('company_id', $companyId)
            ->when($exceptBranchId !== null, fn ($query) => $query->where('id', '!=', $exceptBranchId));
        $branchCount = (clone $branches)->count();

        return DB::table(OfficeTimeSchedule::ASSIGNMENTS)->select('office_time_schedule_id')
            ->where('company_id', $companyId)
            ->whereIn('branch_id', $branches->select('id'))
            ->groupBy('office_time_schedule_id')
            ->havingRaw('COUNT(DISTINCT branch_id) = ?', [$branchCount]);
    }

    public function getAllCompanyOfficeTime(Builder $schedules, array $filters, string $pageSize): LengthAwarePaginator
    {
        $schedules->when($filters['branch_id'], fn ($query, $ids) => $query->whereIn('branch_id', $ids))
            ->when(isset($filters['shift_type']), fn ($query) => $query->where('shift_type', $filters['shift_type']))
            ->when(isset($filters['category']), fn ($query) => $query->where('category', $filters['category']))
            ->when(isset($filters['is_active']), fn ($query) => $query->where('is_active', $filters['is_active']))
            ->orderBy('id');

        $search = $filters['search'];
        if ($search !== '') {
            $term = "%{$search}%";
            $timeSearch = preg_match('/^\d{1,2}:\d{2}\s*[ap]m$/i', $search) ? strtotime($search) : false;
            $timeTerm = $timeSearch === false ? $term : date('H:i', $timeSearch).'%';
            $schedules->where(function (Builder $query) use ($search, $term, $timeTerm) {
                $query->where('shift', 'like', $term)
                    ->orWhere('shift_type', 'like', $term)
                    ->orWhere('category', 'like', '%'.str_replace(' ', '_', $search).'%')
                    ->orWhere('opening_time', 'like', $timeTerm)
                    ->orWhere('closing_time', 'like', $timeTerm)
                    ->orWhereHas('branch', fn ($branch) => $branch->where('name', 'like', $term));
            });
        }

        $representatives = $schedules->reorder()->selectRaw('MIN(id)')
            ->groupBy('office_time_schedule_id')
            ->groupByRaw('CASE WHEN branch_id IS NULL THEN id ELSE 0 END');
        $results = $this->orderByRank(OfficeTime::whereIn('id', $representatives));
        $perPage = $pageSize === 'all' ? max(1, $results->count()) : (int) $pageSize;

        return $results->paginate($perPage)->withQueryString();
    }

    public function store(array $validatedData, bool $updateExistingRank = true): OfficeTime
    {
        return DB::transaction(function () use ($validatedData, $updateExistingRank) {
            $scheduleId = OfficeTimeSchedule::resolveId($validatedData);
            if ($updateExistingRank && array_key_exists('sort_order', $validatedData)) {
                $this->setScheduleRank($scheduleId, $validatedData['sort_order']);
            }
            $assignment = Arr::only($validatedData, ['id', 'company_id', 'branch_id', 'created_by', 'updated_by', 'created_at', 'updated_at']) + [
                'office_time_schedule_id' => $scheduleId,
                'created_by' => Auth::id(),
                'updated_by' => Auth::id(),
                'created_at' => now(),
                'updated_at' => now(),
            ];
            $assignments = DB::table(OfficeTimeSchedule::ASSIGNMENTS);
            if (isset($assignment['id'])) {
                $assignments->insert($assignment);
                $id = $assignment['id'];
            } else {
                $id = $assignments->insertGetId($assignment);
            }

            return OfficeTime::withoutGlobalScopes()->findOrFail($id);
        }, 3);
    }

    public function findCompanyOfficeTimeById($id, $select = ['*'])
    {
        return OfficeTime::select($select)->where('id', $id)->first();
    }

    public function branchSchedules(int $companyId, array $branchIds): Builder
    {
        return OfficeTime::where('company_id', $companyId)
            ->where(function (Builder $query) use ($branchIds) {
                $query->whereIn('branch_id', $branchIds);

                if (AppHelper::canAccessBranch(null)) {
                    $query->orWhereNull('branch_id');
                }
            });
    }

    public function matchingSchedules(Builder $query, OfficeTime $officeTime): Builder
    {
        return $query->where(array_intersect_key($officeTime->getRawOriginal(), array_flip(self::SCHEDULE_FIELDS)));
    }

    public function savedBranchIdsBySchedule(Builder $schedules, Collection $officeTimes): BaseCollection
    {
        $assigned = $officeTimes->whereNotNull('branch_id');
        if ($assigned->isEmpty()) {
            return collect();
        }

        $savedBranches = $schedules->whereNotNull('branch_id')
            ->whereIntegerInRaw('office_time_schedule_id', $assigned->pluck('office_time_schedule_id')->unique()->all())
            ->get(['office_time_schedule_id', 'branch_id'])
            ->groupBy('office_time_schedule_id')
            ->map(fn ($matches) => $matches->pluck('branch_id')->unique()->values()->all());

        return $assigned->toBase()->mapWithKeys(fn (OfficeTime $officeTime) => [
            $officeTime->id => $savedBranches->get($officeTime->office_time_schedule_id, [$officeTime->branch_id]),
        ]);
    }

    public function employeeCounts(Builder $schedules, Collection $officeTimes, int $companyId, array $branchIds): array
    {
        if ($officeTimes->isEmpty()) {
            return [];
        }

        $sharedIds = $officeTimes->whereNotNull('branch_id')->pluck('office_time_schedule_id')->unique()->all();
        $unassignedIds = $officeTimes->whereNull('branch_id')->modelKeys();
        $assignments = $schedules->where(function (Builder $query) use ($sharedIds, $unassignedIds) {
            $query->where(fn ($shared) => $shared->whereNotNull('branch_id')->whereIntegerInRaw('office_time_schedule_id', $sharedIds))
                ->orWhereIntegerInRaw('id', $unassignedIds);
        })->get(['id', 'branch_id', 'office_time_schedule_id']);

        $counts = $this->activeScheduleEmployees($companyId, $branchIds)
            ->whereIntegerInRaw('office_time_id', $assignments->modelKeys())
            ->selectRaw('office_time_id, COUNT(*) AS employee_count')
            ->groupBy('office_time_id')->pluck('employee_count', 'office_time_id');
        $sharedCounts = $assignments->whereNotNull('branch_id')->groupBy('office_time_schedule_id')
            ->map(fn ($members) => $members->sum(fn ($assignment) => $counts->get($assignment->id, 0)));

        return $officeTimes->mapWithKeys(fn (OfficeTime $schedule) => [
            $schedule->id => (int) ($schedule->branch_id
                ? $sharedCounts->get($schedule->office_time_schedule_id, 0)
                : $counts->get($schedule->id, 0)),
        ])->all();
    }

    public function employeesForSchedule(Builder $schedules, OfficeTime $officeTime, array $branchIds): LengthAwarePaginator
    {
        $assignments = $officeTime->branch_id
            ? $schedules->whereNotNull('branch_id')->where('office_time_schedule_id', $officeTime->office_time_schedule_id)
            : $schedules->whereKey($officeTime->id);

        return $this->activeScheduleEmployees($officeTime->company_id, $branchIds)
            ->whereIn('office_time_id', $assignments->select('office_times.id'))
            ->orderBy('name')->orderBy('id')
            ->paginate(25, ['id', 'name', 'employee_code', 'branch_id'])->withQueryString();
    }

    private function activeScheduleEmployees(int $companyId, array $branchIds): Builder
    {
        $visibleBranches = AppHelper::branchIdsForFilter($branchIds);

        return User::where('users.company_id', $companyId)->where('status', 'verified')->where('is_active', 1)
            ->when($visibleBranches !== null, fn ($query) => $query->whereIn('users.branch_id', $visibleBranches));
    }

    public function unscheduledBranchIds(Builder $schedules, array $schedule, array $branchIds): array
    {
        $existing = $schedules->whereIn('branch_id', $branchIds)
            ->where('schedule_fingerprint', OfficeTimeSchedule::fingerprint($schedule))->pluck('branch_id');

        return array_diff($branchIds, $existing->all());
    }

    public function canSetScheduleRank(int $scheduleId): bool
    {
        $allowedBranches = AppHelper::branchIdsForFilter();

        return $allowedBranches === null || !DB::table(OfficeTimeSchedule::ASSIGNMENTS)
            ->where('office_time_schedule_id', $scheduleId)
            ->where(fn ($query) => $query->whereNull('branch_id')->orWhereNotIn('branch_id', $allowedBranches))
            ->exists();
    }

    public function setScheduleRank(int $scheduleId, ?int $rank): void
    {
        $schedule = DB::table(OfficeTimeSchedule::TABLE)->where('id', $scheduleId);
        $current = (clone $schedule)->lockForUpdate()->value('sort_order');
        if (($current === null ? null : (int) $current) === $rank) {
            return;
        }
        if (!$this->canSetScheduleRank($scheduleId)) {
            throw new \DomainException(__('index.office_time_rank_branch_access'));
        }

        $schedule->update(['sort_order' => $rank]);
    }

    public function validateTime(Builder $schedules, array $branchIds, string $startTime, string $endTime, array $excludedIds): bool
    {
        return $branchIds && $schedules->whereIn('branch_id', $branchIds)
            ->whereNotIn('id', $excludedIds)
            ->where('opening_time', $startTime)
            ->where('closing_time', $endTime)
            ->exists();
    }

    public function getAllOnlyActiveCompanyOfficeTime($select = ['*'])
    {
        return OfficeTime::select($select)->where('is_active', 1)->get();
    }

    public function getALlActiveOfficeTimeByCompanyId($companyId, $select = ['*'])
    {
        return OfficeTime::select($select)
            ->where('company_id', $companyId)
            ->where('is_active', 1)
            ->get();
    }

    public function getALlActiveOfficeTimeByBranchId($branchId, $select = ['*'])
    {
        $schedules = OfficeTime::select($select)
            ->where('branch_id', $branchId)
            ->where('is_active', 1);

        return $this->orderByRank($schedules)->get();
    }

    private function orderByRank(Builder $schedules): Builder
    {
        return $schedules->orderByRaw('CASE WHEN sort_order IS NULL THEN 1 ELSE 0 END')
            ->orderBy('sort_order')->orderBy('id');
    }

    public function delete(OfficeTime $officeTime): void
    {
        DB::transaction(function () use ($officeTime) {
            DB::table(OfficeTimeSchedule::ASSIGNMENTS)->where('id', $officeTime->id)->delete();
            $this->discardUnusedSchedule($officeTime->office_time_schedule_id);
        }, 3);
    }

    public function referencedScheduleIds(array $scheduleIds): array
    {
        if (!$scheduleIds) {
            return [];
        }

        $referencedIds = [];
        foreach ($this->scheduleReferences() as [$table, $column]) {
            $ids = DB::table($table)->whereIn($column, $scheduleIds)->distinct()->pluck($column)->all();
            $referencedIds = array_merge($referencedIds, $ids);
        }

        return array_unique($referencedIds);
    }

    public function reassignScheduleReferences(array $scheduleIds, int $replacementId): void
    {
        foreach ($this->scheduleReferences() as [$table, $column]) {
            DB::table($table)->whereIn($column, $scheduleIds)->update([$column => $replacementId]);
        }
    }

    public function referencedBranchIds(array $scheduleIds): array
    {
        $branches = [];
        foreach ($this->scheduleReferences() as [$table, $column]) {
            $branchColumn = $this->referenceBranchColumn($table, $column);
            if (!$branchColumn) {
                continue;
            }

            $references = DB::table($table)->whereIn($column, $scheduleIds);
            $source = $table === 'attendances'
                ? DB::table('users')->whereIn('id', $references->select('user_id'))
                : $references;
            $branches = array_merge($branches, $source->whereNotNull($branchColumn)->distinct()->pluck($branchColumn)->all());
        }

        return array_values(array_unique($branches));
    }

    public function reassignUnassignedScheduleReferences(array $scheduleIds, int $fallbackId, array $assignmentsByBranch): void
    {
        foreach ($this->scheduleReferences() as [$table, $column]) {
            $references = DB::table($table)->whereIn($column, $scheduleIds);
            $branchColumn = $this->referenceBranchColumn($table, $column);
            if ($branchColumn) {
                foreach ($assignmentsByBranch as $branchId => $assignmentId) {
                    $branchReferences = clone $references;
                    if ($table === 'attendances') {
                        $branchReferences->whereIn('user_id', DB::table('users')->where('branch_id', $branchId)->select('id'));
                    } else {
                        $branchReferences->where($branchColumn, $branchId);
                    }
                    $branchReferences->update([$column => $assignmentId]);
                }
            }
            $references->update([$column => $fallbackId]);
        }
    }

    private function referenceBranchColumn(string $table, string $column): ?string
    {
        if ($table === 'attendances') {
            return Schema::hasColumn('attendances', 'user_id') && Schema::hasColumn('users', 'branch_id') ? 'branch_id' : null;
        }

        $branchColumn = $column === 'old_office_time_id' ? 'old_branch_id' : 'branch_id';

        return Schema::hasColumn($table, $branchColumn) ? $branchColumn : null;
    }

    private function scheduleReferences(): array
    {
        if ($this->scheduleReferences === null) {
            $this->scheduleReferences = [['users', 'office_time_id']];
            foreach (['attendances' => ['office_time_id'], 'transfers' => ['office_time_id', 'old_office_time_id']] as $table => $columns) {
                foreach (array_intersect($columns, Schema::getColumnListing($table)) as $column) {
                    $this->scheduleReferences[] = [$table, $column];
                }
            }
        }

        return $this->scheduleReferences;
    }

    public function update(OfficeTime $officeTime, array $validatedData): void
    {
        DB::transaction(function () use ($officeTime, $validatedData) {
            $scheduleId = OfficeTimeSchedule::resolveId($validatedData + $officeTime->getRawOriginal());
            if (array_key_exists('sort_order', $validatedData)) {
                $this->setScheduleRank($scheduleId, $validatedData['sort_order']);
            }
            $assignment = Arr::only($validatedData, ['branch_id']) + [
                'office_time_schedule_id' => $scheduleId,
                'updated_by' => Auth::id(),
                'updated_at' => now(),
            ];
            DB::table(OfficeTimeSchedule::ASSIGNMENTS)->where('id', $officeTime->id)->update($assignment);
            if ($scheduleId !== (int) $officeTime->office_time_schedule_id) {
                $this->discardUnusedSchedule($officeTime->office_time_schedule_id);
            }
        }, 3);
    }

    public function toggleStatus($id, int $companyId): void
    {
        $officeTime = OfficeTime::where('company_id', $companyId)->whereKey($id)->lockForUpdate()->firstOrFail();
        $this->update($officeTime, ['is_active' => !$officeTime->is_active]);
    }

    private function discardUnusedSchedule(int $scheduleId): void
    {
        $schedule = DB::table(OfficeTimeSchedule::TABLE)->where('id', $scheduleId);
        $schedule->lockForUpdate()->first(['id']);
        $assignment = DB::table(OfficeTimeSchedule::ASSIGNMENTS)
            ->where('office_time_schedule_id', $scheduleId)->lockForUpdate()->first(['id']);
        if (!$assignment) {
            $schedule->delete();
        }
    }
}
