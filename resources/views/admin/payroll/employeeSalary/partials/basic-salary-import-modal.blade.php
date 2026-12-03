@can('import_basic_salary')
    <div class="modal fade" id="basicSalaryImportModal" tabindex="-1" aria-labelledby="basicSalaryImportTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form action="{{ route('admin.employee-salaries.basic-salaries.import.store') }}" method="post" enctype="multipart/form-data" data-basic-salary-import-form>
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title" id="basicSalaryImportTitle">{{ __('index.employee_basic_salary_import') }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('index.close') }}"></button>
                    </div>
                    <div class="modal-body">
                        <div class="alert alert-danger mb-3" role="alert" data-basic-salary-import-error hidden></div>
                        <div class="alert alert-success mb-3" role="status" data-basic-salary-import-success hidden></div>
                        <div class="mb-3">
                            <label class="form-label" for="basicSalaryImportFile">{{ __('index.file') }}</label>
                            <input class="form-control" id="basicSalaryImportFile" type="file" name="file" accept=".csv,.xlsx,.txt" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="basicSalaryImportAction">{{ __('index.import_existing_salary_action') }}</label>
                            <select class="form-select" id="basicSalaryImportAction" name="existing_action" required>
                                <option value="overwrite">{{ __('index.import_overwrite_existing') }}</option>
                                <option value="skip">{{ __('index.import_skip_existing') }}</option>
                            </select>
                            <div class="form-text">{{ __('index.import_existing_salary_action_help') }}</div>
                        </div>
                        <p class="small text-muted mb-0">{{ __('index.employee_basic_salary_import_help') }}</p>
                        <a class="btn btn-link px-0" href="{{ asset('templates/employee_basic_salary_import_template.csv') }}" download>{{ __('index.download') }} CSV</a>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('index.cancel') }}</button>
                        <button class="btn btn-primary" type="submit" data-basic-salary-import-submit>{{ __('index.import') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endcan
