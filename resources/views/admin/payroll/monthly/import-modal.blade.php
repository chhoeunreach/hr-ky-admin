<div class="modal fade" id="monthlyPayrollImportModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form method="post" action="{{ route('admin.monthly-payroll.import') }}" enctype="multipart/form-data" class="modal-content">
            @csrf
            <input type="hidden" name="return_view" value="monthly">
            <div class="modal-header">
                <h5 class="modal-title">Import ប្រាក់ខែពី Excel (សាកល្បង)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">{{ __('index.month') }}</label>
                    <input type="month" name="month" class="form-control" value="{{ $filters['month'] ?? now()->format('Y-m') }}" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">{{ __('index.branch') }}</label>
                    <select name="branch_id" class="form-select">
                        <option value="">{{ __('index.all_branches') }}</option>
                        @foreach($branches as $branch)
                            <option value="{{ $branch->id }}" @selected((string) $branch->id === (string) ($filters['branch_id'] ?? ''))>{{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">ជ្រើសរើស File Excel (.xlsx, .xls, .csv)</label>
                    <input type="file" name="file" class="form-control" accept=".xlsx,.xls,.csv,.txt" required>
                    <div class="form-text">ទិន្នន័យនឹងត្រូវបង្ហាញក្នុងផ្ទាំង Preview មុនពេលអ្នកចុច Save។</div>
                </div>
                <div>
                    <a href="{{ route('admin.monthly-payroll.import-template', ['month' => $filters['month'] ?? now()->format('Y-m'), 'branch_id' => $filters['branch_id'] ?? null]) }}" class="btn btn-outline-primary btn-sm">
                        <i data-feather="download" class="me-1"></i>Download Template (.xlsx)
                    </a>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">បិទ</button>
                <button type="submit" class="btn btn-success btn-sm">
                    <i data-feather="upload" class="me-1"></i>Import &amp; Preview
                </button>
            </div>
        </form>
    </div>
</div>
