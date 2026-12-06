<div class="modal fade" id="leaveTypeDeleteModal" tabindex="-1" aria-labelledby="leaveTypeDeleteTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="leaveTypeDeleteTitle">{{ __('index.delete_leave_type') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('index.close') }}"></button>
            </div>
            <div class="modal-body">
                <p id="leaveTypeDeleteLoading" role="status">{{ __('index.loading') }}</p>
                <div class="alert alert-danger" id="leaveTypeDeleteError" role="alert" hidden></div>
                <div id="leaveTypeDeleteDetails" hidden>
                    <h6 id="leaveTypeDeleteName" class="fw-bold"></h6>
                    <p class="text-muted small" id="leaveTypeDeleteScope"></p>
                    <div class="d-flex flex-wrap gap-2 mb-3" id="leaveTypeDeleteBranches"></div>

                    {{-- Safe Merge vs Direct Delete --}}
                    <div class="border border-primary-subtle rounded p-3 mb-3" style="background-color: #f8fbff;">
                        <div class="fw-semibold text-primary mb-2">{{ __('index.leave_type_merge_mode_title') }}</div>
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="radio" name="leave_type_delete_mode" id="leaveTypeDeleteModeMerge" value="merge">
                            <label class="form-check-label fw-semibold" for="leaveTypeDeleteModeMerge">
                                {{ __('index.leave_type_merge_mode_merge') }}
                            </label>
                        </div>
                        <div class="ms-4 mb-2" id="leaveTypeDeleteMergeTargetWrap" hidden>
                            <label class="form-label small fw-semibold mb-1" for="leaveTypeDeleteMergeTarget">
                                {{ __('index.leave_type_merge_select_target') }} <span class="text-danger">*</span>
                            </label>
                            <select class="form-select" id="leaveTypeDeleteMergeTarget"></select>
                            <div class="alert alert-info py-2 px-3 small mt-2 mb-1" id="leaveTypeDeleteMergeSummary" hidden></div>
                            <div class="form-text text-primary mt-1">{{ __('index.leave_type_merge_help') }}</div>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="leave_type_delete_mode" id="leaveTypeDeleteModeDirect" value="direct">
                            <label class="form-check-label" for="leaveTypeDeleteModeDirect">
                                {{ __('index.leave_type_merge_mode_delete') }}
                            </label>
                        </div>
                    </div>

                    <div class="border border-danger-subtle rounded p-3 mb-3 bg-light" id="leaveTypeDeleteConfirmNameWrap">
                        <label class="form-label fw-semibold mb-1" for="leaveTypeDeleteConfirmName">{{ __('index.leave_type_delete_type_name') }}</label>
                        <input type="text" class="form-control" id="leaveTypeDeleteConfirmName" autocomplete="off" spellcheck="false">
                        <div class="form-text" id="leaveTypeDeleteConfirmNameHelp"></div>
                    </div>

                    <div id="leaveTypeDeleteDirectSection">
                        <div class="alert alert-warning mb-0" id="leaveTypeDeleteBlockers" hidden>
                            <strong>{{ __('index.department_delete_blockers') }}</strong>
                            <ul class="mb-0 mt-2" id="leaveTypeDeleteBlockerList"></ul>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-primary me-auto" id="leaveTypeDeleteRefresh">{{ __('index.department_delete_refresh') }}</button>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('index.cancel') }}</button>
                <button type="button" class="btn btn-danger" id="leaveTypeDeleteConfirm" disabled>{{ __('index.delete') }}</button>
            </div>
        </div>
    </div>
</div>
@php
    $leaveTypeDeleteMessages = [
        'scope' => __('index.leave_type_delete_scope'),
        'failed' => __('index.leave_type_delete_failed'),
        'confirmNameHelp' => __('index.department_delete_type_name_help', ['name' => ':name']),
        'removeBranch' => __('index.department_delete_remove_branch'),
        'requestsCount' => __('index.leave_type_requests_count', ['count' => ':count']),
        'deleteButton' => __('index.delete'),
        'mergeButton' => __('index.leave_type_merge_button'),
        'mergePlaceholder' => __('index.leave_type_merge_target_placeholder'),
        'mergeSuggested' => __('index.department_merge_suggested'),
        'mergeAutoSummary' => __('index.leave_type_merge_auto_summary', ['requests' => ':requests', 'allocations' => ':allocations', 'approvals' => ':approvals']),
    ];
@endphp
<script type="application/json" id="leaveTypeDeleteMessages">@json($leaveTypeDeleteMessages)</script>
