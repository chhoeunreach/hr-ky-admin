<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\EmployeePresenceEvent;
use App\Models\EmployeePresenceState;
use App\Models\EmployeeSessionEvent;
use App\Models\User;
use App\Services\Attendance\PresenceService;
use App\Services\Auth\EmployeeSessionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

/**
 * Admin › Employee Status: who is inside / outside the work zone, offline,
 * or using more than one phone, for everyone checked in right now.
 */
class EmployeePresenceController extends Controller
{
    public const PERMISSION = EmployeeSessionController::PERMISSION;

    public const STATUS_INSIDE = 'inside';
    public const STATUS_OUTSIDE = 'outside';
    public const STATUS_EXEMPT = 'exempt';
    public const STATUS_OFFLINE = 'offline';
    public const STATUS_NOT_REPORTING = 'not_reporting';

    public function __construct(
        private readonly PresenceService $presence,
        private readonly EmployeeSessionService $sessions,
    ) {
    }

    public function index(): View
    {
        $this->authorize(self::PERMISSION);

        $now = now();
        $settings = $this->presence->settings();
        $rows = collect();

        if (Schema::hasTable('attendances')) {
            $userIds = DB::table('attendances')
                ->whereNotNull('check_in_at')
                ->whereNull('check_out_at')
                ->whereDate('attendance_date', '>=', $now->copy()->subDay()->toDateString())
                ->pluck('user_id')
                ->unique();

            $users = User::query()
                ->with(['branch:id,name'])
                ->whereIn('id', $userIds)
                ->orderBy('name')
                ->get(['id', 'name', 'employee_code', 'branch_id', 'workspace_type']);

            $states = Schema::hasTable('employee_presence_states')
                ? EmployeePresenceState::query()->whereIn('user_id', $users->pluck('id'))->get()->keyBy('user_id')
                : collect();
            $switchedToday = Schema::hasTable('employee_session_events')
                ? EmployeeSessionEvent::query()
                    ->whereIn('user_id', $users->pluck('id'))
                    ->where('occurred_at', '>=', $now->copy()->startOfDay())
                    ->pluck('user_id')
                    ->flip()
                : collect();

            foreach ($users as $user) {
                $attendance = $this->presence->openAttendance($user, $now);
                if (! $attendance) {
                    continue;
                }
                $state = $states->get($user->id);
                $rows->push((object) [
                    'user' => $user,
                    'state' => $state,
                    'status' => $this->statusFor($state, $attendance, $settings, $now),
                    'phone_count' => $this->sessions->activeSessions($user)->count(),
                    'switched_today' => $switchedToday->has($user->id),
                ]);
            }
        }

        $summary = $rows->countBy('status');
        $events = Schema::hasTable('employee_presence_events')
            ? EmployeePresenceEvent::query()
                ->with(['user:id,name,employee_code'])
                ->where('occurred_at', '>=', $now->copy()->startOfDay())
                ->latest('occurred_at')
                ->limit(100)
                ->get()
            : collect();

        return view('admin.employeePresence.index', compact('rows', 'summary', 'events', 'settings'));
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $this->authorize(self::PERMISSION);
        $validated = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'grace_minutes' => ['required', 'integer', 'min:1', 'max:240'],
            'signal_lost_minutes' => ['required', 'integer', 'min:5', 'max:240'],
        ]);

        AppSetting::query()->updateOrCreate(
            ['slug' => PresenceService::SETTING_SLUG],
            [
                'name' => 'work hours presence tracking',
                'status' => $request->boolean('enabled') ? 1 : 0,
                'value' => json_encode([
                    'grace_minutes' => (int) $validated['grace_minutes'],
                    'signal_lost_minutes' => (int) $validated['signal_lost_minutes'],
                ]),
            ]
        );

        return back()->with('success', __('employee_presence.settings_saved'));
    }

    private function statusFor(?EmployeePresenceState $state, object $attendance, array $settings, $now): string
    {
        if (! $state || $state->last_ping_at === null || (int) $state->attendance_id !== (int) $attendance->id) {
            return self::STATUS_NOT_REPORTING;
        }
        if ($state->signal_lost_alerted_at !== null
            || $state->last_ping_at->lte($now->copy()->subMinutes($settings['signal_lost_minutes']))) {
            return self::STATUS_OFFLINE;
        }
        if ($state->status === EmployeePresenceState::STATUS_OUTSIDE) {
            return $state->exempt_reason !== null ? self::STATUS_EXEMPT : self::STATUS_OUTSIDE;
        }

        return self::STATUS_INSIDE;
    }
}
