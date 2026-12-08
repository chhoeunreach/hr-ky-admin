<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileFunctionPermission;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * MobileFunctionPermission answers 403 for any endpoint missing from
 * config/mobile_permissions.php, so a missing entry silently breaks the app.
 */
class MobilePermissionCoverageTest extends TestCase
{
    public function test_every_mobile_api_endpoint_declares_a_permission(): void
    {
        $rules = require base_path('config/mobile_permissions.php');
        $missing = [];

        foreach (Route::getRoutes() as $route) {
            if (! in_array(MobileFunctionPermission::class, $route->gatherMiddleware(), true)) {
                continue;
            }
            $controller = $route->getControllerClass();
            if ($controller === null) {
                continue;
            }
            $action = class_basename($controller).'@'.$route->getActionMethod();
            if (! array_key_exists($action, $rules['functions'] ?? [])) {
                $missing[] = $action.' ('.implode('|', $route->methods()).' '.$route->uri().')';
            }
        }

        $this->assertSame([], array_values(array_unique($missing)));
    }
}
