<?php

namespace App\Services\Auth;

use App\Models\EmployeeSessionEvent;
use App\Models\TelegramGroup;
use App\Models\User;
use App\Services\TelegramService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Tracks which phones an employee is signed in on.
 *
 * A new login never signs other phones out by itself. With the admin toggle
 * "single-device-login" on, a login from a second phone is refused until the
 * first phone logs out or an admin clears its session. Phone switches and
 * refused logins that look like buddy punching are reported to the Telegram
 * "Work-hours Presence" channel. Sessions are cleared only by an admin.
 */
class EmployeeSessionService
{
    public const SETTING_SLUG = 'single-device-login';
    public const IN_USE_ERROR_CODE = 'ACCOUNT_IN_USE_ON_ANOTHER_PHONE';
    public const CLEARED_HEADER = 'X-KY-Session-Cleared';
    public const CLEARED_ERROR_CODE = 'SESSION_CLEARED_BY_ADMIN';

    /** A switch this close to a check-in/out scan is treated as suspicious. */
    public const SCAN_WINDOW_MINUTES = 30;

    /** This many switches in one day is treated as suspicious. */
    public const REPEATED_SWITCH_THRESHOLD = 2;

    private const CLEARED_CACHE_PREFIX = 'ky:session-cleared:';
    private const CLEARED_CACHE_DAYS = 30;

    public function __construct(private readonly TelegramService $telegram)
    {
    }

    /** Admin toggle in App Settings; off unless an admin turns it on. */
    public function isSingleDeviceEnabled(): bool
    {
        if (! Schema::hasTable('app_settings')) {
            return false;
        }

        return (int) DB::table('app_settings')->where('slug', self::SETTING_SLUG)->value('status') === 1;
    }

    /**
     * An active session of [user] on a phone other than [newRawUuid], newest
     * first. Signing in again on the same phone is always allowed. Legacy
     * sessions without a recorded phone never block a login (an admin can
     * still clear them), so turning the toggle on cannot lock people out.
     */
    public function otherActiveDevice(User $user, ?string $newRawUuid): ?object
    {
        $newKey = self::deviceKey($newRawUuid);
        if ($newKey === null) {
            return null;
        }

        return $this->activeSessions($user)->first(
            fn ($session) => $session->device_key !== null && ! hash_equals($session->device_key, $newKey)
        );
    }

    /** Same hash AuthApiController stores in token names and user_locations. */
    public static function deviceKey(?string $rawUuid): ?string
    {
        $rawUuid = (string) $rawUuid;

        return trim($rawUuid) === '' ? null : hash('sha256', $rawUuid);
    }

    /**
     * The phone this employee used last, read before the new login overwrites
     * it. Falls back to the device inventory because logout clears users.uuid.
     *
     * @return array{key: string, name: ?string}|null
     */
    public function previousDevice(User $user): ?array
    {
        $key = self::deviceKey($user->uuid);
        $name = null;

        if (Schema::hasTable('user_locations')) {
            $query = DB::table('user_locations')->where('user_id', $user->id);
            $row = $key !== null
                ? (clone $query)->where('device_key', $key)->first(['device_key', 'device_name'])
                : $query->orderByDesc('updated_at')->orderByDesc('id')->first(['device_key', 'device_name']);

            if ($row) {
                $key ??= $row->device_key;
                $name = $row->device_name;
            }
        }

        return $key === null ? null : ['key' => $key, 'name' => $name];
    }

    /**
     * Signed-in mobile sessions of [user], newest first.
     *
     * @return \Illuminate\Support\Collection<int, object{id: string, device_name: ?string, platform: ?string, created_at: ?string}>
     */
    public function activeSessions(User $user)
    {
        if (! Schema::hasTable('oauth_access_tokens')) {
            return collect();
        }

        return DB::table('oauth_access_tokens')
            ->where('user_id', $user->id)
            ->where('revoked', false)
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get(['id', 'name', 'created_at'])
            ->map(function ($token) {
                $meta = self::tokenMeta((string) $token->name);

                return (object) [
                    'id' => (string) $token->id,
                    'device_key' => isset($meta['device_key']) ? (string) $meta['device_key'] : null,
                    'device_name' => $meta['device_name'] ?? null,
                    'platform' => $meta['platform'] ?? null,
                    'created_at' => $token->created_at,
                ];
            });
    }

    /** Device details stored in the token name by AuthApiController. */
    public static function tokenMeta(string $tokenName): array
    {
        if (! str_starts_with($tokenName, 'device-login:')) {
            return [];
        }
        $meta = json_decode(substr($tokenName, strlen('device-login:')), true);

        return is_array($meta) ? $meta : [];
    }

    /** Admin action: keep only the newest phone signed in. */
    public function keepLatestSession(User $user): int
    {
        $sessions = $this->activeSessions($user);
        if ($sessions->count() <= 1) {
            return 0;
        }

        return $this->revokeTokens($user, $sessions->skip(1)->pluck('id')->all());
    }

    /** Admin action: sign every phone of the employee out. */
    public function clearAllSessions(User $user): int
    {
        return $this->revokeTokens($user, $this->activeSessions($user)->pluck('id')->all());
    }

    /**
     * Revokes the given Passport tokens and remembers why, so each phone is
     * told it was signed out by an admin instead of a generic expiry.
     *
     * @param  list<string>  $tokenIds
     */
    private function revokeTokens(User $user, array $tokenIds): int
    {
        if ($tokenIds === [] || ! Schema::hasTable('oauth_access_tokens')) {
            return 0;
        }

        $revoked = DB::table('oauth_access_tokens')
            ->where('user_id', $user->id)
            ->whereIn('id', $tokenIds)
            ->where('revoked', false)
            ->update(['revoked' => true, 'updated_at' => now()]);

        foreach ($tokenIds as $tokenId) {
            Cache::put(
                self::CLEARED_CACHE_PREFIX.$tokenId,
                ['cleared_at' => now()->toIso8601String()],
                now()->addDays(self::CLEARED_CACHE_DAYS)
            );
        }

        return $revoked;
    }

    /**
     * True when the bearer token on [request] was revoked by an admin.
     * The JWT is only decoded to find its id; authentication already failed.
     */
    public function wasClearedByAdmin(Request $request): bool
    {
        $tokenId = self::tokenIdFromJwt((string) $request->bearerToken());

        return $tokenId !== null && Cache::has(self::CLEARED_CACHE_PREFIX.$tokenId);
    }

    public static function tokenIdFromJwt(string $jwt): ?string
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            return null;
        }

        $payload = json_decode((string) base64_decode(strtr($parts[1], '-_', '+/'), true), true);
        $jti = is_array($payload) ? ($payload['jti'] ?? null) : null;

        return is_string($jti) && preg_match('/^[A-Za-z0-9]{1,100}$/', $jti) ? $jti : null;
    }

    /**
     * Records a login refused because the account is signed in on another
     * phone, flagged like a phone switch.
     */
    public function recordBlockedLogin(
        User $user,
        object $otherSession,
        ?string $newRawUuid,
        ?string $newDeviceName,
        ?string $ipAddress = null,
        ?float $latitude = null,
        ?float $longitude = null,
    ): ?EmployeeSessionEvent {
        return $this->recordEvent(
            EmployeeSessionEvent::TYPE_BLOCKED_LOGIN,
            $user,
            ['key' => $otherSession->device_key, 'name' => $otherSession->device_name],
            $newRawUuid,
            $newDeviceName,
            $ipAddress,
            $latitude,
            $longitude,
        );
    }

    /**
     * Records a login from a different phone than the previous one and flags
     * it when it happens during a shift, near a scan, or repeatedly.
     */
    public function recordDeviceSwitch(
        User $user,
        ?array $previousDevice,
        ?string $newRawUuid,
        ?string $newDeviceName,
        ?string $ipAddress = null,
        ?float $latitude = null,
        ?float $longitude = null,
    ): ?EmployeeSessionEvent {
        $newKey = self::deviceKey($newRawUuid);
        if ($previousDevice === null || $newKey === null || hash_equals($previousDevice['key'], $newKey)) {
            return null;
        }

        return $this->recordEvent(
            EmployeeSessionEvent::TYPE_DEVICE_SWITCH,
            $user,
            $previousDevice,
            $newRawUuid,
            $newDeviceName,
            $ipAddress,
            $latitude,
            $longitude,
        );
    }

    private function recordEvent(
        string $eventType,
        User $user,
        array $fromDevice,
        ?string $newRawUuid,
        ?string $newDeviceName,
        ?string $ipAddress,
        ?float $latitude,
        ?float $longitude,
    ): ?EmployeeSessionEvent {
        if (! Schema::hasTable('employee_session_events')) {
            return null;
        }

        $now = now();
        $reasons = $this->suspicionReasons($user, $now, $eventType);
        $newKey = self::deviceKey($newRawUuid);

        return EmployeeSessionEvent::create([
            'user_id' => $user->id,
            'event_type' => $eventType,
            'from_device_key' => $fromDevice['key'],
            'from_device_name' => $fromDevice['name'],
            'to_device_key' => $newKey,
            'to_device_name' => $newDeviceName,
            'ip_address' => $ipAddress,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'is_suspicious' => $reasons !== [],
            'reasons' => $reasons,
            'occurred_at' => $now,
        ]);
    }

    /** @return list<string> */
    public function suspicionReasons(User $user, Carbon $now, string $eventType = EmployeeSessionEvent::TYPE_DEVICE_SWITCH): array
    {
        $reasons = [];

        if (Schema::hasTable('attendances')) {
            $today = DB::table('attendances')
                ->where('user_id', $user->id)
                ->whereDate('attendance_date', $now->toDateString())
                ->get(['attendance_date', 'check_in_at', 'check_out_at']);

            foreach ($today as $attendance) {
                if ($attendance->check_in_at && ! $attendance->check_out_at) {
                    $reasons[] = EmployeeSessionEvent::REASON_DURING_SHIFT;
                }
                foreach ([$attendance->check_in_at, $attendance->check_out_at] as $scanTime) {
                    if (! $scanTime) {
                        continue;
                    }
                    $scanAt = Carbon::parse(substr((string) $attendance->attendance_date, 0, 10).' '.$scanTime);
                    if (abs($scanAt->diffInMinutes($now, false)) <= self::SCAN_WINDOW_MINUTES) {
                        $reasons[] = EmployeeSessionEvent::REASON_NEAR_ATTENDANCE_SCAN;
                    }
                }
            }
        }

        $switchesToday = EmployeeSessionEvent::query()
            ->where('user_id', $user->id)
            ->where('event_type', $eventType)
            ->where('occurred_at', '>=', $now->copy()->startOfDay())
            ->count();
        if ($switchesToday + 1 >= self::REPEATED_SWITCH_THRESHOLD) {
            $reasons[] = EmployeeSessionEvent::REASON_REPEATED_SWITCH;
        }

        return array_values(array_unique($reasons));
    }

    /** Sends the Telegram alert for a suspicious switch. Never throws. */
    public function notifySuspiciousSwitch(EmployeeSessionEvent $event): void
    {
        if (! $event->is_suspicious || $event->telegram_sent_at !== null) {
            return;
        }

        try {
            $user = $event->user()->with(['branch:id,name', 'department:id,dept_name'])->first();
            if (! $user) {
                return;
            }

            $sent = $this->telegram->sendToAction(
                TelegramGroup::EVENT_PRESENCE_DEVICE_SWITCH,
                $this->switchMessage($event, $user),
                null,
                (string) ($user->branch?->name ?? ''),
                (string) ($user->department?->dept_name ?? ''),
                $event->latitude !== null ? (float) $event->latitude : null,
                $event->longitude !== null ? (float) $event->longitude : null,
            );

            if ($sent) {
                $event->forceFill(['telegram_sent_at' => now()])->save();
            }
        } catch (\Throwable $exception) {
            Log::warning('Device switch Telegram alert failed.', [
                'event_id' => $event->id,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    public function switchMessage(EmployeeSessionEvent $event, User $user): string
    {
        $reasonLabels = [
            EmployeeSessionEvent::REASON_DURING_SHIFT => 'កំពុងក្នុងម៉ោងការងារ (បាន check-in ហើយ)',
            EmployeeSessionEvent::REASON_NEAR_ATTENDANCE_SCAN => 'ជិតម៉ោងស្កេនវត្តមាន (±'.self::SCAN_WINDOW_MINUTES.' នាទី)',
            EmployeeSessionEvent::REASON_REPEATED_SWITCH => 'ប្តូរទូរស័ព្ទច្រើនដងក្នុងថ្ងៃនេះ',
        ];
        $reasons = collect($event->reasons ?? [])
            ->map(fn ($reason) => '• '.($reasonLabels[$reason] ?? $reason))
            ->implode("\n");

        $employee = trim($user->name.($user->employee_code ? ' ('.$user->employee_code.')' : ''));
        $branch = $user->branch?->name;
        $blocked = $event->event_type === EmployeeSessionEvent::TYPE_BLOCKED_LOGIN;

        return implode("\n", array_filter([
            $blocked
                ? '⛔ ព្យាយាម login លើទូរស័ព្ទផ្សេង (ត្រូវបានបដិសេធ)'
                : '⚠️ ប្តូរទូរស័ព្ទ login គួរឲ្យសង្ស័យ',
            '👤 '.$employee.($branch ? ' – '.$branch : ''),
            '📱 '.($blocked ? 'កំពុង login លើ' : 'ពី').': '.($event->from_device_name ?: 'ទូរស័ព្ទមុន'),
            '📱 '.($blocked ? 'ព្យាយាមពី' : 'ទៅ').': '.($event->to_device_name ?: 'ទូរស័ព្ទថ្មី'),
            '🕐 '.$event->occurred_at?->timezone(config('app.timezone'))->format('d/m/Y H:i'),
            'មូលហេតុ:',
            $reasons,
            $blocked
                ? 'គណនីនៅតែ login លើទូរស័ព្ទដើម។ Admin អាចដក session បាននៅ Admin › Phone Sessions។'
                : 'ទូរស័ព្ទទាំងពីរនៅតែប្រើបាន។ Admin អាចដក session បាននៅ Admin › Phone Sessions។',
        ]));
    }
}
