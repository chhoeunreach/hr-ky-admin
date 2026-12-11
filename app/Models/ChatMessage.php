<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ChatMessage extends Model
{
    public const TYPE_TEXT = 'text';
    public const TYPE_IMAGE = 'image';
    public const TYPE_FILE = 'file';
    public const TYPE_VOICE = 'voice';
    public const TYPE_LOCATION = 'location';

    /** Extensions a voice upload may be saved with; anything else is saved as m4a. */
    public const SAFE_AUDIO_EXTENSIONS = ['m4a', 'mp3', 'wav', 'aac', 'webm', 'ogg', 'oga', 'opus', 'amr', '3gp', 'caf', 'flac'];

    /** Extensions a document upload may have. Never let a client choose e.g. .php. */
    public const SAFE_DOCUMENT_EXTENSIONS = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv', 'zip', 'rar'];

    /** Extensions an image upload may be saved with. */
    public const SAFE_IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    public const SENDER_ADMIN = 'admin';
    public const SENDER_USER = 'user';

    protected $fillable = [
        'conversation_id',
        'sender_type',
        'sender_id',
        'message_type',
        'message',
        'media_url',
        'latitude',
        'longitude',
        'map_url',
        'meta',
        'is_read_by_admin',
        'is_read_by_user',
    ];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'meta' => 'array',
        'is_read_by_admin' => 'boolean',
        'is_read_by_user' => 'boolean',
    ];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(ChatConversation::class, 'conversation_id');
    }

    public function adminSender(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'sender_id');
    }

    public function userSender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function senderName(): string
    {
        if ($this->sender_type === self::SENDER_ADMIN) {
            return $this->adminSender?->name ?? 'Admin';
        }

        return $this->userSender?->name ?? 'Employee';
    }

    public function senderAvatar(): string
    {
        if ($this->sender_type === self::SENDER_ADMIN) {
            return $this->adminSender?->avatar
                ? asset(Admin::AVATAR_UPLOAD_PATH . $this->adminSender->avatar)
                : asset('assets/images/img.png');
        }

        return $this->userSender?->avatar
            ? asset(User::AVATAR_UPLOAD_PATH . $this->userSender->avatar)
            : asset('assets/images/img.png');
    }

    public function resolvedMediaUrl(): ?string
    {
        return static::normalizeMediaUrl(
            $this->meta['media_path'] ?? null,
            $this->media_url,
            $this->message_type
        );
    }

    public function resolvedMediaPath(): ?string
    {
        return static::normalizeMediaPath(
            $this->meta['media_path'] ?? null,
            $this->media_url,
            $this->message_type
        );
    }

    public function repairedMediaMeta(): array
    {
        $meta = $this->meta ?? [];
        $meta['media_path'] = $this->resolvedMediaPath();

        return $meta;
    }

    public function resolvedMapUrl(): ?string
    {
        if ($this->latitude !== null && $this->longitude !== null) {
            return sprintf(
                'https://www.google.com/maps?q=%s,%s',
                rtrim(rtrim(number_format((float) $this->latitude, 7, '.', ''), '0'), '.'),
                rtrim(rtrim(number_format((float) $this->longitude, 7, '.', ''), '0'), '.')
            );
        }

        return $this->map_url;
    }

    public static function normalizeMediaUrl(?string $mediaPath = null, ?string $mediaUrl = null, ?string $messageType = null): ?string
    {
        $normalizedPath = static::normalizeMediaPath($mediaPath, $mediaUrl, $messageType);

        if ($normalizedPath !== null) {
            return Storage::disk('public')->url($normalizedPath);
        }

        $mediaUrl = static::sanitizeMediaValue($mediaUrl);

        if ($mediaUrl === null) {
            return null;
        }

        if (preg_match('/^https?:\/\//i', $mediaUrl) === 1) {
            return $mediaUrl;
        }

        if (str_starts_with($mediaUrl, '/storage/')) {
            return $mediaUrl;
        }

        if (str_starts_with($mediaUrl, 'storage/')) {
            return '/' . ltrim($mediaUrl, '/');
        }

        if (str_starts_with($mediaUrl, '/')) {
            return $mediaUrl;
        }

        return $mediaUrl;
    }

    public static function normalizeMediaPath(?string $mediaPath = null, ?string $mediaUrl = null, ?string $messageType = null): ?string
    {
        $mediaPath = static::extractChatStoragePath($mediaPath);

        if ($mediaPath !== null) {
            return static::normalizeStoragePathForMessageType($mediaPath, $messageType);
        }

        $mediaPath = static::extractChatStoragePath($mediaUrl);

        return $mediaPath === null
            ? null
            : static::normalizeStoragePathForMessageType($mediaPath, $messageType);
    }

    public static function storeVoiceUpload(UploadedFile|\Illuminate\Http\File $file, string $directory = 'chat/voice'): string
    {
        $extension = strtolower($file instanceof UploadedFile
            ? $file->getClientOriginalExtension()
            : $file->getExtension());
        // Only known audio extensions are kept, so a client cannot save e.g. .php.
        $targetExtension = in_array($extension, self::SAFE_AUDIO_EXTENSIONS, true) ? $extension : 'm4a';
        $path = $directory . '/' . uniqid('chat_', true) . '.' . $targetExtension;

        Storage::disk('public')->put($path, file_get_contents($file->getRealPath()));

        return $path;
    }

    /**
     * Stores a document under a random name with an allow-listed extension.
     *
     * @throws \InvalidArgumentException when the extension is not allowed
     */
    public static function storeDocumentUpload(UploadedFile $file, string $directory = 'chat/files'): string
    {
        $extension = strtolower($file->getClientOriginalExtension());
        if (!in_array($extension, self::SAFE_DOCUMENT_EXTENSIONS, true)) {
            throw new \InvalidArgumentException('The file must be a file of type: ' . implode(', ', self::SAFE_DOCUMENT_EXTENSIONS) . '.');
        }

        return Storage::disk('public')->putFileAs($directory, $file, uniqid('chat_', true) . '.' . $extension);
    }

    /** Returns the client's image extension when allow-listed, otherwise jpg. */
    public static function safeImageExtension(UploadedFile $file): string
    {
        $extension = strtolower($file->getClientOriginalExtension());

        return in_array($extension, self::SAFE_IMAGE_EXTENSIONS, true) ? $extension : 'jpg';
    }

    private static function normalizeStoragePathForMessageType(string $mediaPath, ?string $messageType = null): string
    {
        if (strtolower((string) $messageType) !== self::TYPE_VOICE) {
            return $mediaPath;
        }

        return static::repairVoiceStoragePath($mediaPath);
    }

    private static function repairVoiceStoragePath(string $mediaPath): string
    {
        if (!Str::startsWith($mediaPath, 'chat/voice/') || !Str::endsWith(strtolower($mediaPath), '.mp4')) {
            return $mediaPath;
        }

        $repairedPath = preg_replace('/\.mp4$/i', '.m4a', $mediaPath) ?? $mediaPath;
        $disk = Storage::disk('public');

        if ($disk->exists($repairedPath)) {
            return $repairedPath;
        }

        if ($disk->exists($mediaPath)) {
            $disk->copy($mediaPath, $repairedPath);
            return $repairedPath;
        }

        return $repairedPath;
    }

    private static function extractChatStoragePath(?string $value): ?string
    {
        $value = static::sanitizeMediaValue($value);

        if ($value === null) {
            return null;
        }

        if (preg_match('/^https?:\/\//i', $value) === 1) {
            $parsedPath = parse_url($value, PHP_URL_PATH);
            $value = is_string($parsedPath) ? $parsedPath : null;
        }

        if ($value === null) {
            return null;
        }

        $value = '/' . ltrim($value, '/');

        if (Str::startsWith($value, '/storage/chat/')) {
            return ltrim(Str::after($value, '/storage/'), '/');
        }

        if (Str::startsWith($value, '/chat/')) {
            return ltrim($value, '/');
        }

        if (Str::startsWith($value, '/public/chat/')) {
            return ltrim(Str::after($value, '/public/'), '/');
        }

        return null;
    }

    private static function sanitizeMediaValue(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
