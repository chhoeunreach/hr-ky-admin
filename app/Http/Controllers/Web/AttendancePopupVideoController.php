<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AttendancePopupVideo;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Role;
use App\Services\Community\CommunityMedia;
use App\Services\Community\UploadedMediaUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AttendancePopupVideoController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('attendance_setting');

        $triggerType = array_key_exists((string) $request->query('trigger_type'), AttendancePopupVideo::TRIGGER_TYPES)
            ? (string) $request->query('trigger_type')
            : '';
        $search = mb_substr(trim((string) $request->query('q', '')), 0, 100);

        $baseQuery = AttendancePopupVideo::query()
            ->when(!auth('admin')->check(), fn ($q) => $q->where(fn ($sub) => $sub
                ->whereNull('company_id')
                ->orWhere('company_id', auth()->user()?->company_id)));

        $counts = [
            'all' => (clone $baseQuery)->count(),
            'active' => (clone $baseQuery)->active()->count(),
        ];
        foreach (array_keys(AttendancePopupVideo::TRIGGER_TYPES) as $type) {
            $counts[$type] = (clone $baseQuery)->where('trigger_type', $type)->count();
        }

        $items = (clone $baseQuery)
            ->withCount('logs')
            ->when($triggerType !== '', fn ($q) => $q->where('trigger_type', $triggerType))
            ->when($search !== '', fn ($q) => $q->where(fn ($sub) => $sub
                ->where('title', 'like', '%' . $search . '%')
                ->orWhere('message', 'like', '%' . $search . '%')))
            ->orderByDesc('priority')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $branchIds = $items->getCollection()->flatMap(fn ($item) => (array) $item->branch_ids)->unique()->values();
        $departmentIds = $items->getCollection()->flatMap(fn ($item) => (array) $item->department_ids)->unique()->values();
        $roleIds = $items->getCollection()->flatMap(fn ($item) => (array) $item->role_ids)->unique()->values();

        return view('admin.attendance.popup-videos.index', [
            'items' => $items,
            'counts' => $counts,
            'triggerType' => $triggerType,
            'search' => $search,
            'triggerTypes' => AttendancePopupVideo::TRIGGER_TYPES,
            'scanTriggerTypes' => AttendancePopupVideo::SCAN_TRIGGER_TYPES,
            'issueTriggerTypes' => AttendancePopupVideo::ISSUE_TRIGGER_TYPES,
            'frequencies' => AttendancePopupVideo::FREQUENCIES,
            'branchNames' => Branch::withoutGlobalScopes()->whereIn('id', $branchIds)->pluck('name', 'id')->all(),
            'departmentNames' => Department::withoutGlobalScopes()->whereIn('id', $departmentIds)->pluck('dept_name', 'id')->all(),
            'roleNames' => Role::whereIn('id', $roleIds)->pluck('name', 'id')->all(),
            'mediaUrlResolver' => app(UploadedMediaUrl::class),
        ]);
    }

    public function create()
    {
        $this->authorize('attendance_setting');
        return $this->renderForm(new AttendancePopupVideo([
            'trigger_type' => AttendancePopupVideo::TRIGGER_LATE_CHECK_IN,
            'min_minutes' => 5,
            'max_minutes' => 30,
            'delay_seconds' => 0,
            'media_type' => 'video',
            'display_frequency' => 'always',
            'skip_after_seconds' => 0,
            'auto_close' => true,
            'priority' => 0,
            'is_active' => true,
        ]));
    }

    public function edit(AttendancePopupVideo $popupVideo)
    {
        $this->authorize('attendance_setting');
        $this->authorizeCompany($popupVideo);
        return $this->renderForm($popupVideo);
    }

    public function store(Request $request, CommunityMedia $media)
    {
        $this->authorize('attendance_setting');
        return $this->save($request, $media, null);
    }

    public function update(Request $request, CommunityMedia $media, AttendancePopupVideo $popupVideo)
    {
        $this->authorize('attendance_setting');
        $this->authorizeCompany($popupVideo);
        return $this->save($request, $media, $popupVideo);
    }

    public function toggle(AttendancePopupVideo $popupVideo)
    {
        $this->authorize('attendance_setting');
        $this->authorizeCompany($popupVideo);

        $popupVideo->update([
            'is_active' => !$popupVideo->is_active,
            'updated_by' => auth()->id(),
        ]);

        return back()->with('success', $popupVideo->is_active
            ? 'បានបើកដំណើរការ Popup Video ដោយជោគជ័យ។'
            : 'បានផ្អាក Popup Video ដោយជោគជ័យ។');
    }

    public function destroy(AttendancePopupVideo $popupVideo)
    {
        $this->authorize('attendance_setting');
        $this->authorizeCompany($popupVideo);

        $popupVideo->delete();

        return redirect()
            ->route('admin.attendance.popup-videos.index')
            ->with('success', 'បានលុប Popup Video ដោយជោគជ័យ។');
    }

    private function renderForm(AttendancePopupVideo $item)
    {
        return view('admin.attendance.popup-videos.form', [
            'item' => $item,
            'triggerTypes' => AttendancePopupVideo::TRIGGER_TYPES,
            'scanTriggerTypes' => AttendancePopupVideo::SCAN_TRIGGER_TYPES,
            'issueTriggerTypes' => AttendancePopupVideo::ISSUE_TRIGGER_TYPES,
            'frequencies' => AttendancePopupVideo::FREQUENCIES,
            'branches' => Branch::withoutGlobalScopes()->orderBy('name')->get(['id', 'name']),
            'departments' => Department::withoutGlobalScopes()->orderBy('dept_name')->get(['id', 'dept_name']),
            'roles' => Role::orderBy('name')->get(['id', 'name']),
            'resolvedMediaUrl' => $item->media_url
                ? app(UploadedMediaUrl::class)->resolve($item->media_url)
                : null,
        ]);
    }

    private function save(Request $request, CommunityMedia $media, ?AttendancePopupVideo $existing)
    {
        $request->mergeIfMissing([
            'branch_ids' => [],
            'department_ids' => [],
            'role_ids' => [],
        ]);

        $isIssueTrigger = array_key_exists(
            (string) $request->input('trigger_type'),
            AttendancePopupVideo::ISSUE_TRIGGER_TYPES
        );

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'message' => ['nullable', 'string', 'max:2000'],
            'trigger_type' => ['required', Rule::in(array_keys(AttendancePopupVideo::TRIGGER_TYPES))],
            'min_minutes' => [$isIssueTrigger ? 'nullable' : 'required', 'integer', 'min:0', 'max:1440'],
            'max_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'delay_value' => [$isIssueTrigger ? 'nullable' : 'required', 'integer', 'min:0', 'max:3600'],
            'delay_unit' => [$isIssueTrigger ? 'nullable' : 'required', Rule::in(['seconds', 'minutes'])],
            'media_type' => ['required', Rule::in(AttendancePopupVideo::MEDIA_TYPES)],
            'display_frequency' => ['required', Rule::in(array_keys(AttendancePopupVideo::FREQUENCIES))],
            'skip_after_seconds' => ['required', 'integer', 'min:0', 'max:120'],
            'priority' => ['required', 'integer', 'between:-1000,1000'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', Rule::when($request->filled('starts_at'), 'after:starts_at')],
            'branch_ids' => ['nullable', 'array'],
            'branch_ids.*' => ['integer', 'exists:branches,id'],
            'department_ids' => ['nullable', 'array'],
            'department_ids.*' => ['integer', 'exists:departments,id'],
            'role_ids' => ['nullable', 'array'],
            'role_ids.*' => ['integer', 'exists:roles,id'],
        ]);

        $minMinutes = $isIssueTrigger ? 0 : (int) ($validated['min_minutes'] ?? 0);
        $maxMinutes = $isIssueTrigger
            ? null
            : ($request->filled('max_minutes') ? (int) $validated['max_minutes'] : null);
        if ($maxMinutes !== null && $maxMinutes < $minMinutes) {
            throw ValidationException::withMessages([
                'max_minutes' => 'នាទីអតិបរមា (Max) ត្រូវតែធំជាង ឬស្មើនាទីអប្បបរមា (Min)។',
            ]);
        }

        // Reuse CommunityMedia so both uploaded MP4/MOV/WebM files and HTTPS/YouTube/Facebook URLs are supported.
        $request->merge(['body' => (string) ($validated['message'] ?? '')]);
        $mediaContent = Arr::only($media->content($request), [
            'media_type',
            'media_url',
            'thumbnail_url',
            'duration_seconds',
            'aspect_ratio',
        ]);

        $delayValue = $isIssueTrigger ? 0 : (int) ($validated['delay_value'] ?? 0);
        $delaySeconds = ($validated['delay_unit'] ?? 'seconds') === 'minutes' ? $delayValue * 60 : $delayValue;

        $payload = [
            'company_id' => $existing?->company_id ?? (auth('admin')->check() ? null : auth()->user()?->company_id),
            'title' => trim($validated['title']),
            'message' => trim((string) ($validated['message'] ?? '')) ?: null,
            'trigger_type' => $validated['trigger_type'],
            'min_minutes' => $minMinutes,
            'max_minutes' => $maxMinutes,
            'delay_seconds' => $delaySeconds,
            'display_frequency' => $validated['display_frequency'],
            'skip_after_seconds' => (int) $validated['skip_after_seconds'],
            'auto_close' => $request->boolean('auto_close'),
            'priority' => (int) $validated['priority'],
            'starts_at' => $request->filled('starts_at') ? $validated['starts_at'] : null,
            'ends_at' => $request->filled('ends_at') ? $validated['ends_at'] : null,
            'branch_ids' => array_values(array_map('intval', $validated['branch_ids'] ?? [])) ?: null,
            'department_ids' => array_values(array_map('intval', $validated['department_ids'] ?? [])) ?: null,
            'role_ids' => array_values(array_map('intval', $validated['role_ids'] ?? [])) ?: null,
            'is_active' => $request->boolean('is_active'),
            'updated_by' => auth()->id(),
        ] + $mediaContent;

        if ($existing) {
            if (empty($payload['thumbnail_url']) && $existing->media_url === $payload['media_url']) {
                $payload['thumbnail_url'] = $existing->thumbnail_url;
            }
            $existing->update($payload);
            $saved = $existing;
            $flash = 'បានកែប្រែការកំណត់ Popup Video ដោយជោគជ័យ។';
        } else {
            $payload['created_by'] = auth()->id();
            $saved = AttendancePopupVideo::create($payload);
            $flash = 'បានបង្កើត Popup Video ថ្មីដោយជោគជ័យ។';
        }

        return redirect()
            ->route('admin.attendance.popup-videos.index')
            ->with('success', $flash . ' (ID #' . $saved->id . ')');
    }

    private function authorizeCompany(AttendancePopupVideo $popupVideo): void
    {
        if (auth('admin')->check() || $popupVideo->company_id === null) {
            return;
        }

        if ((int) $popupVideo->company_id !== (int) (auth()->user()?->company_id ?? 0)) {
            abort(403);
        }
    }
}
