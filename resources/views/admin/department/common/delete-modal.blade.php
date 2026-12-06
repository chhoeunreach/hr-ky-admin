<div class="modal fade" id="departmentDeleteModal" tabindex="-1" aria-labelledby="departmentDeleteTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="departmentDeleteTitle">{{ __('index.are_you_sure_delete_department') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('index.close') }}"></button>
            </div>
            <div class="modal-body">
                <p id="departmentDeleteLoading" role="status">{{ __('index.loading') }}</p>
                <div class="alert alert-danger" id="departmentDeleteError" role="alert" hidden></div>
                <div id="departmentDeleteDetails" hidden>
                    <h6 id="departmentDeleteName"></h6>
                    <p class="text-muted small" id="departmentDeleteScope"></p>
                    <div class="d-flex flex-wrap gap-1 mb-3" id="departmentDeleteBranches"></div>
                    <p class="small text-muted" id="departmentDeleteBranchScopeHelp" hidden>{{ __('index.department_delete_branch_scope_help') }}</p>

                    {{-- Safe Merge vs Direct Delete Mode --}}
                    <div class="border border-primary-subtle rounded p-3 mb-3" style="background-color: #f8fbff;" id="departmentDeleteActionBox">
                        <div class="fw-semibold text-primary mb-2">{{ __('index.department_merge_mode_title') }}</div>
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="radio" name="department_delete_mode" id="departmentDeleteModeMerge" value="merge">
                            <label class="form-check-label fw-semibold" for="departmentDeleteModeMerge">
                                {{ __('index.department_merge_mode_merge') }}
                            </label>
                        </div>
                        <div class="ms-4 mb-2" id="departmentDeleteMergeTargetWrap" hidden>
                            <label class="form-label small fw-semibold mb-1" for="departmentDeleteMergeTarget">
                                {{ __('index.department_merge_select_target') }} <span class="text-danger">*</span>
                            </label>
                            <select class="form-select" id="departmentDeleteMergeTarget"></select>
                            <div class="alert alert-info py-2 px-3 small mt-2 mb-1" id="departmentDeleteMergeSummary" hidden></div>
                            <div class="form-text text-primary mt-1">{{ __('index.department_merge_help') }}</div>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="department_delete_mode" id="departmentDeleteModeDirect" value="direct">
                            <label class="form-check-label" for="departmentDeleteModeDirect">
                                {{ __('index.department_merge_mode_delete') }}
                            </label>
                        </div>
                    </div>

                    <div class="border border-danger-subtle rounded p-3 mb-3 bg-light" id="departmentDeleteConfirmNameWrap">
                        <label class="form-label fw-semibold mb-1" for="departmentDeleteConfirmName">{{ __('index.department_delete_type_name') }}</label>
                        <input type="text" class="form-control" id="departmentDeleteConfirmName" autocomplete="off" spellcheck="false">
                        <div class="form-text" id="departmentDeleteConfirmNameHelp"></div>
                    </div>

                    <div id="departmentDeleteDirectSection">
                        <div class="border rounded p-3 mb-3 bg-light" id="departmentDeleteCorrections" hidden>
                            <h6>{{ __('index.department_delete_correct_title') }}</h6>
                            <p class="small text-muted mb-2">{{ __('index.department_delete_correct_help') }}</p>
                        </div>
                        <h6>{{ __('index.department_delete_positions') }} <span class="badge bg-light text-dark" id="departmentDeletePositionCount"></span></h6>
                        <ul class="list-group mb-3" id="departmentDeletePositions"></ul>
                        <div class="alert alert-warning" id="departmentDeleteBlockers" hidden>
                            <strong>{{ __('index.department_delete_blockers') }}</strong>
                            <ul class="mb-2 mt-2" id="departmentDeleteBlockerList"></ul>
                            <p class="mb-0">{{ __('index.department_delete_reassign') }}</p>
                        </div>
                        <div class="border rounded p-3 mb-3" id="departmentDeleteUnlinkOption" hidden>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="departmentDeleteUnlinkRecords">
                                <label class="form-check-label fw-semibold" for="departmentDeleteUnlinkRecords">{{ __('index.department_delete_unlink') }} <span class="badge bg-light text-dark" id="departmentDeleteUnlinkCount"></span></label>
                            </div>
                            <p class="small text-muted mb-0 mt-2">{{ __('index.department_delete_unlink_help') }}</p>
                        </div>
                        <div class="form-check mb-2" id="departmentDeleteRemoveOption" hidden>
                            <input class="form-check-input" type="checkbox" id="departmentDeleteRemovePositions">
                            <label class="form-check-label" for="departmentDeleteRemovePositions">{{ __('index.department_delete_remove_positions') }}</label>
                        </div>
                        <p class="text-muted small" id="departmentDeletePermission" hidden>{{ __('index.department_delete_permission') }}</p>
                        <p class="text-muted small mb-0">{{ __('index.department_delete_confirm') }}</p>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <div class="d-flex flex-wrap gap-2 w-100" id="departmentDeleteFooterCorrections" hidden>
                    <button type="button" class="btn btn-outline-primary btn-sm" id="departmentDeleteCorrectEmployees" hidden>{{ __('index.department_delete_correct_employees') }}</button>
                    <button type="button" class="btn btn-outline-primary btn-sm" id="departmentDeleteCorrectPositions" hidden>{{ __('index.department_delete_correct_positions') }}</button>
                </div>
                <button type="button" class="btn btn-outline-primary me-auto" id="departmentDeleteRefresh">{{ __('index.department_delete_refresh') }}</button>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('index.cancel') }}</button>
                <button type="button" class="btn btn-danger" id="departmentDeleteConfirm" disabled>{{ __('index.department_delete_button') }}</button>
            </div>
        </div>
    </div>
</div>
@php
    $departmentDeleteMessages = [
        'scope' => __('index.department_delete_scope'),
        'empty' => __('index.department_delete_none'),
        'inactive' => __('index.inactive'),
        'failed' => __('index.department_delete_failed'),
        'move' => __('index.department_position_move'),
        'department' => __('index.select_department'),
        'save' => __('index.save'),
        'cancel' => __('index.cancel'),
        'employeesFirst' => __('index.department_position_employees_first'),
        'noDepartments' => __('index.department_position_no_destinations'),
        'canUnlink' => __('index.department_delete_can_unlink'),
        'confirmNameHelp' => __('index.department_delete_type_name_help', ['name' => ':name']),
        'removeBranch' => __('index.department_delete_remove_branch'),
        'branchEmployees' => __('index.department_delete_branch_employees', ['count' => ':count']),
        'deleteButton' => __('index.department_delete_button'),
        'mergeButton' => __('index.department_merge_button'),
        'mergePlaceholder' => __('index.department_merge_target_placeholder'),
        'mergeSuggested' => __('index.department_merge_suggested'),
        'mergeAutoSummary' => __('index.department_merge_auto_summary', ['employees' => ':employees', 'positions' => ':positions', 'records' => ':records']),
    ];
@endphp
<script type="application/json" id="departmentDeleteMessages">@json($departmentDeleteMessages)</script>
