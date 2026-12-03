@extends('layouts.master')

@section('title', __('index.employee_basic_salary_import'))
@section('action', __('index.import'))

@section('button')
    <a class="btn btn-sm btn-primary" href="{{ route('admin.employee-salaries.index') }}">{{ __('index.back') }}</a>
@endsection

@section('main-content')
    <section class="content">
        @include('admin.section.flash_message')
        @include('admin.payroll.employeeSalary.common.breadcrumb')
        <div class="card">
            <div class="card-header"><h5 class="mb-0">{{ __('index.employee_basic_salary_import') }}</h5></div>
            <div class="card-body">
                <p>{{ __('index.employee_basic_salary_import_help') }}</p>
                <form action="{{ route('admin.employee-salaries.basic-salaries.import.store') }}" method="post" enctype="multipart/form-data">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label" for="basicSalaryFile">{{ __('index.file') }}</label>
                        <input class="form-control" id="basicSalaryFile" type="file" name="file" accept=".csv,.xlsx,.txt" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="existingAction">{{ __('index.import_existing_salary_action') }}</label>
                        <select class="form-select" id="existingAction" name="existing_action" required>
                            <option value="overwrite" @selected(old('existing_action', 'overwrite') === 'overwrite')>{{ __('index.import_overwrite_existing') }}</option>
                            <option value="skip" @selected(old('existing_action') === 'skip')>{{ __('index.import_skip_existing') }}</option>
                        </select>
                        <div class="form-text">{{ __('index.import_existing_salary_action_help') }}</div>
                    </div>
                    <div class="d-flex gap-2">
                        <button class="btn btn-primary" type="submit">{{ __('index.import') }}</button>
                        <a class="btn btn-outline-secondary" href="{{ asset('templates/employee_basic_salary_import_template.csv') }}" download>{{ __('index.download') }} CSV</a>
                    </div>
                </form>
                <hr>
                <p class="small text-muted mb-0">Columns: <code>username</code>, <code>basic_salary</code>. The salary type is set to fixed automatically. Existing employees only; the whole import rolls back if any row is invalid.</p>
            </div>
        </div>
    </section>
@endsection
