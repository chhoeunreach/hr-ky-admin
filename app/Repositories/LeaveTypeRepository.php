<?php

namespace App\Repositories;

use App\Enum\LeaveGenderEnum;
use App\Models\LeaveRequestMaster;
use App\Models\LeaveType;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LeaveTypeRepository
{
    public function getAllLeaveTypesWithLeaveTakenbyEmployee($filterParameters)
    {

        $employee = auth()->user();
        return LeaveType::query()
            ->where('leave_types.company_id', $employee->company_id)
            ->where('leave_types.branch_id', $employee->branch_id)
            ->select(
                'leave_types.id as leave_type_id',
                'leave_types.name as leave_type_name',
                'leave_types.slug as leave_type_slug',
                'leave_types.is_active as leave_type_status',
                'leave_types.early_exit as early_exit',
                'leave_types.company_id as company_id',
                'leave_requests_master.status',
                'leave_requests_master.requested_by',
                DB::raw('COALESCE(employee_leave_types.days, leave_types.leave_allocated, 0) as total_leave_allocated'),
                DB::raw('IFNULL(sum(leave_requests_master.no_of_days),0) as leave_taken')
            )
            ->leftJoin('employee_leave_types', function ($join) {
                $join->on('leave_types.id', '=', 'employee_leave_types.leave_type_id')
                    ->where('employee_leave_types.employee_id', '=', getAuthUserCode())
                    ->where('employee_leave_types.is_active', '=', 1);
            })
            ->leftJoin('leave_requests_master', function ($join) use ($filterParameters) {
                $join->on("leave_types.id", "=", "leave_requests_master.leave_type_id")
                    ->where("leave_requests_master.requested_by", getAuthUserCode())
                    ->where("leave_requests_master.status", 'approved');
                if (isset($filterParameters['start_date'])) {
                    $join
                        ->whereBetween('leave_requests_master.leave_from', [$filterParameters['start_date'], $filterParameters['end_date']])
                        ->whereBetween('leave_requests_master.leave_to', [$filterParameters['start_date'], $filterParameters['end_date']]);
                } else {
                    $join
                        ->whereYear('leave_requests_master.leave_from', $filterParameters['year'])
                        ->whereYear('leave_requests_master.leave_to', $filterParameters['year']);
                }
            })
            ->when($employee->gender !== null, function ($query) use ($employee) {
                $query->whereIn('leave_types.gender', [$employee->gender, LeaveGenderEnum::all->value]);
            })
            ->groupBy(
                'leave_types.id',
                'leave_types.name',
                'leave_types.leave_allocated',
                'leave_types.slug',
                'leave_types.company_id',
                'leave_requests_master.status',
                'leave_requests_master.requested_by',
                'leave_types.is_active',
                'leave_types.early_exit',
            )
            ->orderBy('leave_types.id', 'ASC')
            ->get();
    }


    public function getAllLeaveTypes($filterParameters,$select = ['*'], $with = [])
    {
        $selectedColumns = $select === ['*'] ? ['leave_types.*'] : $select;

        return LeaveType::with($with)
            ->leftJoin('branches', 'branches.id', '=', 'leave_types.branch_id')
            ->select($selectedColumns)
            ->when(isset($filterParameters['branch_id']) && !empty($filterParameters['branch_id']), function ($query) use ($filterParameters) {
                $branchIds = is_array($filterParameters['branch_id']) ? array_filter($filterParameters['branch_id']) : [$filterParameters['branch_id']];
                if (!empty($branchIds)) {
                    $query->whereIn('leave_types.branch_id', $branchIds);
                }
            })
            ->when(isset($filterParameters['type']) && $filterParameters['type'] !== '', function($query) use ($filterParameters){
                $query->where('leave_types.name', 'like', '%' . $filterParameters['type'] . '%');
            })
            ->orderBy('branches.name')
            ->orderBy('leave_types.name')
            ->get();
    }

    public function getGroupedLeaveTypes(array $filterParameters)
    {
        $branchIds = collect(is_array($filterParameters['branch_id'] ?? null) ? $filterParameters['branch_id'] : [$filterParameters['branch_id'] ?? null])
            ->filter(fn ($v) => $v !== null && $v !== '' && $v !== '__all__')
            ->map(fn ($v) => (int) $v)
            ->values()
            ->all();

        $all = LeaveType::with(['branch:id,name'])
            ->when(! empty($branchIds), fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->when(! empty($filterParameters['type']), fn ($q) => $q->where('name', 'like', '%' . trim((string) $filterParameters['type']) . '%'))
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        if ($all->isEmpty()) {
            return collect();
        }

        $reqCounts = \Illuminate\Support\Facades\Schema::hasTable('leave_requests_master')
            ? DB::table('leave_requests_master')
                ->whereIn('leave_type_id', $all->pluck('id'))
                ->select('leave_type_id')
                ->selectRaw('COUNT(*) as cnt')
                ->groupBy('leave_type_id')
                ->pluck('cnt', 'leave_type_id')
            : collect();

        $grouped = $all->groupBy(function ($lt) {
            return $lt->leave_type_group_id
                ? 'g:' . $lt->leave_type_group_id
                : 'n:' . mb_strtolower(trim((string) $lt->name));
        });

        return $grouped->map(function ($group) use ($reqCounts) {
            $rep = clone $group->first();
            $branches = $group->pluck('branch')->filter()->unique('id')->sortBy('name')->values();
            $totalRequests = $group->sum(fn ($lt) => (int) ($reqCounts[$lt->id] ?? 0));
            $allocValues = $group->pluck('leave_allocated')->filter(fn ($v) => $v !== null && $v !== '')->map(fn ($v) => (int) $v)->unique()->sort()->values();

            $allocatedSummary = '-';
            if ($allocValues->count() === 1) {
                $allocatedSummary = number_format($allocValues->first());
            } elseif ($allocValues->count() > 1) {
                $allocatedSummary = number_format($allocValues->first()) . ' – ' . number_format($allocValues->last());
            }

            $rep->setRelation('branches', $branches);
            $rep->setRelation('groupEntries', $group);
            $rep->requests_count = $totalRequests;
            $rep->allocated_summary = $allocatedSummary;
            $rep->is_paid_any = $allocValues->isNotEmpty();
            $rep->is_active = $group->contains(fn ($lt) => (int) $lt->is_active === 1) ? 1 : 0;

            return $rep;
        })->values();
    }

    public function exportLeaveTypes($select = ['*'], $with = [])
    {
        return LeaveType::with($with)
            ->select($select)
            ->get();
    }

    public function getAllActiveLeaveTypes($select=['*'])
    {
        return LeaveType::select($select)
            ->where('is_active',1)
            ->pluck('name','id')
            ->toArray();
    }
    public function getAllActiveLeaveTypeByBranch($branchId, $select=['*'])
    {
        return LeaveType::select($select)
            ->where('is_active',1)
            ->where('branch_id',$branchId)
            ->get();
    }

    public function getPaidLeaveTypes()
    {
        return LeaveType::whereNotNUll('leave_allocated')
            ->select('name','id')
            ->orderBy('id')
            ->get();
    }



    public function store($validatedData)
    {
        $validatedData['slug'] = Str::slug($validatedData['name']);
        return LeaveType::create($validatedData)->fresh();
    }

    public function update($leaveTypeDetail, $validatedData)
    {
        return $leaveTypeDetail->update($validatedData);
    }

    public function delete($leaveTypeDetail)
    {
        return $leaveTypeDetail->delete();
    }

    public function toggleStatus($id)
    {
        $leaveTypeDetail = $this->findLeaveTypeDetailById($id);
        return $leaveTypeDetail->update([
            'is_active' => !$leaveTypeDetail->is_active,
        ]);
    }

    public function findLeaveTypeDetailById($id, $select = ['*'])
    {
        return LeaveType::select($select)->where('id', $id)->firstorFail();
    }

    public function findLeaveTypeDetail($id, $employeeId)
    {
        return LeaveType::select(
            'leave_types.name',
            DB::raw('COALESCE(employee_leave_types.days, leave_types.leave_allocated, 0) as leave_allocated'),
            'leave_types.leave_allocated as is_paid'
        )
            ->leftJoin('employee_leave_types', function ($join) use ($employeeId) {
                $join->on('leave_types.id', '=', 'employee_leave_types.leave_type_id')
                    ->where('employee_leave_types.employee_id', '=', $employeeId)
                    ->where('employee_leave_types.is_active', '=', 1);
            })->where('leave_types.id', $id)->firstorFail();
    }

    public function toggleEarlyExitStatus($id)
    {
        $leaveTypeDetail = $this->findLeaveTypeDetailById($id);
        return $leaveTypeDetail->update([
            'early_exit' => !$leaveTypeDetail->early_exit,
        ]);
    }


    public function getAllLeaveTypesBasedOnEarlyExitStatus($earlyExitStatus)
    {
        return LeaveType::where('is_active', LeaveType::IS_ACTIVE)
            ->when($earlyExitStatus, function ($query) use ($earlyExitStatus) {
                return $query->where('early_exit', $earlyExitStatus);
            })
            ->pluck('name', 'id')
            ->toArray();
    }


    public function getGenderSpecificPaidLeaveTypes($branchId,$gender)
    {
        return LeaveType::whereNotNUll('leave_allocated')
            ->where('branch_id',$branchId)
            ->where(function ($query) use ($gender) {
                $query->where('gender', $gender)
                    ->orWhere('gender', LeaveGenderEnum::all->value);
            })
            ->select('name','id')
            ->orderBy('id')
            ->get();
    }

    public function getGenderLeaveTypeByBranch($branchId, $gender, $select=['*'])
    {
        return LeaveType::select($select)
            ->where('is_active',1)
            ->where('branch_id',$branchId)
            ->where('gender',$gender)
            ->orWhere('gender',LeaveGenderEnum::all->value)
            ->get();
    }

    public function getEmployeePaidLeaveTypes($employeeId)
    {
        $employee = User::select('id','gender','branch_id')->where('id',$employeeId)->first();

        $gender = $employee->gender;
        return LeaveType::where('branch_id',$employee->branch_id)
            ->where(function ($query) use ($gender) {
                $query->where('gender', $gender)
                    ->orWhere('gender', LeaveGenderEnum::all->value);
            })
            ->select('name','id')
            ->orderBy('id')
            ->get();
    }
}
