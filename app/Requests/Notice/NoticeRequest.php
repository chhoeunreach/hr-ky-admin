<?php

namespace App\Requests\Notice;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Models\Department;
use App\Models\OfficeTime;
use App\Models\User;

class NoticeRequest extends FormRequest
{
    protected function failedValidation(\Illuminate\Contracts\Validation\Validator $validator)
    {
        if ($this->expectsJson()) {
            throw new \Illuminate\Http\Exceptions\HttpResponseException(response()->json([
                'message' => __('index.dialog_validation_title'),
                'errors' => $validator->errors(),
            ], 422));
        }
        parent::failedValidation($validator);
    }

    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    public function prepareForValidation()
    {

        if (!auth('admin')->check() && auth()->check()) {
            $this->merge(['branch_ids' => [auth()->user()->branch_id]]);
        } elseif (!$this->has('branch_ids') && $this->filled('branch_id')) {
            $this->merge(['branch_ids' => [$this->input('branch_id')]]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'branch_ids' => 'required|array|min:1',
            'branch_ids.*' => ['required', 'integer', 'distinct', Rule::exists('branches', 'id')->where('company_id', \App\Helpers\AppHelper::getAuthUserCompanyId())],
            'title' => 'required|string',
            'description' => 'required|string|min:10',
            'department_ids' => 'nullable|array',
            'department_ids.*' => ['integer', 'distinct', Rule::exists('departments', 'id')->where('company_id', \App\Helpers\AppHelper::getAuthUserCompanyId())],
            'office_time_id' => ['nullable', 'integer', Rule::exists('office_times', 'id')->where('company_id', \App\Helpers\AppHelper::getAuthUserCompanyId())],
            'receiver' => 'required|array|min:1',
            'receiver.*.notice_receiver_id' => 'required|exists:users,id',
            'notice_publish_date' => 'nullable|date|after_or_equal:today',
            'is_active' => ['nullable', 'boolean', Rule::in([1, 0])],
            'send_work_alert' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $branchIds = array_filter((array) $this->input('branch_ids', []), 'is_numeric');
            $departmentIds = array_filter((array) $this->input('department_ids', []), 'is_numeric');
            $officeTimeId = $this->input('office_time_id');

            if ($branchIds && $departmentIds && Department::whereIn('id', $departmentIds)->whereNotIn('branch_id', $branchIds)->exists()) {
                $validator->errors()->add('department_ids', 'Selected departments must belong to one of the selected branches.');
            }
            if ($branchIds && $officeTimeId && OfficeTime::where('id', $officeTimeId)->whereNotIn('branch_id', $branchIds)->exists()) {
                $validator->errors()->add('office_time_id', 'Selected office time must belong to one of the selected branches.');
            }

            $receiverIds = collect((array) $this->input('receiver', []))->pluck('notice_receiver_id')->filter()->unique()->all();
            if ($receiverIds && $branchIds) {
                $recipients = User::whereIn('id', $receiverIds)->whereIn('branch_id', $branchIds);
                if ($departmentIds) $recipients->whereIn('department_id', $departmentIds);
                if ($officeTimeId) $recipients->where('office_time_id', $officeTimeId);
                if ($recipients->count() !== count($receiverIds)) {
                    $validator->errors()->add('receiver', 'Selected employees must match the selected branches, departments, and office time.');
                }
            }
        });
    }
}
