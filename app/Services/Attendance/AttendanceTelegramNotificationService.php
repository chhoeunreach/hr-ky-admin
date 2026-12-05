<?php

namespace App\Services\Attendance;

use App\Helpers\AttendanceHelper;
use App\Jobs\SendAttendanceTelegramNotification;
use App\Models\Attendance;
use App\Models\TelegramGroup;
use App\Models\User;
use App\Modules\DailyRecords\GoOutTracking;
use App\Services\TelegramService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AttendanceTelegramNotificationService
{
    public function __construct(protected TelegramService $telegramService)
    {
    }

    public function notify(string $type, User $user, mixed $attendance): void
    {
        if (! in_array($type, ['check_in', 'check_out'], true) || ! $attendance?->id) {
            return;
        }

        SendAttendanceTelegramNotification::dispatch(
            $type,
            (int) $user->id,
            (int) $attendance->id,
        )->afterCommit();
    }

    public function sendNow(string $type, User $user, mixed $attendance): void
    {
        try {
            $latitude = null;
            $longitude = null;
            $checkTimeRaw = null;

            if ($type === 'check_in') {
                $checkTimeRaw = $attendance->check_in_at ?? $attendance->night_checkin ?? null;
                $latitude = $attendance->check_in_latitude ?? null;
                $longitude = $attendance->check_in_longitude ?? null;
            } elseif ($type === 'check_out') {
                $checkTimeRaw = $attendance->check_out_at ?? $attendance->night_checkout ?? null;
                $latitude = $attendance->check_out_latitude ?? null;
                $longitude = $attendance->check_out_longitude ?? null;
            }

            $name = (string) $user->name;
            $branchName = (string) optional($user->branch)->name;
            $departmentName = (string) optional($user->department)->dept_name;
            $goOutRouteId = null;
            $goOutCompletedByCheckout = false;

            try {
                $activeRoute = app(\App\Services\Attendance\AttendanceService::class)->getActiveBranchRouteForEmployee($user->id);
                if ($activeRoute && !empty($activeRoute['target_branches'])) {
                    $targetNames = array_filter(array_column($activeRoute['target_branches'], 'name'));
                    if (!empty($targetNames)) {
                        $branchName .= ' ➔ ' . implode(', ', $targetNames) . ' (ការងារចេញក្រៅ)';
                    }
                    $goOutRouteId = $activeRoute['route_id'] ?? null;
                } elseif (str_contains((string) ($attendance->note ?? ''), 'Branch Route:')) {
                    preg_match('/\[Branch Route:\s*([^\]]+)\]/', (string) $attendance->note, $matches);
                    if (!empty($matches[1])) {
                        $branchName .= ' ➔ ' . trim($matches[1]) . ' (ការងារចេញក្រៅ)';
                    }
                    // The check-out that completes a Go Out closes the route before this job runs.
                    $goOutRouteId = $this->latestGoOutRoute((int) $user->id)['route_id'] ?? null;
                } elseif ($type === 'check_out' && ($completed = $this->latestGoOutRoute((int) $user->id, true))) {
                    // Check-out at the target branch that just completed the Go Out trip.
                    $goOutRouteId = $completed['route_id'] ?? null;
                    $targets = implode(', ', array_filter((array) ($completed['target_branches'] ?? [])));
                    if ($targets !== '') {
                        $branchName .= ' ➔ ' . $targets . ' (ការងារចេញក្រៅ)';
                    }
                    $goOutCompletedByCheckout = true;
                }
            } catch (\Throwable) {
            }

            $checkTime = $checkTimeRaw ? AttendanceHelper::changeTimeFormatForAttendanceView($checkTimeRaw) : '';
            $officeStartRaw = optional($user->officeTime)->opening_time;
            $officeStartTime = $officeStartRaw ? AttendanceHelper::changeTimeFormatForAttendanceView($officeStartRaw) : '';
            $officeEndRaw = optional($user->officeTime)->closing_time;
            $officeEndTime = $officeEndRaw ? AttendanceHelper::changeTimeFormatForAttendanceView($officeEndRaw) : '';

            $toTimeOnly = static function (?string $value): ?Carbon {
                if (! $value) {
                    return null;
                }
                $parsed = Carbon::parse($value);
                return Carbon::createFromTimeString($parsed->format('H:i:s'));
            };

            $status = '';
            $timeDifference = '';

            if ($type === 'check_in' && $checkTimeRaw && $officeStartRaw) {
                $checkInAt = $toTimeOnly($checkTimeRaw);
                $officeStartAt = $toTimeOnly($officeStartRaw);

                if ($checkInAt && $officeStartAt) {
                    if ($checkInAt->gt($officeStartAt)) {
                        $minutes = $officeStartAt->diffInMinutes($checkInAt);
                        $status = 'យឺត';
                        $timeDifference = $minutes > 0 ? " {$minutes}នាទី" : '';
                    } elseif ($checkInAt->lt($officeStartAt)) {
                        $minutes = $checkInAt->diffInMinutes($officeStartAt);
                        $status = 'មុនម៉ោង';
                        $timeDifference = $minutes > 0 ? " {$minutes}នាទី" : '';
                    } else {
                        $status = 'ទាន់ម៉ោង';
                    }
                }
            }

            if ($type === 'check_out' && $checkTimeRaw && $officeEndRaw) {
                $checkOutAt = $toTimeOnly($checkTimeRaw);
                $officeEndAt = $toTimeOnly($officeEndRaw);

                if ($checkOutAt && $officeEndAt) {
                    if ($checkOutAt->gt($officeEndAt)) {
                        $minutes = $officeEndAt->diffInMinutes($checkOutAt);
                        $status = 'លើសម៉ោង';
                        $timeDifference = $minutes > 0 ? " {$minutes}នាទី" : '';
                    } elseif ($checkOutAt->lt($officeEndAt)) {
                        $minutes = $checkOutAt->diffInMinutes($officeEndAt);
                        $status = 'មុនម៉ោង';
                        $timeDifference = $minutes > 0 ? " {$minutes}នាទី" : '';
                    } else {
                        $status = 'ទាន់ម៉ោង';
                    }
                }
            }

            $locationLink = null;
            if ($latitude !== null && $longitude !== null) {
                $locationLink = 'https://www.google.com/maps?q=' . $latitude . ',' . $longitude;
            }

            $locationInfo = [
                'address' => null,
                'link' => $locationLink,
            ];

            if ($type === 'check_in') {
                $messageText = "👤 ឈ្មោះ: {$name} \n" .
                    "🟢 បានស្កែនចូលនៅម៉ោង {$checkTime} \n" .
                    "🏢 សាខា: {$branchName} \n" .
                    "🛒 ផ្នែក: {$departmentName} \n" .
                    "🕑 ម៉ោងចូលការងារ: {$officeStartTime} \n" .
                    "🕑 ស្ថានភាព: {$status}{$timeDifference} \n";
            } else {
                $messageText = "👤 ឈ្មោះ: {$name} \n" .
                    "🔴 បានស្កែនចេញនៅម៉ោង {$checkTime} \n" .
                    "🏢 សាខា: {$branchName} \n" .
                    "🛒 ផ្នែក: {$departmentName} \n" .
                    "🕑 ម៉ោងបិទការងារ: {$officeEndTime} \n" .
                    "📊 ស្ថានភាព: {$status}{$timeDifference} \n";
                if ($goOutCompletedByCheckout || str_contains((string) ($attendance->note ?? ''), 'Route Completed')) {
                    $messageText .= "🏁 បេសកកម្ម: បានបញ្ចប់សព្វគ្រប់ \n";
                }
            }
            $messageText .= "🗺️ ផែនទី: " . ($locationInfo['link'] ?? '');

            $actionKey = $type === 'check_out'
                ? TelegramGroup::EVENT_ATTENDANCE_CHECKOUT
                : TelegramGroup::EVENT_ATTENDANCE_CHECKIN;

            $latitude = $latitude !== null ? (float) $latitude : null;
            $longitude = $longitude !== null ? (float) $longitude : null;
            $selfiePath = $this->selfiePath($type, $attendance);
            $trackingUrl = $goOutRouteId ? GoOutTracking::url((string) $goOutRouteId) : null;

            if ($selfiePath !== null) {
                $sent = $this->telegramService->sendPhotoToAction(
                    $actionKey,
                    $selfiePath,
                    $messageText,
                    null,
                    $branchName,
                    $departmentName,
                    $latitude,
                    $longitude,
                    trackingUrl: $trackingUrl,
                );
            } else {
                $sent = $this->telegramService->sendToAction(
                    $actionKey,
                    $messageText,
                    null,
                    $branchName,
                    $departmentName,
                    $latitude,
                    $longitude,
                    trackingUrl: $trackingUrl,
                );
            }

            if (! $sent) {
                $error = $this->telegramService->lastError() ?: 'Telegram attendance notification failed.';

                if (str_starts_with($error, 'No active Telegram chat IDs')) {
                    Log::warning('Telegram attendance notification skipped: no matching route.', [
                        'type' => $type,
                        'branchName' => $branchName,
                        'departmentName' => $departmentName,
                    ]);

                    return;
                }

                throw new \RuntimeException($error);
            }
        } catch (\Throwable $e) {
            Log::error('Telegram attendance notification error.', [
                'type' => $type,
                'exception_type' => $e::class,
            ]);

            throw $e;
        }
    }

    /**
     * Latest Go Out trip of the employee; with $completedByCheckout only a trip that an
     * attendance check-out closed in the last 15 minutes (the job runs right after it).
     */
    private function latestGoOutRoute(int $userId, bool $completedByCheckout = false): ?array
    {
        $details = DB::table('daily_entries')
            ->where('employee_id', $userId)
            ->where('kind', 'activity')
            ->whereNull('archived_at')
            ->where('details->fields->mission_type', 'branch_route')
            ->where('updated_at', '>=', $completedByCheckout ? Carbon::now()->subMinutes(15) : Carbon::now()->subDay())
            ->orderByDesc('updated_at')->orderByDesc('id')
            ->limit(5)
            ->pluck('details');

        foreach ($details as $json) {
            $fields = json_decode((string) $json, true)['fields'] ?? [];
            if (!$completedByCheckout || (($fields['status'] ?? null) === 'completed' && !empty($fields['completed_via_attendance']))) {
                return $fields;
            }
        }

        return null;
    }

    private function selfiePath(string $type, mixed $attendance): ?string
    {
        $fileName = $type === 'check_out'
            ? ($attendance->check_out_selfie ?? null)
            : ($attendance->check_in_selfie ?? null);

        $fileName = trim((string) $fileName);

        if ($fileName === '') {
            return null;
        }

        $path = public_path(Attendance::SELFIE_UPLOAD_PATH . $fileName);

        return is_file($path) ? $path : null;
    }
}
