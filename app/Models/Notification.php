<?php

namespace App\Models;

use App\Helpers\AppHelper;
use App\Events\CompanyNotificationChanged;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

class Notification extends Model
{
    use HasFactory;

    const RECORDS_PER_PAGE = 20;
    const APP_UPDATE = 'app_update';

    const TYPES = [
        'general',
        self::APP_UPDATE,
        'comment',
        'project',
        'task',
        'attendance',
        'leave',
        'support',
        'tada',
        'holiday',
        'payroll',
        'resignation',
        'termination'
    ];

    protected $table = 'notifications';

    protected $fillable = [
        'title',
        'description',
        'app_update',
        'type',
        'notification_for_id',
        'notification_publish_date',
        'company_id',
        'is_active',
        'created_by',
        'updated_by',
    ];

    protected $casts = ['app_update' => 'array'];

    public static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            $model->created_by = Auth::user()->id ?? null;
            $model->notification_publish_date = Carbon::now()->format('Y-m-d H:i:s');
        });

        static::updating(function ($model) {
            $model->updated_by = Auth::user()->id ?? null;
            $model->notification_publish_date = Carbon::now()->format('Y-m-d H:i:s');
        });

        static::deleting(function($notifiedUserDetail){
            $notifiedUserDetail->notifiedUsers()->delete();
        });

        if (Auth::check()  && isset(Auth::user()->branch_id)) {
            $branchId = Auth::user()->branch_id;

            static::addGlobalScope('branch', function (Builder $builder) use($branchId){
                if (AppHelper::canAccessAllBranches()) {
                    return;
                }
                $builder->whereHas('createdBy', function ($query) use ($branchId) {
                        $query->whereIn('branch_id', AppHelper::accessibleBranchIds());
                    });

            });
        }

    }

    protected static function booted(): void
    {
        static::created(function (self $notification): void {
            if ($notification->company_id) {
                CompanyNotificationChanged::publish(
                    (int) $notification->company_id,
                    (int) $notification->id,
                );
            }
        });
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by', 'id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id', 'id');
    }

    public function notifiedUsers(): HasMany
    {
        return $this->hasMany(UserNotification::class, 'notification_id', 'id');
    }

}
