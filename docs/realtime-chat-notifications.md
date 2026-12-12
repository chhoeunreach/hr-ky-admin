# Realtime chat and notifications

## Event flow

- Chat messages and read receipts are saved first, then emit a small event containing the thread and record IDs. Clients fetch the persisted thread state after receiving the event.
- Group chat channels authorize current group members. Direct chat channels authorize conversation participants; admin web clients must have `view_employee_chat`.
- Mobile notifications subscribe to the authenticated user's private channel and the company notification channel. Notification payloads contain IDs only; the app refreshes the authenticated API.
- Flutter delivery tracking continues to use the existing authenticated SSE stream. Pusher is used for chat and notification updates, not GPS uploads.
- Polling remains as recovery: admin chat checks every 5 seconds while disconnected and every 15 seconds while connected; mobile chat and notification refreshes are slower safety nets.

## Server configuration

Set the deployment environment to use the Pusher broadcaster:

```dotenv
BROADCAST_DRIVER=pusher
PUSHER_APP_ID=...
PUSHER_APP_KEY=...
PUSHER_APP_SECRET=...
PUSHER_APP_CLUSTER=...
PUSHER_SCHEME=https
```

Set `PUSHER_HOST` only when using a custom Pusher-compatible host. Keep the secret server-side. After dependency and environment changes, rebuild Composer autoload/config caches and verify the `/api/realtime/config` response reports `enabled: true` for an authenticated mobile account.

## Dependency status

The Flutter client uses `pusher_channels_flutter`. The Laravel Pusher server SDK is not currently installed. Composer could not resolve it because the locked Laravel 10 dependency set is blocked by current security advisories, and its locked OAuth clock dependency also conflicts with PHP 8.3. Do not disable Composer's security-advisory blocking to force the install; update the Laravel/PHP dependency baseline, then install and lock `pusher/pusher-php-server`.

Until that dependency is installed, `/api/realtime/config` returns `enabled: false` and chat/notification polling continues to work.

## Deployment checks

1. Install the server SDK after updating the supported Laravel dependency baseline; deploy the resulting `composer.lock`.
2. Configure the environment values above and clear/rebuild Laravel config cache.
3. Confirm `/api/realtime/config` reports enabled without exposing the secret.
4. Verify authenticated API clients can authorize their own private channels and are denied access to other users' conversations/groups.
5. Confirm WebSocket connections work through the proxy/firewall and that reconnects still recover through polling.
6. For iOS/Android Flutter builds, refresh CocoaPods/Gradle plugin integration from the updated Flutter lockfile.
