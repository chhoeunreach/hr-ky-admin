@extends('layouts.master')

@section('title', __('index.telegram_scheduled_reports'))

@section('button')
    @can('create_telegram_schedule')
        <a href="{{ route('admin.telegram-schedules.create') }}" data-open-telegram-schedule-modal data-telegram-schedule-modal-title="{{ __('index.add_telegram_schedule') }}">
            <button class="btn btn-sm btn-primary">
                <i class="link-icon" data-feather="plus"></i> {{ __('index.add_telegram_schedule') }}
            </button>
        </a>
    @endcan
@endsection

@section('main-content')
    <section class="content">
        @include('admin.section.flash_message')
        @include('admin.telegramSchedule.common.breadcrumb', ['title' => __('index.telegram_scheduled_reports')])

        {{-- Nav Tabs --}}
        @include('admin.telegramGroup.common.nav-tabs')

        @php
            $locale = app()->getLocale() === 'km' ? 'km' : 'en';
            $hasScheduleFilters = collect($filterParameters ?? [])
                ->except(['search', 'per_page', 'page'])
                ->filter(fn ($value) => is_array($value) ? count(array_filter($value)) > 0 : ($value !== null && $value !== ''))
                ->isNotEmpty();

            $weekDayShort = [
                1 => __('index.day_mon_short'),
                2 => __('index.day_tue_short'),
                3 => __('index.day_wed_short'),
                4 => __('index.day_thu_short'),
                5 => __('index.day_fri_short'),
                6 => __('index.day_sat_short'),
                7 => __('index.day_sun_short'),
            ];
        @endphp

        {{-- Directory Filter Panel --}}
        <div class="directory-filter-panel mb-4">
            @include('admin.section.directory-filter-heading', ['directoryCollapse' => 'telegramScheduleFilterCollapse', 'directoryExpanded' => $hasScheduleFilters])
            <div id="telegramScheduleFilterCollapse" class="collapse{{ $hasScheduleFilters ? ' show' : '' }}">
                <form class="forms-sample directory-filter-form" action="{{ route('admin.telegram-schedules.index') }}" id="telegramScheduleFilterForm" method="get">
                    <input type="hidden" id="search" name="search" value="{{ $filterParameters['search'] ?? '' }}">
                    <input type="hidden" id="schedule_per_page_hidden" name="per_page" value="{{ $filterParameters['per_page'] ?? '10' }}">
                    <div class="row g-3 align-items-end">
                        <div class="col-xl-4 col-md-6">
                            <label for="report_type" class="form-label">{{ __('index.report_type') }}</label>
                            <select class="form-control select2-basic" id="report_type" name="report_type">
                                <option value="">-- {{ __('index.all_report_types') }} --</option>
                                @foreach($reportTypes as $rKey => $rLabels)
                                    <option value="{{ $rKey }}" {{ ($filterParameters['report_type'] ?? '') === $rKey ? 'selected' : '' }}>
                                        {{ $rLabels[$locale] ?? $rLabels['en'] }} ({{ $rLabels['en'] }})
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-xl-3 col-md-6">
                            <label for="schedule_type" class="form-label">{{ __('index.schedule_type') }}</label>
                            <select class="form-control select2-basic" id="schedule_type" name="schedule_type">
                                <option value="">-- {{ __('index.all_schedule_types') }} --</option>
                                @foreach($scheduleTypes as $sKey => $sLabels)
                                    <option value="{{ $sKey }}" {{ ($filterParameters['schedule_type'] ?? '') === $sKey ? 'selected' : '' }}>
                                        {{ $sLabels[$locale] ?? $sLabels['en'] }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-xl-3 col-md-6">
                            <label for="is_active" class="form-label">{{ __('index.status') }}</label>
                            <select class="form-control select2-basic" id="is_active" name="is_active">
                                <option value="">{{ __('index.all') }} {{ __('index.status') }}</option>
                                <option value="1" {{ (string)($filterParameters['is_active'] ?? '') === '1' ? 'selected' : '' }}>{{ __('index.active') }}</option>
                                <option value="0" {{ (string)($filterParameters['is_active'] ?? '') === '0' ? 'selected' : '' }}>{{ __('index.inactive') }}</option>
                            </select>
                        </div>
                    </div>

                    @include('admin.section.directory-filter-actions', ['directoryResetUrl' => route('admin.telegram-schedules.index')])
                </form>
            </div>
        </div>

        {{-- Schedules Table Card --}}
        <div id="telegramScheduleListSection">
            <div class="card border-0 shadow-sm" style="border-radius: 12px; overflow: hidden; border: 1px solid #e2e8f0 !important;">
                @include('admin.section.directory-toolbar', [
                    'directoryTable' => 'telegramScheduleTable',
                    'directoryForm' => 'telegramScheduleFilterForm',
                    'directorySearch' => 'telegramScheduleListSearch',
                    'directoryRecords' => $schedules,
                    'directoryTitle' => __('index.telegram_scheduled_reports'),
                    'directoryIcon' => 'clock',
                    'directoryPermission' => 'create_telegram_schedule',
                    'directoryAddUrl' => route('admin.telegram-schedules.create'),
                    'directoryAddTelegramScheduleModal' => true,
                    'directoryAddModalTitle' => __('index.add_telegram_schedule'),
                    'directoryAddLabel' => __('index.add_telegram_schedule'),
                    'directoryDefaultSize' => '10',
                    'directoryCurrentSize' => (string) ($filterParameters['per_page'] ?? '10'),
                    'directoryPageSizes' => [10, 25, 50, 100, 'all'],
                    'directorySearchKey' => 'search',
                    'directoryLive' => true,
                ])
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table id="telegramScheduleTable" class="table mb-0 align-middle">
                            <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>{{ __('index.schedule_name') }}</th>
                                <th>{{ __('index.report_type') }}</th>
                                <th>{{ __('index.schedule_frequency_and_time') }}</th>
                                <th>{{ __('index.branch_scope') }}</th>
                                <th>{{ __('index.target_channels') }}</th>
                                <th>{{ __('index.last_sent') }}</th>
                                <th class="text-center">{{ __('index.status') }}</th>
                                @canany(['edit_telegram_schedule','delete_telegram_schedule','send_telegram_schedule'])
                                    <th class="text-center" data-directory-actions>{{ __('index.action') }}</th>
                                @endcanany
                            </tr>
                            </thead>
                            <tbody>
                            @forelse($schedules as $key => $schedule)
                                <tr id="telegram-schedule-row-{{ $schedule->id }}" data-id="{{ $schedule->id }}">
                                    <td>{{ ($schedules->firstItem() ?? 1) + $key }}</td>
                                    <td>
                                        <div class="fw-bold text-dark">{{ $schedule->name }}</div>
                                        @if($schedule->description)
                                            <div class="small text-muted">{{ Str::limit($schedule->description, 50) }}</div>
                                        @endif
                                        @if($schedule->is_silent)
                                            <span class="badge bg-dark mt-1" style="font-size: 10px;">🔕 {{ __('index.silent_alert') }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="badge bg-primary">
                                            {{ $schedule->reportTypeLabel($locale) }}
                                        </span>
                                        <div class="small text-muted font-monospace mt-1" style="font-size: 11px;">
                                            <code>{{ $schedule->report_type }}</code>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge bg-info text-dark mb-1">
                                            ⏱ {{ $schedule->scheduleTypeLabel($locale) }}
                                        </span>
                                        <div class="small text-dark">
                                            @if($schedule->schedule_type === 'hourly')
                                                {{ __('index.every_n_hours', ['hours' => max(1, (int) ($schedule->interval_hours ?? 1))]) }}
                                                @if($schedule->send_time)
                                                    <span class="text-muted">(:{{ substr((string) $schedule->send_time, -2) }})</span>
                                                @endif
                                            @elseif($schedule->schedule_type === 'daily')
                                                <strong>{{ $schedule->send_time ?: '09:30' }}</strong>
                                                @if(!empty($schedule->days_of_week))
                                                    <div class="text-muted" style="font-size: 11px;">
                                                        {{ implode(', ', array_map(fn ($d) => $weekDayShort[(int) $d] ?? $d, (array) $schedule->days_of_week)) }}
                                                    </div>
                                                @endif
                                            @elseif($schedule->schedule_type === 'weekly')
                                                <strong>{{ $schedule->send_time ?: '09:30' }}</strong>
                                                @if(!empty($schedule->days_of_week))
                                                    <div class="text-muted" style="font-size: 11px;">
                                                        {{ implode(', ', array_map(fn ($d) => $weekDayShort[(int) $d] ?? $d, (array) $schedule->days_of_week)) }}
                                                    </div>
                                                @endif
                                            @elseif($schedule->schedule_type === 'monthly')
                                                <strong>{{ $schedule->send_time ?: '09:30' }}</strong>
                                                <div class="text-muted" style="font-size: 11px;">
                                                    @if($schedule->is_last_day_of_month || (int) $schedule->day_of_month === \App\Models\TelegramReportSchedule::DAY_OF_MONTH_LAST)
                                                        {{ __('index.last_day_of_month') }}
                                                    @else
                                                        {{ __('index.month_day_number', ['day' => (int) ($schedule->day_of_month ?? 1)]) }}
                                                    @endif
                                                </div>
                                            @endif
                                        </div>
                                    </td>
                                    <td>
                                        @if($schedule->branch_scope === 'all')
                                            <span class="badge bg-info">🌐 {{ __('index.all_branches') }}</span>
                                        @else
                                            <span class="badge bg-warning text-dark">🏢 {{ __('index.specific_branches') }}</span>
                                            @if(!empty($schedule->branch_ids))
                                                <div class="small text-muted mt-1">{{ count($schedule->branch_ids) }} {{ __('index.branches') }}</div>
                                            @endif
                                        @endif
                                    </td>
                                    <td>
                                        @php
                                            $channelIds = (array) ($schedule->channel_ids ?? []);
                                            $validChannels = array_filter(array_map(fn ($id) => $channelsById[$id] ?? null, $channelIds));
                                        @endphp
                                        @if(empty($channelIds))
                                            <span class="text-danger small"><i data-feather="alert-triangle"></i> {{ __('index.no_channel') }}</span>
                                        @elseif(empty($validChannels))
                                            <span class="text-danger small"><i data-feather="alert-triangle"></i> {{ __('index.channel_deleted') }}</span>
                                        @else
                                            @foreach(array_slice($validChannels, 0, 2) as $ch)
                                                <button type="button"
                                                        class="badge bg-light text-primary border text-decoration-none mb-1 d-inline-flex align-items-center gap-1 openTelegramChatModalBtn"
                                                        style="cursor: pointer;"
                                                        data-chat-name="{{ $ch->name }}"
                                                        data-chat-id="{{ $ch->chat_id }}"
                                                        data-topic-id="{{ $ch->topic_id ?? '' }}"
                                                        data-invite-link="{{ $ch->invite_link ?? '' }}"
                                                        data-web-url="{{ $ch->getTelegramUrl() ?? '' }}"
                                                        data-app-url="{{ $ch->getTelegramAppUrl() ?? '' }}"
                                                        data-test-url="{{ route('admin.telegram-groups.test', $ch->id) }}"
                                                        data-group-id="{{ $ch->id }}"
                                                        data-is-active="{{ $ch->is_active ? '1' : '0' }}"
                                                        onclick="window.openTelegramChatModal && window.openTelegramChatModal(this, event); return false;"
                                                        title="{{ __('index.open_chat') }}: {{ $ch->name }}">
                                                    <i data-feather="message-circle" style="width: 10px; height: 10px;"></i> {{ $ch->name }}
                                                    @if($ch->topic_id)
                                                        <small class="text-muted">#{{ $ch->topic_id }}</small>
                                                    @endif
                                                </button>
                                            @endforeach
                                            @if(count($validChannels) > 2)
                                                <span class="badge bg-secondary mb-1">+{{ count($validChannels) - 2 }} {{ __('index.more') }}</span>
                                            @endif
                                        @endif
                                    </td>
                                    <td>
                                        @if($schedule->last_sent_at)
                                            <div class="small text-dark">{{ $schedule->last_sent_at->format('d/m/Y H:i') }}</div>
                                            @if($schedule->last_status)
                                                <span class="badge {{ $schedule->last_status === 'success' ? 'bg-success' : 'bg-danger' }}"
                                                      title="{{ $schedule->last_error ?: '' }}">
                                                    {{ $schedule->last_status === 'success' ? __('index.success') : __('index.failed') }}
                                                </span>
                                            @endif
                                        @else
                                            <span class="text-muted small">{{ __('index.never_sent') }}</span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        @can('edit_telegram_schedule')
                                            <label class="switch mb-0">
                                                <input class="toggleScheduleStatus"
                                                       data-href="{{ route('admin.telegram-schedules.toggle-status', $schedule->id) }}"
                                                       type="checkbox" {{ $schedule->is_active ? 'checked' : '' }}>
                                                <span class="slider round"></span>
                                            </label>
                                        @else
                                            <span class="badge {{ $schedule->is_active ? 'bg-success' : 'bg-secondary' }}">
                                                {{ $schedule->is_active ? __('index.active') : __('index.inactive') }}
                                            </span>
                                        @endcan
                                    </td>
                                    @canany(['edit_telegram_schedule','delete_telegram_schedule','send_telegram_schedule'])
                                        <td class="text-center">
                                            <div class="d-flex justify-content-center align-items-center gap-1">
                                                @can('send_telegram_schedule')
                                                    <a href="javascript:void(0)"
                                                       data-href="{{ route('admin.telegram-schedules.send-now', $schedule->id) }}"
                                                       class="btn btn-xs btn-outline-primary btnSendScheduleNow"
                                                       title="{{ __('index.send_now') }}">
                                                        <i class="link-icon" data-feather="send" style="width: 14px; height: 14px; pointer-events: none;"></i> {{ __('index.send_now') }}
                                                    </a>
                                                @endcan
                                                @can('edit_telegram_schedule')
                                                    <a href="{{ route('admin.telegram-schedules.edit', $schedule->id) }}"
                                                       class="btn btn-xs btn-outline-info"
                                                       data-open-telegram-schedule-modal
                                                       data-telegram-schedule-modal-title="{{ __('index.edit') }}: {{ $schedule->name }}"
                                                       title="{{ __('index.edit') }}">
                                                        <i class="link-icon" data-feather="edit" style="width: 14px; height: 14px; pointer-events: none;"></i>
                                                    </a>
                                                @endcan
                                                @can('delete_telegram_schedule')
                                                    <a href="javascript:void(0)"
                                                       data-href="{{ route('admin.telegram-schedules.delete', $schedule->id) }}"
                                                       class="btn btn-xs btn-outline-danger btnDeleteSchedule"
                                                       title="{{ __('index.delete') }}">
                                                        <i class="link-icon" data-feather="trash-2" style="width: 14px; height: 14px; pointer-events: none;"></i>
                                                    </a>
                                                @endcan
                                            </div>
                                        </td>
                                    @endcanany
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="text-center py-4 text-muted">
                                        <div class="mb-2"><i data-feather="clock" style="width: 36px; height: 36px; stroke-width: 1.5;"></i></div>
                                        <div>{{ __('index.no_schedules_found') }}</div>
                                        @can('create_telegram_schedule')
                                            <div class="mt-3">
                                                <a href="{{ route('admin.telegram-schedules.create') }}"
                                                   data-open-telegram-schedule-modal
                                                   data-telegram-schedule-modal-title="{{ __('index.add_telegram_schedule') }}"
                                                   class="btn btn-sm btn-primary">
                                                    <i class="link-icon" data-feather="plus"></i> {{ __('index.create_first_schedule') }}
                                                </a>
                                            </div>
                                        @endcan
                                    </td>
                                </tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div id="telegramSchedulePaginationArea" class="d-flex flex-column flex-md-row justify-content-between align-items-center gap-2 mt-4">
                <div class="text-muted small">
                    @if(($filterParameters['per_page'] ?? '') === 'all')
                        {{ __('index.showing') }} <strong>{{ __('index.all') }}</strong> ({{ number_format($schedules->total()) }} {{ __('index.entries') }})
                    @elseif($schedules->total() > 0)
                        {{ __('index.showing') }} {{ number_format($schedules->firstItem() ?? 1) }} - {{ number_format($schedules->lastItem() ?? $schedules->total()) }} {{ __('index.of') }} {{ number_format($schedules->total()) }} {{ __('index.entries') }}
                    @else
                        {{ __('index.no_records_found') }}
                    @endif
                </div>
                <div class="dataTables_paginate">
                    {{ $schedules->appends(request()->query())->links() }}
                </div>
            </div>
        </div>

        @include('admin.telegramSchedule.common.form-modal')
        @include('admin.telegramGroup.common.chat-modal')
    </section>
@endsection

@section('scripts')
    <script>
        $(document).ready(function () {
            if ($(".select2-basic").length) {
                $(".select2-basic").select2({ width: '100%' });
            }

            const perPageSelect = $('#per_page');
            if (perPageSelect.length && !perPageSelect.hasClass('select2-hidden-accessible')) {
                perPageSelect.select2({ minimumResultsForSearch: Infinity });
            }

            $('#telegramScheduleFilterCollapse').on('show.bs.collapse', function () {
                $('.directory-filter-toggle[data-bs-target="#telegramScheduleFilterCollapse"]').attr('aria-expanded', 'true');
            }).on('hide.bs.collapse', function () {
                $('.directory-filter-toggle[data-bs-target="#telegramScheduleFilterCollapse"]').attr('aria-expanded', 'false');
            });

            const I18N = {
                confirmDeleteTitle: @json(__('index.dialog_delete_title') ?: __('index.delete')),
                confirmDeleteSchedule: @json(__('index.confirm_delete_telegram_schedule')),
                confirmSendNowTitle: @json(__('index.send_now')),
                confirmSendNow: @json(__('index.confirm_send_now_telegram_schedule')),
                statusTitle: @json(__('index.status')),
                confirmStatusChange: @json(__('index.are_you_sure_change_status')),
                statusChanged: @json(__('message.status_changed')),
                scheduleDeleted: @json(__('index.telegram_schedule_deleted')),
                sendSuccess: @json(__('index.telegram_test_sent')),
                sendFailed: @json(__('index.telegram_test_failed')),
                btnDelete: @json(__('index.delete_confirm_button') ?: 'លុប'),
                btnDeny: @json(__('index.deny_button') ?: 'បដិសេធ'),
                btnYes: @json(__('index.yes')),
                btnNo: @json(__('index.no')),
                copiedToClipboard: @json(__('index.copied_to_clipboard') ?: 'បានចម្លងរួចរាល់')
            };

            const showToast = (icon, title) => {
                if (typeof Swal !== 'undefined') {
                    Swal.mixin({
                        toast: true,
                        position: 'top-end',
                        showConfirmButton: false,
                        timer: 3000,
                        timerProgressBar: true
                    }).fire({ icon: icon || 'success', title: title });
                } else {
                    alert(title);
                }
            };

            const askConfirm = (title, message, isDestructive, confirmLabel, cancelLabel) => {
                const btnConfirm = confirmLabel || (isDestructive ? I18N.btnDelete : I18N.btnYes);
                const btnCancel = cancelLabel || (isDestructive ? I18N.btnDeny : I18N.btnNo);

                if (typeof Swal !== 'undefined' && typeof Swal.fire === 'function') {
                    return Swal.fire({
                        title: title,
                        text: message,
                        icon: isDestructive ? 'warning' : 'question',
                        showCancelButton: true,
                        confirmButtonColor: isDestructive ? '#d33' : '#0b5fff',
                        cancelButtonColor: '#6c757d',
                        confirmButtonText: btnConfirm,
                        cancelButtonText: btnCancel,
                        allowOutsideClick: false
                    }).then(res => res.isConfirmed);
                }

                return Promise.resolve(window.confirm(message || title));
            };

            let scheduleSearchTimer = null;
            let scheduleListController = null;
            let scheduleListRequestId = 0;

            const replaceTelegramScheduleResults = (doc, highlightId) => {
                const currentTableBody = document.querySelector('#telegramScheduleTable tbody');
                const nextTableBody = doc.querySelector('#telegramScheduleTable tbody');
                const currentPaginationArea = document.querySelector('#telegramSchedulePaginationArea');
                const nextPaginationArea = doc.querySelector('#telegramSchedulePaginationArea');

                if (!currentTableBody || !nextTableBody) {
                    return false;
                }

                currentTableBody.innerHTML = nextTableBody.innerHTML;

                const count = document.querySelector('[data-directory-count="telegramScheduleTable"]');
                const nextCount = doc.querySelector('[data-directory-count="telegramScheduleTable"]');
                if (count && nextCount) count.textContent = nextCount.textContent;

                if (currentPaginationArea && nextPaginationArea) {
                    currentPaginationArea.innerHTML = nextPaginationArea.innerHTML;
                }

                document.dispatchEvent(new CustomEvent('directory:updated'));
                if (window.feather) feather.replace();

                if (highlightId) {
                    const updatedRow = document.getElementById('telegram-schedule-row-' + highlightId);
                    if (updatedRow) {
                        updatedRow.classList.add('table-success');
                        updatedRow.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                        setTimeout(() => updatedRow.classList.remove('table-success'), 2500);
                    }
                }

                return true;
            };

            const refreshTelegramScheduleBlock = (highlightIdOrOptions) => {
                const options = (highlightIdOrOptions && typeof highlightIdOrOptions === 'object')
                    ? highlightIdOrOptions
                    : { highlightId: highlightIdOrOptions };

                const form = document.getElementById('telegramScheduleFilterForm');
                const tableBody = document.querySelector('#telegramScheduleTable tbody');
                if (!form) {
                    window.location.reload();
                    return;
                }

                const params = new URLSearchParams(new FormData(form));
                const perPageEl = document.getElementById('per_page');
                const perPageVal = perPageEl ? perPageEl.value : $('#per_page').val();
                if (perPageVal) {
                    params.set('per_page', perPageVal);
                    const hiddenPerPage = document.getElementById('schedule_per_page_hidden');
                    if (hiddenPerPage) hiddenPerPage.value = perPageVal;
                }

                const searchVal = document.getElementById('telegramScheduleListSearch')?.value;
                if (searchVal !== undefined && searchVal !== null && searchVal !== '') {
                    params.set('search', searchVal);
                    const hiddenSearch = document.getElementById('search');
                    if (hiddenSearch) hiddenSearch.value = searchVal;
                }

                if (options.resetPage || perPageVal === 'all') {
                    params.delete('page');
                    params.set('page', '1');
                }

                const requestUrl = `${form.action}?${params.toString()}`;
                const requestId = ++scheduleListRequestId;

                if (scheduleListController) scheduleListController.abort();
                scheduleListController = new AbortController();

                if (tableBody) tableBody.style.opacity = '0.6';

                fetch(requestUrl, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    signal: scheduleListController.signal
                })
                    .then(response => {
                        if (!response.ok) throw new Error('Refresh failed');
                        return response.text();
                    })
                    .then(html => {
                        if (requestId !== scheduleListRequestId) return;
                        const doc = new DOMParser().parseFromString(html, 'text/html');
                        if (!replaceTelegramScheduleResults(doc, options.highlightId)) {
                            window.location.href = requestUrl;
                            return;
                        }
                        window.history.replaceState({}, '', requestUrl);
                    })
                    .catch(error => {
                        if (error.name === 'AbortError') return;
                        window.location.href = requestUrl;
                    })
                    .finally(() => {
                        if (requestId === scheduleListRequestId) {
                            if (tableBody) tableBody.style.opacity = '1';
                            scheduleListController = null;
                        }
                    });
            };

            window.refreshTelegramScheduleBlock = refreshTelegramScheduleBlock;

            $(document).on('submit', '#telegramScheduleFilterForm', function (event) {
                event.preventDefault();
                refreshTelegramScheduleBlock({ resetPage: true });
            });

            $(document).on('change', '#per_page', function () {
                refreshTelegramScheduleBlock({ resetPage: true });
            });

            $(document).on('input', '#telegramScheduleListSearch', function () {
                const hiddenSearch = document.getElementById('search');
                if (hiddenSearch) hiddenSearch.value = this.value;
                clearTimeout(scheduleSearchTimer);
                scheduleSearchTimer = setTimeout(() => refreshTelegramScheduleBlock({ resetPage: true }), 300);
            });

            $(document).on('click', '#telegramScheduleListSection .pagination a', function (event) {
                event.preventDefault();
                const requestUrl = this.href;
                const tableBody = document.querySelector('#telegramScheduleTable tbody');
                const requestId = ++scheduleListRequestId;
                if (scheduleListController) scheduleListController.abort();
                scheduleListController = new AbortController();
                if (tableBody) tableBody.style.opacity = '0.6';

                fetch(requestUrl, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    signal: scheduleListController.signal
                })
                    .then(res => res.text())
                    .then(html => {
                        if (requestId !== scheduleListRequestId) return;
                        const doc = new DOMParser().parseFromString(html, 'text/html');
                        if (!replaceTelegramScheduleResults(doc)) {
                            window.location.href = requestUrl;
                            return;
                        }
                        window.history.replaceState({}, '', requestUrl);
                    })
                    .catch(err => {
                        if (err.name !== 'AbortError') window.location.href = requestUrl;
                    })
                    .finally(() => {
                        if (requestId === scheduleListRequestId) {
                            if (tableBody) tableBody.style.opacity = '1';
                            scheduleListController = null;
                        }
                    });
            });

            $(document).on('change', '.toggleScheduleStatus', function () {
                const checkbox = $(this);
                const isChecked = checkbox.prop('checked');
                const href = checkbox.data('href');
                if (!href) return;

                askConfirm(I18N.statusTitle, I18N.confirmStatusChange, false).then(confirmed => {
                    if (!confirmed) {
                        checkbox.prop('checked', !isChecked);
                        return;
                    }
                    fetch(href, {
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json'
                        }
                    })
                        .then(res => {
                            if (!res.ok) throw new Error('Status change failed');
                            return res.json();
                        })
                        .then(data => showToast('success', data.message || I18N.statusChanged))
                        .catch(() => {
                            checkbox.prop('checked', !isChecked);
                            showToast('error', 'Error changing status.');
                        });
                });
            });

            $(document).on('click', '.btnDeleteSchedule', function (event) {
                event.preventDefault();
                const btn = $(this);
                if (btn.data('is-deleting')) return;
                const href = btn.data('href');
                const row = btn.closest('tr');
                if (!href) return;

                askConfirm(I18N.confirmDeleteTitle, I18N.confirmDeleteSchedule, true, I18N.btnDelete, I18N.btnDeny).then(confirmed => {
                    if (!confirmed) return;
                    btn.data('is-deleting', true).addClass('disabled');

                    fetch(href, {
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json'
                        }
                    })
                        .then(res => res.json())
                        .then(data => {
                            if (data.status) {
                                showToast('success', data.message || I18N.scheduleDeleted);
                                row.fadeOut(250, () => refreshTelegramScheduleBlock());
                            } else {
                                btn.data('is-deleting', false).removeClass('disabled');
                                showToast('error', data.message || 'Failed to delete.');
                            }
                        })
                        .catch(() => {
                            btn.data('is-deleting', false).removeClass('disabled');
                            showToast('error', 'Failed to delete schedule.');
                        });
                });
            });

            $(document).on('click', '.btnSendScheduleNow', function (event) {
                event.preventDefault();
                const btn = $(this);
                if (btn.data('is-sending')) return;
                const href = btn.data('href');
                const scheduleId = btn.closest('tr').data('id');
                if (!href) return;

                askConfirm(I18N.confirmSendNowTitle, I18N.confirmSendNow, false).then(confirmed => {
                    if (!confirmed) return;
                    btn.data('is-sending', true).addClass('disabled');

                    fetch(href, {
                        method: 'POST',
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                        }
                    })
                        .then(res => res.json())
                        .then(data => {
                            showToast(data.status ? 'success' : 'error', data.message || (data.status ? I18N.sendSuccess : I18N.sendFailed));
                            refreshTelegramScheduleBlock(scheduleId);
                        })
                        .catch(() => showToast('error', I18N.sendFailed))
                        .finally(() => btn.data('is-sending', false).removeClass('disabled'));
                });
            });

            // Chat modal integration (reuse same behavior as telegramRule)
            window.openTelegramChatModal = function (triggerEl, event) {
                if (event) {
                    event.preventDefault();
                    event.stopPropagation();
                }
                const el = $(triggerEl);
                const chatName = el.attr('data-chat-name') || '';
                const chatId = el.attr('data-chat-id') || '';
                const topicId = el.attr('data-topic-id') || '';
                const inviteLink = el.attr('data-invite-link') || '';
                const webUrl = el.attr('data-web-url') || '';
                const appUrl = el.attr('data-app-url') || '';
                const testUrl = el.attr('data-test-url') || '';
                const groupId = el.attr('data-group-id') || '';
                const isActive = el.attr('data-is-active') === '1';

                $('#telegramChatModalTitle').text(chatName || @json(__('index.telegram_channel_or_group')));
                $('#telegramChatModalName').text(chatName || '—');
                $('#telegramChatModalChatId').text(chatId || '—');
                $('#telegramChatModalStatusBadge')
                    .toggleClass('bg-success', isActive)
                    .toggleClass('bg-danger', !isActive)
                    .text(isActive ? @json(__('index.active')) : @json(__('index.inactive')));
                $('#telegramChatModalTopicBadge').text(topicId ? ('Topic #' + topicId) : '').toggleClass('d-none', !topicId);
                $('#telegramChatModalInviteLink').text(inviteLink).attr('href', inviteLink || '#');
                $('#telegramChatModalInviteWrap').toggleClass('d-none', !inviteLink);
                $('#telegramChatOpenWebBtn').attr('href', webUrl || '#').toggleClass('d-none', !webUrl);
                $('#telegramChatOpenAppBtn').attr('href', appUrl || '#').toggleClass('d-none', !appUrl);
                $('#telegramChatModalSendTestBtn').attr('data-test-url', testUrl).attr('data-group-id', groupId).toggleClass('d-none', !testUrl);

                const modalEl = document.getElementById('telegramChatModal');
                if (modalEl && window.bootstrap?.Modal) {
                    window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
                }
            };
        });
    </script>
    <script src="{{ asset('assets/js/telegram-schedule-action-modal.js') }}?v={{ filemtime(public_path('assets/js/telegram-schedule-action-modal.js')) }}"></script>
@endsection
