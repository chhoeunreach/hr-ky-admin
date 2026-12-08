<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\EmployeeSessionEvent;
use App\Models\User;
use App\Services\Auth\EmployeeSessionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

/**
 * Admin › Phone Sessions: employees signed in on more than one phone, recent
 * phone switches, and the only place where mobile sessions are cleared.
 */
class EmployeeSessionController extends Controller
{
    public const PERMISSION = 'manage_employee_sessions';

    public function __construct(private readonly EmployeeSessionService $sessions)
    {
    }

    public function index(): View
    {
        $this->authorize(self::PERMISSION);

        $multiDeviceUserIds = Schema::hasTable('oauth_access_tokens')
            ? DB::table('oauth_access_tokens')
                ->select('user_id')
                ->where('revoked', false)
                ->whereNotNull('user_id')
                ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->groupBy('user_id')
                ->havingRaw('COUNT(*) > 1')
                ->pluck('user_id')
            : collect();

        $employees = User::query()
            ->with(['branch:id,name'])
            ->whereIn('id', $multiDeviceUserIds)
            ->orderBy('name')
            ->get(['id', 'name', 'employee_code', 'branch_id'])
            ->map(function (User $user) {
                $user->setAttribute('active_sessions', $this->sessions->activeSessions($user));

                return $user;
            });

        $recentSwitches = Schema::hasTable('employee_session_events')
            ? EmployeeSessionEvent::query()
                ->with(['user:id,name,employee_code'])
                ->whereIn('event_type', [EmployeeSessionEvent::TYPE_DEVICE_SWITCH, EmployeeSessionEvent::TYPE_BLOCKED_LOGIN])
                ->where('occurred_at', '>=', now()->subDays(7))
                ->latest('occurred_at')
                ->limit(100)
                ->get()
            : collect();

        return view('admin.employeeSession.index', compact('employees', 'recentSwitches'));
    }

    public function keepLatest(User $user): RedirectResponse
    {
        $this->authorize(self::PERMISSION);
        $count = $this->sessions->keepLatestSession($user);

        return back()->with('success', __('employee_sessions.kept_latest', [
            'name' => $user->name,
            'count' => $count,
        ]));
    }

    public function clearAll(User $user): RedirectResponse
    {
        $this->authorize(self::PERMISSION);
        $count = $this->sessions->clearAllSessions($user);

        return back()->with('success', __('employee_sessions.cleared_all', [
            'name' => $user->name,
            'count' => $count,
        ]));
    }
}
