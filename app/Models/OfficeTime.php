<?php

namespace App\Models;

use App\Helpers\AppHelper;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;

class OfficeTime extends Model
{
    use HasFactory;

    protected $table = 'office_times';

    const CATEGORY = ['full_timer', 'part_timer'];

    public const ATTENDANCE_RULES = [
        'is_early_check_in' => 'checkin_before',
        'is_early_check_out' => 'checkout_before',
        'is_late_check_in' => 'checkin_after',
        'is_late_check_out' => 'checkout_after',
    ];

    const RECORD_PER_PAGE = 10;

    protected $fillable = [
        'company_id',
        'opening_time',
        'closing_time',
        'shift',
        'category',
        'holiday_count',
        'description',
        'is_active',
        'created_by',
        'updated_by',
        'is_early_check_in',
        'checkin_before',
        'is_early_check_out',
        'checkout_before',
        'is_late_check_in',
        'checkin_after',
        'is_late_check_out',
        'checkout_after',
        'shift_type',
        'branch_id'
    ];

    public static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            $model->created_by = Auth::user()->id ?? null;
            $model->updated_by = Auth::user()->id ?? null;
        });

        static::updating(function ($model) {
            $model->updated_by = Auth::user()->id ?? null;
        });

        if (Auth::check()  && isset(Auth::user()->branch_id)) {
            $branchId = Auth::user()->branch_id;

            static::addGlobalScope('branch', function (Builder $builder) use($branchId){
                if (AppHelper::canAccessAllBranches()) {
                    return;
                }
                 $builder->whereHas('branch', function ($query) use ($branchId) {
                    $query->whereIn('id', AppHelper::accessibleBranchIds());
                });
            });
        }
    }

    /**
     * @return BelongsTo
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'id');
    }

    /**
     * @return BelongsTo
     */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by', 'id');
    }

    /**
     * @return BelongsTo
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id', 'id');
    }

    /**
     * @return Attribute
     */
    protected function closingTime(): Attribute
    {
        return Attribute::make(
            get: fn($value) => date("g:i A", strtotime($value)),
        );
    }

    /**
     * @return Attribute
     */
    protected function openingTime(): Attribute
    {
        return Attribute::make(
            get: fn($value) => date("g:i A", strtotime($value)),
        );
    }

    public function scheduleLabel(): string
    {
        $hours = "{$this->opening_time} – {$this->closing_time}";
        $clock = '\d{1,2}:\d{2}(?::\d{2})?\s*(?:AM|PM)?';

        return preg_match("/^$clock(?:\s*[-–—]\s*|\s+)$clock$/iu", trim($this->shift))
            ? $hours
            : "{$this->shift} ($hours)";
    }

    public function scheduleSearchText(): string
    {
        $terms = [$this->shift, $this->shift_type, str_replace('_', ' ', $this->category)];
        foreach (['opening_time', 'closing_time'] as $field) {
            $time = strtotime($this->getRawOriginal($field).' UTC');
            $terms[] = gmdate('H:i:s H:i g:i:s A g:i A', $time);
            if (gmdate('i', $time) === '00') {
                $terms[] = gmdate('gA', $time);
            }
        }

        return implode(' ', $terms);
    }

    public function durationMinutes(): int
    {
        $openingTime = strtotime((string) $this->getRawOriginal('opening_time'));
        $closingTime = strtotime((string) $this->getRawOriginal('closing_time'));

        if ($openingTime === false || $closingTime === false) {
            return 0;
        }

        $duration = (int) (($closingTime - $openingTime) / 60);

        return $duration > 0 ? $duration : $duration + (24 * 60);
    }

    public function attendance(): HasMany
    {
        return $this->hasMany(Attendance::class, 'office_time_id', 'id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id', 'id');
    }

}
