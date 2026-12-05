<?php

namespace App\Support;

/**
 * Absolute links that leave the app (Telegram, SMS, share sheets) must use the public
 * APP_URL, not the host of the current request: mobile clients often call the API
 * through a LAN IP or internal host that recipients cannot open.
 */
final class PublicUrl
{
    public static function to(string $path): string
    {
        $root = rtrim((string) config('app.url'), '/');

        return $root !== '' ? $root . '/' . ltrim($path, '/') : url($path);
    }
}
