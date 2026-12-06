<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class EmployeeEmploymentPeriod extends Model
{
    use HasFactory;

    protected $fillable = [
        'employee_id',
        'start_date',
        'end_date',
        'is_current',
        'start_reason',
        'end_reason',
        'source',
        'note',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'is_current' => 'boolean',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'employee_id');
    }

    public static function totalEmployedDays(iterable $periods): ?int
    {
        $today = today();
        $knownPeriods = collect($periods)->filter(fn (self $period) => $period->is_current || $period->end_date);
        if ($knownPeriods->isEmpty()) {
            return null;
        }

        return $knownPeriods->sum(function (self $period) use ($today): int {
            $start = Carbon::parse($period->start_date)->startOfDay();
            $end = $period->end_date ? Carbon::parse($period->end_date)->startOfDay() : $today;
            if ($period->is_current && $end->gt($today)) {
                $end = $today;
            }

            return $end->lt($start) ? 0 : (int) $start->diffInDays($end) + 1;
        });
    }
}
