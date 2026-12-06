@extends('layouts.master')

@section('title',__('index.leave_type'))

@section('action',__('index.lists'))

@section('button')
    <a class="btn btn-success mb-3 me-2" href="{{ route('admin.leaves.export-excel', request()->query()) }}">
        <i class="link-icon" data-feather="download"></i> {{ __('index.export_excel') }}
    </a>
    @canany(['leave_type_create','access_admin_leave'])
        <button class="btn btn-outline-success import-leaveType mb-3 me-2" type="button">
            <i class="link-icon" data-feather="upload"></i> Import Excel
        </button>
        <button class="btn btn-primary create-leaveType mb-3">
            <i class="link-icon" data-feather="plus"></i> {{ __('index.add_leave_type') }}
        </button>
    @endcan
@endsection
@section('main-content')

    <section class="content">

        @include('admin.section.flash_message')

        @include('admin.leaveType.common.breadcrumb')
        @php
            $selectedFilterBranches = collect((array) ($filterParameters['branch_id'] ?? []))->filter()->map(fn($v) => (string) $v)->all();
        @endphp
        <div class="card mb-4">
            <div class="card-header">
                <h6 class="card-title mb-0">@lang('index.leave_type_filter')</h6>
            </div>
            <form class="forms-sample card-body pb-0" action="{{ route('admin.leaves.index') }}" method="get">

                <div class="row align-items-center">
                    @if(!isset(auth()->user()->branch_id))
                        <div class="col-lg-4 col-md-6 mb-4">
                            <select class="form-select" id="branch" name="branch_id[]" multiple data-placeholder="{{ __('index.all_branches') }}">
                                <option value="__all__">✓ {{ __('index.select_all') }} ({{ __('index.all_branches') }})</option>
                                @if(isset($companyDetail))
                                    @foreach($companyDetail->branches()->get() as $key => $branch)
                                        <option value="{{$branch->id}}"
                                            {{ in_array((string) $branch->id, $selectedFilterBranches, true) ? 'selected': '' }}>
                                            {{ucfirst($branch->name)}}</option>
                                    @endforeach
                                @endif
                            </select>
                        </div>
                    @endif

                    <div class="col-lg-4 col-md-6 mb-4">
                        <input type="text" class="form-control" name="type" id="title" placeholder="{{ __('index.leave_type') }}"
                               value="{{ $filterParameters['type'] }}">
                    </div>

                    <div class="col-lg-4 col-md-6 mb-4">
                        <div class="d-flex">
                            <button type="submit"
                                    class="btn btn-block btn-success me-2">@lang('index.filter')</button>
                            <a class="btn btn-block btn-primary"
                               href="{{ route('admin.leaves.index') }}">@lang('index.reset')</a>
                        </div>
                    </div>
                </div>
            </form>
        </div>

        <div class="card">
            <div class="card-body">
                <div class="table-responsive">
                    <table id="dataTableExample" class="table align-middle">
                        <thead>
                        <tr>
                            <th class="text-center">#</th>
                            <th>{{ __('index.type') }}</th>
                            <th>{{ __('index.branch') }}</th>
                            <th class="text-center">{{ __('index.is_paid') }}</th>
                            <th class="text-center">{{ __('index.allocated_days') }}</th>
                            <th class="text-center">{{ __('index.leave_requests') }}</th>
                            <th class="text-center">{{ __('index.status') }}</th>
                            @canany(['leave_type_edit','leave_type_delete','access_admin_leave'])
                                <th class="text-center">{{ __('index.action') }}</th>
                            @endcanany
                        </tr>
                        </thead>
                        <tbody>

                        @forelse($leaveTypes as $key => $value)
                            @php
                                $branchList = $value->branches ?? collect();
                            @endphp
                            <tr>
                                <td class="text-center">{{ $key + 1 }}</td>
                                <td>
                                    <div class="fw-semibold">{{ ucfirst($value->name) }}</div>
                                    <small class="text-muted">{{ $branchList->count() }} {{ __('index.branches') }}</small>
                                </td>
                                <td>
                                    <div class="d-flex flex-wrap gap-1">
                                        @forelse($branchList as $bItem)
                                            <span class="badge bg-light text-primary border">{{ ucfirst($bItem->name) }}</span>
                                        @empty
                                            <span class="text-muted">-</span>
                                        @endforelse
                                    </div>
                                </td>
                                <td class="text-center">{{ ($value->is_paid_any ?? ($value->leave_allocated > 0)) ? __('index.yes') : __('index.no') }}</td>
                                <td class="text-center">{{ $value->allocated_summary ?? ($value->leave_allocated ?? '-') }}</td>
                                <td class="text-center">
                                    <span class="badge bg-light text-dark border">{{ number_format($value->requests_count ?? 0) }}</span>
                                </td>
                                <td class="text-center">
                                    <label class="switch">
                                        <input class="toggleStatus"
                                               href="{{route('admin.leaves.toggle-status',$value->id)}}"
                                               type="checkbox" {{($value->is_active) == 1 ?'checked':''}}>
                                        <span class="slider round"></span>
                                    </label>
                                </td>
                                @canany(['leave_type_edit','leave_type_delete','access_admin_leave'])
                                    <td class="text-center">
                                        <ul class="d-flex list-unstyled mb-0 justify-content-center align-items-center gap-2">
                                            @canany(['leave_type_edit','access_admin_leave'])
                                                <li>
                                                    <a class="edit-leaveType" style="cursor: pointer;" data-id="{{ $value->id }}" data-href="{{ route('admin.leaves.edit', $value->id) }}" title="{{ __('index.edit') }}">
                                                        <i class="link-icon" data-feather="edit"></i>
                                                    </a>
                                                </li>
                                            @endcanany

                                            @canany(['leave_type_delete','access_admin_leave'])
                                                <li>
                                                    <a class="deleteLeaveType text-danger"
                                                       style="cursor: pointer;"
                                                       data-href="{{route('admin.leaves.delete',$value->id)}}"
                                                       title="{{ __('index.delete_leave_type') }} / {{ __('index.department_merge_button') }}">
                                                        <i class="link-icon" data-feather="trash-2"></i>
                                                    </a>
                                                </li>
                                            @endcanany
                                        </ul>
                                    </td>
                                @endcanany
                            </tr>
                        @empty
                            <tr>
                                <td colspan="100%">
                                    <p class="text-center"><b>{{ __('index.no_records_found') }}</b></p>
                                </td>
                            </tr>
                        @endforelse

                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    </section>

    <div class="modal fade" id="leaveTypeModal" tabindex="-1" aria-labelledby="leaveTypeModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header text-center">
                    <h5 class="modal-title" id="leaveTypeModalLabel">{{ __('index.add_leave_type') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('index.close') }}"></button>
                </div>
                <div class="modal-body">
                    <form id="leaveTypeForm" class="forms-sample" enctype="multipart/form-data" method="POST">
                        @csrf
                        <input type="hidden" name="_method" id="formMethod" value="POST">

                        <div class="row">
                            @if(!isset(auth()->user()->branch_id))
                                <div class="col-lg-12 mb-4">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <label for="branch_id" class="form-label mb-0">{{ __('index.branch') }} <span style="color: red">*</span></label>
                                        <div class="btn-group btn-group-sm" role="group">
                                            <button type="button" class="btn btn-xs btn-outline-primary" id="btnSelectAllLeaveBranches">{{ __('index.select_all') }}</button>
                                            <button type="button" class="btn btn-xs btn-outline-secondary" id="btnClearAllLeaveBranches">{{ __('index.clear_all') }}</button>
                                        </div>
                                    </div>
                                    <select class="form-select" id="branch_id" name="branch_id[]" multiple required>
                                        <option value="__all__">✓ {{ __('index.select_all') }} ({{ __('index.all_branches') }})</option>
                                        @if(isset($companyDetail))
                                            @foreach($companyDetail->branches()->get() as $key => $branch)
                                                <option value="{{$branch->id}}">{{ucfirst($branch->name)}}</option>
                                            @endforeach
                                        @endif
                                    </select>
                                    <small class="form-text text-muted">One shared leave type will be assigned to the selected branches.</small>
                                </div>
                            @endif
                            <div class="col-lg-6 mb-4">
                                <label for="name" class="form-label">{{ __('index.leave_type_name') }}  <span style="color: red">*</span></label>
                                <input type="text" class="form-control" id="name" name="name" value="{{ old('name') }}" required autocomplete="off" placeholder="{{ __('index.leave_type_placeholder') }}">
                            </div>
                            <div class="col-lg-6 mb-4">
                                <label for="gender" class="form-label">{{ __('index.applies_to_gender') }}</label>
                                <select class="form-select" id="gender" name="gender" required>
                                    <option value="" disabled>{{ __('index.select_gender') }}</option>
                                    @foreach($genders as $gender)
                                        <option value="{{ $gender->value }}">
                                            {{ ucfirst($gender->name) }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-lg-6 mb-4">
                                <label for="leave_paid" class="form-label">{{ __('index.is_paid_leave') }} <span style="color: red">*</span></label>
                                <select class="form-select" id="leave_paid" required name="leave_paid">
                                    <option value="" disabled></option>
                                    <option value="1">{{ __('index.yes') }}</option>
                                    <option value="0">{{ __('index.no') }}</option>
                                </select>
                            </div>

                            <div class="col-lg-6 mb-4 leaveAllocated">
                                <label for="leave_allocated" class="form-label">{{ __('index.leave_allocated_days') }} <span style="color: red">*</span></label>
                                <input type="number" min="1" class="form-control" id="leave_allocated" name="leave_allocated" value="{{ old('leave_allocated') }}" autocomplete="off" placeholder="">
                            </div>

                            <div class="col-lg-12">
                                <button type="submit" class="btn btn-primary">
                                    <i class="link-icon" data-feather="plus"></i> <span id="submitButtonText">{{ __('index.save') }}</span>
                                </button>
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('index.cancel') }}</button>
                            </div>
                        </div>

                    </form>
                </div>
            </div>
        </div>
    </div>

    @include('admin.leaveType.common.delete-modal')

    <div class="modal fade" id="leaveTypeImportModal" tabindex="-1" aria-labelledby="leaveTypeImportModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header text-center">
                    <h5 class="modal-title" id="leaveTypeImportModalLabel">Import Leave Types</h5>
                </div>
                <div class="modal-body">
                    <form class="forms-sample" action="{{ route('admin.leaves.import-excel') }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        <div class="mb-4">
                            <label for="leave_type_import_file" class="form-label">Excel File <span style="color: red">*</span></label>
                            <input type="file" class="form-control" id="leave_type_import_file" name="file" accept=".xlsx,.xls,.csv,.txt" required>
                            <small class="text-muted d-block mt-2">
                                Use columns: name, branch_id or branch, gender, is_paid, leave_allocated, is_active.
                            </small>
                        </div>
                        <button type="submit" class="btn btn-primary">
                            <i class="link-icon" data-feather="upload"></i> Import
                        </button>
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('index.cancel') }}</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('scripts')
    <script>
        @if($leaveTypes->isNotEmpty())
        $(function () {
            $('#dataTableExample').DataTable({
                aLengthMenu: [
                    [10, 30, 50, -1],
                    [10, 30, 50, 'All']
                ],
                iDisplayLength: @json(getRecordPerPage()),
                searching: false,
                paging: true,
                ordering: true,
                order: [[1, 'asc']],
                columnDefs: [
                    { orderable: false, targets: [0] },
                    { orderable: false, targets: @json((auth('admin')->user() || Gate::allows('leave_type_edit') || Gate::allows('leave_type_delete') || Gate::allows('access_admin_leave')) ? [7] : []) }
                ],
                language: {
                    search: ''
                }
            });
        });
        @endif
    </script>
    @include('admin.leaveType.common.scripts')
    <script src="{{ asset('assets/js/leave-type-delete.js') }}?v={{ filemtime(public_path('assets/js/leave-type-delete.js')) }}"></script>
@endsection
