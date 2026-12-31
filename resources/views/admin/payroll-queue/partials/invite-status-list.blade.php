<div class="card border-0 shadow-sm payroll-queue-list payroll-managed-list">
    {{-- The shared toolbar submits this form for its refresh button. --}}
    <form id="queueInviteForm" action="{{ route('admin.payroll-queue.index') }}" method="GET" hidden>
        <input type="hidden" name="sessionId" value="{{ $session->id }}">
    </form>
    @include('admin.section.directory-toolbar', [
        'directoryTable' => 'queueInviteTable',
        'directoryForm' => 'queueInviteForm',
        'directorySearch' => 'queueInviteSearch',
        'directorySearchKey' => 'invite_search',
        'directoryRecords' => $invite_employees,
        'directoryTitle' => __('index.employees_to_pay'),
        'directoryIcon' => 'users',
        'directoryCanAdd' => true,
        'directoryAddModal' => 'qrModal',
        'directoryAddLabel' => __('index.send_or_show_qr'),
        'directoryPageSizeId' => 'queueInvitePageSize',
        'directoryPageSizes' => [10, 25, 50, 100, 'all'],
        'directoryDefaultSize' => '25',
        'directoryCurrentSize' => '25',
        'directoryLive' => true,
        'directoryClient' => true,
        'directoryExcelColumnsUrl' => route('admin.payroll-queue.employees.export-columns', ['sessionId' => $session->id]),
    ])
    <div class="px-3 py-2 small text-muted">{{ __('index.track_invite_and_scan_status', ['month' => $session->month]) }}</div>
    <div class="card-body p-0">
        <div class="table-responsive directory-managed-scroll">
            <table class="table directory-managed-table" id="queueInviteTable">
                <thead>
                    <tr>
                        <th style="width: 60px;">#</th>
                        <th>{{ __('index.employee') }}</th>
                        <th>{{ __('index.branch') }} / {{ __('index.department') }}</th>
                        <th>{{ __('index.status') }}</th>
                        <th>{{ __('index.ticket_number') }}</th>
                        <th>{{ __('index.time') }}</th>
                    </tr>
                </thead>
                <tbody id="inviteEmployeesContainer">
                    @include('admin.payroll-queue.partials.invite-status-rows')
                </tbody>
            </table>
        </div>
        <div class="d-flex align-items-center justify-content-end gap-2 p-3 border-top no-print">
            <span class="small text-muted me-auto" data-table-range aria-live="polite"></span>
            <button type="button" class="directory-tool-button" data-table-page="-1" aria-label="{{ __('index.previous') }}"><i data-feather="chevron-left"></i></button>
            <button type="button" class="directory-tool-button" data-table-page="1" aria-label="{{ __('index.next') }}"><i data-feather="chevron-right"></i></button>
        </div>
    </div>
</div>
