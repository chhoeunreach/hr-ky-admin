@extends('layouts.master')

@section('title',__('index.office_time'))

@section('action',__('index.lists'))

@section('main-content')

    <section class="content">
        @include('admin.section.flash_message')

        @include('admin.officeTime.common.breadcrumb')
        @php
            $hasFilters = $filters['branch_id'] || isset($filters['shift_type']) || isset($filters['category']) || isset($filters['is_active']);
            $timeFormat = \App\Helpers\AppHelper::check24HoursTimeAppSetting() ? 'H:i:s' : 'h:i A';
            $branchNames = $branches->pluck('name', 'id');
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
                    <table id="officeTimeTable" class="table">
                        <thead>
                        <tr>
                            <th>#</th>
                            <th class="text-center">{{ __('index.opening_time') }}</th>
                            <th class="text-center">{{ __('index.closing_time') }}</th>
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
                        <tbody>

                        @forelse($officeTimes as $key => $value)
                            <tr>
                                <td>{{ $officeTimes->firstItem() + $key }}</td>
                                <td class="text-center" data-sort-value="{{ $value->getRawOriginal('opening_time') }}">
                                    {{ date($timeFormat, strtotime($value->getRawOriginal('opening_time'))) }}
                                </td>
                                <td class="text-center" data-sort-value="{{ $value->getRawOriginal('closing_time') }}">
                                    {{ date($timeFormat, strtotime($value->getRawOriginal('closing_time'))) }}
                                </td>
                                <td class="text-center">{{ucfirst($value->shift)}}</td>
                                <td class="text-center">{{ ucfirst($value->shift_type ?? '') }}</td>
                                @php
                                    $branchName = $branchNames->get($value->branch_id, __('index.unassigned'));
                                    $otherBranches = $branchNames->only($savedBranchIds->get($value->id, []))
                                        ->except([$value->branch_id])->implode(', ');
                                    $branchColumn = $otherBranches === '' ? $branchName : $branchName.', '.$otherBranches;
                                @endphp
                                <td class="text-center text-wrap" data-directory-value="{{ $branchColumn }}">
                                    @if($otherBranches !== '')
                                        <strong>{{ $branchName }}</strong>, {{ $otherBranches }}
                                    @else
                                        {{ $branchName }}
                                    @endif
                                </td>
                                <td class="text-center">{{removeSpecialChars($value->category)}}</td>

                                <td class="text-center">
                                    <label class="switch">
                                        <input class="toggleStatus" href="{{route('admin.office-times.toggle-status',$value->id)}}"
                                               type="checkbox" {{($value->is_active) == 1 ?'checked':''}}>
                                        <span class="slider round"></span>
                                    </label>
                                </td>

                                @canany(['show_office_time','edit_office_time','delete_office_time'])
                                    <td class="text-center">
                                    <ul class="d-flex list-unstyled mb-0 justify-content-center">
                                        @can('edit_office_time')
                                            <li class="me-2">
                                                <a href="{{route('admin.office-times.edit',$value->id)}}" title="{{ __('index.edit') }}">
                                                    <i class="link-icon" data-feather="edit"></i>
                                                </a>
                                            </li>
                                        @endcan

                                        @can('show_office_time')
                                            <li class="me-2">
                                                <a href=""
                                                   id="showOfficeTimeDetail"
                                                   title="{{ __('index.show_detail') }}"
                                                   data-href="{{route('admin.office-times.show',$value->id)}}"
                                                   data-id="{{ $value->id }}">
                                                    <i class="link-icon" data-feather="eye"></i>
                                                </a>
                                            </li>
                                        @endcan

                                        @can('delete_office_time')
                                            <li>
                                                <a href="{{route('admin.office-times.delete',$value->id)}}" title="{{ __('index.delete') }}">
                                                    <i class="link-icon"  data-feather="delete"></i>
                                                </a>
                                            </li>
                                        @endcan

                                    </ul>
                                </td>
                                @endcanany
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ Gate::any(['show_office_time', 'edit_office_time', 'delete_office_time']) ? 9 : 8 }}">
                                    <p class="text-center"><b>{{ __('index.no_records_found') }}</b></p>
                                </td>
                            </tr>
                        @endforelse

                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card-footer d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div class="small text-muted">
                    {{ __('index.showing') }} {{ $officeTimes->firstItem() ?? 0 }}
                    {{ __('index.to') }} {{ $officeTimes->lastItem() ?? 0 }}
                    {{ __('index.of') }} {{ number_format($officeTimes->total()) }} {{ __('index.entries') }}
                </div>
                {{ $officeTimes->links() }}
            </div>
        </div>
    </section>
    @include('admin.officeTime.show')
@endsection

@section('scripts')

    @include('admin.officeTime.common.scripts')
    <script>
        $(function () {
            $('#officeTimeBranchFilter').select2({width: '100%'});
        });
    </script>
@endsection
