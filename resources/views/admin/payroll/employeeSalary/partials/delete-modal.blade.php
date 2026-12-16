@can('delete_salary')
    <div class="modal fade" id="employeeSalaryClearModal" tabindex="-1" aria-labelledby="employeeSalaryClearTitle" aria-hidden="true"
         data-count-label="{{ __('index.salary_clear_count', ['count' => '__COUNT__']) }}">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" method="post" action="{{ route('admin.employee-salaries.clear') }}" data-salary-delete-form>
                @csrf
                @method('DELETE')
                <input type="hidden" name="employee_ids">
                <div class="modal-header">
                    <h5 class="modal-title" id="employeeSalaryClearTitle">{{ __('index.salary_clear_selected') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('index.close') }}"></button>
                </div>
                <div class="modal-body">
                    <p class="fw-semibold" data-salary-delete-employee></p>
                    @foreach(['increases', 'all'] as $scope)
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="radio" name="scope" id="salaryClear-{{ $scope }}" value="{{ $scope }}" @checked($scope === 'increases')>
                            <label class="form-check-label" for="salaryClear-{{ $scope }}">{{ __('index.salary_clear_'.$scope) }}
                                <small class="text-muted d-block">{{ __('index.salary_clear_'.$scope.'_help') }}</small></label>
                        </div>
                    @endforeach
                    <p class="mb-0 small">{{ __('index.salary_clear_note') }}</p>
                    <div class="text-danger mt-2" role="alert" data-salary-delete-error></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('index.cancel') }}</button>
                    <button type="submit" class="btn btn-danger">{{ __('index.delete') }}</button>
                </div>
            </form>
        </div>
    </div>
@endcan
