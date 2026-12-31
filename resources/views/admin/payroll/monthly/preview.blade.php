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
    @if(!empty($importedIds))
        @php
            $verifications = [];
            foreach ($branchPreviews as $bp) {
                foreach ($bp['rows'] ?? [] as $row) {
                    $empId = $row['attributes']['employee_id'] ?? null;
                    if (!$empId || !in_array($empId, $importedIds, true)) continue;
                    $v = $row['values'] ?? [];
                    $basic = round((float) ($v['basic_salary'] ?? 0), 2);
                    $inc = round((float) ($v['increase'] ?? 0), 2);
                    $net = round((float) ($v['net_salary'] ?? 0), 2);
                    $check = app(\App\Services\Payroll\MonthlyPayrollImportService::class)->verify($v, $bp['imports'][$empId] ?? []);
                    $diffNet = round($net - $check['total'], 2);
                    $isOk = $check['ok'] && abs($diffNet) < 0.01;
                    $signed = fn ($amount) => ($amount > 0 ? '+' : '') . number_format($amount, 2);
                    $reasons = [];
                    if (!$check['ok']) {
                        $reasons[] = 'ប្រាក់សរុប (' . number_format($check['total'], 2) . ') ≠ តាមរូបមន្ត (' . number_format($check['expected'], 2) . ') · ខុសគ្នា: ' . $signed($check['difference']);
                    }
                    if (abs($diffNet) >= 0.01) {
                        $reasons[] = 'ប្រាក់ត្រូវបើក (' . number_format($net, 2) . ') ≠ ប្រាក់សរុប (' . number_format($check['total'], 2) . ') · ខុសគ្នា: ' . $signed($diffNet);
                    }
                    if (!$reasons) $reasons[] = 'OK';
                    if ($check['rounded']) $reasons[] = 'បង្គត់ ' . $signed($check['difference']);
                    if ($check['system_loan'] !== null) {
                        $reasons[] = 'ខ្ចីលុយក្នុង File (' . number_format($check['loan'], 2) . ') ≠ ក្នុងប្រព័ន្ធ (' . number_format($check['system_loan'], 2) . ')';
                    }
                    $verifications[] = [
                        'code' => $row['employee']['employee_code'] ?? '',
                        'username' => $row['employee']['username'] ?? ($row['employee']['employee_code'] ?? ''),
                        'avatar' => $row['employee']['avatar'] ?? null,
                        'name' => $row['employee']['name'] ?? '',
                        'tenure' => $v['tenure'] ?? ($row['employee']['tenure'] ?? ''),
                        'basic' => $basic,
                        'increase' => $inc,
                        'present_days' => $v['present_days'] ?? 0,
                        'early' => $v['early'] ?? 0,
                        'late' => $v['late'] ?? 0,
                        'early_out' => $v['early_out'] ?? 0,
                        'overtime' => $v['overtime'] ?? 0,
                        'rest' => $v['rest'] ?? 0,
                        'leave_pay' => trim(($v['leave_days'] ?? 0) . ' / ' . number_format((float) ($v['pay'] ?? 0), 2)),
                        'loan' => $check['loan'],
                        'deduction' => $check['cut'],
                        'attendance_bonus' => $check['never_off'],
                        'sell' => $v['sell'] ?? 0,
                        'iron' => $v['iron'] ?? 0,
                        'material' => $v['material'] ?? 0,
                        'bonus' => $v['bonus'] ?? 0,
                        'gross' => $check['total'],
                        'net' => $net,
                        'ok' => $isOk,
                        'reason' => implode('; ', $reasons),
                    ];
                }
            }
        @endphp
        @if($verifications)
            <div class="modal fade" id="verificationFullModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable" style="max-width: calc(100vw - 2rem); height: calc(100vh - 2rem); margin: 1rem auto;">
                    <div class="modal-content h-100 shadow-lg border-0">
                        <div class="modal-header">
                            <h5 class="modal-title">ផ្ទៀងផ្ទាត់ប្រាក់សរុប (Verification) · {{ count($verifications) }} នាក់</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="card-body py-2 border-bottom bg-light d-flex flex-wrap gap-2 align-items-center">
                            <input type="text" id="verificationSearch" class="form-control form-control-sm" style="max-width: 260px;" placeholder="ស្វែងរក Username ឬ ឈ្មោះ...">
                            <select id="verificationStatusFilter" class="form-select form-select-sm" style="max-width: 180px;">
                                <option value="">ស្ថានភាព: ទាំងអស់</option>
                                <option value="ok">OK</option>
                                <option value="mismatch">ខុសគ្នា</option>
                            </select>
                            <button type="button" id="verificationResetFilter" class="btn btn-outline-secondary btn-sm">សម្អាត</button>
                        </div>
                        <div class="px-3 py-2 small text-muted border-bottom">ប្រាក់ខែគោល + តម្លើង + មិនឈប់ + លក់ + អ៊ុត + សម្ភារ + លើកទឹកចិត្ត − ច្បាប់&amp;ប្រាក់ − ខ្ចីលុយ − កាត់ = ប្រាក់សរុប</div>
                        <div class="modal-body p-0">
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered mb-0 align-middle" id="verificationTable">
                                    <thead class="table-light sticky-top">
                                        <tr>
                                            <th>ល.រ</th>
                                            <th>លេខសម្គាល់</th>
                                            <th>រូប</th>
                                            <th>ឈ្មោះខ្មែរ</th>
                                            <th>ចូលធ្វើការបាន</th>
                                            <th class="text-end">ប្រាក់ខែគោល+តម្លើង</th>
                                            <th class="text-end">ធ្វើការ</th>
                                            <th class="text-end">មកលឿន</th>
                                            <th class="text-end">មកយឺត</th>
                                            <th class="text-end">ចេញមុន</th>
                                            <th class="text-end">ថែមម៉ោង</th>
                                            <th class="text-end">សម្រាក</th>
                                            <th class="text-end">សុំច្បាប់&amp;ប្រាក់</th>
                                            <th class="text-end">ខ្ចីលុយ</th>
                                            <th class="text-end">កាត់</th>
                                            <th class="text-end">មិនឈប់</th>
                                            <th class="text-end">លក់</th>
                                            <th class="text-end">អ៊ុត</th>
                                            <th class="text-end">សម្ភារ</th>
                                            <th class="text-end">លើកទឹកចិត្ត</th>
                                            <th class="text-end">ប្រាក់សរុប</th>
                                            <th class="text-end">ប្រាក់ត្រូវបើក</th>
                                            <th class="text-center">ផ្ទៀងផ្ទាត់</th>
                                            <th>មូលហេតុ</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($verifications as $idx => $item)
                                            <tr data-verify-row data-search="{{ strtolower($item['username'] . ' ' . $item['code'] . ' ' . $item['name']) }}" data-status="{{ $item['ok'] ? 'ok' : 'mismatch' }}">
                                                <td>{{ $idx + 1 }}</td>
                                                <td>{{ $item['code'] ?: $item['username'] }}</td>
                                                <td>@if($item['avatar'])<img src="{{ $item['avatar'] }}" alt="" class="rounded-circle" width="24" height="24">@else - @endif</td>
                                                <td>{{ $item['name'] }}</td>
                                                <td>{{ $item['tenure'] ?: '-' }}</td>
                                                <td class="text-end text-nowrap">{{ number_format($item['basic'], 2) }}@if($item['increase'] > 0)<span class="text-success"> + {{ number_format($item['increase'], 2) }}</span>@endif</td>
                                                <td class="text-end">{{ $item['present_days'] }}</td>
                                                <td class="text-end">{{ number_format((float) $item['early'], 2) }}</td>
                                                <td class="text-end">{{ number_format((float) $item['late'], 2) }}</td>
                                                <td class="text-end">{{ number_format((float) $item['early_out'], 2) }}</td>
                                                <td class="text-end">{{ number_format((float) $item['overtime'], 2) }}</td>
                                                <td class="text-end">{{ $item['rest'] }}</td>
                                                <td class="text-end">{{ $item['leave_pay'] }}</td>
                                                <td class="text-end">{{ number_format((float) $item['loan'], 2) }}</td>
                                                <td class="text-end">{{ number_format((float) $item['deduction'], 2) }}</td>
                                                <td class="text-end">{{ number_format((float) $item['attendance_bonus'], 2) }}</td>
                                                <td class="text-end">{{ number_format((float) $item['sell'], 2) }}</td>
                                                <td class="text-end">{{ number_format((float) $item['iron'], 2) }}</td>
                                                <td class="text-end">{{ number_format((float) $item['material'], 2) }}</td>
                                                <td class="text-end">{{ number_format((float) $item['bonus'], 2) }}</td>
                                                <td class="text-end">{{ number_format($item['gross'], 2) }}</td>
                                                <td class="text-end">{{ number_format($item['net'], 2) }}</td>
                                                <td class="text-center">
                                                    @if($item['ok'])
                                                        <span class="badge bg-success">OK</span>
                                                    @else
                                                        <span class="badge bg-danger">ខុសគ្នា</span>
                                                    @endif
                                                </td>
                                                <td class="small {{ $item['ok'] ? 'text-success' : 'text-danger' }}">{{ $item['reason'] }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">បិទ</button>
                        </div>
                    </div>
                </div>
            </div>
        @endif
    @endif
    <form method="post" action="{{ route('admin.monthly-payroll.preview.save', $token) }}" class="monthly-payroll-preview-actions" @if($canSave) data-payroll-preview-save @endif>
        @csrf
        <a class="btn btn-outline-secondary" href="{{ $returnUrl }}">{{ __('index.cancel') }}</a>
        @if(!empty($verifications))
            <button type="button" class="btn btn-outline-info" data-bs-toggle="modal" data-bs-target="#verificationFullModal">
                <i data-feather="check-circle" aria-hidden="true"></i> ផ្ទៀងផ្ទាត់ប្រាក់សរុប ({{ count($verifications) }})
            </button>
        @endif
        @if($canSave)<button type="submit" class="btn {{ $isReplacing ? 'btn-danger' : 'btn-primary' }}"><i data-feather="save" aria-hidden="true"></i>{{ __($isReplacing ? 'index.monthly_payroll_regenerate_save' : 'index.monthly_payroll_save_record') }}</button>@else<span class="align-self-center text-muted small">{{ __('index.monthly_payroll_all_saved') }}</span>@endif
    </form>
    @include('admin.payroll.monthly.results')
</section>
@endsection
@section('scripts')
    <script src="{{ asset('assets/js/monthly-payroll-generate.js') }}?v={{ filemtime(public_path('assets/js/monthly-payroll-generate.js')) }}"></script>
    <script>
        (function () {
            const search = document.getElementById('verificationSearch');
            const status = document.getElementById('verificationStatusFilter');
            const reset = document.getElementById('verificationResetFilter');
            if (!search || !status) return;
            const filterRows = () => {
                const q = search.value.trim().toLowerCase();
                const st = status.value;
                document.querySelectorAll('#verificationTable tbody tr[data-verify-row]').forEach((row) => {
                    const matchQ = !q || (row.dataset.search || '').includes(q);
                    const matchSt = !st || row.dataset.status === st;
                    row.style.display = (matchQ && matchSt) ? '' : 'none';
                });
            };
            search.addEventListener('input', filterRows);
            status.addEventListener('change', filterRows);
            if (reset) {
                reset.addEventListener('click', () => {
                    search.value = '';
                    status.value = '';
                    filterRows();
                });
            }
        })();
    </script>
@endsection
