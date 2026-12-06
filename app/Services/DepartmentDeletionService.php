<?php

namespace App\Services;

use App\Helpers\AppHelper;
use App\Models\Department;
use App\Models\DepartmentGroup;
use App\Models\Post;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DepartmentDeletionService
{
    private ?array $references = null;
    private ?array $postReferences = null;

    public function departments($id, bool $lock = false, bool $branchOnly = false): Collection
    {
        $department = Department::where('company_id', AppHelper::getAuthUserCompanyId())->findOrFail($id);

        return Department::where('company_id', $department->company_id)
            ->when($branchOnly, fn ($query) => $query->whereKey($department->id), function ($query) use ($department) {
                $query->where(function ($groupQuery) use ($department) {
                    if ($department->department_group_id) {
                        $groupQuery->where('department_group_id', $department->department_group_id);
                    } else {
                        $groupQuery->where('dept_name', $department->dept_name);
                    }
                });
            })->with('branch:id,name')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get();
    }

    public function preview(Collection $departments): array
    {
        $departmentIds = $departments->pluck('id')->all();
        $posts = Post::withoutGlobalScopes()->whereIn('dept_id', $departmentIds)
            ->orderBy('post_name')->get(['id', 'post_name', 'dept_id', 'is_active']);
        $postIds = $posts->pluck('id')->all();
        $assignedPositions = DB::table('users')->whereIn('post_id', $postIds)
            ->select('post_id')->selectRaw('COUNT(*) as assignments')->groupBy('post_id')->pluck('assignments', 'post_id');
        $branches = $departments->keyBy('id');
        $blockers = [];

        // Include inactive and soft-deleted employees because their assignments still exist.
        if (Schema::hasTable('users')) {
            $employees = DB::table('users')->where(function ($query) use ($departmentIds, $postIds) {
                $query->whereIn('department_id', $departmentIds)->orWhereIn('post_id', $postIds);
            })->count();
            if ($employees) {
                $blockers[] = ['label' => __('index.department_employee_links'), 'count' => $employees, 'can_unlink' => false];
            }
        }

        $tables = [];
        foreach ($this->references() as $reference) {
            $ids = $reference['target'] === 'departments' ? $departmentIds : $postIds;
            if ($ids) {
                $tables[$reference['table']][] = [$reference['column'], $ids, $reference['nullable']];
            }
        }
        foreach ($tables as $table => $columns) {
            $count = DB::table($table)->where(function ($query) use ($columns) {
                foreach ($columns as [$column, $ids]) {
                    $query->orWhereIn($column, $ids);
                }
            })->count();
            if ($count) {
                $requiredColumns = array_filter($columns, fn ($column) => !$column[2]);
                $requiredLinks = $requiredColumns && DB::table($table)->where(function ($query) use ($requiredColumns) {
                    foreach ($requiredColumns as [$column, $ids]) {
                        $query->orWhereIn($column, $ids);
                    }
                })->exists();
                $blockers[] = ['label' => Str::headline($table), 'count' => $count, 'can_unlink' => !$requiredLinks];
            }
        }

        return [
            'name' => $departments->first()->dept_name,
            'departments_count' => $departments->count(),
            'branches' => $departments->pluck('branch.name')->filter()->unique()->values()->all(),
            'assignments' => $departments->map(function ($department) {
                $employeeCount = DB::table('users')->where('department_id', $department->id)->count();
                return [
                    'id' => $department->id,
                    'branch' => $department->branch?->name ?? __('index.not_available'),
                    'employee_count' => $employeeCount,
                    'delete_url' => route('admin.departments.delete', ['id' => $department->id, 'scope' => 'branch']),
                ];
            })->values()->all(),
            'positions' => $posts->map(fn ($post) => [
                'id' => $post->id,
                'name' => $post->post_name,
                'branch' => $branches->get($post->dept_id)?->branch?->name,
                'active' => (bool) $post->is_active,
                'assigned_employees' => (int) ($assignedPositions[$post->id] ?? 0),
                'assignment_url' => route('admin.departments.position-assignment', ['position' => $post->id]),
            ])->values()->all(),
            'positions_count' => $posts->count(),
            'blockers' => $blockers,
            'merge_targets' => $this->mergeTargets($departments),
        ];
    }

    public function mergeTargets(Collection $sourceDepartments): array
    {
        $first = $sourceDepartments->first();
        if (! $first) {
            return [];
        }

        $companyId = $first->company_id;
        $sourceIds = $sourceDepartments->pluck('id')->all();
        $sourceGroupIds = $sourceDepartments->pluck('department_group_id')->filter()->unique()->all();
        $sourceBaseName = mb_strtolower(trim((string) preg_replace('/\s*\([^)]*\)\s*$/u', '', (string) $first->dept_name)));

        $candidates = Department::withoutGlobalScopes()
            ->with('branch:id,name')
            ->where('company_id', $companyId)
            ->whereNotIn('id', $sourceIds)
            ->when(! empty($sourceGroupIds), fn ($q) => $q->where(function ($sub) use ($sourceGroupIds) {
                $sub->whereNull('department_group_id')
                    ->orWhereNotIn('department_group_id', $sourceGroupIds);
            }))
            ->orderByDesc('is_active')
            ->orderBy('dept_name')
            ->get(['id', 'dept_name', 'branch_id', 'department_group_id', 'is_active']);

        if ($candidates->isEmpty()) {
            return [];
        }

        $empCountsByDept = DB::table('users')
            ->whereIn('department_id', $candidates->pluck('id'))
            ->select('department_id')
            ->selectRaw('COUNT(*) as cnt')
            ->groupBy('department_id')
            ->pluck('cnt', 'department_id');

        $grouped = $candidates->groupBy(function ($d) {
            return $d->department_group_id
                ? 'g:' . $d->department_group_id
                : 'n:' . mb_strtolower(trim((string) $d->dept_name));
        });

        return $grouped->map(function (Collection $group) use ($empCountsByDept, $sourceBaseName) {
            $rep = $group->first();
            $targetNameLower = mb_strtolower(trim((string) $rep->dept_name));
            $targetBaseName = mb_strtolower(trim((string) preg_replace('/\s*\([^)]*\)\s*$/u', '', (string) $rep->dept_name)));
            $branches = $group->pluck('branch.name')->filter()->unique()->values()->all();
            $empCount = $group->sum(fn ($d) => (int) ($empCountsByDept[$d->id] ?? 0));
            $isActive = $group->contains(fn ($d) => (int) $d->is_active === 1);

            $suggested = $sourceBaseName !== '' && (
                $targetNameLower === $sourceBaseName
                || $targetBaseName === $sourceBaseName
                || str_contains($sourceBaseName, $targetNameLower)
                || str_contains($targetNameLower, $sourceBaseName)
            );

            return [
                'id' => $rep->id,
                'name' => $rep->dept_name,
                'is_active' => $isActive,
                'branches' => $branches,
                'branches_count' => count($branches),
                'employees_count' => $empCount,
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

    public function delete($id, bool $removePositions, bool $unlinkRecords = false, bool $branchOnly = false): void
    {
        DB::transaction(function () use ($id, $removePositions, $unlinkRecords, $branchOnly) {
            $departments = $this->departments($id, true, $branchOnly);
            $preview = $this->preview($departments);
            if (collect($preview['blockers'])->contains(fn ($blocker) => !$unlinkRecords || !$blocker['can_unlink'])) {
                throw ValidationException::withMessages(['department' => __('index.department_delete_reassign')]);
            }
            if ($preview['positions_count'] && !$removePositions) {
                throw ValidationException::withMessages(['remove_positions' => __('index.department_delete_positions_required')]);
            }
            if ($unlinkRecords) {
                $departmentIds = $departments->pluck('id')->all();
                $postIds = array_column($preview['positions'], 'id');
                foreach ($this->references() as $reference) {
                    if (!$reference['nullable']) {
                        continue;
                    }
                    $ids = $reference['target'] === 'departments' ? $departmentIds : $postIds;
                    if ($ids) {
                        DB::table($reference['table'])->whereIn($reference['column'], $ids)->update([$reference['column'] => null]);
                    }
                }
            }
            if ($removePositions) {
                Post::withoutGlobalScopes()->whereIn('dept_id', $departments->pluck('id'))->delete();
            }
            foreach ($departments as $department) {
                $department->delete();
            }
            $groupIds = $departments->pluck('department_group_id')->filter()->unique();
            if ($groupIds->isNotEmpty() && !DB::table('departments')->whereIn('department_group_id', $groupIds)->exists()) {
                DepartmentGroup::whereIn('id', $groupIds)->delete();
            }
        });
    }

    public function mergeAndDelete($id, int $targetDepartmentId, bool $branchOnly = false): array
    {
        return DB::transaction(function () use ($id, $targetDepartmentId, $branchOnly) {
            $sourceDepartments = $this->departments($id, true, $branchOnly);
            $sourceFirst = $sourceDepartments->first();
            $companyId = $sourceFirst->company_id;
            $sourceIds = $sourceDepartments->pluck('id')->all();
            $sourceName = $sourceFirst->dept_name;

            $targetRep = Department::withoutGlobalScopes()
                ->where('company_id', $companyId)
                ->lockForUpdate()
                ->findOrFail($targetDepartmentId);

            if (in_array($targetRep->id, $sourceIds, true)) {
                throw ValidationException::withMessages(['merge_target_id' => __('index.department_merge_same_target')]);
            }

            $hasGroups = Schema::hasTable('department_groups') && Schema::hasColumn('departments', 'department_group_id');
            $targetGroupId = null;

            if ($hasGroups) {
                if ($targetRep->department_group_id && $sourceDepartments->contains('department_group_id', $targetRep->department_group_id)) {
                    throw ValidationException::withMessages(['merge_target_id' => __('index.department_merge_same_target')]);
                }

                if (! $targetRep->department_group_id) {
                    $group = DepartmentGroup::create([
                        'company_id' => $companyId,
                        'dept_name' => $targetRep->dept_name,
                        'slug' => Str::slug($targetRep->dept_name),
                        'address' => $targetRep->address,
                        'phone' => $targetRep->phone,
                        'is_active' => $targetRep->is_active,
                    ]);
                    Department::withoutGlobalScopes()
                        ->where('company_id', $companyId)
                        ->where('dept_name', $targetRep->dept_name)
                        ->update(['department_group_id' => $group->id]);
                    $targetRep->department_group_id = $group->id;
                }
                $targetGroupId = $targetRep->department_group_id;
            } else {
                if (mb_strtolower(trim($targetRep->dept_name)) === mb_strtolower(trim($sourceName)) && ! $branchOnly) {
                    throw ValidationException::withMessages(['merge_target_id' => __('index.department_merge_same_target')]);
                }
            }

            $targetBranchMap = Department::withoutGlobalScopes()
                ->where('company_id', $companyId)
                ->when(
                    $hasGroups && $targetGroupId,
                    fn ($q) => $q->where('department_group_id', $targetGroupId),
                    fn ($q) => $q->where('dept_name', $targetRep->dept_name)
                )
                ->lockForUpdate()
                ->get()
                ->keyBy('branch_id');

            $employeesMoved = 0;
            $positionsMoved = 0;
            $positionsMerged = 0;
            $recordsUpdated = 0;

            foreach ($sourceDepartments as $sourceDept) {
                $branchTarget = $targetBranchMap->get($sourceDept->branch_id);

                if (! $branchTarget) {
                    $safeHeadId = null;
                    if ($sourceDept->dept_head_id) {
                        $headUsedElsewhere = Department::withoutGlobalScopes()
                            ->where('dept_head_id', $sourceDept->dept_head_id)
                            ->where('id', '!=', $sourceDept->id)
                            ->exists();
                        if (! $headUsedElsewhere) {
                            $safeHeadId = $sourceDept->dept_head_id;
                        }
                    }

                    $branchTarget = Department::create([
                        'company_id' => $companyId,
                        'branch_id' => $sourceDept->branch_id,
                        'department_group_id' => $targetGroupId,
                        'dept_name' => $targetRep->dept_name,
                        'slug' => $targetRep->slug ?: Str::slug($targetRep->dept_name),
                        'address' => $targetRep->address ?: $sourceDept->address,
                        'phone' => $targetRep->phone ?: $sourceDept->phone,
                        'dept_head_id' => $safeHeadId,
                        'is_active' => $targetRep->is_active,
                    ]);
                    $targetBranchMap->put($sourceDept->branch_id, $branchTarget);
                } elseif (! $branchTarget->dept_head_id && $sourceDept->dept_head_id) {
                    $headUsedElsewhere = Department::withoutGlobalScopes()
                        ->where('dept_head_id', $sourceDept->dept_head_id)
                        ->where('id', '!=', $sourceDept->id)
                        ->exists();
                    if (! $headUsedElsewhere) {
                        $branchTarget->update(['dept_head_id' => $sourceDept->dept_head_id]);
                    }
                }

                // 1. Merge or move Positions (Posts)
                [$movedPos, $mergedPos, $posRefsUpdated] = $this->mergeDepartmentPositions($sourceDept->id, $branchTarget->id, $branchTarget->branch_id);
                $positionsMoved += $movedPos;
                $positionsMerged += $mergedPos;
                $recordsUpdated += $posRefsUpdated;

                // 2. Move Users (including soft-deleted/inactive users)
                $employeesMoved += DB::table('users')
                    ->where('department_id', $sourceDept->id)
                    ->update(['department_id' => $branchTarget->id]);

                // 3. Move Pivot & Direct & JSON Department References
                $recordsUpdated += $this->migrateDepartmentReferences($sourceDept, $branchTarget);

                // 4. Delete source department row
                $sourceDept->delete();
            }

            if ($hasGroups) {
                $sourceGroupIds = $sourceDepartments->pluck('department_group_id')->filter()->unique();
                if ($sourceGroupIds->isNotEmpty()) {
                    $stillUsed = Department::withoutGlobalScopes()
                        ->whereIn('department_group_id', $sourceGroupIds)
                        ->pluck('department_group_id')
                        ->all();
                    $orphanGroupIds = $sourceGroupIds->diff($stillUsed);
                    if ($orphanGroupIds->isNotEmpty()) {
                        DepartmentGroup::whereIn('id', $orphanGroupIds)->delete();
                    }
                }
            }

            return [
                'source_name' => $sourceName,
                'target_name' => $targetRep->dept_name,
                'employees_moved' => $employeesMoved,
                'positions_moved' => $positionsMoved,
                'positions_merged' => $positionsMerged,
                'records_updated' => $recordsUpdated,
            ];
        });
    }

    private function mergeDepartmentPositions(int $sourceDeptId, int $targetDeptId, ?int $targetBranchId): array
    {
        $sourcePosts = Post::withoutGlobalScopes()->where('dept_id', $sourceDeptId)->lockForUpdate()->get();
        $targetPostsByName = Post::withoutGlobalScopes()
            ->where('dept_id', $targetDeptId)
            ->lockForUpdate()
            ->get()
            ->keyBy(fn ($p) => mb_strtolower(trim((string) $p->post_name)));

        $moved = 0;
        $merged = 0;
        $refsUpdated = 0;

        foreach ($sourcePosts as $oldPost) {
            $key = mb_strtolower(trim((string) $oldPost->post_name));
            $existingTarget = $targetPostsByName->get($key);

            if ($existingTarget) {
                $refsUpdated += DB::table('users')
                    ->where('post_id', $oldPost->id)
                    ->update(['post_id' => $existingTarget->id]);

                foreach ($this->postReferences() as $ref) {
                    $refsUpdated += DB::table($ref['table'])
                        ->where($ref['column'], $oldPost->id)
                        ->update([$ref['column'] => $existingTarget->id]);
                }

                $oldPost->delete();
                $merged++;
            } else {
                $oldPost->dept_id = $targetDeptId;
                if ($targetBranchId) {
                    $oldPost->branch_id = $targetBranchId;
                }
                $oldPost->save();
                $targetPostsByName->put($key, $oldPost);
                $moved++;
            }
        }

        return [$moved, $merged, $refsUpdated];
    }

    private function migrateDepartmentReferences(Department $sourceDept, Department $targetDept): int
    {
        $updated = 0;
        $sourceId = (int) $sourceDept->id;
        $targetId = (int) $targetDept->id;

        // Pivot tables where duplicate (foreign_id, department_id) pairs must be deduplicated
        $pivotTables = [
            'bonus_departments' => 'bonus_id',
            'complaint_departments' => 'complaint_id',
            'event_departments' => 'event_id',
            'leave_approval_departments' => 'leave_approval_id',
            'meeting_departments' => 'meeting_id',
            'over_time_departments' => 'over_time_setting_id',
            'salary_group_departments' => 'salary_group_id',
            'training_departments' => 'training_id',
            'warning_departments' => 'warning_id',
        ];

        $handledTables = ['users' => true, 'posts' => true];

        foreach ($pivotTables as $table => $parentCol) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'department_id')) {
                continue;
            }
            $handledTables[$table] = true;

            if (Schema::hasColumn($table, $parentCol)) {
                $existingParentIds = DB::table($table)
                    ->where('department_id', $targetId)
                    ->pluck($parentCol)
                    ->all();
                if (! empty($existingParentIds)) {
                    $updated += DB::table($table)
                        ->where('department_id', $sourceId)
                        ->whereIn($parentCol, $existingParentIds)
                        ->delete();
                }
            }

            $updated += DB::table($table)
                ->where('department_id', $sourceId)
                ->update(['department_id' => $targetId]);
        }

        // All direct foreign-key references to departments.id
        foreach ($this->references() as $ref) {
            if ($ref['target'] !== 'departments' || isset($handledTables[$ref['table']])) {
                continue;
            }
            $updated += DB::table($ref['table'])
                ->where($ref['column'], $sourceId)
                ->update([$ref['column'] => $targetId]);
        }

        // Additional non-FK department_id columns
        $nonFkDepartmentColumns = [
            'daily_entries' => 'department_id',
            'daily_record_categories' => 'department_id',
            'daily_task_assignments' => 'department_id',
            'payroll_queue_sessions' => 'department_id',
            'certificates' => 'department_id',
            'staff_requests' => 'department_id',
        ];

        foreach ($nonFkDepartmentColumns as $table => $col) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $col)) {
                continue;
            }
            $payload = [$col => $targetId];
            if ($table === 'staff_requests' && Schema::hasColumn($table, 'department_name')) {
                $payload['department_name'] = $targetDept->dept_name;
            }
            $updated += DB::table($table)->where($col, $sourceId)->update($payload);
        }

        // JSON department_ids arrays
        $jsonColumns = [
            ['telegram_notification_rules', 'department_ids'],
            ['telegram_groups', 'department_ids'],
            ['projects', 'department_ids'],
            ['flash_views', 'department_ids'],
            ['home_highlights', 'department_ids'],
            ['social_posts', 'audience_department_ids'],
        ];

        foreach ($jsonColumns as [$table, $col]) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $col)) {
                continue;
            }
            $rows = DB::table($table)
                ->whereNotNull($col)
                ->where(function ($q) use ($col, $sourceId) {
                    $q->whereJsonContains($col, $sourceId)
                        ->orWhereJsonContains($col, (string) $sourceId);
                })
                ->get(['id', $col]);

            foreach ($rows as $row) {
                $arr = json_decode((string) $row->{$col}, true);
                if (! is_array($arr)) {
                    continue;
                }
                $newArr = array_values(array_unique(array_map(function ($val) use ($sourceId, $targetId) {
                    return (int) $val === $sourceId ? $targetId : (int) $val;
                }, $arr)));

                DB::table($table)->where('id', $row->id)->update([$col => json_encode($newArr)]);
                $updated++;
            }
        }

        return $updated;
    }

    private function references(): array
    {
        if ($this->references !== null) {
            return $this->references;
        }
        $this->references = [];
        foreach (Schema::getTableListing() as $table) {
            if (in_array($table, ['posts', 'users'], true)) {
                continue;
            }
            $columns = null;
            foreach (Schema::getForeignKeys($table) as $foreignKey) {
                if (in_array($foreignKey['foreign_table'], ['departments', 'posts'], true)
                    && $foreignKey['foreign_columns'] === ['id'] && count($foreignKey['columns']) === 1) {
                    $columns ??= collect(Schema::getColumns($table))->keyBy('name');
                    $this->references[] = [
                        'table' => $table, 'column' => $foreignKey['columns'][0], 'target' => $foreignKey['foreign_table'],
                        'nullable' => (bool) ($columns->get($foreignKey['columns'][0])['nullable'] ?? false),
                    ];
                }
            }
        }
        return $this->references;
    }

    private function postReferences(): array
    {
        if ($this->postReferences !== null) {
            return $this->postReferences;
        }
        $this->postReferences = [];
        foreach (Schema::getTableListing() as $table) {
            if ($table === 'users') {
                continue;
            }
            foreach (Schema::getForeignKeys($table) as $foreignKey) {
                if ($foreignKey['foreign_table'] === 'posts'
                    && $foreignKey['foreign_columns'] === ['id'] && count($foreignKey['columns']) === 1) {
                    $this->postReferences[] = [
                        'table' => $table,
                        'column' => $foreignKey['columns'][0],
                    ];
                }
            }
        }
        return $this->postReferences;
    }
}
