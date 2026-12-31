<div class="row g-4">
    {{-- Waiting list: replaced as a whole on every live update --}}
    <div class="col-lg-6 col-md-12" id="waitingPanelContainer">
        @include('admin.payroll-queue.partials.waiting-panel')
    </div>

    {{-- Paid list: only its rows are replaced, so the toolbar keeps its state --}}
    <div class="col-lg-6 col-md-12">
        @include('admin.payroll-queue.partials.paid-panel')
    </div>
</div>
