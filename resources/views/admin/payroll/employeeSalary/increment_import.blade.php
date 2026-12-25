@extends('layouts.master')
@section('title', 'Import & Compare Salary Increment')
@section('action', 'Import & Compare Salary Increment')
@section('main-content')
<section class="content">
    @include('admin.section.flash_message')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
        <div>
            <h4 class="mb-1">Import &amp; Compare តម្លើងប្រាក់ខែ</h4>
            <p class="text-muted small mb-0">ទាញយក Template (username, salary) ហើយ Import ដើម្បីប្រៀបធៀប និង Apply តម្លើងប្រាក់ខែ។</p>
        </div>
        <a href="{{ route('admin.employee-salary.payroll') }}" class="btn btn-outline-secondary btn-sm">ត្រឡប់ក្រោយ</a>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <form method="post" action="{{ route('admin.employee-salary.increment-import.compare') }}" enctype="multipart/form-data" class="row g-3 align-items-end">
                @csrf
                <div class="col-md-3">
                    <label class="form-label">ខែ/ឆ្នាំ</label>
                    <input type="month" name="month" class="form-control" value="{{ $month }}" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label">សាខា</label>
                    <select name="branch_id" class="form-select">
                        <option value="">All Branches</option>
                        @foreach($branches as $b)
                            <option value="{{ $b->id }}" @selected((string) $b->id === (string) $branchId)>{{ $b->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">File Excel (.xlsx, .xls, .csv)</label>
                    <input type="file" name="file" class="form-control" accept=".xlsx,.xls,.csv,.txt" required>
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <a href="{{ route('admin.employee-salary.increment-import.template', ['month' => $month, 'branch_id' => $branchId]) }}" class="btn btn-outline-primary">
                        <i data-feather="download" class="me-1"></i>Template
                    </a>
                    <button type="submit" class="btn btn-primary">
                        <i data-feather="upload" class="me-1"></i>Compare
                    </button>
                </div>
            </form>
        </div>
    </div>

    @if($comparison && !empty($comparison['rows']))
        @php
            $eligibleCount = collect($comparison['rows'])->whereIn('status', ['new_base', 'increase', 'decrease'])->where('applied', false)->count();
        @endphp
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <strong>លទ្ធផលប្រៀបធៀប ({{ $comparison['month'] }}) · {{ count($comparison['rows']) }} នាក់</strong>
                @if($eligibleCount > 0)
                    <form method="post" action="{{ route('admin.employee-salary.increment-import.apply-all', $token) }}">
                        @csrf
                        <button type="submit" class="btn btn-success btn-sm">
                            <i data-feather="check-square" class="me-1"></i>Apply All ({{ $eligibleCount }})
                        </button>
                    </form>
                @endif
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-bordered mb-0 align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>Username</th>
                            <th>ឈ្មោះ</th>
                            <th>សាខា</th>
                            <th class="text-end">ប្រាក់ខែក្នុងប្រព័ន្ធ</th>
                            <th class="text-end">ប្រាក់ខែក្នុង Excel</th>
                            <th class="text-end">ប្រាក់តម្លើង</th>
                            <th class="text-center">ស្ថានភាព</th>
                            <th class="text-center">សកម្មភាព</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach(array_values($comparison['rows']) as $idx => $row)
                            <tr>
                                <td>{{ $idx + 1 }}</td>
                                <td>{{ $row['username'] }}</td>
                                <td>{{ $row['name'] }}</td>
                                <td>{{ $row['branch'] }}</td>
                                <td class="text-end">${{ number_format($row['current_salary'], 2) }}</td>
                                <td class="text-end">${{ number_format($row['imported_salary'], 2) }}</td>
                                <td class="text-end fw-bold {{ $row['increase'] > 0 ? 'text-success' : ($row['increase'] < 0 ? 'text-danger' : '') }}">
                                    {{ $row['increase'] > 0 ? '+' : '' }}${{ number_format($row['increase'], 2) }}
                                </td>
                                <td class="text-center">
                                    @if($row['applied'])
                                        <span class="badge bg-primary">Applied</span>
                                    @elseif($row['status'] === 'new_base')
                                        <span class="badge bg-info text-dark">New Base Salary</span>
                                    @elseif($row['status'] === 'increase')
                                        <span class="badge bg-success">Increase</span>
                                    @elseif($row['status'] === 'decrease')
                                        <span class="badge bg-danger">Decrease</span>
                                    @else
                                        <span class="badge bg-secondary">No Change</span>
                                    @endif
                                </td>
                                <td class="text-center">
                                    @if(in_array($row['status'], ['new_base', 'increase', 'decrease'], true) && !$row['applied'])
                                        <form method="post" action="{{ route('admin.employee-salary.increment-import.apply-one', [$token, $row['employee_id']]) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-success btn-sm">Apply</button>
                                        </form>
                                    @elseif($row['applied'])
                                        <span class="text-success small">រួចរាល់</span>
                                    @else
                                        -
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</section>
@endsection
