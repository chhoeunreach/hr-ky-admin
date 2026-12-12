<?php

namespace App\Providers;

use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;
use Illuminate\Broadcasting\BroadcastController;
use Illuminate\Support\ServiceProvider;

class BroadcastServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        Broadcast::routes(['middleware' => ['web', 'admin.auth', 'permission']]);
        Route::match(['get', 'post'], 'api/broadcasting/auth', [BroadcastController::class, 'authenticate'])
            ->middleware(['auth:api', 'app.security', 'permission'])
            ->name('api.broadcasting.auth');

        require base_path('routes/channels.php');
    }
}
