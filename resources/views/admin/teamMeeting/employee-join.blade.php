
@extends('layouts.master')

@section('title',__('index.employee_join'))

@section('action',__('index.employee_join_status'))

@section('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dataTables.dataTables.min.css') }}">
@endsection

@section('main-content')

    <section class="content">

        @include('admin.section.flash_message')

        @include('admin.teamMeeting.common.breadcrumb')

        @php
            $employeeJoinDefaultPageSize = (int) getRecordPerPage();
            $requestedPageSize = request('per_page');
            $employeeJoinPageLength = $requestedPageSize === 'all' ? -1 : (int) ($requestedPageSize ?: $employeeJoinDefaultPageSize);
            if ($employeeJoinPageLength === 0) {
                $employeeJoinPageLength = $employeeJoinDefaultPageSize;
            }
            $employeeJoinPageSizes = array_values(array_unique(array_merge([10, 15, 25, 50, 100, 200, 500, 1000], [$employeeJoinDefaultPageSize])));
            sort($employeeJoinPageSizes);
            $employeeJoinPageSizes[] = 'all';
        @endphp

        <div class="directory-filter-panel mb-4">
            @include('admin.section.directory-filter-heading', ['directoryCollapse' => 'employeeJoinFilterCollapse', 'directoryExpanded' => false])
            <div id="employeeJoinFilterCollapse" class="collapse">
                <form class="forms-sample directory-filter-form" action="{{route('admin.team-meetings.employee-join')}}" id="employeeJoinFilterForm" method="get">
                    <input type="hidden" id="employeeJoinSearch" name="search" value="{{ request('search', '') }}">
                    <div class="row g-3 align-items-end">
                        @if(!isset(auth()->user()->branch_id))
                            <div class="col-xl-3 col-md-6">
                                <label for="branch_id" class="form-label">{{ __('index.branch') }}</label>
                                <select class="form-control" id="branch_id" name="branch_id">
                                    <option selected disabled>{{ __('index.select_branch') }}</option>
                                    @if(isset($companyDetail))
                                        @foreach($companyDetail->branches()->get() as $key => $branch)
                                            <option value="{{$branch->id}}"
                                                {{ (isset($filterParameters['branch_id']) && $filterParameters['branch_id'] == $branch->id) ? 'selected': '' }}>
                                                {{ucfirst($branch->name)}}</option>
                                        @endforeach
                                    @endif
                                </select>
                            </div>
                        @endif
                        <div class="col-xl-3 col-md-6">
                            <label for="department_id" class="form-label">{{ __('index.department') }}</label>
                            <select class="form-control" id="department_id" multiple name="department_id[]"
                                    data-selection-popup="1" data-placeholder="{{ __('index.select_department') }}">
                            </select>
                        </div>
                        <div class="col-xl-3 col-md-6">
                            <label for="team_meeting" class="form-label">{{ __('index.participators') }}</label>
                            <select class="form-control" multiple name="participator[]" id="team_meeting"
                                    data-selection-popup="1" data-placeholder="{{ __('index.select_meeting_participants') }}">
                            </select>
                        </div>
                        <div class="col-xl-3 col-md-6">
                            <label for="attendance_status" class="form-label">{{ __('index.status') }}</label>
                            <select class="form-control" id="attendance_status" name="attendance_status">
                                <option value="">{{ __('index.select_status') }}</option>
                                <option value="joined" @selected(($filterParameters['attendance_status'] ?? null) === 'joined')>{{ __('index.meeting_joined') }}</option>
                                <option value="pending" @selected(($filterParameters['attendance_status'] ?? null) === 'pending')>{{ __('index.meeting_pending') }}</option>
                            </select>
                        </div>

                        @if(\App\Helpers\AppHelper::ifDateInBsEnabled())
                            <div class="col-xl-3 col-md-6">
                                <label for="fromDate" class="form-label">{{ __('index.from_date') }}</label>
                                <input type="text" id="fromDate" name="meeting_from" value="{{$filterParameters['meeting_from']}}" placeholder="mm/dd/yyyy" class="form-control meetingDate"/>
                            </div>

                            <div class="col-xl-3 col-md-6">
                                <label for="toDate" class="form-label">{{ __('index.to_date') }}</label>
                                <input type="text" id="toDate" name="meeting_to" value="{{$filterParameters['meeting_to']}}" placeholder="mm/dd/yyyy" class="form-control meetingDate"/>
                            </div>
                        @else
                            <div class="col-xl-3 col-md-6">
                                <label for="meeting_from" class="form-label">{{ __('index.from_date') }}</label>
                                <input type="date" id="meeting_from" name="meeting_from" value="{{$filterParameters['meeting_from']}}" class="form-control fromDate">
                            </div>

                            <div class="col-xl-3 col-md-6">
                                <label for="meeting_to" class="form-label">{{ __('index.to_date') }}</label>
                                <input type="date" id="meeting_to" name="meeting_to" value="{{$filterParameters['meeting_to']}}" class="form-control toDate">
                            </div>
                        @endif
                    </div>
                    @include('admin.section.directory-filter-actions', ['directoryResetUrl' => route('admin.team-meetings.employee-join')])
                </form>
            </div>
        </div>

        <div class="card border-0 shadow-sm" style="border-radius: 12px; overflow: hidden; border: 1px solid #e2e8f0 !important;">
            @include('admin.section.directory-toolbar', [
                'directoryTable' => 'meetingEmployeeTable',
                'directoryForm' => 'employeeJoinFilterForm',
                'directorySearch' => 'meetingEmployeeListSearch',
                'directoryRecords' => $joinRecords,
                'directoryTitle' => __('index.employee_join_status'),
                'directoryIcon' => 'user-check',
                'directoryCanAdd' => false,
                'directoryDefaultSize' => (string) $employeeJoinDefaultPageSize,
                'directoryPageSizes' => $employeeJoinPageSizes,
                'directorySearchKey' => 'search',
                'directoryLive' => true,
            ])
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table id="meetingEmployeeTable" class="table">
                        <thead>
                        <tr>
                            <th>{{ __('index.employee') }}</th>
                            <th>{{ __('index.status') }}</th>
                            <th>{{ __('index.checked_in_at') }}</th>
                            <th>{{ __('index.team_meeting') }}</th>
                            <th>{{ __('index.meeting_date') }}</th>
                            <th>{{ __('index.branch') }}</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach($joinRecords as $record)
                            <tr>
                                <td>{{ $record['employee'] }}</td>
                                <td>
                                    @if($record['joined'])
                                        <span class="badge bg-success">{{ __('index.meeting_joined') }}</span>
                                    @else
                                        <span class="badge bg-secondary">{{ __('index.meeting_pending') }}</span>
                                    @endif
                                </td>
                                <td data-order="{{ $record['checked_in_at']?->format('Y-m-d H:i:s') ?? '' }}">{{ $record['checked_in_at']?->format('Y-m-d H:i:s') ?? '—' }}</td>
                                <td>{{ $record['meeting'] }}</td>
                                <td data-order="{{ $record['meeting_date_value'] ?? '' }}">{{ $record['meeting_date'] }}</td>
                                <td>{{ $record['branch'] }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>
@endsection

@section('scripts')
    @include('admin.teamMeeting.common.scripts')
    <script src="{{ asset('assets/js/dataTables.min.js') }}"></script>
    <script>
        (function () {
            const tableElement = document.getElementById('meetingEmployeeTable');
            if (!tableElement || typeof DataTable === 'undefined') return;

            const table = new DataTable(tableElement, {
                pageLength: {{ $employeeJoinPageLength }},
                order: [],
                ordering: true,
                paging: true,
                searching: true,
                info: false,
                autoWidth: false,
                layout: {
                    topStart: null,
                    topEnd: null,
                    bottomStart: null,
                    bottomEnd: null,
                },
                language: {
                    search: '',
                    searchPlaceholder: @json(__('index.search')),
                    zeroRecords: @json(__('index.no_records_found')),
                    infoEmpty: @json(__('index.no_records_found')),
                },
            });
            window.employeeJoinDataTable = table;

            table.on('draw', function () {
                const count = document.querySelector('[data-directory-count="meetingEmployeeTable"]');
                if (count) count.textContent = table.rows({ search: 'applied' }).count().toLocaleString();
                document.dispatchEvent(new CustomEvent('directory:updated'));
            });

            const searchInput = document.getElementById('meetingEmployeeListSearch');
            const hiddenSearch = document.getElementById('employeeJoinSearch');
            if (searchInput) {
                if (searchInput.value) table.search(searchInput.value).draw();
                searchInput.addEventListener('input', function () {
                    if (hiddenSearch) hiddenSearch.value = this.value;
                    table.search(this.value).draw();
                });
            }

            const pageSize = document.getElementById('per_page');
            if (pageSize) {
                pageSize.addEventListener('change', function () {
                    const length = this.value === 'all' ? -1 : parseInt(this.value, 10);
                    if (!Number.isNaN(length)) table.page.len(length).draw();
                });
            }
        })();
    </script>
    <script src="{{ asset('assets/js/post-selection-popup.js') }}?v={{ filemtime(public_path('assets/js/post-selection-popup.js')) }}"></script>
    <script>
        (function () {
            const printEmployeeJoin = function (event) {
                const option = event.target.closest('#meetingEmployeeTable') ? null : event.target.closest('.directory-tools[data-directory-table="meetingEmployeeTable"] [data-directory-export="print"], .directory-tools[data-directory-table="meetingEmployeeTable"] [data-directory-export="pdf"]');
                if (!option) return;

                event.preventDefault();
                event.stopImmediatePropagation();

                const orientation = option.dataset.directoryOrientation === 'portrait' ? 'portrait' : 'landscape';
                const table = document.getElementById('meetingEmployeeTable');
                const tools = option.closest('.directory-tools');
                const hidden = new Set([...tools.querySelectorAll('[data-directory-column]:not(:checked)')].map(input => Number(input.dataset.directoryColumn)));
                const headers = [...table.tHead.rows[0].cells];
                const dataTable = window.employeeJoinDataTable;
                const rows = dataTable
                    ? dataTable.rows({ search: 'applied', order: 'applied' }).nodes().toArray()
                    : [...table.tBodies[0].rows].filter(row => !row.querySelector('td[colspan]'));

                const printableTable = document.createElement('table');
                const head = printableTable.createTHead().insertRow();
                headers.forEach((cell, index) => {
                    if (!hidden.has(index)) head.insertCell().textContent = cell.textContent.trim();
                });
                const body = printableTable.createTBody();
                rows.forEach(row => {
                    const outputRow = body.insertRow();
                    [...row.cells].forEach((cell, index) => {
                        if (!hidden.has(index)) outputRow.insertCell().textContent = cell.textContent.trim();
                    });
                });

                const frame = document.createElement('iframe');
                frame.setAttribute('title', tools.dataset.directoryTitle);
                frame.style.cssText = 'position:fixed;left:-10000px;top:0;width:100vw;height:100vh;border:0';
                document.body.append(frame);
                const printDocument = frame.contentDocument;
                printDocument.open();
                printDocument.write('<!doctype html><html><head><meta charset="utf-8"><title></title></head><body></body></html>');
                printDocument.close();
                printDocument.title = tools.dataset.directoryTitle;
                const style = printDocument.createElement('style');
                style.textContent = '@page{size:A4 ' + orientation + ';margin:12mm}body{font:12px Arial,sans-serif;color:#243044}h1{font-size:20px}table{border-collapse:collapse;width:100%}th,td{border:1px solid #dfe4ec;padding:8px;text-align:left;vertical-align:top;white-space:pre-line;overflow-wrap:anywhere}th{background:#f2f5fa}thead{display:table-header-group}tr{break-inside:avoid}';
                printDocument.head.append(style);
                const title = printDocument.createElement('h1');
                title.textContent = tools.dataset.directoryTitle;
                printDocument.body.append(title, printDocument.adoptNode(printableTable));
                frame.contentWindow.focus();
                window.setTimeout(() => {
                    frame.contentWindow.print();
                    window.setTimeout(() => frame.remove(), 1000);
                }, 150);
            };

            document.addEventListener('click', printEmployeeJoin, true);

            const dateForm = document.getElementById('employeeJoinFilterForm');
            const dateFrom = document.getElementById('meeting_from') || document.getElementById('fromDate');
            const dateTo = document.getElementById('meeting_to') || document.getElementById('toDate');
            if (dateForm && dateFrom && dateTo) {
                dateForm.addEventListener('submit', function (event) {
                    if (!dateFrom.value || !dateTo.value) return;
                    const parseDate = value => {
                        if (/^\d{4}-\d{2}-\d{2}$/.test(value)) return new Date(value + 'T00:00:00').getTime();
                        const [month, day, year] = value.split('/').map(Number);
                        const date = new Date(year, month - 1, day);
                        if (date.getFullYear() !== year || date.getMonth() !== month - 1 || date.getDate() !== day) return NaN;
                        return date.getTime();
                    };
                    const from = parseDate(dateFrom.value);
                    const to = parseDate(dateTo.value);
                    if (!Number.isFinite(from) || !Number.isFinite(to)) {
                        event.preventDefault();
                        dateTo.setCustomValidity('Enter dates using MM/DD/YYYY.');
                        dateTo.reportValidity();
                    } else if (from > to) {
                        event.preventDefault();
                        dateTo.setCustomValidity(@json(__('index.to_date')) + ' must be on or after ' + @json(__('index.from_date')) + '.');
                        dateTo.reportValidity();
                    } else {
                        dateTo.setCustomValidity('');
                    }
                });
                [dateFrom, dateTo].forEach(input => input.addEventListener('input', () => dateTo.setCustomValidity('')));
            }
        })();
    </script>
@endsection
