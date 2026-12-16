@extends('layouts.master')
@section('title', __('index.monthly_payroll_preview'))
@section('action', __('index.monthly_payroll_preview'))
@section('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/monthly-payroll.css') }}?v={{ filemtime(public_path('assets/css/monthly-payroll.css')) }}">
@endsection
@section('main-content')
<section class="content monthly-payroll-page">
    @include('admin.section.flash_message')
    <div class="monthly-payroll-heading"><h4 class="mb-1">{{ __('index.monthly_payroll_preview') }} · {{ $filters['month'] }}</h4>
        <div class="d-flex flex-wrap gap-2 mt-2">@foreach($branchPreviews as $branchPreview)<span class="badge bg-light text-secondary border">{{ $branchPreview['branch_name'] }} · {{ __(!empty($branchPreview['already_saved']) ? 'index.monthly_payroll_saved_record' : 'index.monthly_payroll_preview') }}</span>@endforeach</div>
    </div>
    @php $isReplacing = collect($branchPreviews)->contains(fn ($item) => !empty($item['replaces'])); @endphp
    <div class="alert {{ $isReplacing ? 'alert-danger' : 'alert-info' }}">{{ __($isReplacing ? 'index.monthly_payroll_regenerate_warning' : 'index.monthly_payroll_preview_help') }}</div>
    @if($emptyBranches)<div class="alert alert-light border small">{{ __('index.monthly_payroll_empty_branches') }} {{ implode(' · ', $emptyBranches) }}</div>@endif
    @if($canSave)
        @can('edit_payroll')
            <div class="card mb-3"><div class="card-body">
                <h6 class="mb-1">{{ __('index.monthly_payroll_import') }}</h6>
                <p class="text-muted small">{{ __('index.monthly_payroll_import_help') }}</p>
                <form method="post" action="{{ route('admin.monthly-payroll.preview.import', $token) }}" enctype="multipart/form-data" class="d-flex flex-wrap align-items-end gap-2" data-payroll-preview-import>
                    @csrf
                    <a class="btn btn-outline-primary" href="{{ route('admin.monthly-payroll.preview.import-template', $token) }}"><i data-feather="download" aria-hidden="true"></i> {{ __('index.monthly_payroll_import_template') }}</a>
                    <div class="flex-grow-1" style="min-width: 220px; max-width: 420px;">
                        <label for="monthlyPayrollImportFile" class="form-label">{{ __('index.file') }}</label>
                        <input id="monthlyPayrollImportFile" type="file" name="file" class="form-control" accept=".xlsx,.xls,.csv" required>
                    </div>
                    <button type="submit" class="btn btn-primary"><i data-feather="upload" aria-hidden="true"></i> {{ __('index.import') }}</button>
                </form>
            </div></div>
        @endcan
    @endif
    @include('admin.payroll.monthly.summary')
    <form method="post" action="{{ route('admin.monthly-payroll.preview.save', $token) }}" class="monthly-payroll-preview-actions" @if($canSave) data-payroll-preview-save @endif>
        @csrf
        <a class="btn btn-outline-secondary" href="{{ $returnUrl }}">{{ __('index.cancel') }}</a>
        @if($canSave)<button type="submit" class="btn {{ $isReplacing ? 'btn-danger' : 'btn-primary' }}"><i data-feather="save" aria-hidden="true"></i>{{ __($isReplacing ? 'index.monthly_payroll_regenerate_save' : 'index.monthly_payroll_save_record') }}</button>@else<span class="align-self-center text-muted small">{{ __('index.monthly_payroll_all_saved') }}</span>@endif
    </form>
    @include('admin.payroll.monthly.results')
</section>
@endsection
@section('scripts')
    <script src="{{ asset('assets/js/monthly-payroll-generate.js') }}?v={{ filemtime(public_path('assets/js/monthly-payroll-generate.js')) }}"></script>
@endsection
