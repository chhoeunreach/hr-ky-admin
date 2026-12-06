<?php


/**
 * Created by PhpStorm.
 * User: sandeep
 * Date: 8/1/2021
 * Time: 5:20 PM
 */

namespace App\Resources\User;

use App\Models\EmployeeEmploymentPeriod;
use App\Models\User;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray($request)
    {
        $periods = $this->employmentPeriods;
        $currentPeriod = $periods->firstWhere('is_current', true);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'username' => $this->username,
            'phone' => $this->phone,
            'dob' => $this->dob,
            'gender' => ucfirst($this->gender),
            'address' => ucfirst($this->address),
            'status' => ucfirst($this->status),
            'leave_allocated' => $this->leave_allocated,
            'employment_type' => removeSpecialChars($this->employment_type),
            'office_time' => ($this->officeTime->opening_time). ' - ' .($this->officeTime->closing_time),
            'branch' => ucfirst($this->branch?->name),
            'department' => ucfirst($this->department?->dept_name),
            'post' => ucfirst($this->post?->post_name),
            'role' => ucfirst($this->role?->name),
            'theme_mode' => $this->app_theme_mode ?: User::DEFAULT_THEME_MODE,
            'avatar' => ($this->avatar) ? asset(User::AVATAR_UPLOAD_PATH.$this->avatar)  : asset('assets/images/img.png'),
            'joining_date' => !is_null($this->joining_date) ? ($this->joining_date) : 'N/A',
            'first_joining_date' => $this->joining_date,
            'current_joining_date' => $currentPeriod?->start_date?->format('Y-m-d'),
            'employment_periods' => $periods->map(fn ($period) => [
                'start_date' => $period->start_date?->format('Y-m-d'),
                'end_date' => $period->end_date?->format('Y-m-d'),
                'is_current' => (bool) $period->is_current,
            ])->values(),
            'total_employed_days' => EmployeeEmploymentPeriod::totalEmployedDays($periods),
            'employment_history_may_be_incomplete' => $periods->contains(fn ($period) => $period->source === 'legacy_import'),
            'bank_name' => !is_null($this?->accountDetail?->bank_name) ? removeSpecialChars($this?->accountDetail?->bank_name):'N/A',
            'bank_account_no' =>  !is_null($this?->accountDetail?->bank_account_no) ? ($this?->accountDetail?->bank_account_no):'N/A',
            'bank_account_type' => !is_null($this?->accountDetail?->bank_account_type) ? removeSpecialChars($this?->accountDetail?->bank_account_type):'N/A',
        ];
    }
}












