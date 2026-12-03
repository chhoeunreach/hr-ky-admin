<?php

namespace App\Requests\Payroll\ReviseSalary;

use App\Repositories\UserRepository;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReviseSalaryRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }
    protected function prepareForValidation(): void
    {
        $effectiveAt = $this->input('effective_at');
        if (!$effectiveAt) {
            $effectiveAt = ($this->input('date_from') ?: now()->toDateString()).'T00:00';
        }
        try {
            $dateFrom = Carbon::createFromFormat('!Y-m-d\\TH:i', $effectiveAt, config('app.timezone'))->toDateString();
        } catch (\Throwable) {
            $dateFrom = $this->input('date_from') ?: now()->toDateString();
        }
        $this->merge(['effective_at' => $effectiveAt, 'date_from' => $dateFrom]);
    }

    public function rules(): array
    {
        return [
            'employee_id' => ['required', 'integer', Rule::exists('users', 'id')
                ->where('is_active', UserRepository::IS_ACTIVE)->where('status', UserRepository::STATUS_VERIFIED)],
            'current_salary' => ['required', 'numeric', 'min:0'],
            'increase_period' => ['required', Rule::in(['period', 'annual'])],
            'increase_type' => ['required', Rule::in(['amount', 'percent'])],
            'increment_percent' => ['nullable', 'required_if:increase_type,percent', 'numeric', 'gt:0', 'max:10000'],
            'increment_amount' => ['nullable', 'required_if:increase_type,amount', 'numeric', 'gt:0', 'max:99999999.99'],
            'remark' => ['required', 'string', 'max:2000'],
            'date_from' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'effective_at' => ['required', 'date_format:Y-m-d\\TH:i', 'before_or_equal:now'],
        ];
    }
}
