@php
    $availableEmployees = $invite_employees->filter(fn ($e) => !$e->queue_ticket || $e->queue_ticket->status === 'skipped');
@endphp
<table class="table directory-managed-table align-middle mb-0" id="queueChooseTable">
    <thead>
        <tr>
            <th>{{ __('index.employee') }}</th>
            <th>{{ __('index.branch') }} / {{ __('index.department') }}</th>
            <th class="text-end">{{ __('index.action') }}</th>
        </tr>
    </thead>
    <tbody>
        @forelse($availableEmployees as $employee)
            <tr>
                <td>
                    <div class="d-flex align-items-center">
                        <img src="{{ $employee->avatar_url ?: asset('assets/images/img.png') }}" alt="" class="rounded-circle me-2 border" style="width: 34px; height: 34px; object-fit: cover;">
                        <div>
                            <div class="fw-semibold">{{ $employee->name }}</div>
                            <small class="text-muted">{{ $employee->english_name }} {{ $employee->employee_code ?: $employee->username }}</small>
                        </div>
                    </div>
                </td>
                <td>
                    <div>{{ $employee->branch?->name ?: '—' }}</div>
                    <small class="text-muted">{{ $employee->department?->dept_name ?: '—' }}</small>
                </td>
                <td class="text-end">
                    <button type="button" class="btn btn-primary btn-xs btn-choose-employee" data-employee-id="{{ $employee->id }}">
                        {{ __('index.choose') }}
                    </button>
                </td>
            </tr>
        @empty
            <tr><td colspan="3" class="text-center text-muted py-4">{{ __('index.no_employees_to_choose') }}</td></tr>
        @endforelse
    </tbody>
</table>
