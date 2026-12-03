<div class="notice-form-intro">
    <span class="notice-form-symbol"><i data-feather="file-text"></i></span>
    <div>
        <h5>{{ isset($noticeDetail) ? __('notice.edit_heading') : __('notice.create_heading') }}</h5>
        <p>{{ isset($noticeDetail) ? __('notice.edit_help') : __('notice.create_help') }}</p>
    </div>
</div>
<div class="notice-form-workspace">
    <div class="notice-form-main">
        <div class="notice-form-section">
            <div class="notice-form-section-heading"><i data-feather="edit-3"></i><h6>{{ __('notice.content_heading') }}</h6></div>
            <div class="notice-form-fields">
                <div class="notice-form-title-field">
                    <label for="title" class="form-label">{{ __('index.notice_title') }} <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="title" name="title" maxlength="255" aria-describedby="noticeTitleHelp" required value="{{ old('title', $noticeDetail->title ?? '') }}" autocomplete="off" placeholder="{{ __('notice.title_placeholder') }}">
                    <p id="noticeTitleHelp" class="notice-field-hint">{{ __('notice.title_help') }}</p>
                    @error('title')<div class="notice-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
            </div>
            <div class="notice-form-editor">
                <label for="noticeDescription" class="form-label">{{ __('index.notice_description') }} <span class="text-danger">*</span></label>
                <textarea class="form-control" name="description" id="noticeDescription" rows="12" aria-describedby="noticeDescriptionHelp" placeholder="{{ __('notice.description_placeholder') }}">{{ old('description', $noticeDetail->description ?? '') }}</textarea>
                <p id="noticeDescriptionHelp" class="notice-field-hint">{{ __('notice.description_help') }}</p>
                @error('description')<div class="notice-field-error" role="alert">{{ $message }}</div>@enderror
            </div>
        </div>
    </div>
    <aside class="notice-form-sidebar">
        <div class="notice-form-section">
            <div class="notice-form-section-heading"><i data-feather="users"></i><h6>{{ __('notice.recipients_heading') }}</h6></div>
            <div class="row g-3 mb-3">
                @if(!isset(auth()->user()->branch_id))
                    @php($selectedBranchIds = array_map('strval', (array) old('branch_ids', isset($noticeDetail) ? ($noticeDetail->branches->isNotEmpty() ? $noticeDetail->branches->modelKeys() : [$noticeDetail->branch_id]) : [])))
                    <div class="col-12 notice-branch-field">
                        <label for="branch_id" class="form-label">Branch <span class="text-danger">*</span></label>
                        <select class="form-select" id="branch_id" name="branch_ids[]" multiple required data-placeholder="{{ __('notice.branch_placeholder') }}">
                            @foreach($companyDetail?->branches ?? [] as $branch)
                                <option value="{{ $branch->id }}" @selected(in_array((string) $branch->id, $selectedBranchIds, true))>{{ $branch->name }}</option>
                            @endforeach
                        </select>
                        <p class="notice-field-hint">Choose one or more branches first. Department and office time choices will follow the selected branches.</p>
                        @error('branch_ids')<div class="notice-field-error" role="alert">{{ $message }}</div>@enderror
                        @error('branch_ids.*')<div class="notice-field-error" role="alert">{{ $message }}</div>@enderror
                    </div>
                @else
                    <input type="hidden" id="notice_default_branch_id" value="{{ auth()->user()->branch_id }}">
                @endif
                <div class="col-12">
                    @php($savedDepartmentIds = isset($noticeDetail) ? ((($hasNoticeDepartments ?? false) && $noticeDetail->departments->isNotEmpty()) ? $noticeDetail->departments->modelKeys() : array_filter([$noticeDetail->department_id])) : [])
                    @php($selectedDepartmentIds = array_map('strval', (array) old('department_ids', $savedDepartmentIds)))
                    <label for="department_ids" class="form-label">Department <span class="text-muted">(multi-select)</span></label>
                    <select class="form-select" id="department_ids" name="department_ids[]" multiple data-placeholder="Select one or more departments">
                        @foreach($companyDetail?->branches ?? [] as $branch)
                            <optgroup label="{{ $branch->name }}" data-branch-id="{{ $branch->id }}">
                                @foreach(($departments ?? collect())->where('branch_id', $branch->id) as $department)
                                    <option value="{{ $department->id }}" data-branch-id="{{ $department->branch_id }}" @selected(in_array((string) $department->id, $selectedDepartmentIds, true))>{{ $department->dept_name }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    @error('department_ids')<div class="notice-field-error" role="alert">{{ $message }}</div>@enderror
                    @error('department_ids.*')<div class="notice-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="col-12">
                    <label for="office_time_id" class="form-label">Office time <span class="text-muted">(optional)</span></label>
                    <select class="form-select" id="office_time_id" name="office_time_id">
                        <option value="">Any office time</option>
                        @foreach($officeTimes ?? [] as $officeTime)
                            <option value="{{ $officeTime->id }}" data-branch-id="{{ $officeTime->branch_id }}" @selected((string) old('office_time_id', $noticeDetail->office_time_id ?? '') === (string) $officeTime->id)>{{ $officeTime->shift }} ({{ substr($officeTime->opening_time, 0, 5) }}–{{ substr($officeTime->closing_time, 0, 5) }})</option>
                        @endforeach
                    </select>
                    @error('office_time_id')<div class="notice-field-error" role="alert">{{ $message }}</div>@enderror
                </div>
            </div>
            @if(!isset(auth()->user()->branch_id))
                <p class="notice-form-help">Employee list follows the selected branches, departments, and office time.</p>
            @endif
            <p class="notice-form-help">{{ __('notice.recipients_help') }}</p>
            <label for="notice" class="form-label">{{ __('notice.select_recipients') }} <span class="text-danger">*</span></label>
            <select class="form-select" id="notice" name="receiver[][notice_receiver_id]" multiple="multiple" required data-placeholder="{{ __('notice.select_recipients_placeholder') }}">
                @foreach($noticeDetail->noticeReceiversDetail ?? [] as $receiver)
                    @if($receiver->employee)<option value="{{ $receiver->notice_receiver_id }}" selected>{{ $receiver->employee->name }}</option>@endif
                @endforeach
            </select>
            <div class="notice-recipient-tools">
                <label class="notice-select-all" for="checkbox"><input type="checkbox" id="checkbox">{{ __('notice.all_recipients') }}</label>
                <span class="notice-selection-count" id="noticeRecipientCount" aria-live="polite"></span>
            </div>
            @error('receiver')<div class="notice-field-error" role="alert">{{ $message }}</div>@enderror
        </div>
        <div class="notice-form-section">
            <div class="notice-form-section-heading"><i data-feather="settings"></i><h6>{{ __('notice.publishing_heading') }}</h6></div>
            <p class="notice-form-help">{{ __('notice.publishing_help') }}</p>
            <label for="is_active" class="form-label">{{ __('index.status') }} <span class="text-danger">*</span></label>
            <select class="form-select" id="is_active" name="is_active" required>
                <option value="1" @selected((string) old('is_active', $noticeDetail->is_active ?? 1) === '1')>{{ __('index.active') }}</option>
                <option value="0" @selected((string) old('is_active', $noticeDetail->is_active ?? 1) === '0')>{{ __('index.inactive') }}</option>
            </select>
            <div class="notice-alert-option">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" id="send_work_alert" name="send_work_alert" value="1" @checked(old('send_work_alert', 1))>
                    <label class="form-check-label" for="send_work_alert">{{ __('notice.mobile_alert_label') }}</label>
                </div>
                <p class="notice-form-help">{{ __('index.send_work_alert_hint') }}</p>
            </div>
        </div>
    </aside>
</div>
<div class="notice-form-actions">
    <span class="notice-form-required">{{ __('notice.required_fields') }}</span>
    <div>
        @if(request('notice_modal') === '1')
            <button type="button" class="btn btn-outline-secondary" data-notice-cancel>{{ __('index.cancel') }}</button>
        @else
            <a class="btn btn-outline-secondary" href="{{ route('admin.notices.index') }}">{{ __('index.cancel') }}</a>
        @endif
        <button type="submit" class="btn btn-primary"><i data-feather="check"></i>{{ isset($noticeDetail) ? __('notice.save_changes') : __('notice.create_notice') }}</button>
    </div>
</div>
