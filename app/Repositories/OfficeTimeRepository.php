<?php

namespace App\Repositories;

use App\Helpers\AppHelper;
use App\Models\OfficeTime;
use Illuminate\Database\Eloquent\Builder;

class OfficeTimeRepository
{

    public function getAllCompanyOfficeTime($filterParameters, $with = [], $select = ['*'])
    {
        return OfficeTime::with($with)->select($select)
            ->when(isset($filterParameters['company_id']), fn ($query) => $query->where('company_id', $filterParameters['company_id']))
            ->when(isset($filterParameters['branch_id']), function ($query) use ($filterParameters) {
                $query->where('branch_id', $filterParameters['branch_id']);
            })
            ->when(isset($filterParameters['shift_type']), function ($query) use ($filterParameters) {
                $query->where('shift_type' , $filterParameters['shift_type'] );
            })
            ->when(isset($filterParameters['category']), function ($query) use ($filterParameters) {
                $query->where('category' , $filterParameters['category'] );
            })
            ->get();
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
        return $query->where('shift', $officeTime->shift)
            ->where('shift_type', $officeTime->shift_type)
            ->where('category', $officeTime->category)
            ->where('opening_time', $officeTime->getRawOriginal('opening_time'))
            ->where('closing_time', $officeTime->getRawOriginal('closing_time'));
    }

    public function validateTime($startTime, $endTime)
    {
        return OfficeTime::where('opening_time', $startTime)->where('closing_time', $endTime)->exists();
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
