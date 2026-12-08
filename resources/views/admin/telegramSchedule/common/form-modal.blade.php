@include('admin.section.management-ui')
<div class="modal fade management-modal" id="telegramScheduleActionModal" tabindex="-1" aria-labelledby="telegramScheduleActionModalTitle" aria-hidden="true" data-index-url="{{ route('admin.telegram-schedules.index') }}">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-fullscreen-lg-down">
        <div class="modal-content">
            <div class="modal-header py-2.5 px-3 bg-white border-bottom">
                <h5 class="modal-title fs-6 fw-bold text-dark d-flex align-items-center gap-2 mb-0" id="telegramScheduleActionModalTitle">
                    <i data-feather="clock" class="text-primary" style="width: 18px; height: 18px;"></i>
                    <span>{{ __('index.telegram_scheduled_reports') }}</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('index.close') }}"></button>
            </div>
            <div class="modal-body p-0 flex-grow-1" style="overflow: hidden;">
                <iframe class="w-100 h-100 border-0 d-block" title="Telegram Scheduled Report" data-telegram-schedule-action-frame></iframe>
            </div>
        </div>
    </div>
</div>
