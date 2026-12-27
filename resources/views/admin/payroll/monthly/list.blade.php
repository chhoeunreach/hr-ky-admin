@extends('layouts.master')
@section('title', __('index.payroll_center'))
@section('action', __('index.payroll_center_history'))
@section('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/monthly-payroll.css') }}?v={{ filemtime(public_path('assets/css/monthly-payroll.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/css/department-directory.css') }}?v={{ filemtime(public_path('assets/css/department-directory.css')) }}">
    <style>
        .saved-payroll-table th, .saved-payroll-table td { white-space: nowrap; vertical-align: middle; }
        .saved-payroll-table .payroll-actions { min-width: 360px; }
        .saved-toolbar { display:grid; grid-template-columns:auto 1fr auto; align-items:end; gap:12px; border-radius:10px; }
        .saved-toolbar-left { display:flex; flex-wrap:wrap; align-items:end; gap:10px; }
        .saved-toolbar-search { position:relative; min-width:220px; flex:1; }
        .saved-toolbar-search .search-icon { position:absolute; left:10px; bottom:10px; width:15px; color:#94a3b8; }
        .saved-toolbar-search input { padding-left:32px; border-radius:8px; background:#f8fafc; border-color:#d7dfeb; }
        .saved-toolbar-search input:focus { background:#fff; border-color:#3b82f6; box-shadow:0 0 0 3px #3b82f61f; }
        .saved-filter-label { font-size:11px; font-weight:600; color:#64748b; margin-bottom:4px; display:block; }
        @media(max-width:900px){ .saved-toolbar { grid-template-columns:1fr; } }
        .saved-filter-toggle { color:#ef1111; font-weight:700; font-size:18px; display:flex; align-items:center; gap:10px; }
        .saved-list-title { display:flex; align-items:center; gap:14px; font-size:27px; font-weight:700; color:#142238; }
        .saved-list-title svg { color:#ef1111; width:34px; height:34px; }
        .saved-count { background:#eef3f9; color:#526581; border-radius:20px; padding:6px 15px; font-size:15px; }
        .saved-table-toolbar { display:flex; align-items:center; gap:12px; flex-wrap:wrap; padding:18px 20px; border-top:1px solid #e4eaf2; }
        .saved-table-toolbar .btn { border:1px solid #c9d6e8; color:#526b8e; background:#fff; border-radius:8px; }
        .saved-table-toolbar .btn:hover { background:#f4f8fc; }
        .saved-entries { height:42px; border:1px solid #d7e0ec; border-radius:8px; padding:0 28px 0 12px; }
        .saved-table-search { margin-left:auto; min-width:220px; }
        .saved-table-search input { height:42px; border:1px solid #d7e0ec; border-radius:8px; }
        .saved-payroll-page { color:#17253b; font-size:13px; }
        .saved-payroll-page .card { border-radius:12px; }
        .saved-payroll-page .card-header { padding:18px 22px !important; }
        .saved-list-title { font-size:21px; gap:10px; }
        .saved-list-title svg { width:27px; height:27px; }
        .saved-count { padding:4px 11px; font-size:12px; font-weight:600; }
        .saved-filter-toggle { padding:14px 18px !important; font-size:15px; }
        .saved-toolbar { padding:14px 18px !important; gap:10px; }
        .saved-toolbar .form-control, .saved-toolbar .form-select { min-height:36px; height:36px; font-size:12px; }
        .saved-toolbar .btn { min-height:36px; height:36px; padding:7px 14px; font-size:12px; }
        .saved-filter-label { font-size:10px; margin-bottom:3px; }
        .saved-payroll-page .department-filter-panel summary { list-style:none; cursor:pointer; border-bottom:1px solid #e7edf5; letter-spacing:.01em; }
        .saved-payroll-page .department-filter-panel summary::-webkit-details-marker { display:none; }
        .saved-payroll-page .saved-toolbar { display:flex; align-items:flex-end; gap:12px; padding:16px 20px !important; background:#fff; }
        .saved-payroll-page .saved-toolbar > .d-flex { width:100%; gap:12px !important; }
        .saved-payroll-page .saved-toolbar label { color:#526581; font-size:11px; font-weight:600; letter-spacing:.01em; margin-bottom:5px; }
        .saved-payroll-page .saved-toolbar input.form-control,
        .saved-payroll-page .saved-toolbar select.form-select { min-height:38px; height:38px; padding:7px 12px; border:1px solid #d5dfeb; border-radius:8px; color:#263b56; background:#fbfcfe; font-size:12px; line-height:1.4; }
        .saved-payroll-page .saved-toolbar input.form-control::placeholder { color:#9aaac0; font-size:12px; }
        .saved-payroll-page .saved-toolbar input.form-control:focus,
        .saved-payroll-page .saved-toolbar select.form-select:focus { border-color:#6b9ddd; background:#fff; box-shadow:0 0 0 3px rgba(59,130,246,.11); }
        .saved-payroll-page .saved-toolbar .btn { min-height:38px; height:38px; padding:8px 16px; border-radius:8px; font-size:12px; font-weight:600; line-height:1.2; }
        .saved-payroll-page .saved-toolbar-search { min-width:260px; }
        .saved-payroll-page .saved-toolbar-search input { padding-left:35px !important; }
        .saved-payroll-page .saved-toolbar-search .search-icon { left:12px; bottom:12px; width:14px; height:14px; }
        @media(max-width:900px){ .saved-payroll-page .saved-toolbar > .d-flex { gap:10px !important; } .saved-payroll-page .saved-toolbar-search { min-width:100%; } }
        .saved-table-toolbar { padding:12px 18px; font-size:12px; gap:9px; }
        .saved-table-toolbar .btn, .saved-entries, .saved-table-search input { height:36px; min-height:36px; font-size:12px; }
        .saved-payroll-table { font-size:12px; }
        .saved-payroll-table thead th { background:#f7f9fc; color:#526581; font-size:11px; font-weight:700; letter-spacing:.02em; padding:11px 12px; border-bottom:1px solid #dce5f0; }
        .saved-payroll-table tbody td, .saved-payroll-table tbody th { padding:10px 12px; border-color:#edf1f6; }
        .saved-payroll-table tbody tr:hover { background:#f8fbff; }
        .saved-payroll-table .badge { font-size:10px; padding:4px 7px; }
        .saved-payroll-table .btn { font-size:11px; padding:5px 9px; border-radius:6px; }
        .saved-payroll-table .form-select { min-height:30px; height:30px; font-size:11px; }
    </style>
@endsection
@section('main-content')
<section class="content monthly-payroll-page saved-payroll-page">
    @include('admin.section.flash_message')
    @include('admin.payroll.center.tabs')
    <details class="card border-0 shadow-sm mb-3 department-filter-panel" open>
      <summary class="p-3 saved-filter-toggle"><i data-feather="filter"></i> Filters</summary>
    <form method="get" action="{{ route('admin.monthly-payroll.index') }}" class="p-3 saved-toolbar">
        <input type="hidden" name="view" value="list">
        <div class="d-flex flex-wrap align-items-end gap-2">
            <div><label class="saved-filter-label" for="payrollListYear">{{ __('index.year') }}</label><input id="payrollListYear" class="form-control" type="number" name="year" value="{{ $year }}" min="2000" max="2100" required></div>
            <div><label class="saved-filter-label" for="yearlyPayrollBranch">{{ __('index.branch') }}</label><select id="yearlyPayrollBranch" class="form-select" name="branch_id"><option value="">{{ __('index.all_branches') }}</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected((string) $filters['branch_id'] === (string) $branch->id)>{{ $branch->name }}</option>@endforeach</select></div>
            <div><label class="saved-filter-label" for="payrollListStatus">Status</label><select id="payrollListStatus" class="form-select" name="status"><option value="">All statuses</option>@foreach(['generated','review','locked','paid','canceled'] as $option)<option value="{{ $option }}" @selected(($filters['status'] ?? '') === $option)>{{ ucfirst($option) }}</option>@endforeach</select></div>
            <button class="btn btn-primary" type="submit">{{ __('index.apply') }}</button>
            <a class="btn btn-outline-secondary" href="{{ route('admin.monthly-payroll.index', ['view' => 'list', 'year' => $year]) }}">Reset</a>
        </div>
    </form></details>
    <div class="card border-0 shadow-sm"><div class="card-header department-list-heading"><div class="saved-list-title"><i data-feather="layers"></i> {{ __('index.payroll_center_history') }} <span class="saved-count">{{ $lists->total() }}</span></div>@can('generate_payroll')<a class="department-add-button" href="{{ route('admin.monthly-payroll.index', ['view' => 'generate', 'month' => $year.'-'.date('m')]) }}"><i data-feather="plus"></i> Generate Payroll</a>@endcan</div>
        <div class="department-toolbar saved-table-toolbar"><div class="department-toolbar-left"><div class="department-entry-control"><span class="text-muted">Show</span><select class="saved-entries" aria-label="Entries per page"><option>12</option><option>25</option><option>50</option></select><span class="text-muted">entries</span></div><div class="department-export-group"><a class="department-tool-button" href="{{ route('admin.monthly-payroll.index', ['view'=>'list','year'=>$year]) }}"><i data-feather="copy"></i> Copy</a><a class="department-tool-button" href="{{ route('admin.monthly-payroll.index', ['view'=>'list','year'=>$year]) }}"><i data-feather="file-text"></i> Export CSV</a><a class="department-tool-button" href="{{ route('admin.monthly-payroll.index', ['view'=>'list','year'=>$year]) }}"><i data-feather="file-text"></i> Export Excel</a><a class="department-tool-button" target="_blank" href="{{ route('admin.monthly-payroll.index', ['view'=>'list','year'=>$year]) }}"><i data-feather="printer"></i> Print</a></div></div><div class="saved-table-search"><input class="form-control" placeholder="Search ..." aria-label="Search saved payroll"></div></div>
    <div class="card-body pt-0">
        <div class="table-responsive"><table class="table align-middle monthly-payroll-year-table saved-payroll-table">
            <thead><tr>
                <th>{{ __('index.monthly_payroll_list_number') }}</th>
                <th>Month</th>
                <th>Invoice date</th>
                <th>{{ __('index.branch') }}</th>
                <th class="text-end">Total staff</th>
                <th class="text-end">Gross</th>
                <th class="text-end">Net pay</th>
                <th>Status</th>
                <th>Created by</th>
                <th>{{ __('index.action') }}</th>
            </tr></thead>
            <tbody>
                @forelse($lists as $list)
                    @php
                        $record = $list['record'];
                        $people = $list['summary']['records'];
                        $link = ['month' => $record->month, 'branch_id' => $record->branch_id, 'per_page' => 'all'];
                        $state = $people && $list['paid'] >= $people ? 'paid' : ($list['paid'] ? 'part' : 'unpaid');
                    @endphp
                    <tr data-payroll-list-row="{{ $record->id }}">
                        <th><a href="{{ route('admin.monthly-payroll.index', $link) }}">{{ $list['number'] }}</a></th>
                        <td>{{ $record->month }}</td>
                        <td>{{ $record->created_at?->format('Y-m-d') }}</td>
                        <td>{{ $record->branch_name }}</td>
                        <td class="text-end">{{ number_format($people) }}</td>
                        <td class="text-end">{{ $record->currency.number_format((float) $list['summary']['gross'], 2) }}</td>
                        <td class="text-end fw-semibold">{{ $record->currency.number_format((float) $list['summary']['net'], 2) }}</td>
                        <td>
                            @php $statusCounts = $list['statuses']; $status = $statusCounts->keys()->sort()->implode(', '); @endphp
                            <span class="badge bg-secondary">{{ $status ?: 'unknown' }}</span>
                            @can('edit_payroll')
                                {{-- Paid payslips are never changed; the rest of a partly paid list still can be. --}}
                                @if($statusCounts->except('paid')->isNotEmpty())
                                    <form method="post" action="{{ route('admin.monthly-payroll.records.status', $record->id) }}" class="mt-2 d-flex gap-1">
                                        @csrf
                                        <select name="status" class="form-select form-select-sm" aria-label="Change payroll status">
                                            @foreach(['generated', 'review', 'locked', 'paid', 'canceled'] as $option)<option value="{{ $option }}" @selected($statusCounts->except('paid')->keys()->first() === $option)>{{ ucfirst($option) }}</option>@endforeach
                                        </select>
                                        <button class="btn btn-outline-secondary btn-sm" type="submit">Save</button>
                                    </form>
                                @endif
                            @endcan
                        </td>
                        <td><span>{{ $record->generated_by_name ?: '—' }}</span></td>
                        <td class="payroll-actions"><div class="d-flex gap-2 flex-wrap">
                            <a class="btn btn-primary btn-sm" href="{{ route('admin.monthly-payroll.index', $link) }}">មើលពេញ <span class="d-none d-md-inline">({{ __('index.monthly_payroll_list_view') }})</span></a>
                            @php
                                $lockedCount = (int) $statusCounts->get('paid', 0);
                                $lockedReason = __('index.monthly_payroll_regenerate_blocked', ['count' => $lockedCount]);
                            @endphp
                            @can('delete_payroll')
                                @if($list['paid_payslips']->isNotEmpty())
                                    <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#revertPayments{{ $record->id }}" title="មានបុគ្គលិកបានបើកប្រាក់រួច៖ សូម Mark Unpaid ជាមុនសិន">
                                        Delete
                                    </button>
                                @elseif($lockedCount)
                                    <form method="post" action="{{ route('admin.monthly-payroll.records.status', $record->id) }}" class="d-inline" onsubmit="return confirm('ប្ដូរស្ថានភាពប័ណ្ណប្រាក់ខែទាំង {{ $lockedCount }} ទៅជា Generated ដើម្បីអាចលុបបាន?');">
                                        @csrf
                                        <input type="hidden" name="status" value="generated">
                                        <button class="btn btn-outline-warning btn-sm" type="submit" title="{{ $lockedReason }}">Unlock to Delete ({{ $lockedCount }})</button>
                                    </form>
                                @else
                                    <form method="post" action="{{ route('admin.monthly-payroll.records.destroy', $record->id) }}" onsubmit="return confirm('Delete this saved payroll list? Canceled payslips will be permanently removed. This cannot be undone.');">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-outline-danger btn-sm" type="submit">Delete</button>
                                    </form>
                                @endif
                            @endcan
                            @if($list['paid_payslips']->isNotEmpty())
                                <button type="button" class="btn btn-outline-dark btn-sm" data-bs-toggle="modal" data-bs-target="#revertPayments{{ $record->id }}">
                                    <i data-feather="rotate-ccw" style="width:13px;height:13px"></i> Revert payment ({{ $list['paid_payslips']->count() }})
                                </button>
                            @endif
                            @can('export_monthly_payroll')
                                <a class="btn btn-outline-secondary btn-sm" target="_blank" rel="noopener" href="{{ route('admin.monthly-payroll.index', $link + ['export' => 'print']) }}">{{ __('index.print') }}</a>
                                <a class="btn btn-outline-secondary btn-sm" href="{{ route('admin.monthly-payroll.index', $link + ['export' => 'excel']) }}">Excel</a>
                            @endcan
                            @if(\Illuminate\Support\Facades\Gate::allows('generate_payroll') && \Illuminate\Support\Facades\Gate::allows('delete_payroll'))
                                @if($lockedCount)
                                    <span class="d-inline-block" tabindex="0" title="{{ $lockedReason }}"><button class="btn btn-outline-warning btn-sm" type="button" disabled>Regenerate</button></span>
                                @else
                                    <form method="post" action="{{ route('admin.monthly-payroll.regenerate', $record->id) }}">
                                        @csrf
                                        <button class="btn btn-outline-warning btn-sm" type="submit">Regenerate</button>
                                    </form>
                                @endif
                            @endif
                        </div></td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="text-center py-5 text-muted">{{ __('index.monthly_payroll_lists_empty') }}</td></tr>
                @endforelse
            </tbody>
        </table></div>
        {{ $lists->links() }}
        {{-- Admin only (the service fills paid_payslips for administrators only). --}}
        @foreach($lists as $list)
            @continue($list['paid_payslips']->isEmpty())
            @php $record = $list['record']; @endphp
            <div class="modal fade" id="revertPayments{{ $record->id }}" tabindex="-1" aria-labelledby="revertPaymentsTitle{{ $record->id }}" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <form method="post" action="{{ route('admin.monthly-payroll.records.revert-payments', $record->id) }}" class="modal-content"
                          onsubmit="return confirm('Revert the selected payments? The payslips go back to Locked and the employees can be paid again from the payroll queue.');">
                        @csrf
                        <div class="modal-header">
                            <h5 class="modal-title" id="revertPaymentsTitle{{ $record->id }}">Revert payment · {{ $list['number'] }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <div class="alert alert-warning small mb-3">
                                Use this only when the salary was <strong>not actually paid</strong> or must be paid again.
                                Each selected payslip goes back to <strong>Locked</strong>, its queue ticket is reopened,
                                and any loan or TADA the payment settled becomes unsettled again.
                            </div>
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <strong class="small">Paid payslips</strong>
                                <label class="small mb-0"><input type="checkbox" class="form-check-input me-1" checked
                                    onchange="this.closest('form').querySelectorAll('[name=&quot;payslip_ids[]&quot;]').forEach(c => c.checked = this.checked)">Select all</label>
                            </div>
                            <ul class="list-group mb-3">
                                @foreach($list['paid_payslips'] as $paid)
                                    <li class="list-group-item d-flex align-items-center gap-2 py-2">
                                        <input class="form-check-input m-0" type="checkbox" name="payslip_ids[]" value="{{ $paid->id }}" id="revert{{ $paid->id }}" checked>
                                        <label class="flex-grow-1 mb-0 small" for="revert{{ $paid->id }}">
                                            {{ $paid->employee?->name ?? 'Employee #'.$paid->employee_id }}
                                            <span class="text-muted">· #{{ $paid->id }} · paid {{ \Illuminate\Support\Carbon::parse($paid->paid_on)->format('Y-m-d') }}</span>
                                        </label>
                                        <strong class="small">{{ $record->currency.number_format((float) $paid->net_salary, 2) }}</strong>
                                    </li>
                                @endforeach
                            </ul>
                            <label class="form-label small fw-semibold" for="revertReason{{ $record->id }}">Reason <span class="text-danger">*</span></label>
                            <textarea class="form-control" id="revertReason{{ $record->id }}" name="reason" rows="2" minlength="5" maxlength="500" required placeholder="e.g. Marked paid by mistake, salary not handed over"></textarea>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-danger btn-sm">Revert payment</button>
                        </div>
                    </form>
                </div>
            </div>
        @endforeach
    </div></div>
</section>
@endsection
@section('scripts')
    <script src="{{ asset('assets/js/monthly-payroll-generate.js') }}?v={{ filemtime(public_path('assets/js/monthly-payroll-generate.js')) }}"></script>
    <script>
        (() => {
            const search = document.querySelector('.saved-table-search input');
            const entries = document.querySelector('.saved-entries');
            const rows = () => [...document.querySelectorAll('[data-payroll-list-row]')];
            const apply = () => {
                const term = (search?.value || '').toLowerCase();
                const limit = Number(entries?.value || 12);
                let shown = 0;
                rows().forEach(row => {
                    const match = row.textContent.toLowerCase().includes(term);
                    const visible = match && shown < limit;
                    row.style.display = visible ? '' : 'none';
                    if (visible) shown++;
                });
            };
            search?.addEventListener('input', apply);
            entries?.addEventListener('change', apply);
        })();
    </script>
@endsection
