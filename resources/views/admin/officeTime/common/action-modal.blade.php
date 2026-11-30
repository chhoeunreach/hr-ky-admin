<div class="modal fade" id="officeTimeActionModal" tabindex="-1" aria-labelledby="officeTimeActionTitle"
     aria-hidden="true" data-refresh-failed="{{ __('index.office_time_list_refresh_failed') }}">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-fullscreen-md-down">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="officeTimeActionTitle">{{ __('index.office_time') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('index.close') }}"></button>
            </div>
            <div class="modal-body p-0">
                <iframe class="w-100 border-0 d-block" style="height: 70vh"
                        title="{{ __('index.office_time') }}" data-office-time-frame></iframe>
            </div>
        </div>
    </div>
</div>
