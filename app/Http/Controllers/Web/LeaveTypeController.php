<?php

namespace App\Http\Controllers\Web;

use App\Enum\LeaveGenderEnum;
use App\Exports\DatabaseData\LeaveTypeExport;
use App\Helpers\AppHelper;
use App\Http\Controllers\Controller;
use App\Imports\LeaveTypesImport;
use App\Models\LeaveType;
use App\Models\LeaveTypeGroup;
use App\Repositories\BranchRepository;
use App\Repositories\CompanyRepository;
use App\Repositories\LeaveRepository;
use App\Repositories\LeaveTypeRepository;
use App\Requests\Leave\LeaveTypeRequest;
use App\Services\LeaveTypeDeletionService;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

class LeaveTypeController extends Controller
{
    private $view = 'admin.leaveType.';

    public function __construct(
        protected LeaveTypeRepository $leaveTypeRepo,
        protected LeaveRepository $leaveRepo,
        protected BranchRepository $branchRepository,
        protected CompanyRepository $companyRepository
    ) {
    }

    public function index(Request $request)
    {
        if (auth('admin')->user() || Gate::allows('list_leave_type') || Gate::allows('access_admin_leave')) {
            try {
                $branchParam = $request->input('branch_id', []);
                $branchIds = collect(is_array($branchParam) ? $branchParam : [$branchParam])
                    ->filter(fn ($v) => $v !== null && $v !== '' && $v !== '__all__')
                    ->map(fn ($v) => (string) $v)
                    ->unique()
                    ->values()
                    ->all();

                $filterParameters = [
                    'branch_id' => $branchIds,
                    'type' => $request->type ?? null,
                ];

                if (! auth('admin')->check() && auth()->check() && ! AppHelper::canAccessAllBranches()) {
                    $filterParameters['branch_id'] = [(string) AppHelper::employeeBranchFilter($branchIds[0] ?? null)];
                }

                $leaveTypes = $this->leaveTypeRepo->getGroupedLeaveTypes($filterParameters);
                $with = ['branches:id,name'];
                $select = ['id', 'name'];
                $companyDetail = $this->companyRepository->getCompanyDetail($select, $with);
                $genders = LeaveGenderEnum::cases();

                return view($this->view . 'index', compact('leaveTypes', 'companyDetail', 'filterParameters', 'genders'));
            } catch (Exception $exception) {
                return redirect()->back()->with('danger', $exception->getMessage());
            }
        }

        abort(403);
    }

    public function export(Request $request)
    {
        if (auth('admin')->user() || Gate::allows('list_leave_type') || Gate::allows('access_admin_leave')) {
            try {
                $branchParam = $request->input('branch_id', []);
                $branchIds = collect(is_array($branchParam) ? $branchParam : [$branchParam])
                    ->filter(fn ($v) => $v !== null && $v !== '' && $v !== '__all__')
                    ->values()
                    ->all();

                $filterParameters = [
                    'branch_id' => $branchIds,
                    'type' => $request->type ?? null,
                ];

                if (! auth('admin')->check() && auth()->check() && ! AppHelper::canAccessAllBranches()) {
                    $filterParameters['branch_id'] = [AppHelper::employeeBranchFilter($branchIds[0] ?? null)];
                }

                $leaveTypes = $this->leaveTypeRepo->getAllLeaveTypes($filterParameters, ['leave_types.*'], ['branch:id,name']);

                return Excel::download(new LeaveTypeExport($leaveTypes), 'leave-types.xlsx');
            } catch (Exception $exception) {
                return redirect()->back()->with('danger', $exception->getMessage());
            }
        }

        abort(403);
    }

    public function import(Request $request)
    {
        if (auth('admin')->user() || Gate::allows('leave_type_create') || Gate::allows('access_admin_leave')) {
            try {
                $request->validate([
                    'file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt'],
                ]);

                $import = new LeaveTypesImport();

                DB::transaction(function () use ($request, $import) {
                    Excel::import($import, $request->file('file'));
                });

                return redirect()
                    ->route('admin.leaves.index')
                    ->with('success', "Leave types imported successfully. Inserted: {$import->insertedCount()}, Updated: {$import->updatedCount()}.");
            } catch (Exception $exception) {
                Log::error('Leave type import failed', [
                    'message' => $exception->getMessage(),
                ]);

                return redirect()->back()->with('danger', $exception->getMessage());
            }
        }

        abort(403);
    }

    public function store(LeaveTypeRequest $request)
    {
        if (! (auth('admin')->user() || Gate::allows('leave_type_create') || Gate::allows('access_admin_leave'))) {
            abort(403);
        }

        try {
            $validated = $request->validated();
            $name = trim((string) $validated['name']);
            $companyId = AppHelper::getAuthUserCompanyId();
            $branchIds = collect($validated['branch_id'])->map(fn ($id) => (int) $id)->unique()->values();
            $isPaid = (int) ($request->input('leave_paid', 0)) === 1;
            $allocated = $isPaid ? ($validated['leave_allocated'] ?? null) : null;
            $earlyExit = $request->boolean('early_exit', false);
            $gender = $validated['gender'] ?? 'all';
            $isActive = array_key_exists('is_active', $validated) ? (int) $validated['is_active'] : LeaveType::IS_ACTIVE;

            DB::transaction(function () use ($name, $companyId, $branchIds, $allocated, $earlyExit, $gender, $isActive) {
                $hasGroups = Schema::hasTable('leave_type_groups') && Schema::hasColumn('leave_types', 'leave_type_group_id');
                $groupId = null;

                if ($hasGroups) {
                    $group = LeaveTypeGroup::where('company_id', $companyId)
                        ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($name)])
                        ->lockForUpdate()
                        ->first();

                    if (! $group) {
                        $group = LeaveTypeGroup::create([
                            'company_id' => $companyId,
                            'name' => $name,
                            'slug' => Str::slug($name),
                            'leave_allocated' => $allocated,
                            'early_exit' => $earlyExit,
                            'gender' => $gender,
                            'is_active' => (bool) $isActive,
                        ]);
                    } else {
                        $group->update([
                            'name' => $name,
                            'slug' => Str::slug($name),
                            'leave_allocated' => $allocated,
                            'early_exit' => $earlyExit,
                            'gender' => $gender,
                            'is_active' => (bool) $isActive,
                        ]);
                    }
                    $groupId = $group->id;
                }

                foreach ($branchIds as $branchId) {
                    $lt = LeaveType::withoutGlobalScopes()
                        ->where('company_id', $companyId)
                        ->where('branch_id', $branchId)
                        ->where(function ($q) use ($groupId, $name) {
                            if ($groupId) {
                                $q->where('leave_type_group_id', $groupId)
                                    ->orWhereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($name)]);
                            } else {
                                $q->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($name)]);
                            }
                        })
                        ->first() ?? new LeaveType();

                    $lt->fill([
                        'company_id' => $companyId,
                        'branch_id' => $branchId,
                        'leave_type_group_id' => $groupId,
                        'name' => $name,
                        'slug' => LeaveType::uniqueSlug($name, (int) $branchId, $lt->exists ? (int) $lt->id : null),
                        'leave_allocated' => $allocated,
                        'early_exit' => $earlyExit,
                        'gender' => $gender,
                        'is_active' => $isActive,
                    ])->save();
                }
            });

            if ($request->ajax() || $request->expectsJson()) {
                return response()->json([
                    'status' => true,
                    'message' => __('message.leave_type_added'),
                ]);
            }

            return redirect()
                ->route('admin.leaves.index')
                ->with('success', __('message.leave_type_added'));
        } catch (ValidationException $exception) {
            if ($request->ajax() || $request->expectsJson()) {
                return response()->json(['errors' => $exception->errors(), 'message' => $exception->getMessage()], 422);
            }
            return redirect()->back()->withErrors($exception->errors())->withInput();
        } catch (Exception $e) {
            if ($request->ajax() || $request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 500);
            }
            return redirect()->back()->with('danger', $e->getMessage())->withInput();
        }
    }

    public function edit($id)
    {
        if (! (auth('admin')->user() || Gate::allows('leave_type_edit') || Gate::allows('access_admin_leave'))) {
            abort(403);
        }

        try {
            $leaveTypeDetail = $this->leaveTypeRepo->findLeaveTypeDetailById($id);
            $related = LeaveType::withoutGlobalScopes()
                ->where('company_id', $leaveTypeDetail->company_id)
                ->where(function ($q) use ($leaveTypeDetail) {
                    if ($leaveTypeDetail->leave_type_group_id) {
                        $q->where('leave_type_group_id', $leaveTypeDetail->leave_type_group_id);
                    } else {
                        $q->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim((string) $leaveTypeDetail->name))]);
                    }
                })
                ->get(['id', 'branch_id', 'leave_allocated']);

            return response()->json([
                'leaveTypeDetail' => $leaveTypeDetail,
                'selected_branch_ids' => $related->pluck('branch_id')->filter()->map(fn ($v) => (string) $v)->unique()->values()->all(),
                'branch_allocations' => $related->pluck('leave_allocated', 'branch_id')->all(),
            ]);
        } catch (Exception $exception) {
            return response()->json(['message' => $exception->getMessage()], 500);
        }
    }

    public function update(LeaveTypeRequest $request, $id)
    {
        if (! (auth('admin')->user() || Gate::allows('leave_type_edit') || Gate::allows('access_admin_leave'))) {
            abort(403);
        }

        try {
            $validated = $request->validated();
            $name = trim((string) $validated['name']);
            $companyId = AppHelper::getAuthUserCompanyId();
            $leaveDetail = $this->leaveTypeRepo->findLeaveTypeDetailById($id);
            $branchIds = collect($validated['branch_id'])->map(fn ($bid) => (int) $bid)->unique()->values();
            $isPaid = (int) ($request->input('leave_paid', 0)) === 1;
            $allocated = $isPaid ? ($validated['leave_allocated'] ?? null) : null;
            $earlyExit = $request->has('early_exit') ? $request->boolean('early_exit') : (bool) $leaveDetail->early_exit;
            $gender = $validated['gender'] ?? 'all';

            DB::transaction(function () use ($leaveDetail, $name, $companyId, $branchIds, $allocated, $earlyExit, $gender) {
                $oldName = trim((string) $leaveDetail->name);
                $hasGroups = Schema::hasTable('leave_type_groups') && Schema::hasColumn('leave_types', 'leave_type_group_id');
                $groupId = null;

                if ($hasGroups) {
                    $group = LeaveTypeGroup::where('company_id', $companyId)
                        ->when(
                            $leaveDetail->leave_type_group_id,
                            fn ($q) => $q->whereKey($leaveDetail->leave_type_group_id),
                            fn ($q) => $q->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($oldName)])
                        )
                        ->lockForUpdate()
                        ->first();

                    if (! $group) {
                        $group = LeaveTypeGroup::create([
                            'company_id' => $companyId,
                            'name' => $oldName,
                            'slug' => Str::slug($oldName),
                            'leave_allocated' => $leaveDetail->leave_allocated,
                            'early_exit' => (bool) $leaveDetail->early_exit,
                            'gender' => $leaveDetail->gender ?: 'all',
                            'is_active' => (bool) $leaveDetail->is_active,
                        ]);
                        LeaveType::withoutGlobalScopes()
                            ->where('company_id', $companyId)
                            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($oldName)])
                            ->update(['leave_type_group_id' => $group->id]);
                    }

                    $duplicateGroup = LeaveTypeGroup::where('company_id', $companyId)
                        ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($name)])
                        ->where('id', '!=', $group->id)
                        ->exists();

                    if ($duplicateGroup) {
                        throw ValidationException::withMessages([
                            'name' => __('index.leave_type_duplicate_name'),
                        ]);
                    }

                    $group->update([
                        'name' => $name,
                        'slug' => Str::slug($name),
                        'leave_allocated' => $allocated,
                        'early_exit' => $earlyExit,
                        'gender' => $gender,
                    ]);
                    $groupId = $group->id;

                    LeaveType::withoutGlobalScopes()
                        ->where('company_id', $companyId)
                        ->where('leave_type_group_id', $groupId)
                        ->update([
                            'name' => $name,
                            'leave_allocated' => $allocated,
                            'early_exit' => $earlyExit,
                            'gender' => $gender,
                        ]);
                }

                foreach ($branchIds as $branchId) {
                    $lt = LeaveType::withoutGlobalScopes()
                        ->where('company_id', $companyId)
                        ->where('branch_id', $branchId)
                        ->where(function ($q) use ($groupId, $oldName, $name) {
                            if ($groupId) {
                                $q->where('leave_type_group_id', $groupId);
                            }
                            $q->orWhereRaw('LOWER(TRIM(name)) IN (?, ?)', [mb_strtolower($oldName), mb_strtolower($name)]);
                        })
                        ->first();

                    if (! $lt && (int) $branchId === (int) $leaveDetail->branch_id) {
                        $lt = $leaveDetail;
                    }
                    $lt ??= new LeaveType();

                    $lt->fill([
                        'company_id' => $companyId,
                        'branch_id' => $branchId,
                        'leave_type_group_id' => $groupId,
                        'name' => $name,
                        'slug' => LeaveType::uniqueSlug($name, (int) $branchId, $lt->exists ? (int) $lt->id : null),
                        'leave_allocated' => $allocated,
                        'early_exit' => $earlyExit,
                        'gender' => $gender,
                        'is_active' => $lt->exists ? $lt->is_active : (int) $leaveDetail->is_active,
                    ])->save();
                }
            });

            if ($request->ajax() || $request->expectsJson()) {
                return response()->json([
                    'status' => true,
                    'message' => __('message.leave_type_updated'),
                ]);
            }

            return redirect()
                ->route('admin.leaves.index')
                ->with('success', __('message.leave_type_updated'));
        } catch (ValidationException $exception) {
            if ($request->ajax() || $request->expectsJson()) {
                return response()->json(['errors' => $exception->errors(), 'message' => collect($exception->errors())->flatten()->first()], 422);
            }
            return redirect()->back()->withErrors($exception->errors())->withInput();
        } catch (Exception $exception) {
            if ($request->ajax() || $request->expectsJson()) {
                return response()->json(['message' => $exception->getMessage()], 500);
            }
            return redirect()->back()->with('danger', $exception->getMessage())->withInput();
        }
    }

    public function toggleStatus($id)
    {
        if (! (auth('admin')->user() || Gate::allows('leave_type_edit') || Gate::allows('access_admin_leave'))) {
            abort(403);
        }

        try {
            DB::transaction(function () use ($id) {
                $lt = LeaveType::withoutGlobalScopes()->findOrFail($id);
                $newStatus = ((int) $lt->is_active === 1) ? 0 : 1;
                if ($lt->leave_type_group_id && Schema::hasTable('leave_type_groups')) {
                    LeaveTypeGroup::whereKey($lt->leave_type_group_id)->update(['is_active' => (bool) $newStatus]);
                    LeaveType::withoutGlobalScopes()
                        ->where('company_id', $lt->company_id)
                        ->where('leave_type_group_id', $lt->leave_type_group_id)
                        ->update(['is_active' => $newStatus]);
                } else {
                    LeaveType::withoutGlobalScopes()
                        ->where('company_id', $lt->company_id)
                        ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim((string) $lt->name))])
                        ->update(['is_active' => $newStatus]);
                }
            });

            return redirect()->back()->with('success', __('message.status_changed'));
        } catch (Exception $exception) {
            return redirect()->back()->with('danger', $exception->getMessage());
        }
    }

    public function toggleEarlyExit($id)
    {
        if (! (auth('admin')->user() || Gate::allows('leave_type_edit') || Gate::allows('access_admin_leave'))) {
            abort(403);
        }

        try {
            DB::transaction(function () use ($id) {
                $lt = LeaveType::withoutGlobalScopes()->findOrFail($id);
                $newStatus = $lt->early_exit ? 0 : 1;
                if ($lt->leave_type_group_id && Schema::hasTable('leave_type_groups')) {
                    LeaveTypeGroup::whereKey($lt->leave_type_group_id)->update(['early_exit' => (bool) $newStatus]);
                    LeaveType::withoutGlobalScopes()
                        ->where('company_id', $lt->company_id)
                        ->where('leave_type_group_id', $lt->leave_type_group_id)
                        ->update(['early_exit' => $newStatus]);
                } else {
                    $this->leaveTypeRepo->toggleEarlyExitStatus($id);
                }
            });

            return redirect()->back()->with('success', __('message.leave_type_early_exit_status_changed'));
        } catch (Exception $exception) {
            return redirect()->back()->with('danger', $exception->getMessage());
        }
    }

    public function delete(Request $request, $id, LeaveTypeDeletionService $deletion)
    {
        if (! (auth('admin')->user() || Gate::allows('leave_type_delete') || Gate::allows('access_admin_leave'))) {
            abort(403);
        }

        if (! $request->isMethod('get')) {
            $request->validate([
                'merge_target_id' => ['nullable', 'integer', 'min:1'],
            ]);
        }

        try {
            $branchOnly = $request->query('scope') === 'branch';

            if ($request->isMethod('get')) {
                return response()->json($deletion->preview($deletion->leaveTypes($id, false, $branchOnly)));
            }

            if ($request->filled('merge_target_id')) {
                $summary = $deletion->mergeAndDelete($id, (int) $request->input('merge_target_id'), $branchOnly);
                return response()->json([
                    'message' => __('index.leave_type_merge_success', [
                        'requests' => $summary['requests_moved'],
                        'allocations' => $summary['allocations_moved'],
                        'approvals' => $summary['approvals_moved'],
                        'target' => $summary['target_name'],
                        'source' => $summary['source_name'],
                    ]),
                    'summary' => $summary,
                ]);
            }

            $deletion->delete($id, $branchOnly);

            return response()->json(['message' => __('message.leave_type_deleted')]);
        } catch (ValidationException $exception) {
            return response()->json(['message' => collect($exception->errors())->flatten()->first()], 422);
        } catch (ModelNotFoundException $exception) {
            return response()->json(['message' => __('message.leave_type_not_found')], 404);
        } catch (QueryException $exception) {
            report($exception);
            return response()->json(['message' => __('index.leave_type_delete_failed')], 409);
        } catch (Exception $exception) {
            report($exception);
            return response()->json(['message' => $exception->getMessage()], 500);
        }
    }

    public function getLeaveTypesBasedOnEarlyExitStatus($status)
    {
        try {
            $leaveType = $this->leaveTypeRepo->getAllLeaveTypesBasedOnEarlyExitStatus($status);
            return AppHelper::sendSuccessResponse(__('message.data_found'), $leaveType);
        } catch (Exception $exception) {
            return AppHelper::sendErrorResponse($exception->getMessage(), $exception->getCode());
        }
    }

    public function getGenderSpecificLeaveTypes($branchId, $gender)
    {
        try {
            $leaveType = $this->leaveTypeRepo->getGenderSpecificPaidLeaveTypes($branchId, $gender);
            return response()->json([
                'leaveTypes' => $leaveType,
            ]);
        } catch (Exception $exception) {
            return AppHelper::sendErrorResponse($exception->getMessage(), $exception->getCode());
        }
    }

    public function getEmployeeLeaveTypes($employeeId)
    {
        try {
            $leaveType = $this->leaveTypeRepo->getEmployeePaidLeaveTypes($employeeId);
            return response()->json([
                'leveTypes' => $leaveType,
            ]);
        } catch (Exception $exception) {
            return AppHelper::sendErrorResponse($exception->getMessage(), $exception->getCode());
        }
    }
}
