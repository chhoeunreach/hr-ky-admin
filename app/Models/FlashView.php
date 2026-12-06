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

    protected $guarded = ['id'];
    protected $casts = [
        'role_ids' => 'array',
        'branch_ids' => 'array',
        'department_ids' => 'array',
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
        $matches = static function ($value, $selected): bool {
            $selected = array_values(array_filter(array_map('intval', (array) $selected)));
            return !$selected || in_array((int) $value, $selected, true);
        };

        return ($this->birthday_company_id === null || (int) $user->company_id === (int) $this->birthday_company_id)
            && $matches($user->role_id, $this->role_ids)
            && $matches($user->branch_id, $this->branch_ids)
            && $matches($user->department_id, $this->department_ids);
    }
}
