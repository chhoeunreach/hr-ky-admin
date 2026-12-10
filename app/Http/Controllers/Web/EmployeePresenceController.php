<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\EmployeePresenceEvent;
use App\Models\EmployeePresenceLocation;
use App\Models\EmployeePresenceState;
use App\Models\TelegramGroup;
use App\Models\TelegramNotificationRule;
use App\Models\User;
use App\Services\Attendance\PresenceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class EmployeePresenceController extends Controller
{
    public function __construct(private readonly PresenceService $presence) {}

    public function index(): View
    {
        $this->authorize('attendance_setting');
        $now=now(); $settings=$this->presence->settings();
        $ids=DB::table('attendances')->whereNotNull('check_in_at')->whereNull('check_out_at')
            ->whereDate('attendance_date','>=',$now->copy()->subDay()->toDateString())->pluck('user_id')->unique();
        $users=User::with(['branch:id,name'])->whereIn('id',$ids)->orderBy('name')->get(['id','name','employee_code','branch_id']);
        $states=EmployeePresenceState::whereIn('user_id',$users->pluck('id'))->get()->keyBy('user_id');
        $freshSince = $now->copy()->subMinutes($settings['signal_lost_minutes']);
        $rows = $users->map(function ($user) use ($states, $now, $settings, $freshSince) {
            $attendance = $this->presence->openAttendance($user, $now);
            if (!$attendance) return null;

            $state = $states->get($user->id);
            if (!$settings['enabled'] || (int) $state?->attendance_id !== (int) $attendance->id) {
                $state = null;
            }
            $status = match (true) {
                !$state?->last_ping_at => 'not_reporting',
                $state->last_ping_at->lte($freshSince) => 'signal_lost',
                default => $state->zoneStatus(),
            };

            return (object) ['user' => $user, 'state' => $state, 'status' => $status];
        })->filter()->values();
        $events=EmployeePresenceEvent::with('user:id,name,employee_code')->whereDate('occurred_at',$now->toDateString())->latest('occurred_at')->limit(100)->get();
        $telegramReady=TelegramNotificationRule::where('is_active',true)->get()->contains(function($rule) {
            if (!$rule->matchesEvent(TelegramGroup::EVENT_PRESENCE_OUTSIDE_ZONE) || !$rule->send_location) return false;
            return $rule->channels()->contains(fn($channel) => $channel->is_active);
        });
        return view('admin.employeePresence.index',compact('rows','events','settings','telegramReady'));
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $this->authorize('attendance_setting');
        $data=$request->validate([
            'enabled'=>['nullable','boolean'],
            'grace_minutes'=>['required','integer','min:0','max:240'],
            'signal_lost_minutes'=>['required','integer','min:5','max:240'],
            'ping_interval_seconds'=>['required','integer','min:15','max:600'],
            'heartbeat_seconds'=>['required','integer','min:30','max:1800'],
            'min_distance_meters'=>['required','integer','min:5','max:500'],
            'history_retention_days'=>['required','integer','min:1','max:365'],
            'respect_approved_leave'=>['nullable','boolean'],
            'respect_days_off'=>['nullable','boolean'],
            'working_hours_only'=>['nullable','boolean'],
        ]);
        AppSetting::updateOrCreate(['slug'=>PresenceService::SETTING_SLUG],[
            'name'=>'Work-hours presence tracking','status'=>$request->boolean('enabled')?1:0,
            'value'=>json_encode([
                'grace_minutes'=>(int)$data['grace_minutes'],'signal_lost_minutes'=>(int)$data['signal_lost_minutes'],
                'ping_interval_seconds'=>(int)$data['ping_interval_seconds'],'heartbeat_seconds'=>(int)$data['heartbeat_seconds'],
                'min_distance_meters'=>(int)$data['min_distance_meters'],
                'history_retention_days'=>(int)$data['history_retention_days'],
                'respect_approved_leave'=>$request->boolean('respect_approved_leave'),
                'respect_days_off'=>$request->boolean('respect_days_off'),
                'working_hours_only'=>$request->boolean('working_hours_only'),
            ]),
        ]);
        return back()->with('success','បានរក្សាទុកការកំណត់តាមដានវត្តមាន។');
    }

    public function history(Request $request): View
    {
        $this->authorize('attendance_setting');
        $filters = $request->validate([
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $from = $filters['from'] ?? now()->toDateString();
        $to = $filters['to'] ?? $from;
        $users = User::whereIn('id', EmployeePresenceLocation::query()->select('user_id')->distinct())
            ->orderBy('name')->get(['id', 'name', 'employee_code']);
        $selectedUser = isset($filters['user_id']) ? User::find($filters['user_id']) : null;
        $points = collect();
        if ($selectedUser) {
            $points = EmployeePresenceLocation::query()
                ->where('user_id', $selectedUser->id)
                ->whereBetween('recorded_at', [\Carbon\Carbon::parse($from)->startOfDay(), \Carbon\Carbon::parse($to)->endOfDay()])
                ->orderBy('recorded_at')->limit(5000)->get([
                    'recorded_at', 'latitude', 'longitude', 'accuracy_m', 'distance_m', 'status',
                ]);
        }

        return view('admin.employeePresence.history', compact('users', 'selectedUser', 'points', 'from', 'to'));
    }
}
