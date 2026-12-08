@php
    $locale = app()->getLocale() === 'km' ? 'km' : 'en';
    $selectedReportType = old('report_type', $schedule->report_type ?? \App\Models\TelegramReportSchedule::REPORT_EXECUTIVE_ALL_IN_ONE);
    $selectedScheduleType = old('schedule_type', $schedule->schedule_type ?? \App\Models\TelegramReportSchedule::SCHEDULE_DAILY);
    $selectedIntervalHours = (int) old('interval_hours', $schedule->interval_hours ?? 2);
    $selectedSendTime = old('send_time', $schedule->send_time ?? '09:30');
    $selectedDaysOfWeek = array_map('intval', (array) old('days_of_week', $schedule->days_of_week ?? []));
    $selectedDayOfMonth = (int) old('day_of_month', $schedule->day_of_month ?? 1);
    $isLastDayOfMonth = (bool) old('is_last_day_of_month', $schedule->is_last_day_of_month ?? false);
    $selectedChannels = array_map('intval', (array) old('channel_ids', $schedule->channel_ids ?? []));
    $currentScope = old('branch_scope', $schedule->branch_scope ?? \App\Models\TelegramReportSchedule::BRANCH_SCOPE_ALL);
    $selectedBranches = array_map('intval', (array) old('branch_ids', $schedule->branch_ids ?? []));

    $weekDays = [
        1 => __('index.day_monday'),
        2 => __('index.day_tuesday'),
        3 => __('index.day_wednesday'),
        4 => __('index.day_thursday'),
        5 => __('index.day_friday'),
        6 => __('index.day_saturday'),
        7 => __('index.day_sunday'),
    ];
@endphp

<div class="row">
    {{-- Schedule Name --}}
    <div class="col-lg-7 col-md-6 mb-3">
        <label for="name" class="form-label"><b>{{ __('index.schedule_name') }}</b> <span class="text-danger">*</span></label>
        <input type="text"
               class="form-control @error('name') is-invalid @enderror"
               id="name"
               name="name"
               value="{{ old('name', $schedule->name ?? '') }}"
               placeholder="{{ __('index.schedule_name_placeholder') }}"
               required>
        @error('name')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    {{-- Active Status & Silent Mode --}}
    <div class="col-lg-5 col-md-6 mb-3">
        <label class="form-label"><b>{{ __('index.status') }}</b></label>
        <div class="d-flex align-items-center gap-3 p-2 border rounded bg-white" style="min-height: 42px;">
            <div class="form-check form-switch m-0">
                <input type="hidden" name="is_active" value="0">
                <input class="form-check-input"
                       type="checkbox"
                       id="is_active"
                       name="is_active"
                       value="1"
                       {{ old('is_active', $schedule->is_active ?? true) ? 'checked' : '' }}>
                <label class="form-check-label fw-bold text-success cursor-pointer" for="is_active">
                    {{ __('index.active') }}
                </label>
            </div>
            <div class="vr"></div>
            <div class="form-check form-switch m-0">
                <input type="hidden" name="is_silent" value="0">
                <input class="form-check-input"
                       type="checkbox"
                       id="is_silent"
                       name="is_silent"
                       value="1"
                       {{ old('is_silent', $schedule->is_silent ?? false) ? 'checked' : '' }}>
                <label class="form-check-label text-muted cursor-pointer small" for="is_silent">
                    🔕 {{ __('index.silent_alert') }}
                </label>
            </div>
        </div>
    </div>

    {{-- Report Type --}}
    <div class="col-12 mb-3">
        <label for="report_type" class="form-label"><b>{{ __('index.report_type') }}</b> <span class="text-danger">*</span></label>
        <select class="form-select @error('report_type') is-invalid @enderror" id="report_type" name="report_type" required>
            @foreach($reportTypes as $key => $labels)
                <option value="{{ $key }}" {{ $selectedReportType === $key ? 'selected' : '' }}>
                    {{ $labels[$locale] ?? $labels['en'] }} ({{ $labels['en'] }})
                </option>
            @endforeach
        </select>
        <div class="form-text text-muted small mt-1">
            {{ __('index.report_type_hint') }}
        </div>
        @error('report_type')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    {{-- Schedule Frequency & Timing Card --}}
    <div class="col-12 mb-3">
        <div class="card border shadow-none" style="background-color: #fafbfe; border-radius: 10px;">
            <div class="card-header bg-white py-2.5 border-bottom d-flex align-items-center gap-2">
                <i data-feather="clock" class="text-primary" style="width: 18px; height: 18px;"></i>
                <strong>{{ __('index.schedule_frequency_and_time') }} <span class="text-danger">*</span></strong>
            </div>
            <div class="card-body p-3">
                <div class="row g-3">
                    {{-- Schedule Type Selector --}}
                    <div class="col-12">
                        <div class="row g-2">
                            @foreach($scheduleTypes as $sKey => $sLabels)
                                <div class="col-md-3 col-6">
                                    <label class="d-flex align-items-center gap-2 p-2.5 border rounded bg-white cursor-pointer h-100 schedule-type-card {{ $selectedScheduleType === $sKey ? 'border-primary bg-primary bg-opacity-10' : '' }}" for="schedule_type_{{ $sKey }}">
                                        <input class="form-check-input mt-0 schedule-type-radio"
                                               type="radio"
                                               name="schedule_type"
                                               id="schedule_type_{{ $sKey }}"
                                               value="{{ $sKey }}"
                                               {{ $selectedScheduleType === $sKey ? 'checked' : '' }}>
                                        <div>
                                            <div class="fw-bold small text-dark">{{ $sLabels[$locale] ?? $sLabels['en'] }}</div>
                                            <div class="text-muted" style="font-size: 11px;">{{ $sLabels['en'] }}</div>
                                        </div>
                                    </label>
                                </div>
                            @endforeach
                        </div>
                        @error('schedule_type')
                            <div class="text-danger small mt-1 fw-semibold">{{ $message }}</div>
                        @enderror
                    </div>

                    {{-- Hourly Interval --}}
                    <div class="col-md-4 schedule-field schedule-field-hourly" style="{{ $selectedScheduleType === 'hourly' ? '' : 'display: none;' }}">
                        <label for="interval_hours" class="form-label"><b>{{ __('index.interval_hours') }}</b> <span class="text-danger">*</span></label>
                        <select class="form-select @error('interval_hours') is-invalid @enderror" id="interval_hours" name="interval_hours">
                            @foreach([1, 2, 3, 4, 6, 8, 12] as $hr)
                                <option value="{{ $hr }}" {{ $selectedIntervalHours === $hr ? 'selected' : '' }}>
                                    {{ __('index.every_n_hours', ['hours' => $hr]) }}
                                </option>
                            @endforeach
                        </select>
                        @error('interval_hours')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    {{-- Send Time --}}
                    <div class="col-md-4 schedule-field schedule-field-time">
                        <label for="send_time" class="form-label">
                            <b>{{ __('index.send_time') }}</b>
                            <span class="text-muted small fw-normal" id="sendTimeHourlyHint" style="{{ $selectedScheduleType === 'hourly' ? '' : 'display: none;' }}">
                                ({{ __('index.minute_alignment') }})
                            </span>
                        </label>
                        <input type="time"
                               class="form-control @error('send_time') is-invalid @enderror"
                               id="send_time"
                               name="send_time"
                               value="{{ $selectedSendTime }}">
                        @error('send_time')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    {{-- Monthly Options --}}
                    <div class="col-md-8 schedule-field schedule-field-monthly" style="{{ $selectedScheduleType === 'monthly' ? '' : 'display: none;' }}">
                        <label class="form-label"><b>{{ __('index.day_of_month') }}</b></label>
                        <div class="d-flex flex-wrap align-items-center gap-3">
                            <div style="min-width: 180px;">
                                <select class="form-select @error('day_of_month') is-invalid @enderror"
                                        id="day_of_month"
                                        name="day_of_month"
                                        {{ $isLastDayOfMonth ? 'disabled' : '' }}>
                                    @for($d = 1; $d <= 28; $d++)
                                        <option value="{{ $d }}" {{ $selectedDayOfMonth === $d ? 'selected' : '' }}>
                                            {{ __('index.month_day_number', ['day' => $d]) }}
                                        </option>
                                    @endfor
                                </select>
                            </div>
                            <div class="form-check form-switch m-0">
                                <input type="hidden" name="is_last_day_of_month" value="0">
                                <input class="form-check-input"
                                       type="checkbox"
                                       id="is_last_day_of_month"
                                       name="is_last_day_of_month"
                                       value="1"
                                       {{ $isLastDayOfMonth ? 'checked' : '' }}>
                                <label class="form-check-label cursor-pointer fw-semibold" for="is_last_day_of_month">
                                    {{ __('index.last_day_of_month') }}
                                </label>
                            </div>
                        </div>
                        @error('day_of_month')
                            <div class="text-danger small mt-1 fw-semibold">{{ $message }}</div>
                        @enderror
                    </div>

                    {{-- Days of Week (Daily optional / Weekly required) --}}
                    <div class="col-12 schedule-field schedule-field-weekdays" style="{{ in_array($selectedScheduleType, ['daily', 'weekly'], true) ? '' : 'display: none;' }}">
                        <label class="form-label">
                            <b>{{ __('index.days_of_week') }}</b>
                            <span class="text-muted small fw-normal" id="daysOfWeekOptionalHint" style="{{ $selectedScheduleType === 'daily' ? '' : 'display: none;' }}">
                                ({{ __('index.days_of_week_daily_hint') }})
                            </span>
                            <span class="text-danger" id="daysOfWeekRequiredMark" style="{{ $selectedScheduleType === 'weekly' ? '' : 'display: none;' }}">*</span>
                        </label>
                        <div class="d-flex flex-wrap gap-2">
                            @foreach($weekDays as $isoDay => $dayLabel)
                                <label class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1 cursor-pointer mb-0" for="weekday_{{ $isoDay }}">
                                    <input class="form-check-input mt-0 weekday-checkbox"
                                           type="checkbox"
                                           name="days_of_week[]"
                                           id="weekday_{{ $isoDay }}"
                                           value="{{ $isoDay }}"
                                           {{ in_array($isoDay, $selectedDaysOfWeek, true) ? 'checked' : '' }}>
                                    <span>{{ $dayLabel }}</span>
                                </label>
                            @endforeach
                        </div>
                        @error('days_of_week')
                            <div class="text-danger small mt-1 fw-semibold">{{ $message }}</div>
                        @enderror
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Target Telegram Channels --}}
    <div class="col-12 mb-3">
        <div class="d-flex justify-content-between align-items-center mb-1">
            <label for="channel_ids" class="form-label mb-0">
                <b>{{ __('index.target_channels') }}</b> <span class="text-danger">*</span>
            </label>
            @if($channels->isNotEmpty())
                <div class="btn-group btn-group-sm">
                    <button type="button" class="btn btn-xs btn-outline-primary" id="btnSelectAllChannels">
                        <i class="link-icon" data-feather="check-square" style="width: 12px; height: 12px;"></i> {{ __('index.select_all') }}
                    </button>
                    <button type="button" class="btn btn-xs btn-outline-secondary" id="btnDeselectAllChannels">
                        <i class="link-icon" data-feather="x-square" style="width: 12px; height: 12px;"></i> {{ __('index.clear_all') }}
                    </button>
                </div>
            @endif
        </div>

        @if($channels->isEmpty())
            <div class="alert alert-warning mb-0">
                <i class="link-icon" data-feather="alert-circle"></i>
                {{ __('index.no_channel') }}. <a href="{{ route('admin.telegram-groups.create') }}" class="alert-link fw-bold">{{ __('index.add_telegram_group') }}</a>
            </div>
        @else
            <select class="form-select @error('channel_ids') is-invalid @enderror"
                    id="channel_ids"
                    name="channel_ids[]"
                    multiple="multiple"
                    data-placeholder="{{ __('index.select_target_channels') }}"
                    required>
                @foreach($channels as $ch)
                    <option value="{{ $ch->id }}" {{ in_array((int) $ch->id, $selectedChannels, true) ? 'selected' : '' }}>
                        {{ $ch->name }} (Chat ID: {{ $ch->chat_id }}{{ $ch->topic_id ? ' | #Topic: ' . $ch->topic_id : '' }})
                    </option>
                @endforeach
            </select>
            <div class="form-text text-muted small mt-1">
                <i class="link-icon" data-feather="info" style="width: 12px; height: 12px;"></i>
                {{ __('index.target_channels_hint') }}
            </div>
        @endif

        @error('channel_ids')
            <div class="text-danger small mt-1 fw-semibold">{{ $message }}</div>
        @enderror
    </div>

    {{-- Branch Scope --}}
    <div class="col-lg-6 col-md-6 mb-3">
        <label class="form-label"><b>{{ __('index.branch_scope') }}</b> <span class="text-danger">*</span></label>
        <div class="d-flex align-items-center mt-1 p-2 border rounded bg-white">
            <div class="form-check me-4">
                <input class="form-check-input" type="radio" name="branch_scope" id="scope_all" value="all" {{ $currentScope === 'all' ? 'checked' : '' }}>
                <label class="form-check-label cursor-pointer" for="scope_all">
                    🌐 {{ __('index.all_branches') }}
                </label>
            </div>
            <div class="form-check">
                <input class="form-check-input" type="radio" name="branch_scope" id="scope_specific" value="specific" {{ $currentScope === 'specific' ? 'checked' : '' }}>
                <label class="form-check-label cursor-pointer" for="scope_specific">
                    🏢 {{ __('index.specific_branches') }}
                </label>
            </div>
        </div>
    </div>

    {{-- Specific Branches --}}
    <div class="col-lg-6 col-md-6 mb-3" id="specificBranchesContainer" style="{{ $currentScope === 'specific' ? '' : 'display: none;' }}">
        <label for="branch_ids" class="form-label"><b>{{ __('index.select_branches') }}</b></label>
        <select class="form-select" id="branch_ids" name="branch_ids[]" multiple="multiple">
            @foreach($branches as $branch)
                <option value="{{ $branch->id }}" {{ in_array((int) $branch->id, $selectedBranches, true) ? 'selected' : '' }}>
                    {{ $branch->name }}
                </option>
            @endforeach
        </select>
        <small class="text-muted">{{ __('index.select_branches_hint') }}</small>
    </div>

    {{-- Description --}}
    <div class="col-12 mb-3">
        <label for="description" class="form-label"><b>{{ __('index.description') }}</b></label>
        <textarea class="form-control"
                  id="description"
                  name="description"
                  rows="2"
                  placeholder="{{ __('index.schedule_desc_placeholder') }}">{{ old('description', $schedule->description ?? '') }}</textarea>
    </div>

    {{-- Submit Buttons --}}
    <div class="col-12 mt-2 mb-3 d-flex align-items-center gap-2">
        <button type="submit" class="btn btn-primary px-4">
            <i class="link-icon" data-feather="check-circle"></i>
            {{ isset($schedule) ? __('index.update') : __('index.save') }}
        </button>
        <button type="button" class="btn btn-secondary px-3" onclick="if(window.parent !== window){try{window.parent.bootstrap.Modal.getInstance(window.parent.document.getElementById('telegramScheduleActionModal')).hide();}catch(e){window.location.href='{{ route('admin.telegram-schedules.index') }}';}}else{window.location.href='{{ route('admin.telegram-schedules.index') }}';}">
            {{ __('index.cancel') }}
        </button>
    </div>
</div>

@section('scripts')
    <script>
        $(document).ready(function () {
            if ($("#channel_ids").length) {
                $("#channel_ids").select2({
                    width: '100%',
                    placeholder: $("#channel_ids").data('placeholder') || '{{ __('index.select_target_channels') }}',
                    allowClear: true,
                    closeOnSelect: false
                });
            }

            if ($("#branch_ids").length) {
                $("#branch_ids").select2({
                    width: '100%',
                    placeholder: '{{ __('index.select_branches') }}...',
                    allowClear: true,
                    closeOnSelect: false
                });
            }

            $('#btnSelectAllChannels').on('click', function () {
                $('#channel_ids > option').prop('selected', true);
                $('#channel_ids').trigger('change');
            });

            $('#btnDeselectAllChannels').on('click', function () {
                $('#channel_ids').val(null).trigger('change');
            });

            $('input[name="branch_scope"]').on('change', function () {
                if ($(this).val() === 'specific') {
                    $('#specificBranchesContainer').slideDown(200);
                } else {
                    $('#specificBranchesContainer').slideUp(200);
                }
            });

            function syncScheduleFields() {
                var type = $('input[name="schedule_type"]:checked').val() || 'daily';

                $('.schedule-type-card').removeClass('border-primary bg-primary bg-opacity-10');
                $('#schedule_type_' + type).closest('.schedule-type-card').addClass('border-primary bg-primary bg-opacity-10');

                $('.schedule-field-hourly').toggle(type === 'hourly');
                $('#sendTimeHourlyHint').toggle(type === 'hourly');
                $('.schedule-field-monthly').toggle(type === 'monthly');
                $('.schedule-field-weekdays').toggle(type === 'daily' || type === 'weekly');
                $('#daysOfWeekOptionalHint').toggle(type === 'daily');
                $('#daysOfWeekRequiredMark').toggle(type === 'weekly');
            }

            $('.schedule-type-radio').on('change', syncScheduleFields);

            $('#is_last_day_of_month').on('change', function () {
                $('#day_of_month').prop('disabled', $(this).is(':checked'));
            });

            syncScheduleFields();
        });
    </script>
@endsection
