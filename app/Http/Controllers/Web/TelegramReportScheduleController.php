<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\TelegramGroup;
use App\Models\TelegramNotificationRule;
use App\Models\TelegramReportSchedule;
use App\Services\Telegram\TelegramScheduledReportBuilder;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TelegramReportScheduleController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('list_telegram_schedule');

        $query = TelegramReportSchedule::query();

        if ($request->filled('report_type')) {
            $query->where('report_type', $request->input('report_type'));
        }

        if ($request->filled('schedule_type')) {
            $query->where('schedule_type', $request->input('schedule_type'));
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', (int) $request->input('is_active'));
        }

        if ($request->filled('keyword') || $request->filled('search')) {
            $kw = trim((string) $request->input('search', $request->input('keyword')));
            $query->where(function ($q) use ($kw) {
                $q->where('name', 'like', "%{$kw}%")
                    ->orWhere('description', 'like', "%{$kw}%")
                    ->orWhere('report_type', 'like', "%{$kw}%");
            });
        }

        $perPageInput = $request->input('per_page', 10);
        if ($perPageInput === 'all' || (string) $perPageInput === 'all') {
            $perPage = max((clone $query)->count(), 1);
            $schedules = $query->latest('id')->paginate((int) $perPage, ['*'], 'page', 1)->withQueryString();
        } else {
            $perPage = max((int) $perPageInput, 1);
            $schedules = $query->latest('id')->paginate((int) $perPage)->withQueryString();
        }

        $filterParameters = [
            'search' => $request->input('search', $request->input('keyword', '')),
            'report_type' => $request->input('report_type'),
            'schedule_type' => $request->input('schedule_type'),
            'is_active' => $request->input('is_active'),
            'per_page' => (string) $request->input('per_page', '10'),
        ];

        $channels = TelegramGroup::orderBy('name')->get();
        $channelsById = $channels->keyBy('id');
        $branches = Schema::hasTable('branches') ? Branch::orderBy('name')->get() : collect();
        $branchesById = $branches->keyBy('id');

        $reportTypes = TelegramReportSchedule::REPORT_TYPES;
        $scheduleTypes = TelegramReportSchedule::SCHEDULE_TYPES;

        $totalChannels = TelegramGroup::count();
        $totalRules = Schema::hasTable('telegram_notification_rules') ? TelegramNotificationRule::count() : 0;
        $totalSchedules = TelegramReportSchedule::count();
        $activeSchedules = TelegramReportSchedule::where('is_active', true)->count();

        return view('admin.telegramSchedule.index', compact(
            'schedules',
            'filterParameters',
            'channels',
            'channelsById',
            'branches',
            'branchesById',
            'reportTypes',
            'scheduleTypes',
            'totalChannels',
            'totalRules',
            'totalSchedules',
            'activeSchedules'
        ));
    }

    public function create(): View
    {
        $this->authorize('create_telegram_schedule');

        $channels = TelegramGroup::where('is_active', true)->orderBy('name')->get();
        $branches = Schema::hasTable('branches') ? Branch::orderBy('name')->get() : collect();
        $reportTypes = TelegramReportSchedule::REPORT_TYPES;
        $scheduleTypes = TelegramReportSchedule::SCHEDULE_TYPES;

        return view('admin.telegramSchedule.create', compact(
            'channels',
            'branches',
            'reportTypes',
            'scheduleTypes'
        ));
    }

    public function store(Request $request)
    {
        $this->authorize('create_telegram_schedule');

        $validated = $this->validateSchedule($request);
        $schedule = TelegramReportSchedule::create($validated);

        $message = __('index.telegram_schedule_created') ?: 'កាលវិភាគផ្ញើរបាយការណ៍ត្រូវបានបង្កើតដោយជោគជ័យ (Schedule created successfully).';

        if ($request->input('telegram_schedule_modal') === '1' || $request->header('X-Telegram-Schedule-Modal') === '1') {
            session()->flash('success', $message);
            return view('admin.telegramSchedule.common.modal-saved', [
                'message' => $message,
                'schedule' => $schedule,
            ]);
        }

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'status' => true,
                'message' => $message,
                'schedule' => $schedule,
            ]);
        }

        return redirect()
            ->route('admin.telegram-schedules.index')
            ->with('success', $message);
    }

    public function edit(int $id): View
    {
        $this->authorize('edit_telegram_schedule');

        $schedule = TelegramReportSchedule::findOrFail($id);
        $channels = TelegramGroup::orderBy('name')->get();
        $branches = Schema::hasTable('branches') ? Branch::orderBy('name')->get() : collect();
        $reportTypes = TelegramReportSchedule::REPORT_TYPES;
        $scheduleTypes = TelegramReportSchedule::SCHEDULE_TYPES;

        return view('admin.telegramSchedule.edit', compact(
            'schedule',
            'channels',
            'branches',
            'reportTypes',
            'scheduleTypes'
        ));
    }

    public function update(Request $request, int $id)
    {
        $this->authorize('edit_telegram_schedule');

        $schedule = TelegramReportSchedule::findOrFail($id);
        $validated = $this->validateSchedule($request);
        $schedule->update($validated);

        $message = __('index.telegram_schedule_updated') ?: 'កាលវិភាគផ្ញើរបាយការណ៍ត្រូវបានកែប្រែដោយជោគជ័យ (Schedule updated successfully).';

        if ($request->input('telegram_schedule_modal') === '1' || $request->header('X-Telegram-Schedule-Modal') === '1') {
            session()->flash('success', $message);
            return view('admin.telegramSchedule.common.modal-saved', [
                'message' => $message,
                'schedule' => $schedule,
            ]);
        }

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'status' => true,
                'message' => $message,
                'schedule' => $schedule,
            ]);
        }

        return redirect()
            ->route('admin.telegram-schedules.index')
            ->with('success', $message);
    }

    public function delete(int $id)
    {
        $this->authorize('delete_telegram_schedule');

        try {
            $schedule = TelegramReportSchedule::find($id);
            if (! $schedule) {
                throw new Exception(__('index.telegram_schedule_not_found') ?: 'Scheduled report not found.', 404);
            }
            $schedule->delete();

            $message = __('index.telegram_schedule_deleted') ?: 'កាលវិភាគផ្ញើរបាយការណ៍ត្រូវបានលុបចេញ (Schedule deleted successfully).';

            if (request()->ajax() || request()->wantsJson()) {
                return response()->json([
                    'status' => true,
                    'message' => $message,
                ]);
            }

            return redirect()
                ->back()
                ->with('success', $message);
        } catch (Exception $e) {
            if (request()->ajax() || request()->wantsJson()) {
                return response()->json([
                    'status' => false,
                    'message' => $e->getMessage(),
                ], 400);
            }

            return redirect()->back()->with('danger', $e->getMessage());
        }
    }

    public function toggleStatus(int $id)
    {
        $this->authorize('edit_telegram_schedule');

        try {
            $schedule = TelegramReportSchedule::findOrFail($id);
            $schedule->update([
                'is_active' => ! $schedule->is_active,
            ]);

            $statusText = $schedule->is_active ? 'បើកដំណើរការ (Activated)' : 'បិទដំណើរការ (Deactivated)';
            $message = "ស្ថានភាពកាលវិភាគត្រូវបានផ្លាស់ប្តូរទៅជា {$statusText}។";

            if (request()->ajax() || request()->wantsJson()) {
                return response()->json([
                    'status' => true,
                    'message' => $message,
                    'is_active' => $schedule->is_active,
                ]);
            }

            return redirect()
                ->back()
                ->with('success', $message);
        } catch (Exception $e) {
            if (request()->ajax() || request()->wantsJson()) {
                return response()->json([
                    'status' => false,
                    'message' => $e->getMessage(),
                ], 400);
            }

            return redirect()->back()->with('danger', $e->getMessage());
        }
    }

    public function sendNow(int $id, TelegramScheduledReportBuilder $builder)
    {
        $this->authorize('send_telegram_schedule');

        try {
            $schedule = TelegramReportSchedule::findOrFail($id);
            $channels = $schedule->channels()->where('is_active', true);

            if ($channels->isEmpty()) {
                throw new Exception(__('index.no_active_channel_assigned') ?: 'កាលវិភាគនេះមិនមាន Channel/Group ដែលកំពុងបើកដំណើរការភ្ជាប់នៅឡើយទេ។');
            }

            $result = $builder->sendSchedule($schedule);
            $sentCount = (int) ($result['sent'] ?? 0);
            $failedCount = (int) ($result['failed'] ?? 0);
            $errors = (array) ($result['errors'] ?? []);

            $ok = $sentCount > 0 && $failedCount === 0;
            $errorText = ! empty($errors)
                ? implode(' | ', array_map(fn ($err) => is_array($err) ? ($err['error'] ?? json_encode($err)) : (string) $err, $errors))
                : null;

            $schedule->update([
                'last_sent_at' => now(),
                'last_status' => $ok ? TelegramReportSchedule::STATUS_SUCCESS : TelegramReportSchedule::STATUS_FAILED,
                'last_error' => $errorText !== null ? Str::limit($errorText, 2000) : null,
            ]);

            if (! $ok) {
                $errMsg = $errorText
                    ? 'ការផ្ញើរបាយការណ៍មានបញ្ហា៖ ' . $errorText
                    : (__('index.telegram_test_failed') ?: 'Failed to send scheduled report.');

                if (request()->ajax() || request()->wantsJson()) {
                    return response()->json(['status' => false, 'message' => $errMsg], 422);
                }

                return redirect()->back()->with('danger', $errMsg);
            }

            $successMsg = "របាយការណ៍ត្រូវបានផ្ញើភ្លាមៗដោយជោគជ័យទៅកាន់ {$sentCount} Chat(s)!";

            if (request()->ajax() || request()->wantsJson()) {
                return response()->json(['status' => true, 'message' => $successMsg]);
            }

            return redirect()->back()->with('success', $successMsg);
        } catch (\Throwable $e) {
            if (isset($schedule)) {
                $schedule->update([
                    'last_sent_at' => now(),
                    'last_status' => TelegramReportSchedule::STATUS_FAILED,
                    'last_error' => Str::limit($e->getMessage(), 2000),
                ]);
            }

            if (request()->ajax() || request()->wantsJson()) {
                return response()->json(['status' => false, 'message' => $e->getMessage()], 422);
            }

            return redirect()->back()->with('danger', $e->getMessage());
        }
    }

    /**
     * Validate and normalize request attributes for create/update.
     *
     * @return array<string, mixed>
     */
    protected function validateSchedule(Request $request): array
    {
        $scheduleType = (string) $request->input('schedule_type', TelegramReportSchedule::SCHEDULE_DAILY);
        $isLastDay = $request->boolean('is_last_day_of_month', false);

        $rules = [
            'name' => ['required', 'string', 'max:191'],
            'report_type' => ['required', 'string', Rule::in(array_keys(TelegramReportSchedule::REPORT_TYPES))],
            'branch_scope' => ['required', Rule::in([TelegramReportSchedule::BRANCH_SCOPE_ALL, TelegramReportSchedule::BRANCH_SCOPE_SPECIFIC])],
            'branch_ids' => ['nullable', 'array'],
            'branch_ids.*' => ['integer'],
            'channel_ids' => ['required', 'array', 'min:1'],
            'channel_ids.*' => ['integer'],
            'schedule_type' => ['required', 'string', Rule::in(array_keys(TelegramReportSchedule::SCHEDULE_TYPES))],
            'interval_hours' => [
                $scheduleType === TelegramReportSchedule::SCHEDULE_HOURLY ? 'required' : 'nullable',
                'integer',
                'min:1',
                'max:24',
            ],
            'send_time' => ['nullable', 'regex:/^\d{1,2}:\d{2}$/'],
            'days_of_week' => [
                $scheduleType === TelegramReportSchedule::SCHEDULE_WEEKLY ? 'required' : 'nullable',
                'array',
            ],
            'days_of_week.*' => ['integer', 'min:1', 'max:7'],
            'day_of_month' => [
                ($scheduleType === TelegramReportSchedule::SCHEDULE_MONTHLY && ! $isLastDay) ? 'required' : 'nullable',
                'integer',
                'min:1',
                'max:31',
            ],
            'is_last_day_of_month' => ['nullable', 'boolean'],
            'is_silent' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];

        $validated = $request->validate($rules);

        $sendTime = trim((string) ($validated['send_time'] ?? ''));
        if ($sendTime === '') {
            $sendTime = $scheduleType === TelegramReportSchedule::SCHEDULE_HOURLY ? '00:00' : '09:30';
        } elseif (preg_match('/^(\d{1,2}):(\d{2})$/', $sendTime, $m)) {
            $sendTime = sprintf('%02d:%02d', min(23, (int) $m[1]), min(59, (int) $m[2]));
        }

        $branchIds = ($validated['branch_scope'] === TelegramReportSchedule::BRANCH_SCOPE_SPECIFIC && ! empty($validated['branch_ids']))
            ? array_values(array_unique(array_map('intval', array_filter($validated['branch_ids']))))
            : null;

        $channelIds = array_values(array_unique(array_map('intval', array_filter($validated['channel_ids'] ?? []))));

        $daysOfWeek = ! empty($validated['days_of_week'])
            ? array_values(array_unique(array_map('intval', array_filter($validated['days_of_week']))))
            : null;

        $dayOfMonth = null;
        if ($scheduleType === TelegramReportSchedule::SCHEDULE_MONTHLY) {
            if ($isLastDay || (int) ($validated['day_of_month'] ?? 0) === TelegramReportSchedule::DAY_OF_MONTH_LAST) {
                $isLastDay = true;
                $dayOfMonth = TelegramReportSchedule::DAY_OF_MONTH_LAST;
            } else {
                $dayOfMonth = (int) ($validated['day_of_month'] ?? 1);
            }
        } else {
            $isLastDay = false;
        }

        return [
            'name' => $validated['name'],
            'report_type' => $validated['report_type'],
            'branch_scope' => $validated['branch_scope'],
            'branch_ids' => $branchIds,
            'channel_ids' => $channelIds,
            'schedule_type' => $scheduleType,
            'interval_hours' => $scheduleType === TelegramReportSchedule::SCHEDULE_HOURLY
                ? max(1, (int) ($validated['interval_hours'] ?? 1))
                : null,
            'send_time' => $sendTime,
            'days_of_week' => in_array($scheduleType, [TelegramReportSchedule::SCHEDULE_DAILY, TelegramReportSchedule::SCHEDULE_WEEKLY], true)
                ? $daysOfWeek
                : null,
            'day_of_month' => $dayOfMonth,
            'is_last_day_of_month' => $isLastDay,
            'is_silent' => $request->boolean('is_silent', false),
            'is_active' => $request->boolean('is_active', true),
            'description' => $validated['description'] ?? null,
        ];
    }
}
