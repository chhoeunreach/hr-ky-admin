@extends('layouts.master')

@section('title',__('index.office_time'))

@section('action',__('index.lists'))

@section('main-content')

    <section class="content">
        @include('admin.section.flash_message')
        <div id="officeTimeActionNotice" class="alert" role="status" hidden></div>

        @include('admin.officeTime.common.breadcrumb')
        @php
            $hasFilters = $filters['branch_id'] || isset($filters['shift_type']) || isset($filters['category']) || isset($filters['is_active']);
        @endphp
        <div class="directory-filter-panel mb-4">
            @include('admin.section.directory-filter-heading', ['directoryCollapse' => 'officeTimeFilters', 'directoryExpanded' => $hasFilters])
            <div id="officeTimeFilters" class="collapse{{ $hasFilters ? ' show' : '' }}">
                <form id="officeTimeFilterForm" class="directory-filter-form" action="{{ route('admin.office-times.index') }}" method="get">
                    <div class="row g-3 align-items-end">
                        @if($branches->isNotEmpty())
                            <div class="col-xl-3 col-md-6">
                                <label for="officeTimeBranchFilter" class="form-label">{{ __('index.branch') }}</label>
                                <select class="form-control" id="officeTimeBranchFilter" name="branch_id[]" multiple
                                        data-placeholder="{{ __('index.all_branches') }}">
                                    @foreach($branches as $branch)
                                        <option value="{{ $branch->id }}" @selected(in_array($branch->id, $filters['branch_id']))>{{ $branch->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        <div class="col-xl-3 col-md-6">
                            <label for="officeTimeShiftTypeFilter" class="form-label">{{ __('index.type') }}</label>
                            <select class="form-select" id="officeTimeShiftTypeFilter" name="shift_type">
                                <option value="">{{ __('index.all_types') }}</option>
                                @foreach($shifts as $type)
                                    <option value="{{ $type->value }}" @selected(($filters['shift_type'] ?? '') === $type->value)>{{ ucfirst($type->name) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-xl-3 col-md-6">
                            <label for="officeTimeCategoryFilter" class="form-label">{{ __('index.category') }}</label>
                            <select class="form-select" id="officeTimeCategoryFilter" name="category">
                                <option value="">{{ __('index.all_categories') }}</option>
                                @foreach($category as $value)
                                    <option value="{{ $value }}" @selected(($filters['category'] ?? '') === $value)>{{ removeSpecialChars($value) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-xl-3 col-md-6">
                            <label for="officeTimeStatusFilter" class="form-label">{{ __('index.status') }}</label>
                            <select class="form-select" id="officeTimeStatusFilter" name="is_active">
                                <option value="">{{ __('index.all_status') }}</option>
                                <option value="1" @selected(($filters['is_active'] ?? '') === '1')>{{ __('index.active') }}</option>
                                <option value="0" @selected(($filters['is_active'] ?? '') === '0')>{{ __('index.inactive') }}</option>
                            </select>
                        </div>
                    </div>

                    @include('admin.section.directory-filter-actions', ['directoryResetUrl' => route('admin.office-times.index')])
                </form>
            </div>
        </div>
        <div class="card">
            @include('admin.section.directory-toolbar', [
                'directoryTable' => 'officeTimeTable',
                'directoryForm' => 'officeTimeFilterForm',
                'directorySearch' => 'officeTimeSearch',
                'directorySearchInForm' => true,
                'directoryCurrentSearch' => $filters['search'],
                'directoryRecords' => $officeTimes,
                'directoryTitle' => __('index.office_time_lists'),
                'directoryIcon' => 'clock',
                'directoryPermission' => 'create_office_time',
                'directoryAddUrl' => route('admin.office-times.create'),
                'directoryAddLabel' => __('index.add_office_time'),
                'directoryDefaultSize' => '25',
                'directoryPageSizes' => $pageSizes,
                'directoryCurrentSize' => $pageSize,
                'directorySearchKey' => 'search',
                'directoryLive' => false,
            ])
            <div class="card-body">
                <div class="table-responsive">
                    <table id="officeTimeTable" class="table" tabindex="-1">
                        <thead>
                        <tr>
                            <th class="text-center">{{ __('index.office_time_rank') }}</th>
                            <th class="text-center">{{ __('index.opening_time') }}</th>
                            <th class="text-center">{{ __('index.closing_time') }}</th>
                            <th class="text-center">{{ __('index.total_hours') }}</th>
                            <th class="text-center">{{ __('index.shift') }}</th>
                            <th class="text-center">{{ __('index.type') }}</th>
                            <th class="text-center">{{ __('index.branch') }}</th>
                            <th class="text-center">{{ __('index.category') }}</th>
                            <th class="text-center">{{ __('index.status') }}</th>
                            @canany(['show_office_time','edit_office_time','delete_office_time'])
                                <th class="text-center" data-directory-actions>{{ __('index.action') }}</th>
                            @endcan
                        </tr>
                        </thead>
                        @include('admin.officeTime.common.list-rows')
                    </table>
                </div>
            </div>
            @include('admin.officeTime.common.list-pagination')
        </div>
    </section>
    @include('admin.officeTime.show')
    @include('admin.officeTime.common.action-modal')
@endsection

@section('scripts')

    @include('admin.officeTime.common.scripts')
    <script src="{{ asset('assets/js/office-time-actions.js') }}?v={{ filemtime(public_path('assets/js/office-time-actions.js')) }}"></script>
    <script>
        $(function () {
            $('#officeTimeBranchFilter').select2({width: '100%'});
        });
    </script>
@endsection
