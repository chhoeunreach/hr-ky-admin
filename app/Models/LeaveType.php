<?php

namespace App\Models;

use App\Helpers\AppHelper;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LeaveType extends Model
{
    use HasFactory;

    protected $table = 'leave_types';

    protected $fillable = [
        'name',
        'slug',
        'leave_allocated',
        'company_id',
        'leave_type_group_id',
        'is_active',
        'early_exit',
        'created_by',
        'updated_by',
        'branch_id',
        'gender'
    ];

    const RECORDS_PER_PAGE = 20;

    const IS_ACTIVE = 1;


    public static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            $model->created_by = Auth::user()->id ?? null;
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

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by', 'id');
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by', 'id');
    }


    public function company()
    {
        return $this->belongsTo(Company::class, 'company_id', 'id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id', 'id');
    }

    public function leaveTypeGroup(): BelongsTo
    {
        return $this->belongsTo(LeaveTypeGroup::class, 'leave_type_group_id', 'id');
    }

    public static function uniqueSlug(string $name, ?int $branchId = null, ?int $ignoreId = null): string
    {
        $base = Str::slug($name);
        if ($base === '') {
            $base = 'leave-type';
        }

        $candidate = $branchId ? "{$base}-b{$branchId}" : $base;
        $suffix = 1;
        while (
            static::withoutGlobalScopes()
                ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->where('slug', $candidate)
                ->exists()
        ) {
            $candidate = "{$base}-" . ($branchId ? "b{$branchId}-" : '') . $suffix++;
        }

        return $candidate;
    }

}
