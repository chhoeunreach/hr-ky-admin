<?php
/**
 * Diagnostic: why are delivery Telegram notifications not sent?
 * Run from project root:  php check-delivery-telegram.php
 */
require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$issues = [];
$warns  = [];

// CLI options: --send [--event=delivery_customer|delivery_branch] [--branch="Name"]
$send     = in_array('--send', $argv, true);
$optEvent = 'delivery_customer';
$optBranch = null;
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--event=')) {
        $optEvent = substr($arg, 8);
    } elseif (str_starts_with($arg, '--branch=')) {
        $optBranch = substr($arg, 9);
    }
}
if (!in_array($optEvent, ['delivery_customer', 'delivery_branch'], true)) {
    fwrite(STDERR, "--event must be delivery_customer or delivery_branch\n");
    exit(1);
}

function mask(?string $t): string
{
    if ($t === null || $t === '') return '(empty)';
    if (strlen($t) < 12) return '***';
    return substr($t, 0, 6) . str_repeat('*', 14) . substr($t, -4);
}

function hasTable(string $t): bool
{
    try { return Schema::hasTable($t); } catch (\Throwable $e) { return false; }
}

echo "=== 1. Bot token / config ===\n";
$token = config('services.telegram.bot_token');
echo 'services.telegram.bot_token : ' . mask($token) . "\n";
echo 'env TELEGRAM_BOT_TOKEN      : ' . mask(env('TELEGRAM_BOT_TOKEN')) . "\n";
echo 'services.telegram.chat_id   : ' . (config('services.telegram.chat_id') ?: '(empty)') . "\n";
echo 'QUEUE_CONNECTION            : ' . config('queue.default') . "\n";
echo 'LOG_LEVEL                   : ' . config('logging.channels.stack.level', env('LOG_LEVEL', '?')) . "\n";
echo 'APP_ENV                     : ' . config('app.env') . "\n";
if (!$token) {
    $issues[] = 'TELEGRAM_BOT_TOKEN is empty -> TelegramNotificationHub::dispatch() and SendTelegramEventNotification both skip silently.';
}

echo "\n=== 2. Live token probe (getMe) ===\n";
if ($token) {
    $ch = curl_init('https://api.telegram.org/bot' . $token . '/getMe');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15]);
    $resp = curl_exec($ch);
    $err  = curl_error($ch);
    curl_close($ch);
    if ($resp === false) {
        echo "FAILED: $err\n";
        $issues[] = "Cannot reach api.telegram.org: $err";
    } else {
        $j = json_decode($resp, true);
        if (!empty($j['ok'])) {
            echo 'OK bot=@' . ($j['result']['username'] ?? '?') . ' id=' . ($j['result']['id'] ?? '?') . "\n";
        } else {
            echo 'REJECTED: ' . json_encode($j) . "\n";
            $issues[] = 'Telegram rejected the bot token: ' . json_encode($j);
        }
    }
} else {
    echo "SKIPPED (no token)\n";
}

echo "\n=== 3. general_settings (telegram_*) ===\n";
if (hasTable('general_settings')) {
    $rows = DB::table('general_settings')->where('key', 'like', 'telegram%')->get(['id', 'key', 'value']);
    if ($rows->isEmpty()) echo "(no rows)\n";
    foreach ($rows as $r) {
        $v = in_array($r->key, ['telegram_bot_token'], true) ? mask($r->value) : $r->value;
        echo json_encode(['id' => $r->id, 'key' => $r->key, 'value' => $v]) . "\n";
    }
} else {
    echo "(table missing)\n";
}

echo "\n=== 4. Delivery notification rules ===\n";
$deliveryEvents = ['delivery_branch', 'delivery_customer', 'delivery', 'general'];
if (!hasTable('telegram_notification_rules')) {
    $issues[] = 'telegram_notification_rules table missing.';
} else {
    $rules = DB::table('telegram_notification_rules')
        ->where(function ($q) use ($deliveryEvents) {
            $q->whereIn('event_key', $deliveryEvents)
              ->orWhereJsonContains('event_keys', 'delivery_branch')
              ->orWhereJsonContains('event_keys', 'delivery_customer');
        })
        ->orderBy('id')->get();
    if ($rules->isEmpty()) {
        echo "NO delivery rules found.\n";
        $issues[] = 'No telegram_notification_rules row matches delivery_branch/delivery_customer/delivery/general -> TelegramService::resolveConfiguredRecipients() skips silently (rules table is the source of truth once it has any rows).';
    }
    foreach ($rules as $r) {
        echo json_encode([
            'id' => $r->id, 'name' => $r->name, 'event_key' => $r->event_key,
            'event_keys' => json_decode($r->event_keys ?? 'null', true),
            'is_active' => (int) $r->is_active, 'branch_scope' => $r->branch_scope,
            'branch_ids' => json_decode($r->branch_ids ?? '[]', true),
            'channel_ids' => json_decode($r->channel_ids ?? '[]', true),
            'last_triggered_at' => $r->last_triggered_at,
            'last_test_status' => $r->last_test_status,
        ], JSON_UNESCAPED_SLASHES) . "\n";
        if (!(int) $r->is_active) {
            $warns[] = "Rule #{$r->id} '{$r->name}' matches delivery but is inactive.";
        }
        $chIds = json_decode($r->channel_ids ?? '[]', true) ?: [];
        if (!$chIds) {
            $issues[] = "Rule #{$r->id} '{$r->name}' has empty channel_ids -> no destination.";
        }
    }
}

echo "\n=== 5. Telegram groups (delivery / general) ===\n";
if (!hasTable('telegram_groups')) {
    $issues[] = 'telegram_groups table missing.';
} else {
    $groups = DB::table('telegram_groups')->orderBy('id')->get();
    $shown = 0;
    foreach ($groups as $g) {
        $actionKey  = $g->action_key ?? null;
        $actionKeys = json_decode($g->action_keys ?? '[]', true) ?: [];
        $eventKeys  = json_decode($g->event_keys ?? '[]', true) ?: [];
        $relevant = in_array($actionKey, ['delivery', 'general'], true)
            || array_intersect($actionKeys, ['delivery', 'general'])
            || array_intersect($eventKeys, ['delivery', 'delivery_branch', 'delivery_customer', 'general']);
        if (!$relevant) continue;
        $shown++;
        echo json_encode([
            'id' => $g->id, 'name' => $g->name, 'is_active' => (int) $g->is_active,
            'action_key' => $actionKey, 'action_keys' => $actionKeys, 'event_keys' => $eventKeys,
            'chat_id' => $g->chat_id, 'chat_ids' => json_decode($g->chat_ids ?? '[]', true),
            'topic_id' => $g->topic_id ?? null, 'branch_name' => $g->branch_name,
            'last_test_status' => $g->last_test_status ?? null,
            'last_tested_at' => $g->last_tested_at ?? null,
        ], JSON_UNESCAPED_SLASHES) . "\n";
        $hasChat = trim((string) $g->chat_id) !== '' || !empty(json_decode($g->chat_ids ?? '[]', true));
        if ((int) $g->is_active && !$hasChat) {
            $issues[] = "Group #{$g->id} '{$g->name}' is active but has no chat_id/chat_ids.";
        }
    }
    if ($shown === 0) echo "(no groups tagged delivery/general)\n";

    $activeRules = hasTable('telegram_notification_rules')
        ? (int) DB::table('telegram_notification_rules')->where('is_active', 1)->count() : 0;
    if ($activeRules > 0) {
        echo "-> rules table has $activeRules active rule(s): rules are the source of truth; groups are only destinations via rule.channel_ids.\n";
    }
}

echo "\n=== 6. Queue: pending / failed SendTelegramEventNotification ===\n";
$driver = config('queue.default');
echo "driver: $driver\n";
try {
    $size = \Illuminate\Support\Facades\Queue::size();
    echo "default queue size: $size\n";
    if ($size > 0 && $driver !== 'sync') {
        $warns[] = "$size job(s) waiting in the '$driver' queue -> queue worker may not be running (supervisorctl status hr-worker / php artisan queue:work).";
    }
} catch (\Throwable $e) {
    echo 'queue size failed: ' . $e->getMessage() . "\n";
}
if ($driver === 'redis') {
    try {
        $redis = \Illuminate\Support\Facades\Redis::connection();
        $qName = config('queue.connections.redis.queue', 'default');
        $key = 'queues:' . $qName;
        $len = (int) $redis->llen($key);
        echo "redis $key length: $len\n";
        foreach (array_slice($redis->lrange($key, 0, 9), 0, 10) as $raw) {
            $p = json_decode($raw, true);
            $name = $p['displayName'] ?? $p['job'] ?? '?';
            echo '  queued: ' . $name
                . ' created=' . date('Y-m-d H:i:s', (int) ($p['data']['created_at'] ?? $p['created_at'] ?? 0))
                . "\n";
            if (str_contains($name, 'SendTelegramEventNotification')) {
                $warns[] = 'A SendTelegramEventNotification job is stuck in redis (created ' . date('Y-m-d H:i:s', (int) ($p['data']['created_at'] ?? 0)) . ') -> worker not consuming.';
            }
        }
    } catch (\Throwable $e) {
        echo 'redis inspect failed: ' . $e->getMessage() . "\n";
    }
    echo "-- worker processes --\n";
    $ps = [];
    @exec('pgrep -fa "[q]ueue:work|[q]ueue:listen|[h]orizon" 2>/dev/null', $ps);
    if (!$ps) echo "(no queue worker process found via pgrep)\n";
    foreach ($ps as $line) echo '  ' . mb_substr($line, 0, 200) . "\n";
    $sup = [];
    @exec('supervisorctl status hr-worker:* 2>/dev/null', $sup, $rc);
    foreach ($sup as $line) echo '  supervisor: ' . $line . "\n";
    if (!$ps && ($sup === [] || $rc !== 0)) {
        $issues[] = 'QUEUE_CONNECTION=redis but no queue worker detected -> all queued Telegram notifications (including delivery) will never be sent.';
    }
}
if (hasTable('jobs')) {
    $pending = DB::table('jobs')->where('payload', 'like', '%SendTelegramEventNotification%')
        ->orderBy('created_at', 'desc')->limit(10)->get(['id', 'queue', 'attempts', 'available_at', 'created_at']);
    echo 'database-driver pending jobs: ' . $pending->count() . "\n";
    foreach ($pending as $p) echo json_encode($p) . "\n";
}
if (hasTable('failed_jobs')) {
    $failed = DB::table('failed_jobs')->where('payload', 'like', '%SendTelegramEventNotification%')
        ->orderBy('failed_at', 'desc')->limit(5)->get(['id', 'exception', 'failed_at']);
    echo 'failed jobs: ' . $failed->count() . "\n";
    foreach ($failed as $f) {
        echo json_encode([
            'id' => $f->id, 'failed_at' => $f->failed_at,
            'exception' => mb_substr($f->exception, 0, 500),
        ], JSON_UNESCAPED_SLASHES) . "\n";
        $issues[] = "Failed job #{$f->id} at {$f->failed_at}: " . strtok($f->exception, "\n");
    }
} else {
    echo "(failed_jobs table missing)\n";
}

echo "\n=== 7. Recent deliveries ===\n";
if (hasTable('deliveries')) {
    $recent = DB::table('deliveries')->orderByDesc('id')->limit(10)
        ->get(['id', 'tracking_code', 'delivery_type', 'branch_id', 'status', 'created_at']);
    echo 'total: ' . DB::table('deliveries')->count() . ', showing last 10:' . "\n";
    foreach ($recent as $d) {
        $branchName = $d->branch_id && hasTable('branches')
            ? optional(DB::table('branches')->where('id', $d->branch_id)->first())->name : null;
        echo json_encode([
            'id' => $d->id, 'tracking_code' => $d->tracking_code, 'type' => $d->delivery_type,
            'branch_id' => $d->branch_id, 'branch_name' => $branchName,
            'status' => $d->status, 'created_at' => $d->created_at,
        ], JSON_UNESCAPED_SLASHES) . "\n";
    }
} else {
    echo "(deliveries table missing)\n";
}

echo "\n=== 8. Recent log lines (laravel.log) ===\n";
$logs = [
    storage_path('logs/laravel.log'),
    storage_path('logs/laravel-' . date('Y-m-d') . '.log'),
];
$found = false;
foreach ($logs as $lf) {
    if (!is_file($lf)) continue;
    $found = true;
    echo "file: $lf\n";
    $lines = file($lf, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    $hits = [];
    foreach (array_reverse($lines) as $ln) {
        if (stripos($ln, 'telegram') !== false || stripos($ln, 'SendTelegramEventNotification') !== false) {
            $hits[] = $ln;
            if (count($hits) >= 15) break;
        }
    }
    if (!$hits) echo "(no telegram lines found)\n";
    foreach (array_reverse($hits) as $h) echo mb_substr($h, 0, 400) . "\n";
}
if (!$found) echo "(no laravel.log found)\n";

echo "\n=== 8b. --send: end-to-end test through the real path ===\n";
if ($send) {
    try {
        $eventKey = $optEvent; // delivery_customer | delivery_branch
        $branchName = $optBranch;
        if ($branchName === null && hasTable('deliveries')) {
            $last = DB::table('deliveries')->orderByDesc('id')->first(['branch_id']);
            if ($last?->branch_id && hasTable('branches')) {
                $branchName = optional(DB::table('branches')->where('id', $last->branch_id)->first())->name;
            }
        }
        $branchName = $branchName ?? '';

        /** @var \App\Services\TelegramService $svc */
        $svc = app(\App\Services\TelegramService::class);
        $ref = new ReflectionMethod($svc, 'getActionRecipients');
        $ref->setAccessible(true);
        $recipients = $ref->invoke($svc, $eventKey, $branchName, '');

        echo "event      : $eventKey\n";
        echo "branch     : '" . $branchName . "'\n";
        echo 'recipients : ' . ($recipients === [] ? '(NONE)' : count($recipients)) . "\n";
        foreach ($recipients as $r) {
            echo '  -> chat_id=' . $r['chat_id']
                . ' topic=' . json_encode($r['topic_id'] ?? $r['group']?->topic_id ?? null)
                . ' group=' . json_encode($r['group']?->name ?? null) . "\n";
        }
        if ($recipients === []) {
            echo 'resolve error: ' . ($svc->lastError() ?? 'unknown') . "\n";
            $issues[] = 'Recipient resolution returned empty for ' . $eventKey . ' -> nothing would be sent.';
        } else {
            $msg = '✅ <b>Delivery Telegram test</b> (' . date('d/m/Y H:i:s') . ")\n"
                . "event: {$eventKey}\nbranch: " . ($branchName ?: '(none)')
                . "\nIf you see this, the delivery notification path works.";
            $ok = $svc->sendToAction($eventKey, $msg, 'HTML', $branchName);
            if ($ok) {
                echo "SEND RESULT: OK - message delivered to " . count($recipients) . " chat(s). Check the group now.\n";
            } else {
                echo 'SEND RESULT: FAILED - ' . ($svc->lastError() ?? 'unknown') . "\n";
                $issues[] = 'Test send failed: ' . ($svc->lastError() ?? 'unknown');
            }
        }
    } catch (\Throwable $e) {
        echo 'EXCEPTION: ' . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n";
        $issues[] = 'Test send threw: ' . $e->getMessage();
    }
} else {
    echo "(skipped - run with --send to send a test message)\n";
}

echo "\n=== SUMMARY ===\n";
if (!$issues && !$warns) {
    echo "No obvious blockers found. If messages still don't arrive:\n";
    echo " - note: last_triggered_at is never written by application code (only cast) -> null is not evidence of anything\n";
    echo " - check rule branch_scope matches the delivery's branch name exactly\n";
    echo " - check bot is a member of the destination group and can post (topic_id set correctly)\n";
    echo " - run: php check-delivery-telegram.php --send   (end-to-end test through the real path)\n";
}
foreach ($issues as $i) echo "[BLOCKER] $i\n";
foreach ($warns as $w) echo "[WARN] $w\n";
echo 'done.' . "\n";
