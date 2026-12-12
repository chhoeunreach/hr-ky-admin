<?php

use Illuminate\Support\Facades\Broadcast;
use App\Helpers\AppHelper;
use App\Models\ChatConversation;
use App\Models\GroupChatMember;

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
}, ['guards' => ['admin', 'web', 'api']]);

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
}, ['guards' => ['admin', 'web', 'api']]);

Broadcast::channel('chat.conversation.{conversationId}', function ($user, $conversationId) {
    $conversation = ChatConversation::query()->find((int) $conversationId);
    if (!$conversation) {
        return false;
    }

    if (auth('admin')->check()) {
        return auth('admin')->user()?->can('view_employee_chat') ?? false;
    }

    return (auth('web')->check() || auth('api')->check())
        && ((int) $conversation->user_id === (int) $user->id
            || (int) $conversation->peer_user_id === (int) $user->id);
}, ['guards' => ['admin', 'web', 'api']]);

Broadcast::channel('chat.group.{groupId}', function ($user, $groupId) {
    return (auth('web')->check() || auth('api')->check()) && GroupChatMember::query()
        ->where('group_chat_id', (int) $groupId)
        ->where('user_id', (int) $user->id)
        ->exists();
}, ['guards' => ['web', 'api']]);

Broadcast::channel('notifications.company.{companyId}', function ($user, $companyId) {
    return (auth('web')->check() || auth('api')->check())
        && (int) $user->company_id === (int) $companyId;
}, ['guards' => ['web', 'api']]);
