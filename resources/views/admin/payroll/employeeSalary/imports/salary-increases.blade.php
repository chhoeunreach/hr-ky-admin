@extends('layouts.master')

@section('title', __('index.salary_increase_import'))
@section('action', __('index.import'))

@section('button')
    <a class="btn btn-sm btn-primary" href="{{ route('admin.employee-salaries.index') }}">{{ __('index.back') }}</a>
@endsection

@section('main-content')
    <section class="content">
        @include('admin.section.flash_message')
        @include('admin.payroll.employeeSalary.common.breadcrumb')
        <div class="card">
            <div class="card-header"><h5 class="mb-0">{{ __('index.salary_increase_import') }}</h5></div>
            <div class="card-body">
                <p>{{ __('index.salary_increase_import_help') }}</p>
                @if(!$exactTimeReady)
                    <div class="alert alert-warning" role="alert">
                        <p class="mb-2">{{ __('index.salary_exact_time_migration_required') }}</p>
                        <p class="mb-1">{{ __('index.salary_exact_time_migration_command') }}</p>
                        <code>php artisan migrate --path=database/migrations/2026_12_02_000002_add_exact_timestamps_to_salary_revise_histories.php</code>
                    </div>
                @else
                    <form action="{{ route('admin.employee-salaries.increases.import.store') }}" method="post" enctype="multipart/form-data">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label" for="salaryIncreaseFile">{{ __('index.file') }}</label>
                            <input class="form-control" id="salaryIncreaseFile" type="file" name="file" accept=".csv,.xlsx,.txt" required>
                        </div>
                        <div class="d-flex gap-2">
                            <button class="btn btn-primary" type="submit">{{ __('index.import') }}</button>
                            <a class="btn btn-outline-secondary" href="{{ asset('templates/employee_salary_increase_import_template.csv') }}" download>{{ __('index.download') }} CSV</a>
                        </div>
                    </form>
                @endif
                <hr>
                <p class="small text-muted mb-0">Columns: <code>username</code>, <code>increase_amount</code>, <code>recorded_at</code>, <code>reason</code>. recorded_at uses ISO 8601 with an explicit UTC offset. The effective time defaults to import time; revised salary, increment totals, percentages, and full history are calculated automatically.</p>
            </div>
        </div>
    </section>
@endsection
