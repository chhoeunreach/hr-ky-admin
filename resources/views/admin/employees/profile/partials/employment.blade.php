<div class="d-flex justify-content-between align-items-center mb-3">
    <h6 class="mb-0 fw-bold"><i data-feather="briefcase" class="me-2 text-primary"></i>{{ __('index.employment_history') }}</h6>
    @can('employee.employment.manage')
        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addEmploymentHistoryModal">
            <i data-feather="plus" class="me-1"></i> {{ __('index.add_employment_history') }}
        </button>
    @endcan
</div>

@php
    $currentEmploymentPeriod = $employmentPeriods->firstWhere('is_current', true);
@endphp

<div class="row g-3 mb-4">
    <div class="col-md-6">
        <div class="border rounded p-3 h-100 bg-light">
            <div class="small text-muted">{{ __('index.first_joining_date') }}</div>
            <div class="fw-semibold">{{ $employee->joining_date ?: '—' }}</div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="border rounded p-3 h-100 bg-light">
            <div class="small text-muted">{{ __('index.current_employment_start') }}</div>
            <div class="fw-semibold">{{ optional($currentEmploymentPeriod?->start_date)->format('Y-m-d') ?: '—' }}</div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="border rounded p-3 h-100 bg-light">
            <div class="small text-muted">{{ __('index.total_employed_days') }}</div>
            @php($totalEmployedDays = \App\Models\EmployeeEmploymentPeriod::totalEmployedDays($employmentPeriods))
            <div class="fw-semibold">{{ $totalEmployedDays === null ? '—' : number_format($totalEmployedDays) . ' ' . __('index.days') }}</div>
        </div>
    </div>
</div>

<div class="card border mb-4">
    <div class="card-header bg-white d-flex align-items-center justify-content-between">
        <h6 class="mb-0 fw-bold">{{ __('index.employment_periods') }}</h6>
        @can('employee.employment.manage')
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#addHistoricalEmploymentPeriodModal">
                    <i data-feather="clock" class="me-1"></i>{{ __('index.add_previous_employment_period') }}
                </button>
                @if(!$currentEmploymentPeriod)
                    <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#rehireEmployeeModal">
                        <i data-feather="user-plus" class="me-1"></i>{{ __('index.record_rehire') }}
                    </button>
                @endif
            </div>
        @endcan
    </div>
    <div class="table-responsive">
        <table class="table table-sm employee-360-table align-middle mb-0">
            <thead>
                <tr>
                    <th>{{ __('index.employment_period_label') }}</th>
                    <th>{{ __('index.from') }}</th>
                    <th>{{ __('index.to') }}</th>
                    <th>{{ __('index.status') }}</th>
                    <th>{{ __('index.reason') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($employmentPeriods as $period)
                    <tr>
                        <td>{{ $loop->iteration }}</td>
                        <td>{{ optional($period->start_date)->format('Y-m-d') }}</td>
                        <td>{{ optional($period->end_date)->format('Y-m-d') ?: '—' }}</td>
                        <td><span class="badge {{ $period->is_current ? 'bg-success' : 'bg-secondary' }}">{{ $period->is_current ? __('index.employment_period_current') : __('index.employment_period_ended') }}</span></td>
                        <td>
                            {{ $period->end_reason ?: $period->start_reason ?: '—' }}
                            @can('employee.employment.manage')
                                @if(!$period->is_current)
                                    <button type="button" class="btn btn-link btn-sm p-0 ms-2" data-bs-toggle="modal" data-bs-target="#editEmploymentPeriodModal{{ $period->id }}">{{ __('index.update_employment_period') }}</button>
                                @endif
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center py-3 text-muted">{{ __('index.no_records_found') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($employmentPeriods->contains(fn ($period) => $period->source === 'legacy_import'))
        <div class="card-footer bg-white small text-muted">{{ __('index.legacy_employment_history_note') }}</div>
    @endif
</div>

@can('employee.employment.manage')
    @foreach($employmentPeriods->where('is_current', false) as $period)
        <div class="modal fade" id="editEmploymentPeriodModal{{ $period->id }}" tabindex="-1" aria-labelledby="editEmploymentPeriodModalLabel{{ $period->id }}" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-scrollable">
                <form method="post" action="{{ route('admin.employees.profile.employment-periods.update', [$employee->id, $period->id]) }}" class="modal-content">
                    @csrf
                    @method('PATCH')
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold" id="editEmploymentPeriodModalLabel{{ $period->id }}">{{ __('index.update_employment_period') }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p class="small text-muted">{{ __('index.verify_employment_period_help') }}</p>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">{{ __('index.last_working_date') }}</label>
                            <input class="form-control" type="date" name="end_date" required value="{{ old('end_date', optional($period->end_date)->format('Y-m-d')) }}">
                        </div>
                        <div>
                            <label class="form-label fw-semibold">{{ __('index.employment_end_reason') }}</label>
                            <textarea class="form-control" name="end_reason" rows="2">{{ old('end_reason', $period->end_reason) }}</textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('index.cancel') }}</button>
                        <button type="submit" class="btn btn-primary"><i data-feather="check" class="me-1"></i>{{ __('index.update_employment_period') }}</button>
                    </div>
                </form>
            </div>
        </div>
    @endforeach

    <div class="modal fade" id="addHistoricalEmploymentPeriodModal" tabindex="-1" aria-labelledby="addHistoricalEmploymentPeriodModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <form method="post" action="{{ route('admin.employees.profile.employment-periods.store', $employee->id) }}" class="modal-content">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="addHistoricalEmploymentPeriodModalLabel">{{ __('index.add_previous_employment_period') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted">{{ __('index.previous_employment_period_help') }}</p>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">{{ __('index.period_start_date') }}</label>
                            <input class="form-control" type="date" name="start_date" required value="{{ old('start_date') }}">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">{{ __('index.last_working_date') }}</label>
                            <input class="form-control" type="date" name="end_date" required value="{{ old('end_date') }}">
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">{{ __('index.employment_end_reason') }}</label>
                            <textarea class="form-control" name="reason" rows="2" required>{{ old('reason') }}</textarea>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">{{ __('index.notes') }}</label>
                            <textarea class="form-control" name="note" rows="2">{{ old('note') }}</textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('index.cancel') }}</button>
                    <button type="submit" class="btn btn-primary"><i data-feather="check" class="me-1"></i>{{ __('index.add_previous_employment_period') }}</button>
                </div>
            </form>
        </div>
    </div>

    @if(!$currentEmploymentPeriod)
        <div class="modal fade" id="rehireEmployeeModal" tabindex="-1" aria-labelledby="rehireEmployeeModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-scrollable">
                <form method="post" action="{{ route('admin.employees.profile.rehire', $employee->id) }}" class="modal-content">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold" id="rehireEmployeeModalLabel">{{ __('index.record_rehire') }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p class="small text-muted">{{ __('index.rehire_preserve_history_help') }}</p>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">{{ __('index.current_employment_start') }}</label>
                            <input class="form-control" type="date" name="start_date" required value="{{ old('start_date', now()->format('Y-m-d')) }}">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">{{ __('index.reason') }}</label>
                            <textarea class="form-control" name="reason" rows="2" required>{{ old('reason') }}</textarea>
                        </div>
                        <div>
                            <label class="form-label fw-semibold">{{ __('index.notes') }}</label>
                            <textarea class="form-control" name="note" rows="2">{{ old('note') }}</textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('index.cancel') }}</button>
                        <button type="submit" class="btn btn-primary"><i data-feather="check" class="me-1"></i>{{ __('index.record_rehire') }}</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
@endcan

<div class="table-responsive">
    <table class="table table-sm employee-360-table align-middle">
        <thead>
            <tr>
                <th>{{ __('index.date') }}</th>
                <th>{{ __('index.type') }}</th>
                <th>{{ __('index.reason') }}</th>
                <th>{{ __('index.notes') }}</th>
            </tr>
        </thead>
        <tbody>
        @forelse($employmentHistory as $record)
            <tr>
                <td>{{ optional($record->effective_date)->format('Y-m-d') }}</td>
                <td><span class="badge bg-light text-dark border">{{ \Illuminate\Support\Facades\Lang::has('index.' . $record->change_type) ? __('index.' . $record->change_type) : ucfirst(str_replace('_', ' ', $record->change_type)) }}</span></td>
                <td>{{ $record->reason ?: '—' }}</td>
                <td>{{ $record->note ?: '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="4" class="text-center py-4 text-muted">{{ __('index.no_records_found') }}</td></tr>
        @endforelse
        </tbody>
    </table>
</div>

@can('employee.employment.manage')
    <div class="modal fade" id="addEmploymentHistoryModal" tabindex="-1" aria-labelledby="addEmploymentHistoryModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <form method="post" action="{{ route('admin.employees.profile.employment.store', $employee->id) }}" class="modal-content">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="addEmploymentHistoryModalLabel">
                        <i data-feather="plus-circle" class="me-2 text-primary"></i>{{ __('index.add_employment_history') }}
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="row">
                        <div class="col-lg-6 col-md-6 mb-3">
                            <label class="form-label fw-semibold">{{ __('index.effective_date') }}</label>
                            <input class="form-control" type="date" name="effective_date" value="{{ now()->format('Y-m-d') }}">
                        </div>
                        <div class="col-lg-6 col-md-6 mb-3">
                            <label class="form-label fw-semibold">{{ __('index.change_type') }}</label>
                            <select class="form-control" name="change_type" required>
                                @foreach(['promotion', 'transfer', 'demotion', 'department_change', 'branch_change', 'manager_change', 'employment_status_change', 'other'] as $type)
                                    <option value="{{ $type }}">{{ \Illuminate\Support\Facades\Lang::has('index.' . $type) ? __('index.' . $type) : ucfirst(str_replace('_', ' ', $type)) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-12 mb-3">
                            <label class="form-label fw-semibold">{{ __('index.reason') }}</label>
                            <input class="form-control" name="reason" placeholder="{{ __('index.reason') }}">
                        </div>
                        <div class="col-md-12 mb-3">
                            <label class="form-label fw-semibold">{{ __('index.notes') }}</label>
                            <textarea class="form-control" name="note" rows="3" placeholder="{{ __('index.notes') }}"></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('index.cancel') }}</button>
                    <button type="submit" class="btn btn-primary">
                        <i data-feather="check" class="me-1"></i> {{ __('index.add_history') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
@endcan
