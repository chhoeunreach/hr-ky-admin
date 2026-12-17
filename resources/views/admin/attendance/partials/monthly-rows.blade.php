@php
    $canViewEmployeeChat = auth('admin')->check() || \Illuminate\Support\Facades\Gate::allows('view_employee_chat');
    $canViewAttendanceDetail = auth('admin')->check() || \Illuminate\Support\Facades\Gate::allows('attendance_show');
@endphp
@foreach($rows as $row)
    @php
        $employee = $row['employee'];
        $avatar = $employee->avatar ? asset(\App\Models\User::AVATAR_UPLOAD_PATH . $employee->avatar) : asset('assets/images/img.png');
        $shiftLabel = $employee->officeTime?->shift ?: trim(($employee->officeTime?->opening_time ?: '') . ' - ' . ($employee->officeTime?->closing_time ?: ''));
    @endphp
    <tr data-monthly-employee-row="{{ $employee->id }}"
        data-filter-present="{{ ($row['is_complete_present'] ?? false) ? 1 : 0 }}"
        data-filter-late="{{ $row['totals']['late'] ?? 0 }}"
        data-filter-absent="{{ $row['totals']['absent'] ?? 0 }}"
        data-filter-leave="{{ $row['totals']['leave'] ?? 0 }}"
        data-filter-off_day="{{ $row['totals']['off_day'] ?? 0 }}"
        data-filter-bonus="{{ $row['bonus_amount'] ?? 0 }}"
        data-filter-not_yet_check_in="{{ $row['totals']['absent'] ?? 0 }}"
        data-filter-not_yet_check_out="{{ $row['signal_totals']['no_checkout'] ?? 0 }}"
        data-filter-early_check_out="{{ $row['signal_totals']['early_check_out'] ?? 0 }}"
        data-filter-leave_requests="{{ ($row['signal_totals']['pending_leave'] ?? 0) + ($row['signal_totals']['pending_day_off'] ?? 0) }}"
        data-filter-time_leave_requests="{{ $row['signal_totals']['time_leave_request'] ?? 0 }}"
        data-filter-late_more_than_three="{{ ($row['totals']['late'] ?? 0) >= 3 ? 1 : 0 }}"
        data-filter-off_day_more_than_two="{{ ($row['employee_day_off_days'] ?? 0) > 2 ? 1 : 0 }}">
        <td class="sticky-number">
            <span class="monthly-row-number">
                <span class="monthly-row-number-value">{{ $rowStart + $loop->index }}</span>
                @if($canViewEmployeeChat)
                    <button type="button"
                            class="monthly-row-chat-badge openAttendanceChat"
                            title="{{ __('index.quick_chat_with', ['name' => $employee->name]) }}"
                            aria-label="{{ __('index.quick_chat_with', ['name' => $employee->name]) }}"
                            data-employee-id="{{ $employee->id }}"
                            data-employee-name="{{ $employee->name }}"
                            data-employee-avatar="{{ $avatar }}"
                            data-employee-subtitle="{{ trim(($employee->department?->dept_name ?: __('index.no_department')) . ' - ' . ($employee->branch?->name ?: __('index.no_branch'))) }}"
                            data-employee-online="{{ (int) ($employee->online_status ?? 0) }}">
                        <i data-feather="message-circle"></i>
                    </button>
                @endif
            </span>
        </td>
        <td class="sticky-employee" data-sort-value="{{ strtolower($employee->name . ' ' . ($employee->username ?: '') . ' ' . ($employee->employee_code ?: '')) }}">
            <div class="monthly-employee">
                <div class="monthly-avatar-wrap">
                    <img class="monthly-avatar" loading="lazy" src="{{ $avatar }}" alt="{{ $employee->name }}">
                </div>
                <div class="monthly-employee-main">
                    <div class="monthly-employee-line">
                        <strong>{{ ucfirst($employee->name) }}</strong>
                        <span class="monthly-employee-username">{{ $employee->username ?: __('index.employee') }}</span>
                    </div>
                    <div class="monthly-employee-meta">
                        <span class="meta-branch" title="{{ __('index.branch') }}: {{ $employee->branch?->name ?: __('index.no_branch') }}">
                            <b>{{ __('index.branch') }}</b>
                            <em>{{ $employee->branch?->name ?: __('index.no_branch') }}</em>
                        </span>
                        <span class="meta-department" title="{{ __('index.department') }}: {{ $employee->department?->dept_name ?: __('index.no_department') }}">
                            <b>{{ __('index.dept') }}</b>
                            <em>{{ $employee->department?->dept_name ?: __('index.no_department') }}</em>
                        </span>
                        <span class="meta-position" title="{{ __('index.position') }}: {{ $employee->post?->post_name ?: __('index.no_position') }}">
                            <b>{{ __('index.position') }}</b>
                            <em>{{ $employee->post?->post_name ?: __('index.no_position') }}</em>
                        </span>
                        <span class="meta-shift" title="{{ __('index.shift') }}: {{ $shiftLabel ?: __('index.no_shift') }}">
                            <b>{{ __('index.shift') }}</b>
                            <em>{{ $shiftLabel ?: __('index.no_shift') }}</em>
                        </span>
                        <span class="meta-phone" title="{{ __('index.phone') }}: {{ $employee->phone ?: __('index.no_phone') }}">
                            <b>{{ __('index.phone') }}</b>
                            <em>{{ $employee->phone ?: __('index.no_phone') }}</em>
                        </span>
                        @if($canViewAttendanceDetail)
                            <a class="monthly-employee-detail-link"
                               href="{{ route('admin.attendances.show', ['attendance' => $employee->id, 'year' => $month->format('Y'), 'month' => (int) $month->format('n')]) }}"
                               title="{{ __('index.view_employee_month_detail', ['name' => $employee->name, 'month' => $month->format('F Y')]) }}">
                                <i data-feather="eye"></i>
                                {{ __('index.view_detail') }}
                            </a>
                        @endif
                    </div>
                </div>
            </div>
        </td>
        @foreach($row['days'] as $day)
            <td class="monthly-day-cell {{ $day['is_weekend'] ? 'monthly-weekend' : '' }}" data-sort-value="{{ $day['status'] }}">
                <button type="button"
                        class="monthly-day-link border-0 w-100"
                        data-bs-toggle="modal"
                        data-bs-target="#monthlyAttendanceDetailModal"
                        data-user-id="{{ $employee->id }}"
                        data-employee="{{ $employee->name }}"
                        data-employee-code="{{ $employee->username ?: ($employee->employee_code ?: __('index.employee')) }}"
                        data-employee-avatar="{{ $avatar }}"
                        data-employee-online="{{ (int) ($employee->online_status ?? 0) }}"
                        data-employee-subtitle="{{ trim(($employee->department?->dept_name ?: __('index.no_department')) . ' - ' . ($employee->branch?->name ?: __('index.no_branch'))) }}"
                        data-date="{{ $day['date'] }}"
                        data-attendance-date="{{ $day['date'] }}"
                        data-display-date="{{ \Carbon\Carbon::parse($day['date'])->format('M d, Y') }}"
                        data-status-key="{{ $day['status'] }}"
                        data-approved-late="{{ !empty($day['approved_late']) ? '1' : '0' }}"
                        data-status="{{ $day['label'] }}"
                        data-details='{{ json_encode($day["details"] ?? array_merge([$day["label"]], array_column($day["indicators"] ?? [], "label"))) }}'
                        data-indicators='@json($day["indicators"] ?? [])'
                        data-actions='@json($day["actions"] ?? [])'
                        data-approved-leaves='@json($day["approved_leaves"] ?? [])'
                        data-approved-time-leaves='@json($day["approved_time_leaves"] ?? [])'
                        data-has-approved="{{ !empty($day['has_approved']) ? '1' : '0' }}"
                        data-can-quick-attendance="{{ $day['status'] === 'absent' && !empty($day['can_quick_leave']) ? '1' : '0' }}"
                        data-can-quick-leave="{{ !empty($day['can_quick_leave']) ? '1' : '0' }}"
                        data-can-quick-time-leave="{{ !empty($day['can_quick_time_leave']) ? '1' : '0' }}"
                        data-can-quick-approve-late="{{ $day['status'] === 'late' && !empty($day['can_quick_time_leave']) && !empty($day['quick_late']['from']) && !empty($day['quick_late']['to']) ? '1' : '0' }}"
                        data-late-from="{{ $day['quick_late']['from'] ?? '' }}"
                        data-late-to="{{ $day['quick_late']['to'] ?? '' }}"
                        data-can-quick-approve-early-exit="{{ !empty($day['can_quick_time_leave']) && !empty($day['quick_early_exit']['from']) && !empty($day['quick_early_exit']['to']) ? '1' : '0' }}"
                        data-early-exit-from="{{ $day['quick_early_exit']['from'] ?? '' }}"
                        data-early-exit-to="{{ $day['quick_early_exit']['to'] ?? '' }}"
                        data-fetch-url="{{ route('admin.leaves.employee-data', $employee->id) }}"
                        data-attendance-store-url="{{ route('admin.attendances.store') }}"
                        data-detail-url="{{ $day['detail_url'] }}"
                        title="{{ $day['date'] }} - {{ $day['tooltip'] ?? $day['label'] }}">
                    <span class="monthly-status-dot status-{{ $day['status'] }}">
                        {{ ['present' => 'P', 'late' => 'L', 'absent' => 'A', 'leave' => 'LV', 'off_day' => 'O', 'empty' => '-'][$day['status']] ?? '-' }}
                    </span>
                    @if(!empty($day['indicators']))
                        <span class="monthly-cell-indicators">
                            @foreach(array_slice($day['indicators'], 0, 2) as $indicator)
                                <span class="monthly-cell-indicator indicator-{{ $indicator['type'] }}" title="{{ $indicator['label'] }}">
                                    {{ $indicator['short'] }}
                                </span>
                            @endforeach
                        </span>
                    @endif
                </button>
            </td>
                        @endforeach
        <td class="monthly-total total-present" data-sort-value="{{ $row['totals']['present'] ?? 0 }}">
            <button type="button" class="monthly-total-button" data-total-status="present" data-total-title="Present" @disabled(($row['totals']['present'] ?? 0) <= 0)>
                <span class="monthly-total-value {{ ($row['totals']['present'] ?? 0) > 0 ? 'has-value' : '' }}">{{ $row['totals']['present'] }}</span>
            </button>
        </td>
        <td class="monthly-total total-late" data-sort-value="{{ $row['totals']['late'] ?? 0 }}">
            <button type="button"
                    class="monthly-total-button"
                    data-total-status="late"
                    data-total-title="Late"
                    data-late-breakdown='@json($row['late_breakdown'] ?? [])'
                    data-late-total="{{ array_sum($row['late_breakdown'] ?? []) }}"
                    data-late-minutes-total="{{ $row['late_minutes_total'] ?? 0 }}"
                    data-opening-time="{{ $employee->officeTime?->opening_time ? \Carbon\Carbon::parse($employee->officeTime->opening_time)->format('h:i A') : 'N/A' }}"
                    data-late-after="{{ $employee->officeTime?->opening_time ? \Carbon\Carbon::parse($employee->officeTime->opening_time)->addMinutes(\App\Http\Controllers\Web\AttendanceMonthlyController::LATE_CHECK_IN_GRACE_MINUTES)->format('h:i A') : __('index.opening_plus_grace') }}"
                     data-total-employees="{{ $totalEmployees }}"
                     data-report-subtitle="{{ $employee->department?->dept_name ?: ($employee->branch?->name ?: $employee->name) }}"
                      data-export-url="{{ request()->fullUrlWithQuery(['export' => 'reduc_xlsx']) }}"
                    @disabled(($row['totals']['late'] ?? 0) <= 0)>
                <span class="monthly-total-value {{ ($row['totals']['late'] ?? 0) > 0 ? 'has-value' : '' }}">{{ $row['totals']['late'] }}</span>
            </button>
        </td>
        <td class="monthly-total" data-sort-value="{{ $row['approved_late_requests'] ?? 0 }}">
            <button type="button" class="monthly-total-button"
                    data-total-status="approved_late"
                    data-total-title="{{ __('index.approved_time_leave') }}"
                    data-employee="{{ $employee->name }}"
                    data-approved-late-days="{{ json_encode(array_values(array_filter($row['days'], fn ($day) => !empty($day['approved_late'])))) }}"
                    @disabled(($row['approved_late_requests'] ?? 0) <= 0)>
                <span class="monthly-total-value {{ ($row['approved_late_requests'] ?? 0) > 0 ? 'has-value' : '' }}">{{ $row['approved_late_requests'] ?? 0 }}</span>
            </button>
        </td>
        <td class="monthly-total total-absent" data-sort-value="{{ $row['totals']['absent'] ?? 0 }}">
            <button type="button" class="monthly-total-button" data-total-status="absent" data-total-title="Absent" @disabled(($row['totals']['absent'] ?? 0) <= 0)>
                <span class="monthly-total-value {{ ($row['totals']['absent'] ?? 0) > 0 ? 'has-value' : '' }}">{{ $row['totals']['absent'] }}</span>
            </button>
        </td>
        <td class="monthly-total total-leave" data-sort-value="{{ $row['totals']['leave'] ?? 0 }}">
            <button type="button" class="monthly-total-button" data-total-status="leave" data-total-title="Leave" @disabled(($row['totals']['leave'] ?? 0) <= 0)>
                <span class="monthly-total-value {{ ($row['totals']['leave'] ?? 0) > 0 ? 'has-value' : '' }}">{{ $row['totals']['leave'] }}</span>
            </button>
        </td>
        <td class="monthly-total" data-sort-value="{{ $row['totals']['off_day'] ?? 0 }}">
            <button type="button" class="monthly-total-button" data-total-status="off_day" data-total-title="Off Day" @disabled(($row['totals']['off_day'] ?? 0) <= 0)>
                <span class="monthly-total-value {{ ($row['totals']['off_day'] ?? 0) > 0 ? 'has-value' : '' }}">{{ $row['totals']['off_day'] }}</span>
            </button>
        </td>
        <td class="monthly-total" data-sort-value="{{ $row['total_days'] ?? 0 }}">
            <button type="button" class="monthly-total-button" data-total-status="all" data-total-title="Total" @disabled(($row['total_days'] ?? 0) <= 0)>
                <span class="monthly-total-value {{ ($row['total_days'] ?? 0) > 0 ? 'has-value' : '' }}">{{ $row['total_days'] }}</span>
            </button>
        </td>
        <td class="monthly-total monthly-bonus-cell" data-sort-value="{{ $row['bonus_eligible_days'] ?? 0 }}">
            <button type="button"
                    class="monthly-bonus-button"
                    data-employee="{{ $employee->name }}"
                    data-bonus-days='@json($row['bonus_days'] ?? [])'
                    data-bonus-eligible-days="{{ $row['bonus_eligible_days'] ?? 0 }}"
                    data-bonus-working-days="{{ $row['bonus_working_days'] ?? 0 }}"
                    data-bonus-amount="{{ $row['bonus_amount'] ?? 0 }}">
                <span class="monthly-bonus-amount {{ ($row['bonus_amount'] ?? 0) > 0 ? 'has-value' : '' }}">
                    ${{ number_format($row['bonus_amount'] ?? 0, 0) }}
                </span>
                <span class="monthly-bonus-mission">
                    {{ number_format($row['bonus_eligible_days'] ?? 0) }}/{{ number_format($row['bonus_working_days'] ?? 0) }}
                </span>
            </button>
        </td>
        <td class="monthly-signal-column" data-sort-value="{{ $row['signal_totals']['pending_day_off'] ?? 0 }}">
            <button type="button" class="monthly-signal-button" data-signal="PO" data-signal-title="{{ __('index.pending_day_off') }}" @disabled(($row['signal_totals']['pending_day_off'] ?? 0) <= 0)>
                <span class="monthly-signal-value {{ ($row['signal_totals']['pending_day_off'] ?? 0) > 0 ? 'has-value' : '' }}">{{ $row['signal_totals']['pending_day_off'] ?? 0 }}</span>
            </button>
        </td>
        <td class="monthly-signal-column" data-sort-value="{{ $row['signal_totals']['pending_leave'] ?? 0 }}">
            <button type="button" class="monthly-signal-button" data-signal="PL" data-signal-title="{{ __('index.pending_leave') }}" @disabled(($row['signal_totals']['pending_leave'] ?? 0) <= 0)>
                <span class="monthly-signal-value {{ ($row['signal_totals']['pending_leave'] ?? 0) > 0 ? 'has-value' : '' }}">{{ $row['signal_totals']['pending_leave'] ?? 0 }}</span>
            </button>
        </td>
        <td class="monthly-signal-column" data-sort-value="{{ $row['signal_totals']['time_leave'] ?? 0 }}">
            <button type="button" class="monthly-signal-button" data-signal="TL" data-signal-title="{{ __('index.time_leave') }}" @disabled(($row['signal_totals']['time_leave'] ?? 0) <= 0)>
                <span class="monthly-signal-value {{ ($row['signal_totals']['time_leave'] ?? 0) > 0 ? 'has-value' : '' }}">{{ $row['signal_totals']['time_leave'] ?? 0 }}</span>
            </button>
        </td>
        <td class="monthly-signal-column" data-sort-value="{{ $row['signal_totals']['time_leave_request'] ?? 0 }}">
            <button type="button" class="monthly-signal-button" data-signal="TR" data-signal-title="{{ __('index.time_leave_request') }}" @disabled(($row['signal_totals']['time_leave_request'] ?? 0) <= 0)>
                <span class="monthly-signal-value {{ ($row['signal_totals']['time_leave_request'] ?? 0) > 0 ? 'has-value' : '' }}">{{ $row['signal_totals']['time_leave_request'] ?? 0 }}</span>
            </button>
        </td>
        <td class="monthly-signal-column" data-sort-value="{{ $row['signal_totals']['no_checkout'] ?? 0 }}">
            <button type="button" class="monthly-signal-button" data-signal="NC" data-signal-title="{{ __('index.no_checkout') }}" @disabled(($row['signal_totals']['no_checkout'] ?? 0) <= 0)>
                <span class="monthly-signal-value {{ ($row['signal_totals']['no_checkout'] ?? 0) > 0 ? 'has-value' : '' }}">{{ $row['signal_totals']['no_checkout'] ?? 0 }}</span>
            </button>
        </td>
        <td class="monthly-signal-column" data-sort-value="{{ $row['signal_totals']['early_check_out'] ?? 0 }}">
            <button type="button" class="monthly-signal-button" data-signal="EC" data-signal-title="{{ __('index.early_check_out') }}" @disabled(($row['signal_totals']['early_check_out'] ?? 0) <= 0)>
                <span class="monthly-signal-value {{ ($row['signal_totals']['early_check_out'] ?? 0) > 0 ? 'has-value' : '' }}">{{ $row['signal_totals']['early_check_out'] ?? 0 }}</span>
            </button>
        </td>
    </tr>
@endforeach
