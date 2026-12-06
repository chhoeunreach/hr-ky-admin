<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\FlashView;
use App\Models\Branch;
use App\Models\Department;
use App\Models\DepartmentGroup;
use App\Models\Role;
use App\Models\SocialPost;
use App\Models\SocialComment;
use App\Models\SocialPostReport;
use App\Models\User;
use App\Models\Company;
use App\Services\Community\CommunityMedia;
use App\Services\Community\FlashViewAlert;
use App\Services\Community\FlashViewSlideshow;
use App\Services\Community\UploadedMediaUrl;
use Illuminate\Support\Arr;
use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CommunityController extends Controller
{
    public function flashes(Request $request)
    {
        $this->authorize('flash_view.manage');

        $now = now();
        $directory = FlashView::query()->when(!auth('admin')->check(), fn ($query) => $query
            ->where(fn ($query) => $query->whereNull('birthday_company_id')
                ->orWhere('birthday_company_id', auth()->user()?->company_id)));
        $statusCounts = [
            'all' => (clone $directory)->count(),
            'live' => (clone $directory)->active()->count(),
            'scheduled' => (clone $directory)->where('is_active', true)->where('starts_at', '>', $now)->count(),
            'draft' => (clone $directory)->where('is_active', false)->count(),
            'expired' => (clone $directory)->where('is_active', true)->whereNotNull('ends_at')->where('ends_at', '<=', $now)->count(),
        ];
        $search = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        $status = in_array($request->query('status'), ['live', 'scheduled', 'draft', 'expired'], true)
            ? $request->query('status') : 'all';

        $mediaType = in_array($request->query('media_type'), FlashView::TYPES, true) ? $request->query('media_type') : '';
        $displayPolicy = in_array($request->query('display_policy'), ['once', 'session'], true) ? $request->query('display_policy') : '';
        $perPage = in_array((string) $request->query('per_page'), ['25', '50', '100', '200', 'all'], true) ? (string) $request->query('per_page') : '25';

        $query = (clone $directory)
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('title', 'like', '%'.$search.'%')
                ->orWhere('body', 'like', '%'.$search.'%')))
            ->when($status === 'live', fn ($query) => $query->active())
            ->when($status === 'scheduled', fn ($query) => $query->where('is_active', true)->where('starts_at', '>', $now))
            ->when($status === 'draft', fn ($query) => $query->where('is_active', false))
            ->when($status === 'expired', fn ($query) => $query->where('is_active', true)->whereNotNull('ends_at')->where('ends_at', '<=', $now));

        $query->when($mediaType !== '', fn ($query) => $query->where('media_type', $mediaType))
            ->when($displayPolicy !== '', fn ($query) => $query->where('display_policy', $displayPolicy));
        $items = $query->orderByDesc('priority')->orderByDesc('id')
            ->paginate($perPage === 'all' ? max(1, (clone $query)->count()) : (int) $perPage)->withQueryString();
        $roleIds = $items->getCollection()->flatMap(fn ($item) => (array) $item->role_ids)->unique()->values();
        $branchIds = $items->getCollection()->flatMap(fn ($item) => (array) $item->branch_ids)->unique()->values();
        $departmentIds = $items->getCollection()->flatMap(fn ($item) => (array) $item->department_ids)->unique()->values();
        $departmentGroupIds = $items->getCollection()->flatMap(fn ($item) => (array) $item->department_group_ids)->unique()->values();
        $employeeIds = $items->getCollection()->flatMap(fn ($item) => (array) $item->employee_ids)->unique()->values();

        return view('admin.community.flashes', [
            'items' => $items,
            'statusCounts' => $statusCounts,
            'search' => $search,
            'status' => $status,
            'mediaType' => $mediaType,
            'displayPolicy' => $displayPolicy,
            'perPage' => $perPage,
            'roleNames' => Role::whereIn('id', $roleIds)->pluck('name', 'id')->all(),
            'branchNames' => Branch::withoutGlobalScopes()->whereIn('id', $branchIds)->pluck('name', 'id')->all(),
            'departmentNames' => Department::withoutGlobalScopes()->whereIn('id', $departmentIds)->pluck('dept_name', 'id')->all(),
            'departmentGroupNames' => $this->flashDepartmentGroups()->whereIn('department_groups.id', $departmentGroupIds)->pluck('dept_name', 'department_groups.id')->all(),
            'employeeNames' => $this->selectableFlashEmployees()->whereIn('id', $employeeIds)->pluck('name', 'id')->all(),
        ]);
    }

    public function editFlash(?FlashView $flashView = null)
    {
        $this->authorize('flash_view.manage');
        $this->authorizeBirthdayCompany($flashView);
        $slideUrls = $flashView?->media_type === 'slideshow'
            ? $flashView->slides->map(fn ($slide) => app(UploadedMediaUrl::class)->resolve($slide->media_url))->all()
            : [];
        $selectedEmployeeIds = array_slice((array) old('employee_ids', $flashView?->employee_ids ?? []), 0, 200);
        $selectedEmployeeIds = array_values(array_unique(array_map('intval', array_filter($selectedEmployeeIds, 'is_scalar'))));
        $legacyDepartmentIds = collect((array) old('department_ids', $flashView?->department_ids ?? []))
            ->filter(fn ($id) => is_scalar($id))->map(fn ($id) => (int) $id)->filter()->unique();
        $legacyDepartmentNames = Department::withoutGlobalScopes()->whereIn('departments.id', $legacyDepartmentIds)
            ->leftJoin('department_groups', 'department_groups.id', '=', 'departments.department_group_id')
            ->selectRaw('departments.id, COALESCE(department_groups.dept_name, departments.dept_name) as audience_name')
            ->pluck('audience_name', 'departments.id');
        $departmentGroups = $this->flashDepartmentGroups($flashView?->department_group_ids ?? [])
            ->leftJoin('companies', 'companies.id', '=', 'department_groups.company_id')
            ->orderBy('department_groups.dept_name')->orderBy('companies.name')
            ->get(['department_groups.id', 'department_groups.dept_name', 'companies.name as company_name']);
        $groupNameCounts = $departmentGroups->countBy(fn ($group) => mb_strtolower(trim($group->dept_name)));
        $departmentOptions = $departmentGroups->mapWithKeys(function ($group) use ($groupNameCounts) {
            $suffix = $groupNameCounts[mb_strtolower(trim($group->dept_name))] > 1 && $group->company_name
                ? ' · '.$group->company_name : '';
            return [$group->id => $group->dept_name.$suffix];
        });
        return view('admin.community.flash-form', ['item' => $flashView ?? new FlashView,
            'companies' => Company::query()
                ->when(!auth('admin')->check(), fn ($query) => $query->whereKey(auth()->user()?->company_id ?? 0))
                ->orderBy('name')->get(['id', 'name']),
            'roles' => Role::orderBy('name')->get(),
            'branches' => Branch::withoutGlobalScopes()->orderBy('name')->get(['id', 'name']),
            'departmentOptions' => $departmentOptions,
            'legacyDepartmentOptions' => $legacyDepartmentIds->mapWithKeys(fn ($id) => [$id => $legacyDepartmentNames[$id] ?? 'Department #'.$id]),
            'types' => FlashView::TYPES,
            'selectedEmployeeIds' => $selectedEmployeeIds,
            'employeeNames' => $this->selectableFlashEmployees()->whereIn('id', $selectedEmployeeIds)->pluck('name', 'id')->all(),
            'slideUrls' => $slideUrls]);
    }

    public function flashEmployees(Request $request)
    {
        $this->authorize('flash_view.manage');
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'birthday_company_id' => ['nullable', 'integer', 'min:1'],
            'role_ids' => ['nullable', 'array'], 'role_ids.*' => ['integer', 'min:1'],
            'branch_ids' => ['nullable', 'array'], 'branch_ids.*' => ['integer', 'min:1'],
            'department_ids' => ['nullable', 'array'], 'department_ids.*' => ['integer', 'min:1'],
            'department_group_ids' => ['nullable', 'array'], 'department_group_ids.*' => ['integer', 'min:1'],
        ]);
        $audience = new FlashView(Arr::only($filters, ['birthday_company_id', 'role_ids', 'branch_ids', 'department_ids', 'department_group_ids']));
        $term = trim($filters['q'] ?? '');
        $search = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
        $employees = $audience->matchingRecipients($this->selectableFlashEmployees())
            ->when($term !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereRaw("name LIKE ? ESCAPE '!'", [$search])
                ->orWhereRaw("employee_code LIKE ? ESCAPE '!'", [$search])))
            ->orderBy('name')->orderBy('id')->simplePaginate(25, ['id', 'name', 'employee_code']);

        return response()->json([
            'data' => $employees->getCollection()->map(fn ($employee) => $employee->only(['id', 'name', 'employee_code'])),
            'has_more' => $employees->hasMorePages(),
        ]);
    }

    private function selectableFlashEmployees(): Builder
    {
        return User::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where('status', 'verified')
            ->where('is_active', 1)
            ->when(!auth('admin')->check(), fn ($query) => $query->where('company_id', auth()->user()?->company_id ?? 0));
    }

    private function flashDepartmentGroups(array $savedGroupIds = []): Builder
    {
        return DepartmentGroup::query()->when(!auth('admin')->check(), fn ($query) => $query
            ->where(fn ($query) => $query->where('department_groups.company_id', auth()->user()?->company_id ?? 0)
                ->orWhereIn('department_groups.id', $savedGroupIds)));
    }

    public function saveFlash(Request $request, CommunityMedia $media, FlashViewSlideshow $slideshow, ?FlashView $flashView = null)
    {
        $this->authorize('flash_view.manage');
        $this->authorizeBirthdayCompany($flashView);
        $request->mergeIfMissing(['role_ids' => [], 'branch_ids' => [], 'department_ids' => [], 'department_group_ids' => [], 'employee_ids' => []]);
        $birthday = in_array($request->input('birthday_mode'), ['manual', 'automatic'], true);
        $settings = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'link_url' => ['nullable', 'url:https', 'max:4096'], 'link_label' => ['nullable', 'string', 'max:80'],
            'display_policy' => ['required', Rule::in(['once', 'session'])],
            'role_ids' => ['nullable', 'array'], 'role_ids.*' => ['integer', 'exists:roles,id'],
            'branch_ids' => ['nullable', 'array'], 'branch_ids.*' => ['integer', 'exists:branches,id'],
            'department_ids' => ['nullable', 'array'], 'department_ids.*' => ['integer', 'exists:departments,id'],
            'department_group_ids' => ['nullable', 'array'],
            'department_group_ids.*' => [
                'integer', 'min:1', 'distinct',
                Rule::exists('department_groups', 'id')->when(
                    !auth('admin')->check() || $birthday,
                    fn ($rule) => $rule->where(fn ($query) => $birthday
                        ? $query->where('company_id', $request->integer('birthday_company_id'))
                        : $query->where('company_id', auth()->user()?->company_id ?? 0)
                            ->orWhereIn('id', $flashView?->department_group_ids ?? []))
                ),
            ],
            'employee_ids' => ['nullable', 'array', 'max:200'], 'employee_ids.*' => ['integer', 'min:1', 'distinct'],
            'starts_at' => ['nullable', 'date'], 'ends_at' => ['nullable', 'date', Rule::when($request->filled('starts_at'), 'after:starts_at')],
            'priority' => ['required', 'integer', 'between:-1000,1000'],
            'birthday_mode' => ['nullable', Rule::in(['standard', 'manual', 'automatic'])],
            'birthday_company_id' => [
                'exclude_unless:birthday_mode,manual,automatic',
                'required', 'integer', Rule::exists('companies', 'id')->when(
                    !auth('admin')->check(), fn ($rule) => $rule->where('id', auth()->user()?->company_id ?? 0)
                ),
            ],
        ]);
        $settings['role_ids'] = array_map('intval', $settings['role_ids'] ?? []);
        $settings['branch_ids'] = array_map('intval', $settings['branch_ids'] ?? []);
        $settings['department_ids'] = array_map('intval', $settings['department_ids'] ?? []);
        $settings['department_group_ids'] = array_values(array_map('intval', $settings['department_group_ids'] ?? [])) ?: null;
        $settings['employee_ids'] = array_values(array_map('intval', $settings['employee_ids'] ?? [])) ?: null;
        if ($settings['employee_ids'] && (new FlashView($settings))
            ->matchingRecipients($this->selectableFlashEmployees())->count() !== count($settings['employee_ids'])) {
            throw ValidationException::withMessages([
                'employee_ids' => 'Choose active employees who match the selected roles, branches, and departments.',
            ]);
        }
        $settings['is_active'] = $request->boolean('is_active');
        $settings['starts_at'] = $request->filled('starts_at') ? $request->starts_at : null;
        $settings['ends_at'] = $request->filled('ends_at') ? $request->ends_at : null;
        $isSlideshow = $request->input('media_type') === 'slideshow';
        $slides = $isSlideshow ? $slideshow->validate($request, $media) : [];
        $content = $isSlideshow
            ? ['body' => trim((string) $request->input('body')), 'media_type' => 'slideshow', 'media_url' => null]
            : Arr::only($media->content($request), ['body', 'media_type', 'media_url']);
        $automatic = ($settings['birthday_mode'] ?? null) === 'automatic';
        unset($settings['birthday_mode']);
        if ($birthday || $flashView?->birthday_company_id !== null) {
            $settings['birthday_company_id'] = $birthday ? (int) $settings['birthday_company_id'] : null;
            $settings['is_birthday_template'] = $automatic;
        }
        $sendAlertNow = !$automatic && $request->boolean('alert_now');
        $uploadedPaths = [];
        $oldSlideUrls = [];
        try {
            $flashView = DB::transaction(function () use ($flashView, $settings, $content, $request, $isSlideshow, $slides, $slideshow, &$uploadedPaths, &$oldSlideUrls) {
                $item = $flashView ? FlashView::lockForUpdate()->findOrFail($flashView->id) : new FlashView;
                $this->authorizeBirthdayCompany($item);
                $hadSlides = $item->media_type === 'slideshow';
                if ($hadSlides) {
                    $oldSlideUrls = $item->slides()->pluck('media_url')->all();
                }
                $rows = $slideshow->store($slides, $uploadedPaths);
                $item->fill($settings + $content);
                if ($item->exists && $request->boolean('show_again')) {
                    $item->revision++;
                }
                $item->save();
                if ($hadSlides) {
                    $item->slides()->delete();
                }
                if ($isSlideshow) {
                    $item->slides()->createMany($rows);
                }

                return $item;
            });
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete($uploadedPaths);
            throw $exception;
        }
        foreach ($oldSlideUrls as $url) {
            CommunityMedia::removeUnused($url);
        }
        Log::info('Flash View saved', ['flash_view_id' => $flashView->id, 'actor_id' => auth()->id()]);

        if ($sendAlertNow) {
            if (!FlashView::active()->whereKey($flashView->id)->exists()) {
                return redirect()->route('admin.community.flashes')->with('warning', 'Flash View saved, but no alert was sent because it is not live yet. Enable it and make its schedule current to alert employees.');
            }

            $delivery = app(FlashViewAlert::class)->send($flashView);
            if ($delivery['eligible'] === 0) {
            return redirect()->route('admin.community.flashes')->with('warning', 'Flash View saved, but no alert was sent. '.$this->noFlashRecipientsMessage($delivery));
            }
            if ($delivery['sent'] === 0) {
                return redirect()->route('admin.community.flashes')->with('danger', 'Flash View saved, but Firebase did not accept the push alert. '.$delivery['error']);
            }
            if ($delivery['failed'] > 0) {
                return redirect()->route('admin.community.flashes')->with('warning', 'Flash View saved. Firebase accepted the alert for '.$delivery['sent'].' employee(s); '.$delivery['failed'].' failed. Check the server log.');
            }

            return redirect()->route('admin.community.flashes')->with('success', 'Flash View saved and Firebase accepted the alert for '.$delivery['sent'].' employee(s).');
        }

        return redirect()->route('admin.community.flashes')->with('success', 'Flash View saved.');
    }

    public function deleteFlash(FlashView $flashView)
    {
        $this->authorize('flash_view.manage');
        $this->authorizeBirthdayCompany($flashView);
        Log::info('Flash View deleted', ['flash_view_id' => $flashView->id, 'actor_id' => auth()->id()]);
        $slideUrls = DB::transaction(function () use ($flashView) {
            $item = FlashView::lockForUpdate()->findOrFail($flashView->id);
            $this->authorizeBirthdayCompany($item);
            $urls = $item->media_type === 'slideshow' ? $item->slides()->pluck('media_url')->all() : [];
            $item->delete();

            return $urls;
        });
        foreach ($slideUrls as $url) {
            CommunityMedia::removeUnused($url);
        }
        return back()->with('success', 'Flash View deleted.');
    }

    public function toggleFlash(FlashView $flashView)
    {
        $this->authorize('flash_view.manage');
        $this->authorizeBirthdayCompany($flashView);
        $flashView->update(['is_active' => !$flashView->is_active]);
        Log::info('Flash View status changed', [
            'flash_view_id' => $flashView->id,
            'is_active' => $flashView->is_active,
            'actor_id' => auth()->id(),
        ]);
        return back()->with('success', $flashView->is_active ? 'Flash View enabled.' : 'Flash View turned off.');
    }

    public function sendFlashAlert(FlashView $flashView)
    {
        $this->authorize('flash_view.manage');
        $this->authorizeBirthdayCompany($flashView);

        if (!FlashView::active()->whereKey($flashView->id)->exists()) {
            return back()->with('warning', 'Enable this Flash View and make sure its schedule is current before sending an alert.');
        }

        $delivery = app(FlashViewAlert::class)->send($flashView);
        if ($delivery['eligible'] === 0) {
            return back()->with('warning', $this->noFlashRecipientsMessage($delivery));
        }
        if ($delivery['sent'] === 0) {
            return back()->with('danger', 'Firebase did not accept the push alert. '.$delivery['error']);
        }
        if ($delivery['failed'] > 0) {
            return back()->with('warning', 'Firebase accepted the alert for '.$delivery['sent'].' employee(s); '.$delivery['failed'].' failed. Check the server log.');
        }

        return back()->with('success', 'Firebase accepted the alert for '.$delivery['sent'].' employee(s).');
    }

    private function authorizeBirthdayCompany(?FlashView $flashView): void
    {
        abort_if($flashView?->birthday_company_id !== null && !auth('admin')->check()
            && (int) request()->user()?->company_id !== (int) $flashView->birthday_company_id, 404);
    }

    private function noFlashRecipientsMessage(array $delivery): string
    {
        $audience = (int) ($delivery['audience_count'] ?? 0);
        $tokens = (int) ($delivery['token_count'] ?? 0);
        $access = (int) ($delivery['access_count'] ?? 0);

        if ($audience === 0) {
            return 'No active employees match the selected audience filters.';
        }
        if ($tokens === 0 && $access === 0) {
            return $audience.' active employee(s) match the audience, but none have both a push token and Flash View access ('.$tokens.' with tokens; '.$access.' with access). Register mobile push tokens and grant the Flash View menu and view permissions to the audience roles.';
        }
        if ($tokens === 0) {
            return $audience.' active employee(s) match the audience, but none have a registered push token. Ask employees to sign in to the mobile app and allow notifications.';
        }
        if ($access === 0) {
            return $tokens.' matching employee(s) have push tokens, but their roles do not have both the Flash View menu and view permissions.';
        }

        return $audience.' active employee(s) match the audience; '.$tokens.' have push tokens and '.$access.' have Flash View access, but none have both. Check the audience and role permissions.';
    }

    public function feed(Request $request)
    {
        $this->authorize('social_feed.moderate');

        $search = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        $filter = in_array($request->query('filter'), ['promoted', 'pinned'], true) ? $request->query('filter') : 'all';
        $base = SocialPost::query();
        $counts = [
            'all' => (clone $base)->count(),
            'promoted' => (clone $base)->where('is_announcement', true)->count(),
            'pinned' => (clone $base)->whereNotNull('pinned_at')->count(),
        ];
        $posts = $base->with(['author', 'original.author', 'media', 'poll'])
            ->withCount(['comments', 'reactions', 'shares'])
            ->when($filter === 'promoted', fn ($query) => $query->where('is_announcement', true))
            ->when($filter === 'pinned', fn ($query) => $query->whereNotNull('pinned_at'))
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('body', 'like', '%'.$search.'%')
                ->orWhereHas('author', fn ($author) => $author->where('name', 'like', '%'.$search.'%'))))
            ->orderByDesc('pinned_at')->orderByDesc('is_announcement')->latest('id')->paginate(20)->withQueryString();

        return view('admin.community.feed', compact('posts', 'search', 'filter', 'counts'));
    }

    public function editPost(SocialPost $post)
    {
        $this->authorize('social_feed.moderate');
        $departments = $post->company_id
            ? Department::withoutGlobalScopes()->where('company_id', $post->company_id)->orderBy('dept_name')->get(['id', 'dept_name', 'branch_id'])
            : collect();
        $employees = $post->company_id
            ? User::withoutGlobalScopes()->where('company_id', $post->company_id)->where('is_active', 1)->whereNull('deleted_at')->orderBy('name')->get(['id', 'name', 'department_id'])
            : collect();
        return view('admin.community.post-form', compact('post', 'departments', 'employees'));
    }

    public function createPost()
    {
        $this->authorize('social_feed.moderate');
        $companyId = auth()->user()?->company_id;
        abort_unless($companyId, 422, 'Your administrator account must be assigned to a company before creating feed posts.');
        $departments = Department::withoutGlobalScopes()->where('company_id', $companyId)->orderBy('dept_name')->get(['id', 'dept_name', 'branch_id']);
        $employees = User::withoutGlobalScopes()->where('company_id', $companyId)->where('is_active', 1)->whereNull('deleted_at')->orderBy('name')->get(['id', 'name', 'department_id']);
        $types = CommunityMedia::TYPES;
        return view('admin.community.post-create', compact('departments', 'employees', 'types'));
    }

    public function storePost(Request $request, CommunityMedia $media)
    {
        $this->authorize('social_feed.moderate');
        $companyId = auth()->user()?->company_id;
        abort_unless($companyId, 422, 'Your administrator account must be assigned to a company before creating feed posts.');

        $request->merge(['media_type' => $request->input('media_type', 'text')]);
        $audience = $this->moderatorAudience($request, (int) $companyId);
        $content = $media->content($request);
        $post = SocialPost::create($content + $audience + [
            'user_id' => auth()->id(),
            'company_id' => $companyId,
            'is_announcement' => true,
            'pinned_at' => $request->boolean('pin_now') ? now() : null,
            'pinned_by' => $request->boolean('pin_now') ? auth()->id() : null,
        ]);
        Log::info('Social announcement created by moderator', ['post_id' => $post->id, 'company_id' => $companyId, 'actor_id' => auth()->id()]);
        return redirect()->route('admin.community.feed')->with('success', 'Announcement published to the Social Feed.');
    }

    private function moderatorAudience(Request $request, int $companyId): array
    {
        $data = $request->validate([
            'visibility' => ['required', Rule::in(['company', 'department', 'employees', 'management', 'hr'])],
            'audience_department_ids' => ['nullable', 'array', 'max:50'],
            'audience_department_ids.*' => ['integer', 'distinct', 'exists:departments,id'],
            'audience_user_ids' => ['nullable', 'array', 'max:200'],
            'audience_user_ids.*' => ['integer', 'distinct', 'exists:users,id'],
        ]);
        $departmentIds = $data['visibility'] === 'department'
            ? array_values(array_map('intval', $data['audience_department_ids'] ?? [])) : [];
        $employeeIds = $data['visibility'] === 'employees'
            ? array_values(array_map('intval', $data['audience_user_ids'] ?? [])) : [];
        if ($data['visibility'] === 'department' && !$departmentIds) {
            throw \Illuminate\Validation\ValidationException::withMessages(['audience_department_ids' => 'Choose at least one department for this audience.']);
        }
        if ($data['visibility'] === 'employees' && !$employeeIds) {
            throw \Illuminate\Validation\ValidationException::withMessages(['audience_user_ids' => 'Choose at least one employee for this audience.']);
        }
        if ($departmentIds && Department::withoutGlobalScopes()->where('company_id', $companyId)->whereIn('id', $departmentIds)->count() !== count($departmentIds)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['audience_department_ids' => 'Choose departments from this company only.']);
        }
        if ($employeeIds && User::withoutGlobalScopes()->where('company_id', $companyId)->where('is_active', 1)->whereNull('deleted_at')->whereIn('id', $employeeIds)->count() !== count($employeeIds)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['audience_user_ids' => 'Choose employees from this company only.']);
        }
        return [
            'visibility' => $data['visibility'],
            'audience_department_ids' => $departmentIds ?: null,
            'audience_user_ids' => $employeeIds ?: null,
        ];
    }

    public function updatePost(Request $request, SocialPost $post)
    {
        $this->authorize('social_feed.moderate');
        $data = $request->validate(['body' => ['nullable', 'string', 'max:10000']]);
        $audience = $this->moderatorAudience($request, (int) $post->company_id);
        $post->forceFill([
            'body' => $data['body'] ?? null,
        ] + $audience)->save();
        Log::info('Social post edited by moderator', [
            'post_id' => $post->id,
            'visibility' => $post->visibility,
            'actor_id' => auth()->id(),
        ]);
        return redirect()->route('admin.community.feed')->with('success', 'Post updated.');
    }

    public function togglePostPromotion(SocialPost $post)
    {
        $this->authorize('social_feed.moderate');
        $post->forceFill(['is_announcement' => !$post->is_announcement])->save();
        Log::info('Social post promotion changed', ['post_id' => $post->id, 'is_announcement' => $post->is_announcement, 'actor_id' => auth()->id()]);
        return back()->with('success', $post->is_announcement ? 'Post promoted as an announcement.' : 'Post removed from announcements.');
    }

    public function togglePostPin(SocialPost $post)
    {
        $this->authorize('social_feed.moderate');
        $post->forceFill($post->pinned_at
            ? ['pinned_at' => null, 'pinned_by' => null]
            : ['pinned_at' => now(), 'pinned_by' => auth()->id()])->save();
        Log::info('Social post pin changed by moderator', ['post_id' => $post->id, 'is_pinned' => (bool) $post->pinned_at, 'actor_id' => auth()->id()]);
        return back()->with('success', $post->pinned_at ? 'Post pinned to the top of the feed.' : 'Post unpinned.');
    }

    public function comments(Request $request, SocialPost $post)
    {
        $this->authorize('social_feed.moderate');
        $search = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        $comments = $post->comments()->with(['author', 'parent.author'])
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('body', 'like', '%'.$search.'%')
                ->orWhereHas('author', fn ($author) => $author->where('name', 'like', '%'.$search.'%'))))
            ->latest('id')->paginate(30)->withQueryString();
        return view('admin.community.comments', ['post' => $post,
            'comments' => $comments,
            'search' => $search,
        ]);
    }

    public function reports(Request $request)
    {
        $this->authorize('social_feed.moderate');
        $status = in_array($request->query('status'), ['open', 'reviewed', 'dismissed'], true) ? $request->query('status') : 'all';
        $search = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        $base = SocialPostReport::query();
        $counts = [
            'all' => (clone $base)->count(),
            'open' => (clone $base)->where('status', 'open')->count(),
            'reviewed' => (clone $base)->where('status', 'reviewed')->count(),
            'dismissed' => (clone $base)->where('status', 'dismissed')->count(),
        ];
        $reports = $base->with(['post.author', 'reporter'])
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('reason', 'like', '%'.$search.'%')
                ->orWhereHas('post', fn ($post) => $post->where('body', 'like', '%'.$search.'%'))
                ->orWhereHas('reporter', fn ($reporter) => $reporter->where('name', 'like', '%'.$search.'%'))))
            ->latest()->paginate(30)->withQueryString();
        return view('admin.community.reports', [
            'reports' => $reports,
            'counts' => $counts,
            'status' => $status,
            'search' => $search,
        ]);
    }

    public function resolveReport(Request $request, SocialPostReport $report)
    {
        $this->authorize('social_feed.moderate');
        $status = $request->validate(['status' => ['required', Rule::in(['reviewed', 'dismissed'])]])['status'];
        $report->forceFill(['status' => $status, 'reviewed_by' => auth()->id(), 'reviewed_at' => now()])->save();
        Log::info('Social post report resolved', ['report_id' => $report->id, 'status' => $status, 'actor_id' => auth()->id()]);
        return back()->with('success', 'Report marked as '.$status.'.');
    }

    public function deletePost(SocialPost $post)
    {
        $this->authorize('social_feed.moderate');
        Log::info('Social post moderated', ['post_id' => $post->id, 'actor_id' => auth()->id()]);
        $post->delete();
        return back()->with('success', 'Post removed from the feed.');
    }

    public function deleteComment(SocialComment $comment)
    {
        $this->authorize('social_feed.moderate');
        $commentIds = [$comment->id];
        $frontier = $commentIds;
        while ($frontier) {
            $frontier = SocialComment::whereIn('parent_id', $frontier)->whereNotIn('id', $commentIds)->pluck('id')->all();
            $commentIds = array_merge($commentIds, $frontier);
        }

        DB::transaction(fn () => SocialComment::whereIn('id', $commentIds)->delete());
        Log::info('Social comment thread moderated', ['comment_id' => $comment->id, 'removed_count' => count($commentIds), 'actor_id' => auth()->id()]);
        return back()->with('success', count($commentIds) > 1
            ? 'Comment and '.(count($commentIds) - 1).' replies removed.'
            : 'Comment removed.');
    }
}
