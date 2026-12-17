<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/** An employee hides another employee's posts, comments and stories. */
class SocialUserBlock extends Model
{
    private const MIGRATED = 'social_user_blocks.migrated';

    protected $fillable = ['company_id', 'user_id', 'blocked_user_id'];

    public function blockedUser()
    {
        return $this->belongsTo(User::class, 'blocked_user_id')->withTrashed();
    }

    /**
     * Removes rows written by users that [$userId] blocked. Rows whose
     * [$column] is NULL (former employees, system rows) are kept.
     */
    public static function excludeBlockedAuthors($query, int $userId, string $column = 'user_id')
    {
        if (!static::migrated()) return $query;
        $qualified = $query->getModel()->qualifyColumn($column);

        return $query->whereNotExists(fn ($blocked) => $blocked
            ->selectRaw('1')
            ->from('social_user_blocks')
            ->where('social_user_blocks.user_id', $userId)
            ->whereColumn('social_user_blocks.blocked_user_id', $qualified));
    }

    /** Whether [$userId] blocked [$authorId]. */
    public static function blocks(int $userId, ?int $authorId): bool
    {
        if ($authorId === null || $authorId === $userId || !static::migrated()) return false;

        return static::query()->where('user_id', $userId)->where('blocked_user_id', $authorId)->exists();
    }

    /**
     * Until the migration runs, behave as if nobody blocked anyone. Only a
     * positive answer is cached, so a long-running worker notices the
     * migration without a restart.
     */
    public static function migrated(): bool
    {
        if (app()->bound(self::MIGRATED)) return true;
        if (!Schema::hasTable('social_user_blocks')) return false;
        app()->instance(self::MIGRATED, true);

        return true;
    }
}
