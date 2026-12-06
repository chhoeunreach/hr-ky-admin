<?php

namespace App\Resources\User;

use App\Models\User;
use App\Models\EmployeeEmploymentPeriod;
use Illuminate\Http\Resources\Json\JsonResource;

class EmployeeDetailResource extends JsonResource
{
    public function toArray($request)
    {
        $periods = $this->employmentPeriods;
        $currentPeriod = $periods->firstWhere('is_current', true);

        return [
            'name' => $this->name ?? '',
            'username' => $this->username,
            'phone' => $this->phone ?? '',
            'dob' => $this->dob ?? '' ,
            'gender' => ucfirst($this->gender) ?? '',
            'address' => ucfirst($this->address) ?? '',
            'employment_type' => removeSpecialChars($this->employment_type),
            'user_type' => removeSpecialChars($this->user_type),
            'branch' => ucfirst($this->branch?->name),
            'department' => ucfirst($this->department?->dept_name),
            'post' => ucfirst($this->post?->post_name),
            'avatar' => ($this->avatar) ? asset(User::AVATAR_UPLOAD_PATH.$this->avatar)  : asset('assets/images/img.png'),
            'joining_date' => !is_null($this->joining_date) ? ($this->joining_date):'N/A',
            'first_joining_date' => $this->joining_date,
            'current_joining_date' => $currentPeriod?->start_date?->format('Y-m-d'),
            'employment_periods' => $periods->map(fn ($period) => [
                'start_date' => $period->start_date?->format('Y-m-d'),
                'end_date' => $period->end_date?->format('Y-m-d'),
                'is_current' => (bool) $period->is_current,
            ])->values(),
            'total_employed_days' => EmployeeEmploymentPeriod::totalEmployedDays($periods),
            'employment_history_may_be_incomplete' => $periods->contains(fn ($period) => $period->source === 'legacy_import'),
            'awards' => $this->additional['awards'],
        ];
    }

}
