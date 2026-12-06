<?php

namespace App\Models;

use App\Services\Community\CommunityMedia;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FlashView extends Model
{
    use \App\Models\Concerns\HasAdaptiveVideo;

    public const TYPES = [...CommunityMedia::TYPES, 'slideshow'];

    protected static function booted(): void
    {
        static::updated(function ($model) {
            if ($model->wasChanged('media_url')) {
                $model->removeMediaAfterCommit($model->getOriginal('media_url'));
            }
        });
        static::deleted(fn ($model) => $model->removeMediaAfterCommit($model->media_url));
    }

    private function removeMediaAfterCommit(?string $url): void
    {
        if (!$url) {
            return;
        }
        $cleanup = fn () => rescue(fn () => CommunityMedia::removeUnused($url));
        $connection = $this->getConnection();
        if ($connection->transactionLevel() > 0) {
            $connection->afterCommit($cleanup);
        } else {
            $cleanup();
        }
    }

    protected $appends = ['playback_url'];
    protected $hidden = ['employee_ids'];

    protected $guarded = ['id'];
    protected $casts = [
        'role_ids' => 'array',
        'branch_ids' => 'array',
        'department_ids' => 'array',
        'department_group_ids' => 'array',
        'employee_ids' => 'array',
        'is_active' => 'boolean',
        'is_birthday_template' => 'boolean',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'last_alert_sent_at' => 'datetime',
    ];

    public function slides(): HasMany
    {
        return $this->hasMany(FlashViewSlide::class)->orderBy('position');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_birthday_template', false)->withinActiveWindow();
    }

    public function scopeWithinActiveWindow(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    public function visibleTo(User $user): bool
    {
        if ($this->birthday_company_id !== null && (int) $user->company_id !== (int) $this->birthday_company_id) {
            return false;
        }

        foreach ($this->recipientFilters() as $column => $ids) {
            if ($ids && !in_array((int) $user->{$column}, $ids, true)) {
                return false;
            }
        }

        $departments = $this->selectedIds($this->department_ids);
        $groups = $this->selectedIds($this->department_group_ids);
        if ((!$departments && !$groups) || in_array((int) $user->department_id, $departments, true)) {
            return true;
        }
        if (!$groups || !$user->department_id) {
            return false;
        }

        $user->loadMissing(['department' => fn ($query) => $query->withoutGlobalScopes()]);
        return $user->department !== null
            && (int) $user->department->company_id === (int) $user->company_id
            && in_array((int) $user->department->department_group_id, $groups, true);
    }

    public function matchingRecipients(Builder $query): Builder
    {
        if ($this->birthday_company_id !== null) {
            $query->where('company_id', $this->birthday_company_id);
        }

        foreach ($this->recipientFilters() as $column => $ids) {
            if ($ids) {
                $query->whereIn($column, $ids);
            }
        }

        $departments = $this->selectedIds($this->department_ids);
        $groups = $this->selectedIds($this->department_group_ids);
        if ($departments || $groups) {
            $query->where(function ($query) use ($departments, $groups) {
                if ($departments) {
                    $query->whereIn('department_id', $departments);
                }
                if ($groups) {
                    $query->orWhereIn('department_id', Department::withoutGlobalScopes()
                        ->select('departments.id')
                        ->whereColumn('departments.company_id', 'users.company_id')
                        ->whereIn('departments.department_group_id', $groups));
                }
            });
        }

        return $query;
    }

    private function recipientFilters(): array
    {
        return array_map(
            fn ($ids) => $this->selectedIds($ids),
            [
                'role_id' => $this->role_ids,
                'branch_id' => $this->branch_ids,
                'id' => $this->employee_ids,
            ],
        );
    }

    private function selectedIds(?array $ids): array
    {
        return array_values(array_filter(array_map('intval', $ids ?? [])));
    }
}
