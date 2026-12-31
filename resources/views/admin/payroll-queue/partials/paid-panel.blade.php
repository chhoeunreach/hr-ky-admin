<div class="card border-0 shadow-sm h-100 payroll-queue-list payroll-managed-list">
    {{-- The shared toolbar submits this form for its refresh button. --}}
    <form id="queuePaidForm" action="{{ route('admin.payroll-queue.index') }}" method="GET" hidden>
        <input type="hidden" name="sessionId" value="{{ $session->id }}">
    </form>
    @include('admin.section.directory-toolbar', [
        'directoryTable' => 'queuePaidTable',
        'directoryForm' => 'queuePaidForm',
        'directorySearch' => 'queuePaidSearch',
        'directorySearchKey' => 'paid_search',
        'directoryRecords' => $paid_tickets,
        'directoryTitle' => __('index.paid_successfully'),
        'directoryIcon' => 'check-circle',
        'directoryCanAdd' => false,
        'directoryPageSizeId' => 'queuePaidPageSize',
        'directoryPageSizes' => [10, 25, 50, 100, 'all'],
        'directoryDefaultSize' => '25',
        'directoryCurrentSize' => '25',
        'directoryLive' => true,
        'directoryClient' => true,
    ])
    <div class="px-3 py-2 small text-muted">
        {{ __('index.amount_paid') }}: <strong class="text-success" id="queuePaidTotal">${{ number_format($stats['total_amount_paid'] ?? 0, 2) }}</strong>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive directory-managed-scroll">
            <table class="table directory-managed-table" id="queuePaidTable">
                <thead>
                    <tr>
                        <th style="width: 90px;">{{ __('index.ticket') }}</th>
                        <th>{{ __('index.employee') }}</th>
                        <th>{{ __('index.paid_time') }}</th>
                        <th>{{ __('index.payment_method') }}</th>
                        <th class="text-end">{{ __('index.amount_paid') }}</th>
                        <th class="text-end" data-directory-actions style="width: 80px;">{{ __('index.payslip_slip') }}</th>
                    </tr>
                </thead>
                <tbody id="paidEmployeesContainer">
                    @include('admin.payroll-queue.partials.paid-rows')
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
