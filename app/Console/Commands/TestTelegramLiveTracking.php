<?php

namespace App\Console\Commands;

use App\Models\Delivery;
use App\Models\TelegramGroup;
use App\Models\TelegramNotificationRule;
use App\Modules\DailyRecords\GoOutTracking;
use App\Services\TelegramService;
use App\Support\TelegramBotSettings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

/**
 * Diagnose (and optionally send) the Telegram Live Tracking link for Go Out or Delivery.
 *
 *   php artisan telegram:test-live-tracking                     # latest Go Out, report only
 *   php artisan telegram:test-live-tracking --send              # also send it to Telegram now
 *   php artisan telegram:test-live-tracking --route=<uuid> --send
 *   php artisan telegram:test-live-tracking --delivery=<id> --send
 *   php artisan telegram:test-live-tracking --replay            # re-run the REAL notification (queue + photo)
 */
class TestTelegramLiveTracking extends Command
{
    protected $signature = 'telegram:test-live-tracking
        {--route= : Go Out route_id (default: latest Go Out record)}
        {--delivery= : Delivery ID to test instead of Go Out}
        {--event= : Event key (default: branch_route_completed or delivery_customer/branch)}
        {--send : Really send a test message to the matching Telegram chats (synchronously, no queue)}
        {--replay : Re-run the real Go Out / Delivery notification through the same code path and queue as the app}';

    protected $description = 'Check whether the Telegram Live Tracking link for Go Out / Delivery is generated and sent';

    public function handle(TelegramService $telegram): int
    {
        $this->line('<options=bold>1. Environment</>');
        $appUrl = (string) config('app.url');
        $this->line("   APP_URL: {$appUrl}");
        if (preg_match('~//(localhost|127\.|10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.)~', $appUrl)) {
            $this->warn('   ⚠ APP_URL is local/LAN: the link will not open on phones outside this network.');
        }
        $this->line('   Bot token: ' . (TelegramBotSettings::botToken() !== '' ? '✔ configured' : '✘ EMPTY'));
        $this->line('   Queue: ' . config('queue.default') . (config('queue.default') !== 'sync' ? '  (remember: php artisan queue:restart after deploy)' : ''));
        $this->line('   send_tracking_link column: ' . (Schema::hasColumn('telegram_notification_rules', 'send_tracking_link') ? '✔ migrated' : '✘ MISSING → run php artisan migrate'));

        $target = $this->option('delivery') ? $this->delivery() : $this->goOut();
        if ($target === null) {
            return self::FAILURE;
        }
        [$eventKey, $branch, $extraBranches, $url, $label] = $target;

        $this->newLine();
        $this->line('<options=bold>2. Tracking link</>');
        $this->line("   {$label}");
        $this->line("   Event: {$eventKey}");
        $this->line("   Branch: {$branch}" . ($extraBranches ? ' (+ ' . implode(', ', $extraBranches) . ')' : ''));
        $this->line("   URL: {$url}");
        try {
            $status = Http::timeout(10)->withoutVerifying()->get($url)->status();
            $status === 200
                ? $this->info("   ✔ Page opens (HTTP {$status})")
                : $this->error("   ✘ Page returned HTTP {$status}");
        } catch (\Throwable $e) {
            $this->warn('   ⚠ Could not open the page from this server: ' . $e->getMessage());
        }

        $this->newLine();
        $this->line('<options=bold>3. Notification rules for this event</>');
        $rules = TelegramNotificationRule::all()->filter(fn ($rule) => $rule->matchesEvent($eventKey));
        if ($rules->isEmpty()) {
            $this->error('   ✘ No rule matches this event → nothing is sent. Create one in Event Notification Rules.');
        }
        $willSend = false;
        foreach ($rules as $rule) {
            $branchOk = collect([$branch, ...$extraBranches])->contains(fn ($b) => $rule->matchesBranch($b));
            $channels = $rule->channels()->where('is_active', true)->pluck('name')->implode(', ');
            $tracking = $rule->send_tracking_link !== false;
            $ok = $rule->is_active && $branchOk && $channels !== '' && $tracking;
            $willSend = $willSend || $ok;
            $this->line(sprintf('   %s #%d %s | active:%s branch:%s tracking:%s channels:%s',
                $ok ? '✔' : '✘', $rule->id, $rule->name,
                $rule->is_active ? 'yes' : 'NO', $branchOk ? 'yes' : 'NO',
                $tracking ? 'ON' : 'OFF', $channels !== '' ? $channels : 'NONE'));
        }
        $willSend
            ? $this->info('   → Live Tracking link WILL be included for at least one chat.')
            : $this->error('   → Live Tracking link will NOT be sent (see ✘ above).');

        if ($this->option('replay')) {
            return $this->replay();
        }

        if (!$this->option('send')) {
            $this->newLine();
            $this->comment('Report only. Add --send to send a real test message to Telegram.');
            return self::SUCCESS;
        }

        $this->newLine();
        $this->line('<options=bold>4. Sending test message</>');
        $sent = $telegram->sendToAction(
            $eventKey,
            "🧪 <b>Live Tracking test</b>\n{$label}",
            'HTML',
            $branch,
            null,
            trackingUrl: $url,
            additionalBranchNames: $extraBranches
        );
        $sent
            ? $this->info('   ✔ Sent. Check Telegram for the 🧭 / 📍 Live tracking link.')
            : $this->error('   ✘ Failed: ' . ($telegram->lastError() ?: 'see storage/logs/laravel-*.log'));

        return $sent ? self::SUCCESS : self::FAILURE;
    }

    private array $replayTarget = [];

    /** Same call the mobile action makes: Hub → SendTelegramEventNotification job (afterCommit) → queue. */
    private function replay(): int
    {
        $this->newLine();
        $this->line('<options=bold>4. Replaying the real notification</>');
        if (($this->replayTarget[0] ?? null) === 'go_out') {
            $user = \App\Models\User::withoutGlobalScope('branch')->find($this->replayTarget[1]);
            if (!$user) {
                $this->error('   ✘ Employee of this Go Out no longer exists.');
                return self::FAILURE;
            }
            \App\Services\Telegram\TelegramNotificationHub::notifyBranchRoute($user, $this->replayTarget[2]);
        } else {
            \App\Services\Telegram\TelegramNotificationHub::notifyDeliveryUpdate($this->replayTarget[1], 'started');
        }

        $connection = (string) config('queue.default');
        if ($connection === 'sync') {
            $this->info('   ✔ Sent through the real code path (queue=sync). Check Telegram for the Live tracking link.');
            $this->comment('   If nothing arrived, check storage/logs/laravel-*.log for "Telegram".');
            return self::SUCCESS;
        }

        $this->info("   ✔ Job pushed to queue '{$connection}'.");
        $this->warn('   If the message does not arrive within ~1 minute, or arrives WITHOUT the link,');
        $this->warn('   the queue worker is not running or still runs old code. Run:');
        $this->line('      php artisan queue:restart   (and make sure Supervisor/worker is running)');
        if (Schema::hasTable('failed_jobs')) {
            $failed = DB::table('failed_jobs')->where('payload', 'like', '%SendTelegramEventNotification%')
                ->where('failed_at', '>=', now()->subDay())->count();
            $this->line("   Failed Telegram jobs in last 24h: {$failed}" . ($failed ? '  → php artisan queue:failed' : ''));
        }

        return self::SUCCESS;
    }

    private function goOut(): ?array
    {
        $query = DB::table('daily_entries')->where('kind', 'activity')->whereNull('archived_at')
            ->where('details->fields->mission_type', 'branch_route');
        if ($routeId = $this->option('route')) {
            $query->where('details->fields->route_id', $routeId);
        }
        $row = $query->orderByDesc('id')->first(['employee_id', 'details']);
        $details = $row?->details;
        if ($details === null) {
            $this->error('No Go Out (branch route) record found' . ($this->option('route') ? ' for that route_id.' : '.'));
            return null;
        }
        $fields = json_decode($details, true)['fields'] ?? [];
        $this->replayTarget = ['go_out', (int) $row->employee_id, $fields];
        $origin = (string) ($fields['origin_branch'] ?? '');
        $targets = array_values(array_filter((array) ($fields['target_branches'] ?? []), fn ($b) => strcasecmp((string) $b, $origin) !== 0));

        return [
            $this->option('event') ?: TelegramGroup::EVENT_BRANCH_ROUTE_COMPLETED,
            $origin,
            $targets,
            GoOutTracking::url((string) $fields['route_id']),
            "Go Out: {$origin} ➔ " . implode(', ', $targets) . ' [' . ($fields['status'] ?? '?') . ']',
        ];
    }

    private function delivery(): ?array
    {
        $delivery = Delivery::with(['branch', 'destinationBranch'])->find($this->option('delivery'));
        if (!$delivery || !$delivery->tracking_token) {
            $this->error('Delivery not found or it has no tracking_token.');
            return null;
        }
        $this->replayTarget = ['delivery', $delivery];
        $event = $delivery->delivery_type === Delivery::TYPE_BRANCH
            ? TelegramGroup::EVENT_DELIVERY_BRANCH : TelegramGroup::EVENT_DELIVERY_CUSTOMER;

        return [
            $this->option('event') ?: $event,
            (string) ($delivery->branch?->name ?? $delivery->origin_address),
            [],
            $delivery->tracking_url,
            "Delivery #{$delivery->id} ({$delivery->tracking_code})",
        ];
    }
}
