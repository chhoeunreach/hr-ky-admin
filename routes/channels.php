<?php

use Illuminate\Support\Facades\Broadcast;
use App\Helpers\AppHelper;

/*
|--------------------------------------------------------------------------
| Broadcast Channels
|--------------------------------------------------------------------------
|
| Here you may register all of the event broadcasting channels that your
| application supports. The given channel authorization callbacks are
| used to check if an authenticated user can listen to the channel.
|
*/

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('admin.locations', function ($user = null) {
    if (auth('admin')->check()) {
        return true;
    }

    return auth()->check() && auth()->user()?->can('list_employee');
});

Broadcast::channel('presence.locations.{branchId}', function ($user, $branchId) {
    if (auth('admin')->check()) {
        return true;
    }

    return auth()->check()
        && $user?->can('list_employee')
        && (AppHelper::canAccessAllBranches()
            || in_array((int) $branchId, AppHelper::accessibleBranchIds(), true));
}, ['guards' => ['admin', 'web']]);
