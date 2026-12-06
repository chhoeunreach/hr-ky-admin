<?php

namespace App\Services;

use App\Models\EmployeeEmploymentPeriod;
use App\Models\EmployeeProfile;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class EmployeeEmploymentPeriodService
{
    public function scheduleEnd(User $employee, string $endDate, ?string $reason): ?EmployeeEmploymentPeriod
    {
        $period = EmployeeEmploymentPeriod::where('employee_id', $employee->id)
            ->where('is_current', true)
            ->latest('start_date')
            ->lockForUpdate()
            ->first();

        if (!$period && !EmployeeEmploymentPeriod::where('employee_id', $employee->id)->exists() && $employee->joining_date) {
            $period = EmployeeEmploymentPeriod::create([
                'employee_id' => $employee->id,
                'start_date' => $employee->joining_date,
                'is_current' => true,
                'source' => 'initial',
                'note' => 'Initial employment period created from the employee joining date.',
            ]);
        }

        if (!$period) {
            return null;
        }

        if (Carbon::parse($endDate)->lt($period->start_date)) {
            throw ValidationException::withMessages([
                'last_working_day' => 'The separation date must not be before the current employment period starts.',
            ]);
        }

        $period->update([
            'end_date' => $endDate,
            'end_reason' => $reason,
            'is_current' => Carbon::parse($endDate)->gte(today()),
            'updated_by' => auth()->id(),
        ]);

        $profile = EmployeeProfile::firstOrNew(['employee_id' => $employee->id]);
        $profile->last_working_date = $endDate;
        $profile->employment_end_reason = $reason;
        $profile->updated_by = auth()->id();
        if (!$profile->exists) {
            $profile->created_by = auth()->id();
        }
        $profile->save();

        return $period;
    }

    public function finishEnd(User $employee, string $endDate, string $employmentStatus, ?string $reason): void
    {
        $period = EmployeeEmploymentPeriod::where('employee_id', $employee->id)
            ->whereDate('end_date', $endDate)
            ->latest('start_date')
            ->first();

        if ($period) {
            $period->update([
                'is_current' => false,
                'end_reason' => $reason ?: $period->end_reason,
                'updated_by' => auth()->id(),
            ]);
        }

        $profile = EmployeeProfile::firstOrNew(['employee_id' => $employee->id]);
        $profile->employment_status = $employmentStatus;
        $profile->last_working_date = $endDate;
        $profile->employment_end_reason = $reason;
        $profile->updated_by = auth()->id();
        if (!$profile->exists) {
            $profile->created_by = auth()->id();
        }
        $profile->save();
    }
}
