<?php

namespace App\Services;

use App\Helpers\AppHelper;
use App\Models\LeaveType;
use App\Models\LeaveTypeGroup;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LeaveTypeDeletionService
{
    private ?array $references = null;

    public function leaveTypes($id, bool $lock = false, bool $branchOnly = false): Collection
    {
        $leaveType = LeaveType::withoutGlobalScopes()
            ->where('company_id', AppHelper::getAuthUserCompanyId())
            ->findOrFail($id);

        return LeaveType::withoutGlobalScopes()
            ->where('company_id', $leaveType->company_id)
            ->when($branchOnly, fn ($query) => $query->whereKey($leaveType->id), function ($query) use ($leaveType) {
                $query->where(function ($groupQuery) use ($leaveType) {
                    if ($leaveType->leave_type_group_id) {
                        $groupQuery->where('leave_type_group_id', $leaveType->leave_type_group_id);
                    } else {
                        $groupQuery->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim((string) $leaveType->name))]);
                    }
                });
            })
            ->with('branch:id,name')
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->orderBy('id')
            ->get();
    }

    public function preview(Collection $leaveTypes): array
    {
        $ids = $leaveTypes->pluck('id')->all();
        $blockers = [];

        $reqCount = Schema::hasTable('leave_requests_master')
            ? DB::table('leave_requests_master')->whereIn('leave_type_id', $ids)->count()
            : 0;
        if ($reqCount > 0) {
            $blockers[] = [
                'label' => __('index.leave_requests'),
                'count' => $reqCount,
                'can_unlink' => false,
            ];
        }

        $empAllocCount = Schema::hasTable('employee_leave_types')
            ? DB::table('employee_leave_types')->whereIn('leave_type_id', $ids)->count()
            : 0;
        if ($empAllocCount > 0) {
            $blockers[] = [
                'label' => __('index.leave_type_employee_allocations'),
                'count' => $empAllocCount,
                'can_unlink' => false,
            ];
        }

        $approvalCount = Schema::hasTable('leave_approvals')
            ? DB::table('leave_approvals')->whereIn('leave_type_id', $ids)->count()
            : 0;
        if ($approvalCount > 0) {
            $blockers[] = [
                'label' => __('index.leave_approval'),
                'count' => $approvalCount,
                'can_unlink' => false,
            ];
        }

        return [
            'name' => $leaveTypes->first()->name,
            'count' => $leaveTypes->count(),
            'branches' => $leaveTypes->pluck('branch.name')->filter()->unique()->values()->all(),
            'assignments' => $leaveTypes->map(function ($lt) {
                $ltReqCount = Schema::hasTable('leave_requests_master')
                    ? DB::table('leave_requests_master')->where('leave_type_id', $lt->id)->count()
                    : 0;
                $ltEmpCount = Schema::hasTable('employee_leave_types')
                    ? DB::table('employee_leave_types')->where('leave_type_id', $lt->id)->count()
                    : 0;
                return [
                    'id' => $lt->id,
                    'branch' => $lt->branch?->name ?? __('index.not_available'),
                    'leave_allocated' => $lt->leave_allocated,
                    'requests_count' => $ltReqCount,
                    'allocations_count' => $ltEmpCount,
                    'delete_url' => route('admin.leaves.delete', ['id' => $lt->id, 'scope' => 'branch']),
                ];
            })->values()->all(),
            'requests_count' => $reqCount,
            'allocations_count' => $empAllocCount,
            'approvals_count' => $approvalCount,
            'blockers' => $blockers,
            'merge_targets' => $this->mergeTargets($leaveTypes),
        ];
    }

    public function mergeTargets(Collection $sourceLeaveTypes): array
    {
        $first = $sourceLeaveTypes->first();
        if (! $first) {
            return [];
        }

        $companyId = $first->company_id;
        $sourceIds = $sourceLeaveTypes->pluck('id')->all();
        $sourceGroupIds = $sourceLeaveTypes->pluck('leave_type_group_id')->filter()->unique()->all();
        $sourceBase = $this->normalizeBaseName((string) $first->name);

        $candidates = LeaveType::withoutGlobalScopes()
            ->with('branch:id,name')
            ->where('company_id', $companyId)
            ->whereNotIn('id', $sourceIds)
            ->when(! empty($sourceGroupIds), fn ($q) => $q->where(function ($sub) use ($sourceGroupIds) {
                $sub->whereNull('leave_type_group_id')
                    ->orWhereNotIn('leave_type_group_id', $sourceGroupIds);
            }))
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        if ($candidates->isEmpty()) {
            return [];
        }

        $reqCounts = Schema::hasTable('leave_requests_master')
            ? DB::table('leave_requests_master')
                ->whereIn('leave_type_id', $candidates->pluck('id'))
                ->select('leave_type_id')
                ->selectRaw('COUNT(*) as cnt')
                ->groupBy('leave_type_id')
                ->pluck('cnt', 'leave_type_id')
            : collect();

        $grouped = $candidates->groupBy(function ($lt) {
            return $lt->leave_type_group_id
                ? 'g:' . $lt->leave_type_group_id
                : 'n:' . mb_strtolower(trim((string) $lt->name));
        });

        return $grouped->map(function (Collection $group) use ($reqCounts, $sourceBase) {
            $rep = $group->first();
            $targetBase = $this->normalizeBaseName((string) $rep->name);
            $branches = $group->pluck('branch.name')->filter()->unique()->values()->all();
            $requestsCount = $group->sum(fn ($lt) => (int) ($reqCounts[$lt->id] ?? 0));
            $isActive = $group->contains(fn ($lt) => (int) $lt->is_active === 1);

            $suggested = $sourceBase !== '' && (
                $targetBase === $sourceBase
                || str_contains($sourceBase, $targetBase)
                || str_contains($targetBase, $sourceBase)
            );

            return [
                'id' => $rep->id,
                'name' => $rep->name,
                'is_active' => $isActive,
                'branches' => $branches,
                'branches_count' => count($branches),
                'requests_count' => $requestsCount,
                'suggested' => $suggested,
            ];
        })
            ->sortBy([
                ['suggested', 'desc'],
                ['is_active', 'desc'],
                ['name', 'asc'],
            ])
            ->values()
            ->all();
    }

    public function delete($id, bool $branchOnly = false): void
    {
        DB::transaction(function () use ($id, $branchOnly) {
            $leaveTypes = $this->leaveTypes($id, true, $branchOnly);
            $preview = $this->preview($leaveTypes);

            if (! empty($preview['blockers'])) {
                throw ValidationException::withMessages([
                    'leave_type' => __('message.leave_type_cannot_delete_in_use', ['name' => $preview['name']]),
                ]);
            }

            foreach ($leaveTypes as $lt) {
                $lt->delete();
            }

            $this->cleanupEmptyGroups($leaveTypes->pluck('leave_type_group_id')->filter()->unique());
        });
    }

    public function mergeAndDelete($id, int $targetLeaveTypeId, bool $branchOnly = false): array
    {
        return DB::transaction(function () use ($id, $targetLeaveTypeId, $branchOnly) {
            $sourceLeaveTypes = $this->leaveTypes($id, true, $branchOnly);
            $sourceFirst = $sourceLeaveTypes->first();
            $companyId = $sourceFirst->company_id;
            $sourceIds = $sourceLeaveTypes->pluck('id')->all();
            $sourceName = $sourceFirst->name;

            $targetRep = LeaveType::withoutGlobalScopes()
                ->where('company_id', $companyId)
                ->lockForUpdate()
                ->findOrFail($targetLeaveTypeId);

            if (in_array($targetRep->id, $sourceIds, true)) {
                throw ValidationException::withMessages(['merge_target_id' => __('index.leave_type_merge_same_target')]);
            }

            $hasGroups = Schema::hasTable('leave_type_groups') && Schema::hasColumn('leave_types', 'leave_type_group_id');
            $targetGroupId = null;

            if ($hasGroups) {
                if ($targetRep->leave_type_group_id && $sourceLeaveTypes->contains('leave_type_group_id', $targetRep->leave_type_group_id)) {
                    throw ValidationException::withMessages(['merge_target_id' => __('index.leave_type_merge_same_target')]);
                }
                if (! $targetRep->leave_type_group_id) {
                    $group = LeaveTypeGroup::create([
                        'company_id' => $companyId,
                        'name' => $targetRep->name,
                        'slug' => $targetRep->slug ?: (Str::slug((string) $targetRep->name) ?: 'leave-type'),
                        'leave_allocated' => $targetRep->leave_allocated,
                        'early_exit' => (bool) $targetRep->early_exit,
                        'gender' => $targetRep->gender ?: 'all',
                        'is_active' => (bool) $targetRep->is_active,
                    ]);
                    LeaveType::withoutGlobalScopes()
                        ->where('company_id', $companyId)
                        ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim((string) $targetRep->name))])
                        ->update(['leave_type_group_id' => $group->id]);
                    $targetRep->leave_type_group_id = $group->id;
                }
                $targetGroupId = $targetRep->leave_type_group_id;
            }

            $targetByBranch = LeaveType::withoutGlobalScopes()
                ->where('company_id', $companyId)
                ->when(
                    $hasGroups && $targetGroupId,
                    fn ($q) => $q->where('leave_type_group_id', $targetGroupId),
                    fn ($q) => $q->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim((string) $targetRep->name))])
                )
                ->lockForUpdate()
                ->get()
                ->keyBy('branch_id');

            $requestsMoved = 0;
            $allocationsMoved = 0;
            $approvalsMoved = 0;

            foreach ($sourceLeaveTypes as $sourceLt) {
                $branchTarget = $targetByBranch->get($sourceLt->branch_id);

                if (! $branchTarget) {
                    $branchTarget = LeaveType::create([
                        'company_id' => $companyId,
                        'branch_id' => $sourceLt->branch_id,
                        'leave_type_group_id' => $targetGroupId,
                        'name' => $targetRep->name,
                        'slug' => LeaveType::uniqueSlug((string) $targetRep->name, $sourceLt->branch_id ? (int) $sourceLt->branch_id : null),
                        'leave_allocated' => $targetRep->leave_allocated ?? $sourceLt->leave_allocated,
                        'early_exit' => (bool) $targetRep->early_exit,
                        'gender' => $targetRep->gender ?: ($sourceLt->gender ?: 'all'),
                        'is_active' => (int) $targetRep->is_active,
                    ]);
                    $targetByBranch->put($sourceLt->branch_id, $branchTarget);
                }

                // 1. Re-point leave_requests_master
                if (Schema::hasTable('leave_requests_master')) {
                    $requestsMoved += DB::table('leave_requests_master')
                        ->where('leave_type_id', $sourceLt->id)
                        ->update(['leave_type_id' => $branchTarget->id]);
                }

                // 2. Safely merge employee_leave_types (prevent CASCADE delete & duplicate per employee)
                if (Schema::hasTable('employee_leave_types')) {
                    $sourceAllocs = DB::table('employee_leave_types')
                        ->where('leave_type_id', $sourceLt->id)
                        ->get();

                    foreach ($sourceAllocs as $alloc) {
                        $existingTarget = DB::table('employee_leave_types')
                            ->where('employee_id', $alloc->employee_id)
                            ->where('leave_type_id', $branchTarget->id)
                            ->first();

                        if ($existingTarget) {
                            $mergedDays = max((int) $existingTarget->days, (int) $alloc->days);
                            $mergedActive = ($existingTarget->is_active || $alloc->is_active) ? 1 : 0;
                            DB::table('employee_leave_types')
                                ->where('id', $existingTarget->id)
                                ->update([
                                    'days' => $mergedDays,
                                    'is_active' => $mergedActive,
                                    'updated_at' => now(),
                                ]);
                            DB::table('employee_leave_types')->where('id', $alloc->id)->delete();
                        } else {
                            DB::table('employee_leave_types')
                                ->where('id', $alloc->id)
                                ->update([
                                    'leave_type_id' => $branchTarget->id,
                                    'updated_at' => now(),
                                ]);
                        }
                        $allocationsMoved++;
                    }
                }

                // 3. Safely move leave_approvals
                if (Schema::hasTable('leave_approvals')) {
                    $approvalsMoved += DB::table('leave_approvals')
                        ->where('leave_type_id', $sourceLt->id)
                        ->update(['leave_type_id' => $branchTarget->id]);
                }

                // 4. Any other dynamic FK referencing leave_types
                foreach ($this->references() as $ref) {
                    if (in_array($ref['table'], ['leave_requests_master', 'employee_leave_types', 'leave_approvals'], true)) {
                        continue;
                    }
                    DB::table($ref['table'])
                        ->where($ref['column'], $sourceLt->id)
                        ->update([$ref['column'] => $branchTarget->id]);
                }

                // 5. Delete source leave_type row
                $sourceLt->delete();
            }

            if ($hasGroups) {
                $this->cleanupEmptyGroups($sourceLeaveTypes->pluck('leave_type_group_id')->filter()->unique());
            }

            return [
                'source_name' => $sourceName,
                'target_name' => $targetRep->name,
                'requests_moved' => $requestsMoved,
                'allocations_moved' => $allocationsMoved,
                'approvals_moved' => $approvalsMoved,
            ];
        });
    }

    private function cleanupEmptyGroups(Collection $groupIds): void
    {
        if ($groupIds->isEmpty() || ! Schema::hasTable('leave_type_groups')) {
            return;
        }
        $stillUsed = LeaveType::withoutGlobalScopes()
            ->whereIn('leave_type_group_id', $groupIds)
            ->pluck('leave_type_group_id')
            ->all();
        $orphans = $groupIds->diff($stillUsed);
        if ($orphans->isNotEmpty()) {
            LeaveTypeGroup::whereIn('id', $orphans)->delete();
        }
    }

    private function normalizeBaseName(string $name): string
    {
        $clean = trim((string) preg_replace('/\s*\([^)]*\)\s*/u', ' ', $name));
        $clean = str_replace(['VIP', 'vip', 'ៗ'], '', $clean);
        return mb_strtolower(trim($clean));
    }

    private function references(): array
    {
        if ($this->references !== null) {
            return $this->references;
        }
        $this->references = [];
        foreach (Schema::getTableListing() as $table) {
            foreach (Schema::getForeignKeys($table) as $fk) {
                if ($fk['foreign_table'] === 'leave_types' && $fk['foreign_columns'] === ['id'] && count($fk['columns']) === 1) {
                    $this->references[] = [
                        'table' => $table,
                        'column' => $fk['columns'][0],
                    ];
                }
            }
        }
        return $this->references;
    }
}
