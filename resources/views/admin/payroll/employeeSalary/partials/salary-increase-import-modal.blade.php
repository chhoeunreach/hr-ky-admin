@can('import_salary_increase')
    @php
        $salaryIncreaseExactTimeReady = \Illuminate\Support\Facades\Schema::hasColumn('salary_revise_histories', 'effective_at')
            && \Illuminate\Support\Facades\Schema::hasColumn('salary_revise_histories', 'recorded_at');
    @endphp
    <div class="modal fade" id="salaryIncreaseImportModal" tabindex="-1" aria-labelledby="salaryIncreaseImportTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                @if($salaryIncreaseExactTimeReady)
                    <form action="{{ route('admin.employee-salaries.increases.import.store') }}" method="post" enctype="multipart/form-data" data-salary-increase-import-form>
                        @csrf
                @endif
                    <div class="modal-header">
                        <h5 class="modal-title" id="salaryIncreaseImportTitle">{{ __('index.salary_increase_import') }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('index.close') }}"></button>
                    </div>
                    <div class="modal-body">
                        @if(!$salaryIncreaseExactTimeReady)
                            <div class="alert alert-warning mb-0" role="alert">
                                <p class="mb-2">{{ __('index.salary_exact_time_migration_required') }}</p>
                                <code>php artisan migrate --path=database/migrations/2026_12_02_000002_add_exact_timestamps_to_salary_revise_histories.php</code>
                            </div>
                        @else
                            <div class="alert alert-danger mb-3" role="alert" data-salary-increase-import-error hidden></div>
                            <div class="alert alert-success mb-3" role="status" data-salary-increase-import-success hidden></div>
                            <div class="mb-3">
                                <label class="form-label" for="salaryIncreaseImportFile">{{ __('index.file') }}</label>
                                <input class="form-control" id="salaryIncreaseImportFile" type="file" name="file" accept=".csv,.xlsx,.txt" required>
                            </div>
                            @include('admin.payroll.employeeSalary.partials.salary-increase-import-fields', ['prefix' => 'salaryIncreaseModal'])
                            <p class="small text-muted">{{ __('index.salary_increase_import_help') }}</p>
                            <p class="small mb-2">{{ __('index.salary_increase_import_history_note') }}</p>
                            <a href="{{ asset('templates/employee_salary_increase_import_template.csv') }}" download>{{ __('index.download') }} CSV</a>
                        @endif
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('index.cancel') }}</button>
                        @if($salaryIncreaseExactTimeReady)
                            <button class="btn btn-primary" type="submit" data-salary-increase-import-submit>{{ __('index.import') }}</button>
                        @endif
                    </div>
                @if($salaryIncreaseExactTimeReady)
                    </form>
                @endif
            </div>
        </div>
    </div>
@endcan
