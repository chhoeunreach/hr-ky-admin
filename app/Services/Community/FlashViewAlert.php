<?php

namespace App\Services\Community;

use App\Helpers\SMPush\SMPushNotification;
use App\Models\FlashView;
use App\Models\User;
use Illuminate\Support\Facades\Log;

class FlashViewAlert
{
    public function send(FlashView $flashView): array
    {
        $roleIds = array_values(array_filter(array_map('intval', (array) $flashView->role_ids)));
        $branchIds = array_values(array_filter(array_map('intval', (array) $flashView->branch_ids)));
        $departmentIds = array_values(array_filter(array_map('intval', (array) $flashView->department_ids)));

        $audience = User::withoutGlobalScopes()
            ->when($flashView->birthday_company_id !== null,
                fn ($query) => $query->where('company_id', $flashView->birthday_company_id))
            ->whereNull('deleted_at')
            ->where('status', 'verified')
            ->where('is_active', 1)
            ->when($roleIds, fn ($query) => $query->whereIn('role_id', $roleIds))
            ->when($branchIds, fn ($query) => $query->whereIn('branch_id', $branchIds))
            ->when($departmentIds, fn ($query) => $query->whereIn('department_id', $departmentIds));

        // SPAuthGateMW grants full API access to these privileged roles even
        // when their permissions are not individually assigned in the pivot.
        // Keep alert eligibility consistent with that API authorization rule.
        $hasFlashViewAccess = fn ($role) => $role
            ->whereIn('slug', ['admin', 'super-admin', 'supper-admin'])
            ->orWhere(fn ($role) => $role
                ->whereHas('permission', fn ($permission) => $permission->where('permission_key', 'mobile.menu.flash-view'))
                ->whereHas('permission', fn ($permission) => $permission->where('permission_key', 'flash_view.view')));
        $hasToken = fn ($query) => $query->whereNotNull('fcm_token')
            ->whereRaw("TRIM(COALESCE(fcm_token, '')) <> ''");
        $accessibleAudience = (clone $audience)->whereHas('role', $hasFlashViewAccess);
        $withToken = (clone $audience)->where($hasToken);
        $eligibleUsers = (clone $accessibleAudience)->where($hasToken);

        $audienceCount = (clone $audience)->count();
        $tokenCount = (clone $withToken)->count();
        $accessCount = (clone $accessibleAudience)->count();
        $users = $eligibleUsers->get(['id', 'fcm_token']);

        $recipients = $users->pluck('fcm_token', 'id')->filter()->toArray();
        if (!$recipients) return [
            'eligible' => 0, 'sent' => 0, 'failed' => 0, 'error' => null,
            'audience_count' => $audienceCount, 'token_count' => $tokenCount, 'access_count' => $accessCount,
        ];

        $delivery = SMPushNotification::smSend(
            title: $flashView->title,
            message: (string) ($flashView->body ?: 'You have a new Flash View announcement.'),
            data: [
                'type' => 'flash_view',
                'flash_view_id' => (string) $flashView->id,
                'revision' => (string) $flashView->revision,
            ],
            recipients: $recipients,
            highPriority: true,
        );

        $delivery['eligible'] = count($recipients);
        $delivery['audience_count'] = $audienceCount;
        $delivery['token_count'] = $tokenCount;
        $delivery['access_count'] = $accessCount;
        if ($delivery['sent'] === 0) return $delivery;

        $flashView->forceFill([
            'last_alert_sent_at' => now(),
            'last_alert_recipient_count' => $delivery['sent'],
        ])->save();
        Log::info('Flash View alert sent', [
            'flash_view_id' => $flashView->id,
            'eligible_count' => $delivery['eligible'],
            'accepted_count' => $delivery['sent'],
            'failed_count' => $delivery['failed'],
            'actor_id' => auth()->id(),
        ]);
        return $delivery;
    }
}
