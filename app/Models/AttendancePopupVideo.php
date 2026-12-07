<?php

namespace App\Models;

use App\Services\Community\CommunityMedia;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AttendancePopupVideo extends Model
{
    use \App\Models\Concerns\HasAdaptiveVideo;

    public const TRIGGER_EARLY_CHECK_IN = 'early_check_in';
    public const TRIGGER_LATE_CHECK_IN = 'late_check_in';
    public const TRIGGER_EARLY_CHECK_OUT = 'early_check_out';
    public const TRIGGER_LATE_CHECK_OUT = 'late_check_out';
    public const TRIGGER_ISSUE_LOCATION_DISABLED = 'issue_location_disabled';
    public const TRIGGER_ISSUE_OUT_OF_GEOFENCE = 'issue_out_of_geofence';
    public const TRIGGER_ISSUE_GPS_ACCURACY = 'issue_gps_accuracy';
    public const TRIGGER_ISSUE_DEVICE_CLOCK = 'issue_device_clock';
    public const TRIGGER_ISSUE_WIFI_BSSID = 'issue_wifi_bssid';
    public const TRIGGER_ISSUE_SELFIE_CAMERA = 'issue_selfie_camera';
    public const TRIGGER_ISSUE_GENERAL_ERROR = 'issue_general_error';

    public const SCAN_TRIGGER_TYPES = [
        self::TRIGGER_EARLY_CHECK_IN => 'មកលឿន (Early Check-In)',
        self::TRIGGER_LATE_CHECK_IN => 'មកយឺត (Late Check-In)',
        self::TRIGGER_EARLY_CHECK_OUT => 'ចេញមុនម៉ោង (Early Check-Out)',
        self::TRIGGER_LATE_CHECK_OUT => 'ចេញក្រោយម៉ោង (Late Check-Out)',
    ];

    public const ISSUE_TRIGGER_TYPES = [
        self::TRIGGER_ISSUE_LOCATION_DISABLED => 'មិនបានបើកទីតាំង / GPS / Permission',
        self::TRIGGER_ISSUE_OUT_OF_GEOFENCE => 'នៅក្រៅតំបន់អនុញ្ញាត (Out of Geofence)',
        self::TRIGGER_ISSUE_GPS_ACCURACY => 'GPS ខ្សោយ ឬ Fake GPS',
        self::TRIGGER_ISSUE_DEVICE_CLOCK => 'ម៉ោងលើទូរស័ព្ទខុសពី Server (Device Clock)',
        self::TRIGGER_ISSUE_WIFI_BSSID => 'ភ្ជាប់ Wi-Fi មិនត្រឹមត្រូវ (Wi-Fi / Router BSSID)',
        self::TRIGGER_ISSUE_SELFIE_CAMERA => 'បញ្ហាថត Selfie ឬ Permission កាមេរ៉ា',
        self::TRIGGER_ISSUE_GENERAL_ERROR => 'បញ្ហា Requirement ផ្សេងៗទូទៅ (General Error)',
    ];

    public const TRIGGER_TYPES = self::SCAN_TRIGGER_TYPES + self::ISSUE_TRIGGER_TYPES;

    public const MEDIA_TYPES = ['video', 'youtube', 'facebook'];

    public const FREQUENCIES = [
        'always' => 'រាល់ដងពេលត្រូវលក្ខខណ្ឌ (Every matching scan)',
        'once_per_day' => '១ ដងក្នុង ១ ថ្ងៃ (Once per day)',
        'once' => '១ ដងគត់សម្រាប់បុគ្គលិកម្នាក់ (Once per employee)',
    ];

    protected $appends = ['playback_url'];

    protected $guarded = ['id'];

    protected $casts = [
        'min_minutes' => 'integer',
        'max_minutes' => 'integer',
        'delay_seconds' => 'integer',
        'duration_seconds' => 'integer',
        'aspect_ratio' => 'float',
        'skip_after_seconds' => 'integer',
        'auto_close' => 'boolean',
        'branch_ids' => 'array',
        'department_ids' => 'array',
        'role_ids' => 'array',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'priority' => 'integer',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::updated(function (self $model): void {
            if ($model->wasChanged('media_url')) {
                $model->removeMediaAfterCommit($model->getOriginal('media_url'));
            }
        });

        static::deleted(function (self $model): void {
            $model->removeMediaAfterCommit($model->media_url);
        });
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

    public function logs(): HasMany
    {
        return $this->hasMany(AttendancePopupVideoLog::class, 'attendance_popup_video_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    public function matchesMinutes(int $minutes): bool
    {
        if ($minutes < (int) $this->min_minutes) {
            return false;
        }

        if ($this->max_minutes !== null && $minutes > (int) $this->max_minutes) {
            return false;
        }

        return true;
    }

    public function matchesUser(User $user): bool
    {
        if ($this->company_id !== null && (int) $user->company_id !== (int) $this->company_id) {
            return false;
        }

        $filters = [
            'branch_id' => $this->selectedIds($this->branch_ids),
            'department_id' => $this->selectedIds($this->department_ids),
            'role_id' => $this->selectedIds($this->role_ids),
        ];

        foreach ($filters as $column => $ids) {
            if ($ids && !in_array((int) $user->{$column}, $ids, true)) {
                return false;
            }
        }

        return true;
    }

    public function isIssueTrigger(): bool
    {
        return array_key_exists((string) $this->trigger_type, self::ISSUE_TRIGGER_TYPES);
    }

    public function minuteRangeLabel(): string
    {
        if ($this->isIssueTrigger()) {
            return 'វីដេអូណែនាំពេលជួបបញ្ហា (Auto on Error)';
        }

        $min = (int) $this->min_minutes;
        if ($this->max_minutes === null) {
            return "ចាប់ពី {$min} នាទីឡើងទៅ (>= {$min} min)";
        }

        return "{$min} – {$this->max_minutes} នាទី";
    }

    public function delayLabel(): string
    {
        $seconds = (int) $this->delay_seconds;
        if ($seconds <= 0) {
            return 'ភ្លាមៗក្រោយស្កែន (0s)';
        }
        if ($seconds % 60 === 0) {
            $mins = (int) ($seconds / 60);
            return "ក្រោយស្កែន {$mins} នាទី";
        }

        return "ក្រោយស្កែន {$seconds} វិនាទី";
    }

    /**
     * @param array<int, mixed>|null $values
     * @return array<int, int>
     */
    private function selectedIds(?array $values): array
    {
        return array_values(array_filter(array_map('intval', $values ?? [])));
    }
}
