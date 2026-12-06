<?php

namespace App\Requests\Leave;

use App\Enum\LeaveGenderEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LeaveTypeRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    public function prepareForValidation()
    {
        if (! auth('admin')->check() && auth()->check()) {
            $this->merge(['branch_id' => [(string) auth()->user()->branch_id]]);
        } elseif ($this->has('branch_id')) {
            $raw = $this->input('branch_id');
            $branches = is_array($raw) ? $raw : [$raw];
            $branches = array_values(array_unique(array_filter($branches, fn ($v) => $v !== null && $v !== '' && $v !== '__all__')));
            $this->merge(['branch_id' => $branches]);
        }
    }

    public function rules()
    {
        return [
            'branch_id' => ['required', 'array', 'min:1'],
            'branch_id.*' => ['integer', 'exists:branches,id'],
            'name' => ['required', 'string', 'max:191'],
            'early_exit' => ['sometimes', 'boolean', Rule::in([1, 0])],
            'leave_paid' => ['nullable', 'boolean', Rule::in([1, 0])],
            'leave_allocated' => ['nullable', 'required_if:leave_paid,1', 'numeric', 'min:1'],
            'gender' => ['required', Rule::in(array_column(LeaveGenderEnum::cases(), 'value'))],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
