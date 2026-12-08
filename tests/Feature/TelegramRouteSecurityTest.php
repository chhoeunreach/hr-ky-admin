<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\TelegramNotificationApiController;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The manual Telegram sender broadcasts free text into every company group,
 * so it must never be reachable without an admin login and permission.
 */
class TelegramRouteSecurityTest extends TestCase
{
    public function test_public_telegram_sender_routes_are_removed(): void
    {
        $this->assertNull(Route::getRoutes()->getByName('telegram.test'));
        $this->assertNull(Route::getRoutes()->getByName('telegram.notify'));
        // The app's fallback renders the 404 page; the sender form must be gone.
        $this->get('/telegram/test')->assertDontSee('name="messageText"', false);
    }

    public function test_admin_telegram_sender_requires_admin_login_and_permission(): void
    {
        foreach (['admin.telegram.test', 'admin.telegram.notify'] as $name) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, "$name is not registered");
            $middleware = $route->gatherMiddleware();
            $this->assertContains('admin.auth', $middleware, $name);
            $this->assertContains('permission', $middleware, $name);
            $this->assertContains('can:test_telegram_group', $middleware, $name);
        }
    }

    public function test_guest_is_redirected_away_from_admin_telegram_sender(): void
    {
        $this->get('/admin/telegram/test')->assertRedirect();
    }

    public function test_webhook_stays_public_for_telegram(): void
    {
        $route = Route::getRoutes()->getByName('telegram.webhook');
        $this->assertNotNull($route);
        $this->assertNotContains('admin.auth', $route->gatherMiddleware());
    }

    public function test_api_sender_checks_telegram_permission(): void
    {
        $source = file_get_contents(
            (new \ReflectionClass(TelegramNotificationApiController::class))->getFileName()
        );
        $this->assertStringContainsString("authorize('test_telegram_group')", $source);
    }
}
