<?php

namespace App\Services;

use App\Models\TelegramGroup;
use App\Models\TelegramNotificationRule;
use App\Models\User;
use App\Support\TelegramBotSettings;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

class TelegramService
{
    private const TELEGRAM_API_BASE = 'https://api.telegram.org';

    private ?string $lastError = null;

    public function lastError(): ?string
    {
        return $this->lastError;
    }

    public function sendNotification(
        string $branchName,
        string $departmentName,
        string $messageText,
        ?float $latitude = null,
        ?float $longitude = null,
        ?string $parseMode = null
    ): bool {
        return $this->sendToAction(
            TelegramGroup::ACTION_ATTENDANCE,
            $messageText,
            $parseMode,
            $branchName,
            $departmentName,
            $latitude,
            $longitude
        );
    }

    public function sendToAction(
        string $actionKey,
        string $messageText,
        ?string $parseMode = null,
        ?string $branchName = null,
        ?string $departmentName = null,
        ?float $latitude = null,
        ?float $longitude = null,
        array $photoPaths = [],
        ?string $trackingUrl = null,
        array $additionalBranchNames = [],
        ?string $deliveryKey = null,
        ?array $venue = null
    ): bool {
        $branchName = trim((string) $branchName);
        $departmentName = trim((string) $departmentName);

        $recipients = $this->getActionRecipients($actionKey, $branchName, $departmentName, $additionalBranchNames);

        if ($recipients === []) {
            $this->lastError = 'No active Telegram chat IDs match this action, branch, and department.';
            Log::notice('Telegram notification skipped: no chat_id available.', [
                'actionKey' => $actionKey,
                'branchName' => $branchName,
                'departmentName' => $departmentName,
            ]);
            return false;
        }

        $mapLink = $this->branchRouteMapLink($actionKey, $latitude, $longitude, $parseMode);
        $allOk = true;
        foreach ($recipients as $recipient) {
            $chatId = $recipient['chat_id'];
            $topicId = $recipient['topic_id'] ?? $recipient['group']?->topic_id;
            $recipientKey = $deliveryKey === null ? null
                : 'telegram:delivery:' . $deliveryKey . ':' . hash('sha256', "{$chatId}:{$topicId}");
            $sendVenue = $venue !== null && $latitude !== null && $longitude !== null && $recipient['send_location'];
            if ($sendVenue) {
                if ($recipientKey !== null && Cache::has($recipientKey . ':message')) {
                    continue;
                }
                $button = ($recipient['send_tracking_link'] ?? true) && (string) $trackingUrl !== ''
                    ? ['text' => implode(' ', $this->trackingLabel($actionKey)), 'url' => $trackingUrl]
                    : null;
                if ($this->sendVenue($chatId, $latitude, $longitude, $venue['title'], $venue['address'], $topicId, $button)) {
                    if ($recipientKey !== null) {
                        Cache::put($recipientKey . ':message', true, now()->addDay());
                    }
                    continue;
                }
            }

            $text = $messageText;
            if ($sendVenue) {
                // The map card failed: deliver one text message that still carries the location.
                $mapUrl = "https://www.google.com/maps?q={$latitude},{$longitude}";
                $text .= "\n🗺 " . ($parseMode === 'HTML' ? "<a href=\"{$mapUrl}\">បើកផែនទី Google Maps</a>" : $mapUrl);
            }
            if ($recipient['send_location'] && $mapLink !== null) {
                $text .= "\n" . $mapLink;
            }
            $trackingLink = $this->trackingLink($actionKey, $trackingUrl, $recipient['send_tracking_link'] ?? true, $parseMode);
            if ($trackingLink !== null) {
                $text .= "\n" . $trackingLink;
            }

            $messageOk = $recipientKey !== null && Cache::has($recipientKey . ':message');
            if (!$messageOk) {
                $messageOk = $photoPaths !== []
                    ? $this->sendDeliveryPhotos($chatId, $text, $parseMode, $topicId, $photoPaths)
                    : $this->sendMessage($chatId, $text, $parseMode, $topicId);
                if ($messageOk && $recipientKey !== null) {
                    Cache::put($recipientKey . ':message', true, now()->addDay());
                }
            }
            $allOk = $allOk && $messageOk;

            if (!$sendVenue && $latitude !== null && $longitude !== null && $recipient['send_location']) {
                if ($recipientKey === null) {
                    $this->sendLocationPin($chatId, $latitude, $longitude, $topicId);
                } elseif ($messageOk && !Cache::has($recipientKey . ':pin')) {
                    $pinSent = $this->sendLocation($chatId, $latitude, $longitude, $topicId);
                    if ($pinSent) {
                        Cache::put($recipientKey . ':pin', true, now()->addDay());
                    }
                    $allOk = $allOk && $pinSent;
                }
            }
        }

        return $allOk;
    }

    private function sendDeliveryPhotos(string $chatId, string $text, ?string $parseMode, ?int $topicId, array $paths): bool
    {
        $photos = [];
        $documents = [];
        $selfieUrls = [];
        $remoteSelfies = [];
        foreach ($paths as $path) {
            if (preg_match('~^https?://~i', $path)) {
                $url = $this->escapeHtml($path);
                $text .= "\n📷 <a href=\"{$url}\">មើលរូបភាព (View photo)</a>";
                continue;
            }

            $relativePath = ltrim($path, '/');
            $file = public_path($relativePath);
            $selfieUrl = preg_match('~^uploads/delivery-action-selfies/[a-f0-9-]+_[0-9]+_(?:depart_branch|return_to_origin|route_complete)\.(?:jpe?g|png|webp)$~i', $relativePath)
                ? asset($relativePath) : null;
            if (!is_file($file) || !is_readable($file)) {
                if ($selfieUrl !== null) {
                    $remoteSelfies[] = $selfieUrl;
                } else {
                    Log::warning('Telegram delivery photo file is unavailable.', ['chatId' => $chatId, 'file' => basename($file)]);
                }
                continue;
            }

            if (filesize($file) > 10 * 1024 * 1024) {
                $documents[] = $file;
            } else {
                $photos[] = $file;
                if ($selfieUrl !== null) {
                    $selfieUrls[] = $selfieUrl;
                }
            }
        }

        // Long HTML messages are sent separately so Telegram never receives a truncated link.
        $caption = mb_strwidth($text) <= 1024 ? $text : null;
        $photosSent = match (count($photos)) {
            0 => false,
            1 => $this->sendPhoto($chatId, $photos[0], $caption, $parseMode, $topicId) !== null
                || $this->sendDocument($chatId, $photos[0], caption: $caption, parseMode: $parseMode, messageThreadId: $topicId),
            default => $this->sendMediaGroup($chatId, $photos, $caption, $parseMode, $topicId) !== null,
        };

        $remotePhotosSent = true;
        $captionSent = $photosSent && $caption !== null;
        if (!$photosSent) {
            foreach ($selfieUrls as $url) {
                $text .= "\n📷 <a href=\"" . $this->escapeHtml($url) . "\">មើលរូបភាព (View photo)</a>";
            }
        }
        foreach ($remoteSelfies as $url) {
            $remoteCaption = $captionSent ? null : $caption;
            $payload = array_filter([
                'chat_id' => $chatId,
                'photo' => $url,
                'caption' => $remoteCaption,
                'parse_mode' => $remoteCaption !== null ? $parseMode : null,
                'message_thread_id' => $topicId ?: null,
            ], fn ($value) => $value !== null);
            $sent = $this->post('sendPhoto', $payload)?->json('result.message_id') !== null;
            if (!$sent) {
                $text .= "\n📷 <a href=\"" . $this->escapeHtml($url) . "\">មើលរូបភាព (View photo)</a>";
            }
            $remotePhotosSent = $remotePhotosSent && $sent;
            $captionSent = $captionSent || ($sent && $remoteCaption !== null);
        }

        $messageSent = ($captionSent && $remotePhotosSent) || $this->sendMessage($chatId, $text, $parseMode, $topicId);
        foreach ($documents as $document) {
            $messageSent = $this->sendDocument($chatId, $document, messageThreadId: $topicId) && $messageSent;
        }

        return $messageSent && $remotePhotosSent && ($photos === [] || $photosSent);
    }

    public function sendPhotoToAction(
        string $actionKey,
        string $photoPath,
        ?string $caption = null,
        ?string $parseMode = null,
        ?string $branchName = null,
        ?string $departmentName = null,
        ?float $latitude = null,
        ?float $longitude = null,
        array $additionalBranchNames = [],
        ?string $trackingUrl = null
    ): bool {
        $branchName = trim((string) $branchName);
        $departmentName = trim((string) $departmentName);

        $recipients = $this->getActionRecipients($actionKey, $branchName, $departmentName, $additionalBranchNames);

        if ($recipients === []) {
            $this->lastError = 'No active Telegram chat IDs match this action, branch, and department.';
            Log::notice('Telegram photo notification skipped: no chat_id available.', [
                'actionKey' => $actionKey,
                'branchName' => $branchName,
                'departmentName' => $departmentName,
            ]);
            return false;
        }

        $mapLink = $this->branchRouteMapLink($actionKey, $latitude, $longitude, $parseMode);
        $allOk = true;
        foreach ($recipients as $recipient) {
            $chatId = $recipient['chat_id'];
            $topicId = $recipient['topic_id'] ?? $recipient['group']?->topic_id;
            $links = array_filter([
                $recipient['send_location'] ? $mapLink : null,
                $this->trackingLink($actionKey, $trackingUrl, $recipient['send_tracking_link'] ?? true, $parseMode),
            ]);
            $text = $links !== [] ? ltrim($caption . "\n" . implode("\n", $links)) : $caption;
            $messageOk = $this->sendPhotoWithMessage($chatId, $recipient['send_selfie'] ? $photoPath : null, $text, $parseMode, $topicId);
            $allOk = $allOk && $messageOk;

            if ($latitude !== null && $longitude !== null && $recipient['send_location']) {
                // The message (with its Google Maps link) is already delivered: a missing pin must not
                // fail the job, because a retry would resend the message to every chat.
                $this->sendLocationPin($chatId, $latitude, $longitude, $topicId);
            }
        }

        return $allOk;
    }

    public function sendBranchRouteSample(string $chatId, string $message, ?int $topicId, bool $sendLocation, bool $sendPhoto, bool $sendTracking = false): bool
    {
        $latitude = 11.5564;
        $longitude = 104.9282;
        if ($sendLocation) {
            $message .= "\n" . $this->branchRouteMapLink(TelegramGroup::ACTION_BRANCH_ROUTE, $latitude, $longitude, 'HTML');
        }
        $trackingLink = $this->trackingLink(TelegramGroup::ACTION_BRANCH_ROUTE, route('admin.daily-records.branch-routes'), $sendTracking);
        if ($trackingLink !== null) {
            $message .= "\n" . $trackingLink;
        }

        $photo = $sendPhoto ? public_path('assets/images/kneayerng-app-logo.png') : null;
        $messageOk = $this->sendPhotoWithMessage($chatId, $photo, $message, 'HTML', $topicId);
        $locationOk = !$sendLocation || $this->sendLocation($chatId, $latitude, $longitude, $topicId);

        return $messageOk && $locationOk;
    }

    private function sendPhotoWithMessage(string $chatId, ?string $photoPath, ?string $text, ?string $parseMode, ?int $topicId): bool
    {
        if ($photoPath === null) {
            return $this->sendMessage($chatId, (string) $text, $parseMode, $topicId);
        }

        $caption = mb_strwidth((string) $text) <= 1024 ? $text : null;
        $photoSent = $this->sendPhoto($chatId, $photoPath, $caption, $parseMode, $topicId) !== null;
        $messageSent = ($photoSent && ($caption !== null || $text === null))
            || $this->sendMessage($chatId, (string) $text, $parseMode, $topicId);

        return $photoSent && $messageSent;
    }

    /**
     * Live tracking link controlled by the rule's "Live Tracking" toggle.
     */
    private function trackingLink(string $actionKey, ?string $trackingUrl, bool $sendTracking, ?string $parseMode = 'HTML'): ?string
    {
        if (!$sendTracking || $trackingUrl === null || $trackingUrl === '') {
            return null;
        }

        [$icon, $label] = $this->trackingLabel($actionKey);

        if ($parseMode !== 'HTML') {
            return "{$icon} {$label}: {$trackingUrl}";
        }

        $url = $this->escapeHtml($trackingUrl);

        return "{$icon} <a href=\"{$url}\">{$label}</a>";
    }

    private function trackingLabel(string $actionKey): array
    {
        if ($actionKey === TelegramGroup::EVENT_PRESENCE_OUTSIDE_ZONE) {
            return ['📍', 'តាមដានទីតាំងបុគ្គលិក (Live tracking)'];
        }

        $isDelivery = $actionKey === TelegramGroup::ACTION_DELIVERY
            || TelegramGroup::parentActionForEvent($actionKey) === TelegramGroup::ACTION_DELIVERY;

        // Go Out links are also attached to attendance scans made during a Go Out trip.
        return $isDelivery
            ? ['📍', 'តាមដានការដឹកជញ្ជូន (Live tracking)']
            : ['🧭', 'តាមដានការងារចេញក្រៅ (Live tracking)'];
    }

    private function branchRouteMapLink(string $actionKey, ?float $latitude, ?float $longitude, ?string $parseMode): ?string
    {
        if ($latitude === null || $longitude === null || !TelegramGroup::isBranchRouteEvent($actionKey)) {
            return null;
        }

        $url = "https://www.google.com/maps?q={$latitude},{$longitude}";

        return $parseMode === 'HTML'
            ? "🗺 <a href=\"{$url}\">បើកផែនទី Google Maps</a>"
            : "🗺 {$url}";
    }

    public function sendToAllKnownChats(string $messageText, ?string $parseMode = null): bool
    {
        $chatIds = $this->getBroadcastChatIds(TelegramGroup::ACTION_NEW_EMPLOYEE);

        if ($chatIds === []) {
            $this->lastError = 'No active Telegram chat IDs are available for broadcast.';
            Log::error('Telegram broadcast skipped: no chat IDs available.');
            return false;
        }

        $allOk = true;
        foreach ($chatIds as $chatId) {
            $allOk = $this->sendMessage($chatId, $messageText, $parseMode) && $allOk;
        }

        return $allOk;
    }

    public function sendPhotoToAllKnownChats(string $photoPath, ?string $caption = null, ?string $parseMode = null): bool
    {
        $chatIds = $this->getBroadcastChatIds(TelegramGroup::ACTION_NEW_EMPLOYEE);

        if ($chatIds === []) {
            $this->lastError = 'No active Telegram chat IDs are available for photo broadcast.';
            Log::error('Telegram photo broadcast skipped: no chat IDs available.');
            return false;
        }

        $allOk = true;
        foreach ($chatIds as $chatId) {
            $allOk = $this->sendPhoto($chatId, $photoPath, $caption, $parseMode) !== null && $allOk;
        }

        return $allOk;
    }

    public function resolveChatId(string $branchName, string $departmentName): ?string
    {
        $configuredChatIds = $this->resolveConfiguredChatIds(TelegramGroup::ACTION_ATTENDANCE, $branchName, $departmentName);

        return $configuredChatIds[0] ?? null;
    }

    public function chatIdsForAction(string $actionKey, ?string $branchName = null, ?string $departmentName = null): array
    {
        return $this->getActionChatIds($actionKey, trim((string) $branchName), trim((string) $departmentName));
    }

    public function sendMessage(string $chatId, string $messageText, ?string $parseMode = null, ?int $messageThreadId = null, bool $disableNotification = false): bool
    {
        $payload = [
            'chat_id' => $chatId,
            'text' => $messageText,
        ];

        if ($parseMode !== null) {
            $payload['parse_mode'] = $parseMode;
        }

        if ($messageThreadId !== null && $messageThreadId > 0) {
            $payload['message_thread_id'] = $messageThreadId;
        }

        // Deliver silently: recipients get the message without a sound/vibration.
        if ($disableNotification) {
            $payload['disable_notification'] = true;
        }

        $response = $this->post('sendMessage', $payload, ['chatId' => $chatId]);

        return $response?->successful() ?? false;
    }

    public function sendHtmlMessage(string $chatId, string $messageText): bool
    {
        return $this->sendMessage($chatId, $messageText, 'HTML');
    }

    public function getWebhookInfo(): ?array
    {
        return $this->get('getWebhookInfo')?->json();
    }

    public function getMe(): ?array
    {
        return $this->get('getMe')?->json();
    }

    public function getUpdates(?int $offset = null, int $limit = 100, int $timeout = 0): ?array
    {
        $query = [
            'limit' => $limit,
            'timeout' => $timeout,
            'allowed_updates' => json_encode(['message']),
        ];

        if ($offset !== null) {
            $query['offset'] = $offset;
        }

        return $this->get('getUpdates', $query)?->json();
    }

    /**
     * Resolve a file_id to its Telegram file_path (or null on failure).
     */
    public function getFilePath(string $fileId): ?string
    {
        $response = $this->get('getFile', ['file_id' => $fileId], ['file_id' => $fileId]);

        if (! $response || ! $response->successful()) {
            return null;
        }

        $path = $response->json('result.file_path');

        return is_string($path) && $path !== '' ? $path : null;
    }

    /**
     * Full HTTPS download URL for a Telegram file_path.
     */
    public function fileDownloadUrl(string $filePath): ?string
    {
        $botToken = TelegramBotSettings::botToken();

        if ($botToken === '') {
            return null;
        }

        return 'https://api.telegram.org/file/bot' . $botToken . '/' . ltrim($filePath, '/');
    }

    /**
     * Download a Telegram file (by file_id) into the given storage path.
     * Returns the stored path relative to the public disk, or null on failure.
     */
    public function downloadInboundFile(string $fileId, string $targetPath): ?string
    {
        $filePath = $this->getFilePath($fileId);

        if ($filePath === null) {
            return null;
        }

        $url = $this->fileDownloadUrl($filePath);

        if ($url === null) {
            return null;
        }

        try {
            $response = Http::timeout(30)->retry(2, 300)->get($url);

            if (! $response->successful()) {
                $this->lastError = "Failed to download Telegram file: {$filePath}";
                Log::error('Telegram file download failed.', ['file_path' => $filePath]);

                return null;
            }

            \Illuminate\Support\Facades\Storage::disk('public')->put($targetPath, $response->body());

            return $targetPath;
        } catch (\Throwable $e) {
            $this->lastError = "Telegram file download exception: " . $this->redactSensitiveData($e->getMessage());
            Log::error('Telegram file download exception.', [
                'file_path' => $filePath,
                'exception' => $this->redactSensitiveData($e->getMessage()),
            ]);

            return null;
        }
    }

    public function setWebhook(string $url, ?string $secret = null, bool $dropPendingUpdates = false): bool
    {
        $payload = [
            'url' => $url,
            'drop_pending_updates' => $dropPendingUpdates,
        ];

        if ($secret !== null && trim($secret) !== '') {
            $payload['secret_token'] = trim($secret);
        }

        $response = $this->post('setWebhook', $payload, ['url' => $url]);

        return $response?->successful() ?? false;
    }

    public function deleteWebhook(bool $dropPendingUpdates = false): bool
    {
        $response = $this->post('deleteWebhook', [
            'drop_pending_updates' => $dropPendingUpdates,
        ]);

        return $response?->successful() ?? false;
    }

    public function sendToEmployee(User $employee, string $messageText, ?string $parseMode = null): bool
    {
        $chatId = trim((string) $employee->telegram_chat_id);

        if ($chatId === '') {
            Log::warning('Telegram employee notification skipped: employee has no Telegram chat ID.', [
                'employee_id' => $employee->id,
            ]);
            return false;
        }

        return $this->sendMessage($chatId, $messageText, $parseMode);
    }

    public function sendToEmployees(iterable $employees, string $messageText, ?string $parseMode = null): array
    {
        $sent = 0;
        $failed = 0;
        $skipped = 0;

        foreach ($employees as $employee) {
            if (! $employee instanceof User) {
                continue;
            }

            if (trim((string) $employee->telegram_chat_id) === '') {
                $skipped++;
                continue;
            }

            $this->sendToEmployee($employee, $messageText, $parseMode) ? $sent++ : $failed++;
        }

        return compact('sent', 'failed', 'skipped');
    }

    public function sendConfiguredMessage(string $messageText, ?string $parseMode = null): bool
    {
        $chatId = $this->configuredChatId();

        if ($chatId === null) {
            $this->lastError = 'No default Telegram chat ID is configured. Add TELEGRAM_CHAT_ID or create an active Telegram group for General.';
            Log::error('Telegram notification skipped: no default chat ID is available.');
            return false;
        }

        return $this->sendMessage($chatId, $messageText, $parseMode);
    }

    public function sendNewOrderCreated(array $orderData = []): bool
    {
        return $this->sendCommonNotification('New order created', $orderData);
    }

    public function sendPaymentCompleted(array $paymentData = []): bool
    {
        return $this->sendCommonNotification('Payment completed', $paymentData);
    }

    public function sendUserRegistered(array $userData = []): bool
    {
        $message = $this->buildCommonNotificationMessage('User registered', $userData);

        return $this->sendToAction(TelegramGroup::ACTION_NEW_EMPLOYEE, $message, 'HTML')
            || $this->sendConfiguredMessage($message, 'HTML');
    }

    public function sendSystemAlert(string $messageText, array $context = []): bool
    {
        return $this->sendCommonNotification('Admin/System alert', ['message' => $messageText] + $context);
    }

    private function sendLocationPin(string $chatId, float $latitude, float $longitude, ?int $topicId): void
    {
        if (! $this->sendLocation($chatId, $latitude, $longitude, $topicId)) {
            Log::warning('Telegram location pin was not sent; message already delivered.', [
                'chatId' => $chatId,
                'error' => $this->lastError,
            ]);
        }
    }

    public function sendLocation(string $chatId, float $latitude, float $longitude, ?int $messageThreadId = null): bool
    {
        $payload = [
            'chat_id' => $chatId,
            'latitude' => $latitude,
            'longitude' => $longitude,
        ];

        if ($messageThreadId !== null && $messageThreadId > 0) {
            $payload['message_thread_id'] = $messageThreadId;
        }

        $response = $this->post('sendLocation', $payload, ['chatId' => $chatId]);

        return $response?->successful() ?? false;
    }

    /** Sends a map with its own plain-text title and address, as a single message. */
    public function sendVenue(string $chatId, float $latitude, float $longitude, string $title, string $address, ?int $messageThreadId = null, ?array $button = null): bool
    {
        $payload = [
            'chat_id' => $chatId,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'title' => $title,
            'address' => $address,
        ];

        if ($messageThreadId !== null && $messageThreadId > 0) {
            $payload['message_thread_id'] = $messageThreadId;
        }

        if ($button !== null) {
            $payload['reply_markup'] = ['inline_keyboard' => [[$button]]];
        }

        return $this->post('sendVenue', $payload, ['chatId' => $chatId])?->successful() ?? false;
    }

    public function sendPhoto(string $chatId, string $photoPath, ?string $caption = null, ?string $parseMode = null, ?int $messageThreadId = null): ?int
    {
        $botToken = TelegramBotSettings::botToken();

        if ($botToken === '') {
            $this->lastError = 'Telegram bot token is missing. Set TELEGRAM_BOT_TOKEN in .env.';
            Log::error('Telegram photo skipped: bot token missing.', [
                'chatId' => $chatId,
            ]);
            return null;
        }

        if (! is_file($photoPath)) {
            $this->lastError = 'Telegram photo file was not found.';
            Log::error('Telegram photo skipped: file not found.', [
                'chatId' => $chatId,
                'photoPath' => $photoPath,
            ]);
            return null;
        }

        $url = rtrim(self::TELEGRAM_API_BASE, '/') . '/bot' . $botToken . '/sendPhoto';

        try {
            $payload = ['chat_id' => $chatId];

            if ($caption !== null && $caption !== '') {
                $payload['caption'] = Str::limit($caption, 1024, '...');
            }

            if ($parseMode !== null) {
                $payload['parse_mode'] = $parseMode;
            }

            if ($messageThreadId !== null && $messageThreadId > 0) {
                $payload['message_thread_id'] = $messageThreadId;
            }

            // Attachments are consumed by each send, so every retry rebuilds the request.
            $response = $this->withRateLimitRetry(fn () => Http::timeout(20)
                ->acceptJson()
                ->attach('photo', file_get_contents($photoPath), basename($photoPath))
                ->post($url, $payload), 'sendPhoto');

            if (! $response->successful()) {
                $this->lastError = $this->formatTelegramError('sendPhoto', $this->telegramErrorFromResponse($response), $chatId);
                Log::error('Telegram sendPhoto failed.', [
                    'chatId' => $chatId,
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
                return null;
            }

            return $response->json('result.message_id');
        } catch (\Throwable $e) {
            $this->lastError = $this->formatTelegramError('sendPhoto', $this->redactSensitiveData($e->getMessage()), $chatId);
            Log::error('Telegram sendPhoto exception.', [
                'chatId' => $chatId,
                'exception' => $this->redactSensitiveData($e->getMessage()),
            ]);
            return null;
        }
    }

    public function sendDocument(string $chatId, string $documentPath, ?string $fileName = null, ?string $caption = null, ?string $parseMode = null, ?int $messageThreadId = null): bool
    {
        $botToken = TelegramBotSettings::botToken();

        if ($botToken === '') {
            $this->lastError = 'Telegram bot token is missing. Set TELEGRAM_BOT_TOKEN in .env.';
            Log::error('Telegram document skipped: bot token missing.', [
                'chatId' => $chatId,
            ]);
            return false;
        }

        if (! is_file($documentPath)) {
            $this->lastError = 'Telegram document file was not found.';
            Log::error('Telegram document skipped: file not found.', [
                'chatId' => $chatId,
                'documentPath' => $documentPath,
            ]);
            return false;
        }

        $url = rtrim(self::TELEGRAM_API_BASE, '/') . '/bot' . $botToken . '/sendDocument';

        try {
            $payload = ['chat_id' => $chatId];

            if ($caption !== null && $caption !== '') {
                $payload['caption'] = Str::limit($caption, 1024, '...');
            }

            if ($parseMode !== null) {
                $payload['parse_mode'] = $parseMode;
            }

            if ($messageThreadId !== null && $messageThreadId > 0) {
                $payload['message_thread_id'] = $messageThreadId;
            }

            $response = $this->withRateLimitRetry(fn () => Http::timeout(30)
                ->acceptJson()
                ->attach('document', file_get_contents($documentPath), $fileName ?: basename($documentPath))
                ->post($url, $payload), 'sendDocument');

            if (! $response->successful()) {
                $this->lastError = $this->formatTelegramError('sendDocument', $this->telegramErrorFromResponse($response), $chatId);
                Log::error('Telegram sendDocument failed.', [
                    'chatId' => $chatId,
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
                return false;
            }

            return true;
        } catch (\Throwable $e) {
            $this->lastError = $this->formatTelegramError('sendDocument', $this->redactSensitiveData($e->getMessage()), $chatId);
            Log::error('Telegram sendDocument exception.', [
                'chatId' => $chatId,
                'exception' => $this->redactSensitiveData($e->getMessage()),
            ]);
            return false;
        }
    }

    public function sendMediaGroup(string $chatId, array $photoPaths, ?string $caption = null, ?string $parseMode = null, ?int $messageThreadId = null): ?array
    {
        $botToken = TelegramBotSettings::botToken();

        if ($botToken === '') {
            $this->lastError = 'Telegram bot token is missing. Set TELEGRAM_BOT_TOKEN in .env.';
            Log::error('Telegram media group skipped: bot token missing.', [
                'chatId' => $chatId,
            ]);
            return null;
        }

        $photoPaths = array_values(array_filter($photoPaths, fn (string $path): bool => is_file($path)));

        if ($photoPaths === []) {
            $this->lastError = 'Telegram media group has no valid photo files.';
            Log::error('Telegram media group skipped: no valid photo files.', [
                'chatId' => $chatId,
            ]);
            return null;
        }

        $url = rtrim(self::TELEGRAM_API_BASE, '/') . '/bot' . $botToken . '/sendMediaGroup';

        try {
            $media = [];
            foreach ($photoPaths as $index => $photoPath) {
                $attachName = 'photo' . $index;

                $item = ['type' => 'photo', 'media' => 'attach://' . $attachName];

                if ($index === 0 && $caption !== null && $caption !== '') {
                    $item['caption'] = Str::limit($caption, 1024, '...');

                    if ($parseMode !== null) {
                        $item['parse_mode'] = $parseMode;
                    }
                }

                $media[] = $item;
            }

            $payload = [
                'chat_id' => $chatId,
                'media' => json_encode($media),
            ];
            if ($messageThreadId !== null && $messageThreadId > 0) {
                $payload['message_thread_id'] = $messageThreadId;
            }

            $response = $this->withRateLimitRetry(function () use ($url, $payload, $photoPaths) {
                $request = Http::timeout(30)->acceptJson();
                foreach ($photoPaths as $index => $photoPath) {
                    $request = $request->attach('photo' . $index, file_get_contents($photoPath), basename($photoPath));
                }

                return $request->post($url, $payload);
            }, 'sendMediaGroup');

            if (! $response->successful()) {
                $this->lastError = $this->formatTelegramError('sendMediaGroup', $this->telegramErrorFromResponse($response), $chatId);
                Log::error('Telegram sendMediaGroup failed.', [
                    'chatId' => $chatId,
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
                return null;
            }

            return $response->json('result');
        } catch (\Throwable $e) {
            $this->lastError = $this->formatTelegramError('sendMediaGroup', $this->redactSensitiveData($e->getMessage()), $chatId);
            Log::error('Telegram sendMediaGroup exception.', [
                'chatId' => $chatId,
                'exception' => $this->redactSensitiveData($e->getMessage()),
            ]);
            return null;
        }
    }

    private function getActionChatIds(string $actionKey, string $branchName, string $departmentName): array
    {
        $recipients = $this->getActionRecipients($actionKey, $branchName, $departmentName);
        $chatIds = array_map(fn (array $recipient): string => $recipient['chat_id'], $recipients);

        if ($chatIds === []) {
            Log::warning('Telegram routing failed (missing or unknown branch/department).', [
                'actionKey' => $actionKey,
                'branchName' => $branchName,
                'departmentName' => $departmentName,
            ]);
        }

        return $chatIds;
    }

    private function getBroadcastChatIds(string $actionKey): array
    {
        return $this->resolveConfiguredChatIds($actionKey, '', '');
    }

    private function resolveConfiguredChatIds(string $actionKey, string $branchName, string $departmentName): array
    {
        return array_map(
            fn (array $recipient): string => $recipient['chat_id'],
            $this->resolveConfiguredRecipients($actionKey, $branchName, $departmentName)
        );
    }

    private function getActionRecipients(string $actionKey, string $branchName, string $departmentName, array $additionalBranchNames = []): array
    {
        $recipients = $this->resolveConfiguredRecipients($actionKey, $branchName, $departmentName);
        if ($additionalBranchNames === []) {
            return $recipients;
        }

        foreach ($additionalBranchNames as $branch) {
            $recipients = array_merge($recipients, $this->resolveConfiguredRecipients($actionKey, $branch, $departmentName));
        }

        return $this->mergeRecipients($recipients);
    }

    private function mergeRecipients(array $recipients): array
    {
        $byDestination = [];
        foreach ($recipients as $recipient) {
            $key = $recipient['chat_id'] . ':' . ($recipient['topic_id'] ?? '');
            if (isset($byDestination[$key])) {
                $recipient['send_location'] = $recipient['send_location'] || $byDestination[$key]['send_location'];
                $recipient['send_selfie'] = $recipient['send_selfie'] || $byDestination[$key]['send_selfie'];
                $recipient['send_tracking_link'] = ($recipient['send_tracking_link'] ?? true) || ($byDestination[$key]['send_tracking_link'] ?? true);
            }
            $byDestination[$key] = $recipient;
        }

        return array_values($byDestination);
    }

    private function resolveConfiguredRecipients(string $actionKey, string $branchName, string $departmentName): array
    {
        // 1. Resolve recipients via TelegramNotificationRules (Single Source of Truth when rules exist)
        try {
            if (Schema::hasTable('telegram_notification_rules') && TelegramNotificationRule::query()->exists()) {
                $allRules = TelegramNotificationRule::all();

                // Find all rules matching this event
                $matchingRules = $allRules->filter(fn ($rule) => $rule->matchesEvent($actionKey));

                // If rules are defined for this event, but ALL matching rules are inactive,
                // the user explicitly disabled this notification -> STRICT DO NOT SEND!
                if ($matchingRules->isNotEmpty() && $matchingRules->where('is_active', true)->isEmpty()) {
                    Log::info('Telegram notification skipped: Rule for event is explicitly deactivated.', [
                        'actionKey' => $actionKey,
                    ]);
                    return [];
                }

                // If no rule matches this event at all in the rules architecture -> DO NOT SEND
                if ($matchingRules->isEmpty()) {
                    Log::info('Telegram notification skipped: No notification rule defined for event.', [
                        'actionKey' => $actionKey,
                    ]);
                    return [];
                }

                $activeRules = $matchingRules->where('is_active', true);
                $ruleRecipients = [];

                foreach ($activeRules as $rule) {
                    if (! $rule->matchesBranch($branchName)) {
                        continue;
                    }

                    if (! $rule->matchesDepartment($departmentName)) {
                        continue;
                    }

                    $channels = $rule->channels();
                    foreach ($channels as $channel) {
                        if (! $channel->is_active) {
                            continue;
                        }

                        $ruleRecipients = array_merge($ruleRecipients, $this->groupRecipients($channel, $rule));
                    }
                }

                // Return unique recipients from active rules. If none match branch or channels are inactive, return empty (silent).
                return $this->mergeRecipients($ruleRecipients);
            }
        } catch (\Throwable $exception) {
            Log::warning('Telegram notification rules lookup failed.', [
                'actionKey' => $actionKey,
                'error' => $exception->getMessage(),
            ]);
        }

        // 2. Legacy direct TelegramGroups (Backward compatibility ONLY when telegram_notification_rules is empty or missing)
        $legacyRecipients = [];
        $hasLegacyGroups = false;
        try {
            if (Schema::hasTable('telegram_groups')) {
                $hasLegacyGroups = TelegramGroup::query()->exists();
                $groups = TelegramGroup::query()
                    ->where('is_active', true)
                    ->get();

                $branchName = Str::lower(trim($branchName));
                $departmentName = Str::lower(trim($departmentName));

                $alwaysRecipients = [];
                $routedRecipientsBySpecificity = [];
                foreach ($groups as $group) {
                    if (! $this->groupMatchesEvent($group, $actionKey)) {
                        continue;
                    }

                    $groupRecipients = $this->groupRecipients($group);
                    if ($groupRecipients === []) {
                        continue;
                    }

                    if ($group->send_for_all) {
                        $alwaysRecipients = array_merge($alwaysRecipients, $groupRecipients);
                        continue;
                    }

                    $specificity = $this->routeMatchSpecificity($group, $branchName, $departmentName);
                    if ($specificity !== null) {
                        $routedRecipientsBySpecificity[$specificity] = array_merge($routedRecipientsBySpecificity[$specificity] ?? [], $groupRecipients);
                    }
                }

                $legacyRecipients = $alwaysRecipients;
                if ($routedRecipientsBySpecificity !== []) {
                    $maxSpecificity = max(array_keys($routedRecipientsBySpecificity));
                    $legacyRecipients = array_merge($legacyRecipients, $routedRecipientsBySpecificity[$maxSpecificity]);
                }
            }
        } catch (\Throwable $exception) {
            Log::warning('Telegram database group lookup failed.', [
                'actionKey' => $actionKey,
                'error' => $exception->getMessage(),
            ]);
        }

        $recipients = array_values(collect($legacyRecipients)->unique(function ($r) {
            return $r['chat_id'] . ':' . ($r['topic_id'] ?? $r['group']?->topic_id ?? '');
        })->all());

        if ($recipients !== []) {
            return $recipients;
        }

        // Only fall back to .env default if the database has NO groups configured at all
        if (! $hasLegacyGroups) {
            return $this->defaultGroupRecipients();
        }

        return [];
    }

    private function defaultGroupRecipients(): array
    {
        $chatId = trim((string) config('services.telegram.chat_id', ''));

        return $chatId === ''
            ? []
            : [['chat_id' => $chatId, 'group' => null, 'send_location' => true, 'send_selfie' => true, 'send_tracking_link' => true]];
    }

    private function groupMatchesEvent(TelegramGroup $group, string $actionKey): bool
    {
        $eventKeys = is_array($group->event_keys) ? $group->event_keys : [];
        $actionKeys = is_array($group->action_keys) && $group->action_keys !== []
            ? $group->action_keys
            : (isset($group->action_key) ? [$group->action_key] : []);

        // 1. General matches everything
        if (in_array(TelegramGroup::ACTION_GENERAL, $actionKeys, true) || in_array(TelegramGroup::ACTION_GENERAL, $eventKeys, true)) {
            return true;
        }

        // 2. Exact match in event_keys
        if (in_array($actionKey, $eventKeys, true)) {
            return true;
        }

        // 3. Exact match in action_keys
        if (in_array($actionKey, $actionKeys, true)) {
            return true;
        }

        // 4. Parent action matches (e.g. group has action_key 'leave' or 'attendance')
        $parentAction = TelegramGroup::parentActionForEvent($actionKey);
        if ($parentAction !== null && (
            in_array($parentAction, $actionKeys, true) || in_array($parentAction, $eventKeys, true)
        )) {
            return true;
        }

        // 5. Sell-Out specific fallback
        if ($this->isSellOutEvent($actionKey) && (
            in_array(TelegramGroup::EVENT_SELL_OUT_REPORT, $eventKeys, true)
            || in_array(TelegramGroup::ACTION_SELL_OUT, $actionKeys, true)
            || in_array(TelegramGroup::EVENT_SELL_OUT_REPORT, $actionKeys, true)
        )) {
            return true;
        }

        return false;
    }

    private function isSellOutEvent(string $actionKey): bool
    {
        return in_array($actionKey, array_keys(TelegramGroup::sellOutEventOptions()), true);
    }

    private function routeMatchSpecificity(TelegramGroup $group, string $branchName, string $departmentName): ?int
    {
        $groupBranchNames = $this->normalizedRouteNames($group->branch_name);
        $groupDepartmentNames = $this->normalizedRouteNames($group->department_name);

        $branchMatches = $groupBranchNames === [] || ($branchName !== '' && in_array($branchName, $groupBranchNames, true));
        $departmentMatches = $groupDepartmentNames === [] || ($departmentName !== '' && in_array($departmentName, $groupDepartmentNames, true));

        if (! $branchMatches || ! $departmentMatches) {
            return null;
        }

        return (int) ($groupBranchNames !== []) + (int) ($groupDepartmentNames !== []);
    }

    private function groupChatIds(TelegramGroup $group): array
    {
        $chatIds = is_array($group->chat_ids) && $group->chat_ids !== []
            ? $group->chat_ids
            : [$group->chat_id];

        return array_values(array_filter(array_map(function ($chatId) {
            return trim((string) $chatId);
        }, $chatIds)));
    }

    private function groupRecipients(TelegramGroup $group, ?TelegramNotificationRule $rule = null): array
    {
        return array_map(
            fn (string $chatId): array => [
                'chat_id' => $chatId,
                'topic_id' => $group->topic_id,
                'group' => $group,
                'send_location' => ($rule ? $rule->send_location : $group->send_location) !== false,
                'send_selfie' => ($rule ? $rule->send_selfie : $group->send_selfie) !== false,
                'send_tracking_link' => $rule?->send_tracking_link !== false,
            ],
            $this->groupChatIds($group)
        );
    }

    private function normalizedRouteNames(?string $names): array
    {
        return collect(explode(',', (string) $names))
            ->map(fn ($name) => Str::lower(trim($name)))
            ->filter()
            ->values()
            ->toArray();
    }

    private function sendCommonNotification(string $title, array $data = []): bool
    {
        return $this->sendConfiguredMessage($this->buildCommonNotificationMessage($title, $data), 'HTML');
    }

    private function buildCommonNotificationMessage(string $title, array $data = []): string
    {
        $lines = ['<b>' . $this->escapeHtml($title) . '</b>'];

        foreach ($data as $key => $value) {
            if (is_array($value) || is_object($value)) {
                $value = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }

            if ($value === null || $value === '') {
                continue;
            }

            $label = Str::headline((string) $key);
            $lines[] = $this->escapeHtml($label) . ': ' . $this->escapeHtml((string) $value);
        }

        return implode("\n", $lines);
    }

    private function configuredChatId(): ?string
    {
        $chatId = trim((string) config('services.telegram.chat_id', ''));

        if ($chatId !== '') {
            return $chatId;
        }

        return $this->getBroadcastChatIds(TelegramGroup::ACTION_GENERAL)[0] ?? null;
    }

    private function escapeHtml(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Longest Telegram "retry after" we wait inside a job before giving up. */
    private const MAX_RATE_LIMIT_WAIT = 30;

    /**
     * Telegram limits a group to ~20 messages per minute and answers 429 with
     * parameters.retry_after. Wait that long and resend instead of failing the job
     * (a failed job is retried as a whole and duplicates messages to other chats).
     */
    private function withRateLimitRetry(\Closure $send, string $method): Response
    {
        $response = $send();
        for ($attempt = 1; $attempt <= 3 && $response->status() === 429; $attempt++) {
            $wait = max(1, (int) ($response->json('parameters.retry_after') ?? 5));
            if ($wait > self::MAX_RATE_LIMIT_WAIT) {
                break;
            }
            Log::warning('Telegram rate limited; waiting before retry.', ['method' => $method, 'retry_after' => $wait, 'attempt' => $attempt]);
            Sleep::sleep($wait + 1);
            $response = $send();
        }

        return $response;
    }

    private function post(string $method, array $payload, array $context = []): ?Response
    {
        $botToken = TelegramBotSettings::botToken();

        if ($botToken === '') {
            $this->lastError = 'Telegram bot token is missing. Set TELEGRAM_BOT_TOKEN in .env.';
            Log::error('Telegram bot token missing.', $context);
            return null;
        }

        $url = rtrim(self::TELEGRAM_API_BASE, '/') . '/bot' . $botToken . '/' . ltrim($method, '/');

        try {
            $response = $this->withRateLimitRetry(fn () => Http::timeout(10)
                ->acceptJson()
                ->post($url, $payload), $method);

            if (! $response->successful()) {
                $this->lastError = $this->formatTelegramError($method, $this->telegramErrorFromResponse($response), $payload['chat_id'] ?? null);
                Log::error('Telegram API request failed.', $context + [
                    'method' => $method,
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
            }

            return $response;
        } catch (RequestException $e) {
            $response = $e->response;
            $this->lastError = $this->formatTelegramError(
                $method,
                $response ? $this->telegramErrorFromResponse($response) : $this->redactSensitiveData($e->getMessage()),
                $payload['chat_id'] ?? null
            );
            Log::error('Telegram API request exception.', $context + [
                'method' => $method,
                'status' => $response?->status(),
                'body' => $response?->body(),
                'exception' => $this->redactSensitiveData($e->getMessage()),
            ]);
            return null;
        } catch (\Throwable $e) {
            $this->lastError = $this->formatTelegramError($method, $this->redactSensitiveData($e->getMessage()), $payload['chat_id'] ?? null);
            Log::error('Telegram API request exception.', $context + [
                'method' => $method,
                'exception' => $this->redactSensitiveData($e->getMessage()),
            ]);
            return null;
        }
    }

    private function get(string $method, array $query = [], array $context = []): ?Response
    {
        $botToken = TelegramBotSettings::botToken();

        if ($botToken === '') {
            $this->lastError = 'Telegram bot token is missing. Set TELEGRAM_BOT_TOKEN in .env.';
            Log::error('Telegram bot token missing.', $context);
            return null;
        }

        $url = rtrim(self::TELEGRAM_API_BASE, '/') . '/bot' . $botToken . '/' . ltrim($method, '/');

        try {
            $response = Http::timeout(10)
                ->acceptJson()
                ->get($url, $query);

            if (! $response->successful()) {
                $this->lastError = $this->formatTelegramError($method, $this->telegramErrorFromResponse($response));
                Log::error('Telegram API request failed.', $context + [
                    'method' => $method,
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
            }

            return $response;
        } catch (RequestException $e) {
            $response = $e->response;
            $this->lastError = $this->formatTelegramError(
                $method,
                $response ? $this->telegramErrorFromResponse($response) : $this->redactSensitiveData($e->getMessage())
            );
            Log::error('Telegram API request exception.', $context + [
                'method' => $method,
                'status' => $response?->status(),
                'body' => $response?->body(),
                'exception' => $this->redactSensitiveData($e->getMessage()),
            ]);
            return null;
        } catch (\Throwable $e) {
            $this->lastError = $this->formatTelegramError($method, $this->redactSensitiveData($e->getMessage()));
            Log::error('Telegram API request exception.', $context + [
                'method' => $method,
                'exception' => $this->redactSensitiveData($e->getMessage()),
            ]);
            return null;
        }
    }

    private function telegramErrorFromResponse(Response $response): string
    {
        $description = $response->json('description') ?: $response->json('message');

        if (is_string($description) && trim($description) !== '') {
            return trim($description);
        }

        $body = trim($response->body());

        return $body !== '' ? Str::limit($body, 300) : 'HTTP ' . $response->status();
    }

    private function redactSensitiveData(string $value): string
    {
        return preg_replace('/bot\d+:[A-Za-z0-9_-]+/', 'bot[REDACTED]', $value)
            ?? 'Telegram request failed.';
    }

    private function formatTelegramError(string $method, string $detail, mixed $chatId = null): string
    {
        $detail = $this->redactSensitiveData($detail);

        if (strtolower(trim($detail)) === 'unauthorized') {
            return 'Telegram bot token is invalid or unauthorized. Save a fresh bot token from @BotFather, then test again.';
        }

        $message = 'Telegram ' . $method . ' failed';
        $chatId = trim((string) $chatId);

        if ($chatId !== '') {
            $message .= ' for chat ID ' . $chatId;
        }

        return $message . ': ' . $detail;
    }
}
