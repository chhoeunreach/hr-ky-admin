<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;

class OfficeTimeSchedule
{
    public const TABLE = 'office_time_schedules';

    public const ASSIGNMENTS = 'office_time_assignments';

    public const FIELDS = [
        'shift', 'shift_type', 'category', 'opening_time', 'closing_time',
        'holiday_count', 'description', 'is_active',
        'is_early_check_in', 'checkin_before', 'is_early_check_out', 'checkout_before',
        'is_late_check_in', 'checkin_after', 'is_late_check_out', 'checkout_after',
    ];

    private static function values(array $attributes): array
    {
        return [
            'company_id' => (int) $attributes['company_id'],
            'shift' => $attributes['shift'],
            'shift_type' => $attributes['shift_type'] ?? null,
            'category' => $attributes['category'],
            'opening_time' => strlen($attributes['opening_time']) === 5 ? $attributes['opening_time'].':00' : $attributes['opening_time'],
            'closing_time' => strlen($attributes['closing_time']) === 5 ? $attributes['closing_time'].':00' : $attributes['closing_time'],
            'holiday_count' => isset($attributes['holiday_count']) ? (int) $attributes['holiday_count'] : null,
            'description' => $attributes['description'] ?? null,
            'is_active' => (int) ($attributes['is_active'] ?? 1),
            'is_early_check_in' => (int) ($attributes['is_early_check_in'] ?? 0),
            'checkin_before' => isset($attributes['checkin_before']) ? (int) $attributes['checkin_before'] : null,
            'is_early_check_out' => (int) ($attributes['is_early_check_out'] ?? 0),
            'checkout_before' => isset($attributes['checkout_before']) ? (int) $attributes['checkout_before'] : null,
            'is_late_check_in' => (int) ($attributes['is_late_check_in'] ?? 0),
            'checkin_after' => isset($attributes['checkin_after']) ? (int) $attributes['checkin_after'] : null,
            'is_late_check_out' => (int) ($attributes['is_late_check_out'] ?? 0),
            'checkout_after' => isset($attributes['checkout_after']) ? (int) $attributes['checkout_after'] : null,
        ];
    }

    public static function fingerprint(array $attributes): string
    {
        return hash('sha256', serialize(self::values($attributes)));
    }

    public static function resolveId(array $attributes): int
    {
        $values = self::values($attributes);
        $fingerprint = hash('sha256', serialize($values));
        if (array_key_exists('sort_order', $attributes)) {
            $values['sort_order'] = $attributes['sort_order'];
        }
        DB::table(self::TABLE)->upsert([$values + ['fingerprint' => $fingerprint]], ['fingerprint'], ['fingerprint']);

        return DB::table(self::TABLE)->where('fingerprint', $fingerprint)->value('id');
    }
}
