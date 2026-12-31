@forelse($paid_tickets as $pTicket)
    <tr>
        <td>
            <span class="badge bg-secondary fs-7">{{ $pTicket->ticket_number }}</span>
        </td>
        <td data-sort-value="{{ $pTicket->employee?->name }}">
            <div class="d-flex align-items-center">
                <img src="{{ $pTicket->employee?->avatar_url ?: asset('assets/images/img.png') }}"
                     alt="" class="rounded-circle me-2 border" style="width: 34px; height: 34px; object-fit: cover;">
                <div>
                    <div class="fw-semibold text-dark">{{ $pTicket->employee?->name ?: '—' }}</div>
                    <small class="text-muted">{{ $pTicket->employee?->employee_code ?: $pTicket->employee?->username }}</small>
                </div>
            </div>
        </td>
        <td data-sort-value="{{ $pTicket->paid_at?->getTimestamp() }}">
            <small class="text-muted">
                {{ $pTicket->paid_at ? $pTicket->paid_at->format('h:i A') : '—' }}
            </small>
        </td>
        <td>
            <span class="badge bg-light text-primary border">
                {{ $pTicket->paymentMethod?->name ?: 'Cash' }}
            </span>
        </td>
        <td class="text-end fw-bold text-success" data-sort-value="{{ (float) $pTicket->net_amount_paid }}">
            ${{ number_format($pTicket->net_amount_paid ?: 0, 2) }}
        </td>
        <td class="text-end">
            <button type="button" class="btn btn-outline-secondary btn-xs btn-print-slip"
                    data-ticket-id="{{ $pTicket->id }}" title="{{ __('index.print_payslip') }}">
                <i class="link-icon" data-feather="printer"></i> {{ __('index.print') }}
            </button>
        </td>
    </tr>
@empty
    <tr>
        <td colspan="6" class="text-center py-5 text-muted">
            <i class="link-icon mb-2 opacity-50" data-feather="inbox" style="width: 40px; height: 40px;"></i>
            <div>{{ __('index.no_tickets_paid_yet') }}</div>
        </td>
    </tr>
@endforelse
