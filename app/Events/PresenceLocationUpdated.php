<?php

namespace App\Events;

use App\Models\EmployeePresenceState;
use App\Models\User;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PresenceLocationUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public User $user,
        public object $attendance,
        public EmployeePresenceState $state,
    ) {
        $this->user->loadMissing(['branch:id,name', 'department:id,dept_name']);
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel('presence.locations.' . (int) $this->user->branch_id)];
    }

    public function broadcastAs(): string
    {
        return 'PresenceLocationUpdated';
    }

    public function broadcastWith(): array
    {
        return [
            'attendance_id' => $this->attendance->id,
            'user_id' => $this->user->id,
            'employee_id' => $this->user->id,
            'name' => ucfirst($this->user->name),
            'email' => $this->user->email,
            'phone' => $this->user->phone,
            'avatar' => $this->user->avatar
                ? asset(User::AVATAR_UPLOAD_PATH . $this->user->avatar)
                : asset('assets/images/img.png'),
            'branch' => $this->user->branch?->name,
            'branch_id' => $this->user->branch_id,
            'department' => $this->user->department?->dept_name,
            'department_id' => $this->user->department_id,
            'latitude' => (float) $this->state->last_latitude,
            'longitude' => (float) $this->state->last_longitude,
            'accuracy' => $this->state->last_accuracy_m,
            'battery_level' => null,
            'device_name' => null,
            'is_online' => true,
            'work_status' => 'tracking',
            'status_label' => $this->state->status === 'outside' ? 'Outside work zone' : 'Tracking',
            'presence_status' => $this->state->zoneStatus(),
            'distance_m' => $this->state->last_distance_m,
            'allowed_radius_m' => $this->state->allowed_radius_m,
            'attendance_date' => substr((string) $this->attendance->attendance_date, 0, 10),
            'check_in_at' => $this->attendance->check_in_at,
            'check_in_datetime' => $this->attendance->attendance_date . ' ' . $this->attendance->check_in_at,
            'last_seen_at' => $this->state->last_ping_at?->toIso8601String(),
            'last_updated_at' => $this->state->last_ping_at?->toIso8601String(),
            'last_seen_human' => $this->state->last_ping_at?->diffForHumans(),
            'last_updated_human' => $this->state->last_ping_at?->diffForHumans(),
            'has_location' => true,
            'map_url' => 'https://www.google.com/maps?q=' . $this->state->last_latitude . ',' . $this->state->last_longitude,
        ];
    }
}
