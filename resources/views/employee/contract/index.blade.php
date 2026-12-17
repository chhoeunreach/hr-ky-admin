<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ __('index.my_employment_contract') }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background: #f4f7fb;
            font-family: "Kantumruy Pro", "Battambang", system-ui, -apple-system, sans-serif;
            color: #1e293b;
        }
        .contract-shell {
            max-width: 780px;
            margin: 0 auto;
            padding: 20px 14px 48px;
        }
        .contract-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            box-shadow: 0 4px 16px rgba(15, 23, 42, 0.05);
            overflow: hidden;
        }
        .hero-header {
            background: linear-gradient(135deg, #0f172a 0%, #1d4ed8 100%);
            color: #fff;
            padding: 22px 24px;
        }
        .info-tile {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 12px 14px;
            height: 100%;
        }
    </style>
</head>
<body>
@php
    $emp = $snapshot['employee'];
    $apt = $snapshot['active_appointment'];
    $latestApt = $snapshot['latest_appointment'];
    $days = $snapshot['days_remaining'];
    $endDate = $snapshot['effective_end_date'];
    $startDate = $snapshot['contract_start_date'];
    $locale = app()->getLocale() === 'km' ? 'km' : 'en';

    $isSigned = request()->hasValidSignature();
    $ackUrl = $isSigned
        ? \Illuminate\Support\Facades\URL::temporarySignedRoute('employee.contract.signed-acknowledge', now()->addHours(2), ['employee' => $emp->id])
        : route('employee.contract.acknowledge');
    $reqRescheduleUrl = $isSigned
        ? \Illuminate\Support\Facades\URL::temporarySignedRoute('employee.contract.signed-reschedule', now()->addHours(2), ['employee' => $emp->id])
        : route('employee.contract.request-reschedule');
@endphp

<div class="contract-shell">
    @if(!empty($isAdminPreview))
        <div class="alert alert-info d-flex justify-content-between align-items-center rounded-3 mb-3">
            <span><strong>Admin Preview Mode:</strong> {{ __('index.preview_employee_view_notice') }}</span>
            <a href="{{ route('admin.contract-renewals.index') }}" class="btn btn-sm btn-outline-primary">{{ __('index.button_back') }}</a>
        </div>
    @endif

    @if(session('success'))
        <div class="alert alert-success rounded-3 mb-3">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger rounded-3 mb-3">
            <ul class="mb-0">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Top Employee Contract Banner --}}
    <div class="contract-card mb-4">
        <div class="hero-header">
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                <div>
                    <div class="small text-white-50">{{ __('index.my_employment_contract') }}</div>
                    <h4 class="fw-bold mb-1">{{ $emp->name }}</h4>
                    <div class="small text-white-75">
                        {{ $emp->employee_code ?: $emp->username }}
                        @if($emp->post) · {{ $emp->post->post_name }} @endif
                        @if($emp->branch) · {{ $emp->branch->name }} @endif
                    </div>
                </div>
                <span class="badge bg-light text-dark fs-6 px-3 py-2">
                    {{ $snapshot['contract_no'] }}
                </span>
            </div>
        </div>

        <div class="p-4">
            {{-- Expiration Alert Banner --}}
            @if(!$snapshot['is_udc'] && $endDate)
                @if($days < 0)
                    <div class="alert alert-danger border-0 rounded-3 mb-4">
                        <div class="fw-bold">⚠️ {{ __('index.employee_contract_expired_banner', ['date' => $endDate->format('d/m/Y'), 'days' => abs($days)]) }}</div>
                        <div class="small mt-1">{{ __('index.please_meet_hr_to_renew') }}</div>
                    </div>
                @elseif($days <= 30)
                    <div class="alert {{ $days <= 15 ? 'alert-danger' : 'alert-warning' }} border-0 rounded-3 mb-4">
                        <div class="fw-bold">⚠️ {{ __('index.employee_contract_expiring_banner', ['date' => $endDate->format('d/m/Y'), 'days' => $days]) }}</div>
                        <div class="small mt-1">{{ __('index.please_meet_hr_to_renew') }}</div>
                    </div>
                @endif
            @endif

            {{-- Contract Summary Grid --}}
            <h6 class="fw-bold text-secondary text-uppercase small mb-3">{{ __('index.contract_details') }}</h6>
            <div class="row g-3">
                <div class="col-md-6 col-12">
                    <div class="info-tile">
                        <div class="small text-muted">{{ __('index.contract_type') }}</div>
                        <div class="fw-bold text-dark mt-1">{{ $snapshot['contract_type_label'] }}</div>
                    </div>
                </div>
                <div class="col-md-6 col-12">
                    <div class="info-tile">
                        <div class="small text-muted">{{ __('index.contract_period_label') }}</div>
                        <div class="fw-bold text-dark mt-1">{{ $snapshot['contract_period_text'] ?: '—' }}</div>
                    </div>
                </div>
                <div class="col-md-6 col-6">
                    <div class="info-tile">
                        <div class="small text-muted">{{ __('index.contract_start_date') }}</div>
                        <div class="fw-bold text-dark mt-1">{{ $startDate ? $startDate->format('d/m/Y') : '—' }}</div>
                    </div>
                </div>
                <div class="col-md-6 col-6">
                    <div class="info-tile">
                        <div class="small text-muted">{{ __('index.contract_end_date') }}</div>
                        <div class="fw-bold {{ ($days !== null && $days <= 15 && !$snapshot['is_udc']) ? 'text-danger' : 'text-dark' }} mt-1">
                            @if($snapshot['is_udc'])
                                {{ __('index.permanent_udc') }}
                            @elseif($endDate)
                                {{ $endDate->format('d/m/Y') }}
                                <span class="small fw-normal">({{ $days >= 0 ? __('index.days_left', ['days' => $days]) : __('index.expired_days_ago', ['days' => abs($days)]) }})</span>
                            @else
                                —
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- HR Renewal Appointment Card --}}
    <div class="contract-card mb-4">
        <div class="p-4">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                <h5 class="fw-bold mb-0">📅 {{ __('index.hr_meeting_schedule') }}</h5>
                @if($latestApt)
                    <span class="badge bg-{{ $latestApt->statusBadgeClass() }} px-3 py-2">
                        {{ $latestApt->statusLabel($locale) }}
                    </span>
                @endif
            </div>

            @if($apt)
                @if($apt->reschedule_count > 0)
                    <div class="alert alert-info border-0 rounded-3 mb-3">
                        <div class="fw-bold">🔄 {{ __('index.hr_rescheduled_notice') }}</div>
                        @if($apt->previous_meeting_at)
                            <div class="small mt-1">{{ __('index.previous_meeting_date') }}: <s>{{ $apt->previous_meeting_at->format('d/m/Y H:i') }}</s></div>
                        @endif
                        @if($apt->reschedule_reason)
                            <div class="small mt-1"><strong>{{ __('index.reschedule_reason') }}:</strong> {{ $apt->reschedule_reason }}</div>
                        @endif
                    </div>
                @endif

                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <div class="info-tile border-primary bg-primary bg-opacity-10">
                            <div class="small text-primary fw-semibold">{{ __('index.meeting_date_time') }}</div>
                            <div class="fs-5 fw-bold text-primary mt-1">
                                {{ $apt->meeting_at ? $apt->meeting_at->format('d/m/Y H:i') : '—' }}
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="info-tile">
                            <div class="small text-muted">{{ __('index.meeting_location') }}</div>
                            <div class="fw-bold text-dark mt-1">{{ $apt->meeting_location ?: '—' }}</div>
                            @if($apt->hr_contact_name)
                                <div class="small text-muted mt-1">👤 {{ $apt->hr_contact_name }}</div>
                            @endif
                        </div>
                    </div>
                    @if($apt->meeting_note)
                        <div class="col-12">
                            <div class="info-tile">
                                <div class="small text-muted">{{ __('index.meeting_note') }}</div>
                                <div class="text-dark mt-1">{{ $apt->meeting_note }}</div>
                            </div>
                        </div>
                    @endif
                </div>

                @if($apt->employee_ack_at)
                    <div class="alert alert-success border-0 rounded-3 mb-3">
                        ✓ {{ __('index.acknowledged_at', ['date' => $apt->employee_ack_at->format('d/m/Y H:i')]) }}
                    </div>
                @endif

                @if(empty($isAdminPreview))
                    <div class="d-flex flex-wrap gap-2">
                        @if(!$apt->employee_ack_at)
                            <form action="{{ $ackUrl }}" method="POST" class="d-inline">
                                @csrf
                                <input type="hidden" name="appointment_id" value="{{ $apt->id }}">
                                <button type="submit" class="btn btn-success px-4 fw-semibold">
                                    ✓ {{ __('index.acknowledge_meeting') }}
                                </button>
                            </form>
                        @endif
                        <button type="button" class="btn btn-outline-warning fw-semibold" data-bs-toggle="collapse" data-bs-target="#employeeRescheduleBox">
                            🙋 {{ __('index.request_different_time') }}
                        </button>
                    </div>

                    <div class="collapse mt-3" id="employeeRescheduleBox">
                        <form action="{{ $reqRescheduleUrl }}" method="POST" class="p-3 border rounded-3 bg-light">
                            @csrf
                            <input type="hidden" name="appointment_id" value="{{ $apt->id }}">
                            <div class="mb-2">
                                <label class="form-label small fw-semibold">{{ __('index.preferred_date_time') }}</label>
                                <input type="datetime-local" name="preferred_at" class="form-control">
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-semibold">{{ __('index.reason_for_reschedule_request') }} <span class="text-danger">*</span></label>
                                <textarea name="employee_note" rows="2" class="form-control" required placeholder="{{ __('index.employee_reschedule_note_placeholder') }}"></textarea>
                            </div>
                            <button type="submit" class="btn btn-warning btn-sm fw-semibold">{{ __('index.submit_reschedule_request') }}</button>
                        </form>
                    </div>
                @endif
            @elseif($latestApt && $latestApt->status === 'completed')
                <div class="alert alert-success border-0 rounded-3 mb-0">
                    ✅ {{ __('index.contract_renewal_completed_note') }}
                </div>
            @else
                <div class="text-muted py-2">
                    {{ __('index.hr_has_not_scheduled_meeting_yet') }}
                </div>
            @endif
        </div>
    </div>

    {{-- Appointment History Logs --}}
    @if($latestApt && $latestApt->logs->isNotEmpty())
        <div class="contract-card">
            <div class="p-4">
                <h6 class="fw-bold text-secondary text-uppercase small mb-3">🕒 {{ __('index.appointment_history') }}</h6>
                <ul class="list-group list-group-flush">
                    @foreach($latestApt->logs as $log)
                        <li class="list-group-item px-0">
                            <div class="d-flex justify-content-between">
                                <span class="badge bg-light text-dark border text-uppercase">{{ $log->action }}</span>
                                <span class="small text-muted">{{ $log->created_at?->format('d/m/Y H:i') }}</span>
                            </div>
                            <div class="small mt-1">
                                @if($log->old_meeting_at)
                                    <span class="text-muted me-2">{{ __('index.old_date') }}: <s>{{ $log->old_meeting_at->format('d/m/Y H:i') }}</s></span>
                                @endif
                                @if($log->new_meeting_at)
                                    <span class="text-primary fw-semibold">{{ __('index.new_date') }}: {{ $log->new_meeting_at->format('d/m/Y H:i') }}</span>
                                @endif
                            </div>
                            @if($log->reason)
                                <div class="small text-dark mt-1">{{ $log->reason }}</div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
