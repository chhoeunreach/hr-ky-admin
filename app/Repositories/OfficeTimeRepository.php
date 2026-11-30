<?php

namespace App\Repositories;

use App\Helpers\AppHelper;
use App\Models\OfficeTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OfficeTimeRepository
{
    private const SCHEDULE_FIELDS = ['shift', 'shift_type', 'category', 'opening_time', 'closing_time'];

    private ?array $scheduleReferences = null;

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

        $perPage = $pageSize === 'all' ? max(1, $schedules->count()) : (int) $pageSize;

        return $schedules->paginate($perPage)->withQueryString();
    }

    public function store($validatedData)
    {
        return OfficeTime::create($validatedData)->fresh();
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

        $fields = [...self::SCHEDULE_FIELDS, ...array_keys(OfficeTime::ATTENDANCE_RULES), ...array_values(OfficeTime::ATTENDANCE_RULES)];
        $scheduleKey = fn (OfficeTime $officeTime) => serialize(array_map($officeTime->getRawOriginal(...), $fields));

        $savedBranches = $schedules->whereNotNull('branch_id')
            ->whereIn('shift', $assigned->pluck('shift')->unique())
            ->get([...$fields, 'branch_id'])
            ->groupBy($scheduleKey)
            ->map(fn ($matches) => $matches->pluck('branch_id')->unique()->values()->all());

        return $assigned->toBase()->mapWithKeys(fn (OfficeTime $officeTime) => [
            $officeTime->id => $savedBranches->get($scheduleKey($officeTime), [$officeTime->branch_id]),
        ]);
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
        return OfficeTime::select($select)
            ->where('branch_id', $branchId)
            ->where('is_active', 1)
            ->get();
    }

    public function delete($officeTime)
    {
        return $officeTime->delete();
    }

    public function referencedScheduleIds(array $scheduleIds): array
    {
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

    public function update($officeTime, $validatedData)
    {

        return $officeTime->update($validatedData);
    }

    public function toggleStatus($id)
    {
        $officeTime = OfficeTime::where('id', $id)->first();
        return $officeTime->update([
            'is_active' => !$officeTime->is_active,
        ]);
    }


}
