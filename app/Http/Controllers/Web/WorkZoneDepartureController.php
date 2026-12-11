<?php

namespace App\Http\Controllers\Web;

use App\Helpers\AppHelper;
use App\Http\Controllers\Controller;
use App\Models\EmployeePresenceEvent;
use App\Models\Branch;
use App\Models\Department;
use App\Models\TelegramGroup;
use App\Traits\CustomAuthorizesRequests;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WorkZoneDepartureController extends Controller
{
    use CustomAuthorizesRequests;

    public function index(Request $request): View
    {
        $this->authorize('attendance_setting');

        $outcomes = EmployeePresenceEvent::REVIEW_OUTCOMES;
        $statuses = [EmployeePresenceEvent::REVIEW_PENDING, ...$outcomes, 'all'];
        $filters = $request->validate([
            'status' => ['nullable', Rule::in($statuses)],
            'search' => ['nullable', 'string', 'max:120'],
            'employee' => ['nullable', 'string', 'max:120'],
            'branch_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('from'), 'after_or_equal:from')],
            'per_page' => ['nullable', Rule::in([25, 50, 100, 200, 500, 'all'])],
        ]);
        $filters['status'] ??= EmployeePresenceEvent::REVIEW_PENDING;
        $filters['search'] = $filters['search'] ?? $filters['employee'] ?? '';
        $filters['per_page'] = $filters['per_page'] ?? 25;

        $branches = AppHelper::branchIdsForFilter();
        $branchOptions = Branch::query()
            ->when($branches !== null, fn ($query) => $query->whereIn('id', $branches))
            ->orderBy('name')->get(['id', 'name']);
        $departmentOptions = Department::query()
            ->when($branches !== null, fn ($query) => $query->whereIn('branch_id', $branches))
            ->when($filters['branch_id'] ?? null, fn ($query, $branchId) => $query->where('branch_id', $branchId))
            ->with('branch:id,name')->orderBy('dept_name')->get(['id', 'dept_name', 'branch_id']);

        $events = $this->departures()
            ->with(['user' => fn ($query) => $query->withTrashed(), 'user.branch:id,name'])
            ->when($filters['status'] !== 'all', fn ($query) => $query->where('review_status', $filters['status']))
            ->when($filters['from'] ?? null, fn ($query, $date) => $query->whereDate('occurred_at', '>=', $date))
            ->when($filters['to'] ?? null, fn ($query, $date) => $query->whereDate('occurred_at', '<=', $date))
            ->when($filters['branch_id'] ?? null, fn ($query, $branchId) => $query->whereHas('user', fn ($user) => $user->withTrashed()->where('branch_id', $branchId)))
            ->when($filters['department_id'] ?? null, fn ($query, $departmentId) => $query->whereHas('user', fn ($user) => $user->withTrashed()->where('department_id', $departmentId)))
            ->when($filters['search'] !== '', function ($query) use ($filters) {
                $search = '%' . $filters['search'] . '%';
                $query->whereHas('user', fn ($user) => $user->withTrashed()->where(
                    fn ($match) => $match->where('name', 'like', $search)->orWhere('employee_code', 'like', $search)
                ));
            })
            ->latest('occurred_at')->latest('id')
            ->paginate($filters['per_page'] === 'all' ? 10000 : (int) $filters['per_page'])
            ->withQueryString();

        return view('admin.employeePresence.departures', compact('events', 'filters', 'statuses', 'outcomes', 'branchOptions', 'departmentOptions'));
    }

    public function update(Request $request, int $event): RedirectResponse
    {
        $this->authorize('attendance_setting');

        $departure = $this->departures()->findOrFail($event);
        $data = $request->validate([
            'review_status' => ['required', Rule::in(EmployeePresenceEvent::REVIEW_OUTCOMES)],
            'review_note' => ['nullable', 'string', 'max:1000'],
        ]);
        $reviewer = $request->user('admin') ?? $request->user();

        $departure->forceFill([
            'review_status' => $data['review_status'],
            'review_note' => $data['review_note'] ?? null,
            'reviewer_name' => $reviewer->name,
            'reviewed_at' => now(),
        ])->save();

        return back()->with('success', __('employee_presence.review_saved'));
    }

    private function departures(): Builder
    {
        $query = EmployeePresenceEvent::where('event_type', TelegramGroup::EVENT_PRESENCE_OUTSIDE_ZONE);
        $branches = AppHelper::branchIdsForFilter();

        if ($branches !== null) {
            $query->whereHas('user', fn ($user) => $user->withTrashed()->whereIn('branch_id', $branches));
        }

        return $query;
    }
}
