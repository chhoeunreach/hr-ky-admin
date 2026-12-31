@forelse($invite_employees as $index => $employee)
    @php
        $status = $employee->queue_display_status;
        $statusStyle = match ($status) {
            'waiting' => ['warning', __('index.waiting')],
            'in_process' => ['primary', __('index.serving')],
            'paid' => ['success', __('index.paid')],
            'needs_attention' => ['secondary', __('index.pending')],
            'invited' => ['info', __('index.pending')],
            default => ['light text-dark border', __('index.pending')],
        };
        $statusOrder = ['pending' => 1, 'invited' => 2, 'needs_attention' => 3, 'waiting' => 4, 'in_process' => 5, 'paid' => 6][$status] ?? 0;
        $eventTime = $employee->queue_ticket?->joined_at
            ?? ($employee->invite_sent_at ? \Illuminate\Support\Carbon::parse($employee->invite_sent_at) : null);
    @endphp
    <tr data-directory-key="{{ $employee->id }}">
        <td class="text-muted">{{ $index + 1 }}</td>
        <td data-sort-value="{{ $employee->english_name ?: $employee->name }}">
            <div class="d-flex align-items-center">
                <img src="{{ $employee->avatar_url ?: asset('assets/images/img.png') }}" alt="" class="rounded-circle me-2 border" style="width: 34px; height: 34px; object-fit: cover;">
                <div>
                    <div class="fw-semibold">{{ $employee->english_name ?: $employee->name }}</div>
                    <small class="text-muted">{{ $employee->employee_code ?: $employee->username }}</small>
                </div>
            </div>
        </td>
        <td>
            <div>{{ $employee->branch?->name ?: '—' }}</div>
            <small class="text-muted">{{ $employee->department?->dept_name ?: '—' }}</small>
        </td>
        <td data-sort-value="{{ $statusOrder }}"><span class="badge bg-{{ $statusStyle[0] }}">{{ $statusStyle[1] }}</span></td>
        <td>{{ $employee->queue_ticket?->ticket_number ?: '—' }}</td>
        <td class="text-muted small" data-sort-value="{{ $eventTime?->getTimestamp() }}">
            @if($employee->queue_ticket?->joined_at)
                {{ __('index.scanned_at_time', ['time' => $employee->queue_ticket->joined_at->format('d/m/Y h:i A')]) }}
            @elseif($employee->invite_sent_at)
                {{ __('index.invite_sent_at_time', ['time' => \Illuminate\Support\Carbon::parse($employee->invite_sent_at)->format('d/m/Y h:i A')]) }}
            @else
                —
            @endif
        </td>
    </tr>
@empty
    <tr><td colspan="6" class="text-center text-muted py-4">{{ __('index.no_employees_in_target') }}</td></tr>
@endforelse
