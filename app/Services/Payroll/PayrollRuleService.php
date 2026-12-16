<?php

namespace App\Services\Payroll;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Conditions of the monthly payroll that can be changed on the settings page. */
class PayrollRuleService
{
    public const ROUNDING = ['none', 'nearest', 'down', 'up'];

    public const REWARDS = ['extra', 'bonus'];

    private bool $installed = false;

    /** Used for every condition that has not been changed. */
    public static function defaults(): array
    {
        return [
            // Pay for an employee who did not rest: unused rest days x daily rate x multiplier (extra), or the fixed amounts (bonus).
            'reward' => 'bonus',
            'bonus_default' => 20.0,
            // The first matching row is used: an exact position, or a department containing the text.
            'bonus_rates' => [
                ['match' => 'position', 'text' => 'ថ្នាក់ដឹកនាំ', 'amount' => 50.0],
                ['match' => 'position', 'text' => 'ប្រធាន', 'amount' => 30.0],
                ['match' => 'department', 'text' => 'ជាង', 'amount' => 30.0],
            ],
            'bonus_require_checkout' => true,
            'bonus_allow_time_leave' => false,
            'bonus_missed_days' => 0,
            'bonus_max_day_off' => null,
            // 0 divides by the number of days in the month.
            'divisor' => 30,
            // Days of pay deducted for one day.
            'cut_unpaid_leave' => 1.0,
            'cut_absence' => 1.0,
            'cut_day_off' => 0.0,
            'round_deduction' => 'none',
            'round_extra' => 'none',
            'loan' => 'month',
            'loan_from' => null,
            'increase_start' => 'previous',
            'late_minutes' => 15,
            'include_without_joining_date' => false,
        ];
    }

    /** False until the migration has been run; the defaults are used until then. */
    public function ready(): bool
    {
        return $this->installed = $this->installed || (Schema::hasTable('monthly_rest_day_settings')
            && Schema::hasColumn('monthly_rest_day_settings', 'rules'));
    }

    public function all(): array
    {
        $saved = $this->ready() ? DB::table('monthly_rest_day_settings')->where('id', 1)->value('rules') : null;
        $saved = $saved ? json_decode($saved, true) : null;
        $rules = array_replace(self::defaults(), array_intersect_key(is_array($saved) ? $saved : [], self::defaults()));
        if (!in_array($rules['reward'], self::REWARDS, true)) $rules['reward'] = self::defaults()['reward'];
        return $rules;
    }

    public function get(string $key): mixed
    {
        return $this->all()[$key];
    }

    /** Null restores the defaults. */
    public function save(?array $rules, string $actor): void
    {
        DB::table('monthly_rest_day_settings')->where('id', 1)->update([
            'rules' => $rules === null ? null : json_encode($rules, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'updated_by' => $actor, 'updated_at' => now(),
        ]);
    }

    public static function round(float $amount, string $mode): float
    {
        $amount = round($amount, 2);
        return match ($mode) {
            'nearest' => round($amount),
            'down' => floor($amount),
            'up' => ceil($amount),
            default => $amount,
        };
    }
}
