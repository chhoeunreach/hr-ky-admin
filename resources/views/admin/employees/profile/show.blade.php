@extends('layouts.master')

@if((request('request_modal') === '1' || request('embedded') === '1' || request('auto_print') === '1') && in_array(request('tab'), ['leave-letter', 'time-leave-letter']))
    @section('embedded', '1')
    @section('styles')
        <style>
            .page-wrapper { margin-left: 0 !important; width: 100% !important; }
            .page-content { padding: 0.5rem !important; margin-top: 0 !important; }
            .employee-360 > :not(style):not(link):not(.card),
            .employee-360 > .card > .card-header { display: none !important; }
            .employee-request-header-actions > .btn-outline-secondary { display: none !important; }
            .employee-360 > .card { margin-bottom: 0; border: none !important; box-shadow: none !important; }
            .employee-360 > .card > .card-body { padding: 0; }
            .employee-complete-toolbar { display: none !important; }
        </style>
    @endsection
@endif

@section('title', __('index.employee_360_profile'))

@section('action', __('index.employee_profile'))

@section('button')
    <div class="d-md-flex">
        @can('employee.performance.create')
            <a data-open-employee-form href="{{ route('admin.staff-evaluations.ai-create', ['employee_id' => $employee->id]) }}" class="btn btn-success me-2">
                {{ __('index.ai_evaluation_form') }}
            </a>
        @endcan
        <a href="{{ route('admin.employees.show', $employee->id) }}" class="btn btn-outline-secondary me-2">
            <i class="link-icon" data-feather="eye"></i>{{ __('index.basic_detail') }}
        </a>
        <a href="{{ route('admin.employees.index') }}" class="btn btn-primary">
            <i class="link-icon" data-feather="arrow-left"></i> {{ __('index.back') }}
        </a>
    </div>
@endsection

@section('main-content')
    <section class="content employee-360">
        @include('admin.section.flash_message')
        @unless(request('employee_modal') === '1' && request('tab') === 'salary')
            @include('admin.employees.common.breadcrumb')
        @endunless

        @php
            $avatar = $employee->avatar
                ? asset(\App\Models\User::AVATAR_UPLOAD_PATH . $employee->avatar)
                : asset('assets/images/img.png');
            $tabs = [
                'overview' => __('index.overview'),
                'complete-form' => __('index.complete_form'),
                'personal' => __('index.personal_and_documents'),
            ];
            if ($canViewAttendanceDailyReport) {
                $tabs['attendance'] = __('index.attendance');
            }
            $activeProfileTab = request('tab') === 'personal' ? 'personal' : 'overview';
            if ($canViewDocument) {
                $tabs['contract-form'] = __('index.contract_form');
            }
            if ($canViewDiscipline || $canPrintWarningOverview) {
                $tabs['discipline'] = __('index.staff_warning_records');
            }
            if ($canViewWarningForm) {
                $tabs['staff-warning-form'] = __('index.staff_warning_form');
            }
            if ($canViewEmployment) {
                $tabs['employment'] = __('index.employment');
            }
            if ($canViewResignationForm) {
                $tabs['resignation-letter'] = __('index.resignation_letter');
            }
            if ($canViewSalary) {
                $tabs['salary'] = __('index.salary');
                $tabs['salary-certificate'] = __('index.salary_certificate');
            }
            if ($canViewStaffRequests ?? false) {
                $tabs['staff-requests'] = __('index.staff_and_budget_requests');
            }
            if ($canViewEmploymentCertificate ?? ($canViewEmployment || $canViewSalary || auth('admin')->check())) {
                $tabs['employment-certificate'] = __('index.employment_certificate');
            }
            if ($canViewLeaveRecords) {
                $tabs['leave-letter'] = __('index.leave_letter');
            }
            if ($canViewTimeLeaveRecords) {
                $tabs['time-leave-letter'] = __('index.time_leave_letter');
            }
            if ($canViewAttendanceDailyReport) {
                $tabs['attendance-daily-report'] = __('index.attendance_daily_report');
            }
            if ($canViewInterview) {
                $tabs['interview'] = __('index.interview');
            }
            if ($canViewKpi) {
                $tabs['kpi'] = __('index.kpi');
            }
            if ($canViewPerformance) {
                $tabs['evaluation'] = __('index.evaluation');
            }
            if ($canViewTraining) {
                $tabs['training'] = __('index.training');
            }
            if ($canViewReward) {
                $tabs['rewards'] = __('index.rewards');
            }
            $tabs['certificates'] = 'Certificates (វិញ្ញាបនបត្រ)';
            if ($canViewGoal) {
                $tabs['goals'] = __('index.goals');
            }
            if ($canViewAudit) {
                $tabs['history'] = __('index.history');
            }
            $requestedProfileTab = request('tab');
            $activeProfileTab = array_key_exists($requestedProfileTab, $tabs) ? $requestedProfileTab : $activeProfileTab;
        @endphp

        @if($canViewWarningForm)
            <link rel="stylesheet" href="{{ asset('assets/css/staff-warning-a4.css') }}?v={{ filemtime(public_path('assets/css/staff-warning-a4.css')) }}">
            <script defer src="{{ asset('assets/js/staff-warning-a4.js') }}?v={{ filemtime(public_path('assets/js/staff-warning-a4.js')) }}"></script>
        @endif

        <style>
            .employee-360-hero {
                display: grid;
                grid-template-columns: auto 1fr;
                align-items: center;
                gap: 18px;
                margin-bottom: 18px;
            }
            .employee-360-hero img {
                width: 86px;
                height: 86px;
                object-fit: cover;
                border: 3px solid #fff;
                box-shadow: 0 8px 22px rgba(15, 23, 42, .12);
            }
            .employee-360-title {
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                gap: 10px;
            }
            .employee-360-tabs {
                overflow-x: auto;
                flex-wrap: nowrap;
                border-bottom: 1px solid #dbe3ef;
            }
            .employee-360-tabs .nav-link {
                white-space: nowrap;
                color: #475569;
                border: 0;
                border-bottom: 2px solid transparent;
                border-radius: 0;
                padding: 12px 14px;
                font-weight: 600;
            }
            .employee-360-tabs .nav-link.active {
                color: #0f766e;
                border-bottom-color: #0f766e;
                background: transparent;
            }
            .employee-360-grid {
                display: grid;
                grid-template-columns: repeat(auto-fill, minmax(185px, 1fr));
                gap: 12px;
            }
            .employee-360-metric {
                border: 1px solid #e2e8f0;
                border-radius: 8px;
                padding: 12px;
                background: #fff;
                min-height: 78px;
            }
            .employee-360-metric small {
                display: block;
                color: #64748b;
                font-weight: 600;
                margin-bottom: 6px;
            }
            .employee-360-metric strong {
                color: #0f172a;
                overflow-wrap: anywhere;
            }
            .employee-360-section {
                border: 1px solid #e2e8f0;
                border-radius: 8px;
                padding: 16px;
                margin-bottom: 16px;
                background: #fff;
            }
            .employee-360-section h6 {
                margin-bottom: 14px;
            }
            .employee-360-table {
                font-size: .8125rem;
            }
            .employee-360-table th {
                white-space: nowrap;
                color: #475569;
            }
            .employee-complete-toolbar {
                display: flex;
                justify-content: flex-end;
                margin: 0 auto 14px;
                max-width: 178mm;
            }
            #complete-form {
                background: #eef2f7;
                border-radius: 6px;
                margin: -6px;
                padding: 18px 8px;
            }
            #staff-warning-form {
                background: #eef2f7;
                border-radius: 6px;
                margin: -6px;
                padding: 18px 8px;
            }
            #contract-form {
                background: #eef2f7;
                border-radius: 6px;
                margin: -6px;
                padding: 18px 8px;
            }
            #attendance-daily-report {
                background: #eef2f7;
                border-radius: 6px;
                margin: -6px;
                padding: 18px 8px;
            }
            #employeeOverviewPrintRoot,
            #employeeCompletePrintRoot,
            #employeeWarningPrintRoot,
            #employeeContractPrintRoot,
            #employeeSalaryCertificatePrintRoot,
            #employeeLeaveLetterPrintRoot,
            #employeeTimeLeaveLetterPrintRoot,
            #employeeAttendanceDailyReportPrintRoot,
            #employeeResignationLetterPrintRoot {
                display: none;
            }
            .employee-complete-paper {
                --employee-complete-accent: var(--primary-color, #0f766e);
                --employee-complete-accent-soft: color-mix(in srgb, var(--employee-complete-accent) 7%, #ffffff);
                --employee-complete-accent-rail: color-mix(in srgb, var(--employee-complete-accent) 16%, transparent);
                background: #fff;
                background-image:
                    linear-gradient(180deg, var(--employee-complete-accent-soft), transparent 170px),
                    linear-gradient(90deg, var(--employee-complete-accent-rail) 0, var(--employee-complete-accent-rail) 5px, transparent 5px);
                border: 1px solid #cbd5e1;
                border-radius: 6px;
                box-sizing: border-box;
                box-shadow: 0 18px 42px rgba(15, 23, 42, .12);
                color: #111827;
                font-family: 'Kantumruy Pro', 'Noto Sans Khmer', 'Roboto', Arial, sans-serif;
                font-size: 10px;
                line-height: 1.35;
                margin: 0 auto;
                max-width: 178mm;
                min-height: 252mm;
                padding: 10mm 9mm;
                width: 100%;
            }
            .employee-complete-paper *,
            .employee-complete-paper *::before,
            .employee-complete-paper *::after {
                box-sizing: border-box;
            }
            .employee-complete-header {
                border-bottom: 2px solid var(--employee-complete-accent);
                margin-bottom: 11px;
                padding-bottom: 10px;
                position: relative;
                text-align: center;
            }
            .employee-complete-logo {
                background: #ffffff;
                border: 1px solid #e2e8f0;
                border-radius: 50%;
                box-shadow: 0 6px 16px rgba(15, 23, 42, .08);
                height: 24mm;
                object-fit: contain;
                padding: 2mm;
                position: absolute;
                left: 0;
                top: 0;
                width: 24mm;
                z-index: 1;
            }
            .employee-complete-header::before {
                background: linear-gradient(90deg, #ffffff 0%, rgba(255, 255, 255, .92) 58%, rgba(255, 255, 255, 0) 100%);
                content: "";
                height: 28mm;
                left: -2mm;
                pointer-events: none;
                position: absolute;
                top: -2mm;
                width: 42mm;
            }
            .employee-complete-khmer-brand {
                color: var(--employee-complete-accent);
                font-family: 'Kantumruy Pro', 'Noto Sans Khmer', 'Roboto', Arial, sans-serif;
                font-size: 21px;
                font-weight: 800;
                margin-bottom: 2px;
            }
            .employee-complete-brand {
                color: var(--employee-complete-accent);
                font-size: 14px;
                font-weight: 800;
                letter-spacing: 1.8px;
                margin-bottom: 4px;
            }
            .employee-complete-header h4 {
                color: #0f172a;
                font-size: 14px;
                font-weight: 700;
                margin-bottom: 4px;
            }
            .employee-complete-subtitle {
                color: #334155;
                font-size: 10.5px;
                font-weight: 700;
                text-transform: uppercase;
            }
            .employee-complete-confidential {
                color: #64748b;
                display: block;
                margin-top: 4px;
            }
            .employee-complete-meta {
                display: grid;
                gap: 6px;
                grid-template-columns: repeat(3, minmax(0, 1fr));
                margin: 9px 0 12px;
            }
            .employee-complete-meta div {
                background: rgba(248, 250, 252, .9);
                border: 1px solid #dbe3ef;
                border-radius: 5px;
                padding: 5px 7px;
            }
            .employee-complete-meta small {
                color: #64748b;
                display: block;
                font-weight: 700;
                margin-bottom: 2px;
            }
            .employee-complete-meta strong {
                color: #0f172a;
                font-size: 10.5px;
                font-weight: 700;
            }
            .employee-complete-section {
                break-inside: avoid;
                margin-bottom: 9px;
            }
            .employee-complete-section h6 {
                align-items: center;
                background: linear-gradient(90deg, var(--employee-complete-accent-soft), #f8fafc);
                border-left: 4px solid var(--employee-complete-accent);
                border-radius: 4px;
                color: #0f172a;
                display: flex;
                font-size: 10.5px;
                font-weight: 700;
                justify-content: space-between;
                margin-bottom: 5px;
                padding: 5px 8px;
            }
            .employee-complete-list {
                border-left: 1px solid #dbe3ef;
                border-top: 1px solid #dbe3ef;
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
            .employee-complete-field {
                border-bottom: 1px solid #dbe3ef;
                border-right: 1px solid #dbe3ef;
                display: grid;
                grid-template-columns: minmax(108px, 36%) 1fr;
                min-height: 27px;
            }
            .employee-complete-field span {
                background: #f8fafc;
                border-right: 1px solid #dbe3ef;
                color: #475569;
                font-weight: 600;
                padding: 4px 6px;
            }
            .employee-complete-field strong {
                font-weight: 500;
                overflow-wrap: anywhere;
                padding: 4px 6px;
            }
            .employee-complete-table th,
            .employee-complete-table td {
                border: 1px solid #dbe3ef !important;
                font-size: 9.5px;
                padding: 4px 5px !important;
                vertical-align: top;
            }
            .employee-complete-table th {
                background: #f1f5f9;
                color: #334155;
                font-weight: 700;
            }
            .employee-complete-table tbody tr:nth-child(even) td {
                background: #fbfdff;
            }
            .employee-complete-signatures {
                display: grid;
                gap: 6px;
                grid-template-columns: repeat(4, minmax(0, 1fr));
            }
            .employee-complete-signature {
                background: #fbfdff;
                border: 1px solid #dbe3ef;
                border-radius: 5px;
                min-height: 104px;
                padding: 8px;
            }
            .employee-complete-signature strong {
                color: var(--employee-complete-accent);
            }
            .employee-warning-paper {
                --employee-complete-accent: #7f1d1d;
                --employee-complete-accent-soft: #fff7f7;
                --employee-complete-accent-rail: rgba(127, 29, 29, .12);
                max-width: 178mm;
                min-height: 252mm;
                padding: 9mm 9mm 8mm;
            }
            .employee-warning-workspace .employee-request-workspace-header { padding-bottom: 16px; }
            .employee-warning-workspace .employee-request-steps { margin-bottom: 0; }
            .employee-warning-workspace .employee-request-steps li.is-current {
                background: #fff7f7;
                border-color: #fecaca;
            }
            .employee-warning-workspace .is-current .employee-request-step-number { background: #991b1b; }
            .employee-warning-form-actions {
                border-top: 1px solid #e8edf4;
                margin-top: 18px;
                padding: 14px 24px 18px;
            }
            .employee-warning-form-actions-inner .btn-primary { background: #991b1b; border-color: #991b1b; }
            .employee-warning-form-actions-inner .btn-primary:hover { background: #7f1d1d; border-color: #7f1d1d; }
            .employee-warning-form-actions-inner [role="status"] { margin-left: auto; }
            .employee-warning-preview {
                background: #eef1f5;
                border: 1px solid #dde3eb;
                border-radius: 8px;
                overflow-x: auto;
                padding: 24px;
            }
            .employee-warning-preview:focus-visible { outline: 2px solid #991b1b; outline-offset: 2px; }
            .employee-warning-preview-heading { margin-top: 20px; }
            .employee-warning-preview-heading .btn { margin-left: auto; }
            @media (max-width: 767px) {
                .employee-warning-workspace .employee-request-steps { grid-template-columns: 1fr; }
                .employee-warning-form-actions { padding: 14px 18px 18px; }
                .employee-warning-preview { padding: 12px; }
                .employee-warning-preview-heading { align-items: stretch; }
                .employee-warning-preview-heading .btn { margin-left: 0; }
            }
            .employee-warning-paper {
                border-top: 4px solid #7f1d1d;
            }
            .employee-warning-paper .employee-complete-header {
                display: grid;
                grid-template-columns: 20mm 1fr auto;
                align-items: center;
                gap: 8px;
                margin-bottom: 7px;
                min-height: 24mm;
                padding-bottom: 7px;
                text-align: left;
            }
            .employee-warning-paper .employee-complete-header img {
                background: #fff;
                border: 1px solid #e2e8f0;
                border-radius: 5px;
                height: 19mm;
                object-fit: contain;
                padding: 2mm;
                width: 19mm;
            }
            .employee-warning-paper .employee-complete-header::before { display: none; }
            .employee-warning-paper .employee-warning-title-block { text-align: center; }
            .employee-warning-paper .employee-warning-company {
                color: #334155;
                font-size: 10px;
                font-weight: 700;
                margin-bottom: 2px;
            }
            .employee-warning-paper .employee-warning-title {
                color: #7f1d1d;
                font-size: 15px;
                letter-spacing: .35px;
                line-height: 1.2;
                margin-bottom: 2px;
            }
            .employee-warning-paper .employee-warning-subtitle {
                color: #64748b;
                font-size: 9px;
                font-weight: 600;
            }
            .employee-warning-paper .employee-warning-meta {
                color: #64748b;
                font-size: 8px;
                text-align: right;
                white-space: nowrap;
            }
            .employee-warning-paper .employee-complete-section { margin-bottom: 6px; }
            .employee-warning-paper .employee-complete-section h6 {
                background: #f8fafc;
                border-left-color: #7f1d1d;
                font-size: 9px;
                margin-bottom: 3px;
                padding: 4px 7px;
            }
            .employee-warning-paper .employee-complete-grid {
                border-left: 1px solid #cbd5e1;
                border-top: 1px solid #cbd5e1;
                display: grid;
            }
            .employee-warning-paper .warning-grid-4 { grid-template-columns: repeat(4, minmax(0, 1fr)); }
            .employee-warning-paper .warning-grid-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .employee-warning-paper .warning-sign-grid {
                border: 0;
                gap: 6px;
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }
            .employee-warning-paper .warning-signature-block {
                border: 1px solid #cbd5e1;
                display: grid;
                grid-template-columns: 1fr;
                min-width: 0;
            }
            .employee-warning-paper .warning-signature-block .employee-complete-field {
                border: 0;
                border-bottom: 1px solid #cbd5e1;
            }
            .employee-warning-paper .warning-signature-block .employee-complete-field:last-child { border-bottom: 0; }
            .employee-warning-paper .warning-signature-block .employee-warning-input { min-height: 24px; }
            .employee-warning-paper .full-span { grid-column: 1 / -1; }
            .employee-warning-paper .employee-complete-field {
                display: flex;
                flex-direction: column;
                min-height: 38px;
                border-bottom: 1px solid #cbd5e1;
                border-right: 1px solid #cbd5e1;
            }
            .employee-warning-paper .employee-complete-field > span {
                background: #f8fafc;
                border: 0;
                color: #475569;
                font-size: 7.5px;
                line-height: 1.2;
                min-height: 17px;
                padding: 3px 5px 1px;
            }
            .employee-warning-paper .employee-warning-input {
                background: #fff;
                border: 0;
                border-top: 1px solid #eef2f7;
                border-radius: 0;
                color: #0f172a;
                font: inherit;
                font-size: 9px;
                min-height: 20px;
                outline: 0;
                padding: 2px 5px;
                width: 100%;
            }
            .employee-warning-paper .employee-warning-input[readonly] {
                background: #fbfcfe;
                font-weight: 600;
            }
            .employee-warning-paper select.employee-warning-input { cursor: pointer; }
            .employee-warning-paper textarea.employee-warning-input {
                min-height: 31px;
                resize: vertical;
            }
            .employee-warning-paper .employee-warning-severity {
                align-items: center;
                border: 1px solid #cbd5e1;
                display: grid;
                grid-template-columns: repeat(4, minmax(0, 1fr));
                padding: 4px 7px;
            }
            .employee-warning-paper .employee-warning-severity > span {
                color: #475569;
                font-size: 8px;
                font-weight: 700;
                grid-column: 1 / -1;
                padding-bottom: 3px;
            }
            .employee-warning-paper .employee-warning-severity label {
                align-items: center;
                color: #334155;
                display: flex;
                font-size: 8px;
                gap: 4px;
                min-height: 19px;
            }
            .employee-warning-paper .employee-warning-ack-text {
                color: #475569;
                font-size: 7.5px;
                line-height: 1.35;
                margin: 5px 0;
            }
            .employee-warning-paper .employee-complete-footer {
                border-top: 1px solid #cbd5e1;
                color: #64748b;
                font-size: 7.5px;
                margin-top: 6px;
                padding-top: 4px;
                text-align: center;
            }
            @media (max-width: 575.98px) {
                .employee-warning-paper .warning-grid-4 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
                .employee-warning-paper .warning-grid-2 { grid-template-columns: 1fr; }
                .employee-warning-paper .employee-warning-severity { grid-template-columns: repeat(2, minmax(0, 1fr)); }
                .employee-warning-paper .warning-sign-grid { grid-template-columns: 1fr; }
            }
            .employee-warning-title {
                color: #991b1b;
                font-size: 18px;
                font-weight: 800;
                letter-spacing: .7px;
                margin-bottom: 4px;
                text-transform: uppercase;
            }
            .employee-warning-paper .employee-complete-header {
                border-bottom-color: #991b1b;
            }
            .employee-warning-section h6 {
                background: linear-gradient(90deg, #fee2e2, #f8fafc);
                border-left-color: #991b1b;
            }
            .employee-warning-checks {
                display: grid;
                gap: 8px 14px;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                margin-top: 8px;
            }
            .employee-warning-check {
                align-items: center;
                display: flex;
                gap: 8px;
                min-height: 24px;
            }
            .employee-warning-box {
                border: 1.5px solid #334155;
                display: inline-block;
                height: 13px;
                width: 13px;
            }
            .employee-warning-lines {
                border: 1px solid #dbe3ef;
                min-height: 72px;
                padding: 8px;
            }
            .employee-warning-lines.tall {
                min-height: 96px;
            }
            .employee-warning-footer {
                border-top: 2px solid #991b1b;
                color: #64748b;
                font-size: 10px;
                font-weight: 700;
                margin-top: 12px;
                padding-top: 8px;
                text-align: center;
                text-transform: uppercase;
            }
            .employee-warning-signatures {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }
            .employee-contract-paper {
                --employee-complete-accent: #1d4ed8;
                --employee-complete-accent-soft: #eff6ff;
                --employee-complete-accent-rail: rgba(29, 78, 216, .13);
                max-width: 190mm;
                min-height: 277mm;
                padding: 11mm 12mm;
            }
            .employee-contract-title {
                color: #1d4ed8;
                font-size: 20px;
                font-weight: 800;
                margin-bottom: 3px;
            }
            .employee-contract-paper .employee-complete-header {
                border-bottom-color: #1d4ed8;
            }
            .employee-contract-meta {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
            .employee-contract-party-title {
                color: #1e3a8a;
                font-size: 11px;
                font-weight: 800;
                margin: 7px 0 5px;
            }
            .employee-contract-article {
                border: 1px solid #dbe3ef;
                border-radius: 5px;
                margin-bottom: 7px;
                padding: 7px 9px;
            }
            .employee-contract-article h6 {
                background: transparent;
                border-left: 0;
                color: #1e3a8a;
                display: block;
                font-size: 11px;
                margin: 0 0 4px;
                padding: 0;
            }
            .employee-contract-article p,
            .employee-contract-article li {
                margin-bottom: 3px;
            }
            .employee-contract-article ul {
                margin-bottom: 0;
                padding-left: 18px;
            }
            .employee-contract-rule-box {
                border: 1px solid #111827;
                margin: 6px 0;
                padding: 7px 10px;
            }
            .employee-contract-diamond-list {
                list-style: none;
                margin: 0;
                padding: 0;
            }
            .employee-contract-diamond-list li {
                color: #111827;
                font-size: 10.5px;
                line-height: 1.55;
                margin-bottom: 4px;
                padding-left: 18px;
                position: relative;
            }
            .employee-contract-diamond-list li::before {
                color: #111827;
                content: "❖";
                font-size: 10px;
                font-weight: 700;
                left: 0;
                position: absolute;
                top: 0;
            }
            .employee-contract-red {
                color: #dc2626;
                font-weight: 800;
            }
            .employee-contract-signatures {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
            .employee-contract-attachments {
                border-top: 1px solid #dbe3ef;
                margin-top: 8px;
                padding-top: 7px;
            }
            .employee-overview-paper {
                --employee-complete-accent: #0f766e;
                --employee-complete-accent-soft: #ecfdf5;
                --employee-complete-accent-rail: rgba(15, 118, 110, .13);
                max-width: 190mm;
                min-height: 277mm;
                padding: 10mm 10mm 8mm;
            }
            .employee-overview-title {
                color: #0f766e;
                font-size: 18px;
                font-weight: 800;
                letter-spacing: .7px;
                text-transform: uppercase;
            }
            .employee-overview-subtitle {
                color: #334155;
                font-size: 12px;
                font-weight: 700;
                margin-top: 3px;
            }
            .employee-overview-summary {
                display: grid;
                gap: 6px;
                grid-template-columns: repeat(5, minmax(0, 1fr));
                margin-bottom: 10px;
            }
            .employee-overview-summary div {
                border: 1px solid #dbe3ef;
                border-radius: 5px;
                min-height: 44px;
                padding: 6px;
                text-align: center;
            }
            .employee-overview-summary small {
                color: #64748b;
                display: block;
                font-size: 8.5px;
                font-weight: 700;
                line-height: 1.2;
                margin-bottom: 3px;
            }
            .employee-overview-summary strong {
                color: #0f172a;
                font-size: 13px;
                font-weight: 800;
            }
            .employee-overview-table th,
            .employee-overview-table td {
                border: 1px solid #dbe3ef !important;
                font-size: 8.8px;
                padding: 3px 4px !important;
                vertical-align: top;
            }
            .employee-overview-table th {
                background: #f1f5f9;
                color: #334155;
                font-weight: 800;
            }
            .employee-overview-signatures {
                display: grid;
                gap: 8px;
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }
            .employee-overview-footer {
                border-top: 2px solid #0f766e;
                color: #64748b;
                font-size: 9px;
                font-weight: 800;
                margin-top: 10px;
                padding-top: 7px;
                text-align: center;
                text-transform: uppercase;
            }
            .employee-overview-notes {
                border-top: 1px dashed #cbd5e1;
                margin-top: 10px;
                padding-top: 6px;
            }
            .employee-overview-notes-header {
                align-items: center;
                display: flex;
                gap: 8px;
                justify-content: space-between;
                margin-bottom: 4px;
            }
            .employee-overview-notes-header span {
                color: #0f766e;
                font-size: 9px;
                text-transform: uppercase;
            }
            /* Use the same printable area in the preview and on an A4 sheet. */
            .employee-complete-paper.employee-salary-certificate-paper {
                --certificate-ink: #17324d;
                --certificate-accent: #0f766e;
                --certificate-page-margin: 12.7mm;
                background: #ffffff;
                border: 0;
                border-radius: 0;
                max-width: 210mm;
                /* Reserve 1mm for printer rounding to avoid a blank second page. */
                height: 296mm;
                min-height: 296mm;
                padding: var(--certificate-page-margin);
                position: relative !important;
                width: 210mm;
                overflow: hidden;
                overflow-wrap: anywhere;
            }
            .employee-salary-certificate-content {
                display: flow-root;
                position: absolute;
                top: var(--certificate-page-margin);
                left: var(--certificate-page-margin);
                right: var(--certificate-page-margin);
                transform: scale(var(--certificate-scale, 1));
                transform-origin: top center;
            }
            #salary-certificate,
            #employment-certificate {
                overflow-x: auto;
            }
            .employee-complete-paper.employee-employment-certificate-paper {
                --emp-cert-page-margin: 10mm;
                background: #ffffff;
                border: 0;
                border-radius: 0;
                max-width: 210mm;
                height: 296mm;
                min-height: 296mm;
                padding: var(--emp-cert-page-margin);
                position: relative !important;
                width: 210mm;
                margin: 0 auto;
                overflow: hidden;
                overflow-wrap: anywhere;
                box-sizing: border-box;
            }
            .employee-employment-certificate-content {
                display: flow-root;
                position: absolute;
                top: var(--emp-cert-page-margin);
                left: var(--emp-cert-page-margin);
                right: var(--emp-cert-page-margin);
                transform: scale(var(--emp-cert-scale, 1));
                transform-origin: top center;
            }
            .employee-salary-certificate-paper .employee-salary-certificate-signature {
                margin-top: 8mm;
            }
            .employee-salary-certificate-toolbar {
                align-items: center;
                display: flex;
                flex-wrap: wrap;
                gap: 8px;
            }
            .employee-salary-certificate-letterhead {
                align-items: flex-start;
                border-bottom: 1px solid #cbd5e1;
                display: flex;
                justify-content: space-between;
                padding-bottom: 14px;
            }
            .employee-salary-certificate-company {
                align-items: center;
                display: flex;
                gap: 12px;
                min-width: 0;
            }
            .employee-salary-certificate-logo {
                height: 52px;
                object-fit: contain;
                width: 52px;
            }
            .employee-salary-certificate-company-name {
                color: var(--certificate-ink);
                font-size: 17px;
                font-weight: 800;
                line-height: 1.25;
            }
            .employee-salary-certificate-company-subtitle,
            .employee-salary-certificate-document-meta span,
            .employee-salary-certificate-heading span,
            .employee-salary-certificate-recipient span,
            .employee-salary-certificate-employee-grid span,
            .employee-salary-certificate-facts span,
            .employee-salary-certificate-signature span {
                color: #64748b;
                font-size: 8.5px;
                font-weight: 700;
                text-transform: uppercase;
            }
            .employee-salary-certificate-document-meta {
                display: grid;
                font-size: 9px;
                gap: 2px 10px;
                grid-template-columns: auto auto;
                text-align: right;
            }
            .employee-salary-certificate-document-meta strong {
                color: #334155;
                font-size: 9px;
            }
            .employee-salary-certificate-heading {
                margin: 22px 0 18px;
                text-align: center;
            }
            .employee-salary-certificate-heading span {
                color: var(--certificate-accent);
            }
            .employee-salary-certificate-heading h2 {
                color: var(--certificate-ink);
                font-size: 25px;
                font-weight: 800;
                margin: 3px 0 0;
                text-transform: uppercase;
            }
            .employee-salary-certificate-recipient {
                background: #f1f5f9;
                border-left: 4px solid var(--certificate-accent);
                display: flex;
                flex-direction: column;
                padding: 8px 12px;
            }
            .employee-salary-certificate-recipient strong {
                color: var(--certificate-ink);
                font-size: 11px;
            }
            .employee-salary-certificate-body {
                color: #1e293b;
                font-size: 11px;
                line-height: 1.65;
                margin: 14px 0;
            }
            .employee-salary-certificate-body p {
                margin: 0;
            }
            .employee-salary-certificate-employee-grid,
            .employee-salary-certificate-facts {
                display: grid;
                gap: 0;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                margin-bottom: 14px;
            }
            .employee-salary-certificate-employee-grid > div,
            .employee-salary-certificate-facts > div {
                border: 1px solid #dbe3ef;
                display: flex;
                flex-direction: column;
                gap: 2px;
                margin: -1px 0 0 -1px;
                padding: 7px 9px;
            }
            .employee-salary-certificate-employee-grid strong,
            .employee-salary-certificate-facts strong {
                color: #1e293b;
                font-size: 10px;
            }
            .employee-salary-certificate-table {
                border-color: #dbe3ef;
            }
            .employee-salary-certificate-table th,
            .employee-salary-certificate-table td {
                border: 1px solid #dbe3ef !important;
                font-size: 10px;
                padding: 6px 9px !important;
                vertical-align: middle;
            }
            .employee-salary-certificate-table thead th {
                background: var(--certificate-ink);
                color: #ffffff;
                font-weight: 800;
            }
            .employee-salary-certificate-total th {
                background: #e8f5f2;
                color: #0f5f59;
                font-weight: 800;
            }
            .employee-salary-certificate-benefits {
                background: #f8fafc;
                border: 1px solid #dbe3ef;
                color: #334155;
                font-size: 10px;
                margin-bottom: 14px;
                padding: 8px 10px;
            }
            .employee-salary-certificate-benefits p {
                margin: 3px 0 0;
                white-space: pre-line;
            }
            .employee-salary-certificate-signature {
                display: grid;
                gap: 28px;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                margin-top: 24mm;
            }
            .employee-salary-certificate-signature > div {
                border-top: 1px solid #64748b;
                display: flex;
                flex-direction: column;
                min-height: 45px;
                padding-top: 6px;
            }
            .employee-salary-certificate-signature strong {
                color: #1e293b;
                font-size: 10px;
                min-height: 16px;
            }
            .employee-salary-certificate-signature small {
                color: #64748b;
                font-size: 8.5px;
            }
            .employee-salary-certificate-note {
                border-top: 1px solid #dbe3ef;
                color: #64748b;
                font-size: 8.5px;
                font-weight: 700;
                margin-top: 18px;
                padding-top: 7px;
                text-align: center;
            }
            .employee-leave-letter-paper {
                --certificate-ink: #111827;
                --certificate-accent: #111827;
                background: #ffffff;
                background-image: none;
                border: 1px solid #64748b;
                border-top: 4px solid #111827;
                max-width: 190mm;
                min-height: 277mm;
                padding: 10mm 14mm 10mm;
            }
            .employee-time-leave-letter-paper {
                --certificate-accent: #111827;
            }
            .employee-attendance-daily-report-paper {
                --certificate-accent: #111827;
            }
            .employee-leave-letter-body {
                color: #1e293b;
                font-size: 11px;
                line-height: 1.7;
                margin: 16px 0;
            }
            .employee-leave-letter-body p {
                margin: 0 0 10px;
            }
            .employee-leave-letter-status {
                border-radius: 999px;
                display: inline-flex;
                font-size: 9px;
                font-weight: 800;
                padding: 4px 9px;
                text-transform: uppercase;
            }
            .employee-leave-letter-empty {
                border: 1px dashed #cbd5e1;
                color: #64748b;
                padding: 18px;
                text-align: center;
            }
            .employee-print-form {
                color: #111827;
                font-family: "Battambang", "Noto Sans Khmer", Arial, sans-serif;
                font-size: 10px;
            }
            .employee-print-form-heading {
                margin: 10px 0 12px;
                padding: 0;
            }
            .employee-print-form-heading h2 {
                color: #111827;
                font-family: "Khmer OS Muol Light", "Noto Serif Khmer", serif;
                font-size: 17px;
                letter-spacing: 0;
                margin: 0;
            }
            .employee-print-form-title-rule {
                background: #111827;
                height: 1px;
                margin: 4px auto 0;
                width: 66mm;
            }
            .employee-print-form input,
            .employee-print-form textarea {
                color: #111827;
                font: inherit;
            }
            .employee-print-form-input {
                background: transparent;
                border: 0;
                border-bottom: 1px dotted #475569;
                border-radius: 0;
                min-width: 0;
                outline: 0;
                padding: 1px 3px;
                width: 100%;
            }
            .employee-print-form-routing {
                border-bottom: 1px solid #64748b;
                border-top: 1px solid #64748b;
                margin: 9px 0 12px;
                padding: 7px 9px;
            }
            .employee-print-form-routing > strong {
                display: block;
                font-size: 11px;
                margin-bottom: 4px;
            }
            .employee-print-form-routing > div {
                align-items: end;
                display: grid;
                gap: 8px;
                grid-template-columns: minmax(130px, auto) minmax(180px, 1fr);
                margin: 3px 0;
            }
            .employee-print-form-section {
                border: 1px solid #64748b;
                margin-top: 9px;
                padding: 8px 10px 9px;
            }
            .employee-print-form-section h3 {
                background: #e5e7eb;
                border-bottom: 1px solid #64748b;
                color: #111827;
                font-size: 10.5px;
                font-weight: 800;
                letter-spacing: 0;
                margin: -8px -10px 8px;
                padding: 5px 9px;
            }
            .employee-print-form-grid {
                display: grid;
                gap: 7px 12px;
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
            .employee-print-form-grid-3 {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }
            .employee-print-form-field {
                align-items: baseline;
                border-bottom: 1px dotted #64748b;
                display: grid;
                gap: 7px;
                grid-template-columns: auto minmax(0, 1fr);
                min-height: 27px;
                padding: 4px 2px 2px;
            }
            .employee-print-form-field span {
                color: #475569;
                font-weight: 700;
            }
            .employee-print-form-field strong {
                overflow-wrap: anywhere;
            }
            .employee-print-form-field input {
                background: transparent;
                border: 0;
                min-width: 0;
                outline: 0;
                padding: 0;
                width: 100%;
            }
            .employee-print-form-options {
                align-items: center;
                display: flex;
                flex-wrap: wrap;
                gap: 7px 14px;
                margin: 5px 0 8px;
            }
            .employee-print-form-options > span {
                font-weight: 800;
            }
            .employee-print-form-options label {
                align-items: center;
                display: inline-flex;
                gap: 5px;
                margin: 0;
            }
            .employee-print-form-options input[type="checkbox"],
            .employee-print-form-options input[type="radio"] {
                accent-color: #111827;
                height: 13px;
                margin: 0;
                width: 13px;
            }
            .employee-print-form-textarea {
                background-color: transparent;
                background-image: repeating-linear-gradient(to bottom, transparent 0, transparent 22px, #94a3b8 23px);
                border: 0;
                border-radius: 0;
                line-height: 23px;
                min-height: 69px;
                outline: 0;
                padding: 0 3px;
                resize: vertical;
                width: 100%;
            }
            .employee-print-form-textarea.compact {
                min-height: 46px;
            }
            .employee-print-form-approval {
                background: #f3f4f6;
            }
            .employee-print-form-signatures {
                display: grid;
                gap: 22px;
                grid-template-columns: repeat(3, minmax(0, 1fr));
                margin-top: 23mm;
                text-align: center;
            }
            .employee-print-form-signatures > div {
                border-top: 1px solid #475569;
                display: flex;
                flex-direction: column;
                padding-top: 5px;
            }
            .employee-print-form-signatures span {
                font-weight: 800;
            }
            .employee-print-form-signatures strong {
                min-height: 5px;
            }
            .employee-print-form-signatures small {
                color: #475569;
                font-size: 8.5px;
            }
            .employee-print-form-notes {
                border-top: 1px solid #64748b;
                font-size: 8px;
                line-height: 1.45;
                margin-top: 12px;
                padding-top: 6px;
            }
            .employee-print-form-notes ol {
                margin: 3px 0 0;
                padding-left: 19px;
            }
            .employee-print-form-notes li {
                margin-bottom: 2px;
            }
            .employee-leave-letter-paper:not(.employee-resignation-letter-paper) .employee-salary-certificate-letterhead {
                border-bottom: 1px solid #475569;
                padding-bottom: 8px;
            }
            .employee-leave-letter-paper:not(.employee-resignation-letter-paper) .employee-salary-certificate-company-name {
                color: #111827;
            }
            .employee-leave-letter-paper:not(.employee-resignation-letter-paper) .employee-salary-certificate-document-meta {
                background: #ffffff;
                border-color: #64748b;
            }
            .employee-leave-letter-paper:not(.employee-resignation-letter-paper) .employee-print-form-textarea {
                background-image: repeating-linear-gradient(to bottom, transparent 0, transparent 22px, #64748b 23px);
            }
            .employee-leave-letter-paper:not(.employee-resignation-letter-paper) .employee-print-form-signatures {
                gap: 28px;
                margin-top: 18mm;
            }
            .employee-leave-letter-paper:not(.employee-resignation-letter-paper) .employee-print-form-signatures > div {
                border-top-color: #111827;
            }
            .employee-resignation-letter-paper {
                --certificate-accent: #111827;
                background: #ffffff;
                background-image: none;
                border: 1px solid #64748b;
                border-top: 4px solid #111827;
                max-width: 190mm;
                min-height: 277mm;
                padding: 10mm 14mm 10mm;
            }
            .employee-resignation-national-heading {
                align-items: center;
                color: #111827;
                display: flex;
                flex-direction: column;
                font-family: "Khmer OS Muol Light", "Noto Serif Khmer", serif;
                line-height: 1.6;
                margin-bottom: 7mm;
                text-align: center;
            }
            .employee-resignation-national-heading strong {
                font-size: 14px;
                font-weight: 700;
            }
            .employee-resignation-national-heading span {
                font-size: 11px;
            }
            .employee-resignation-letter-paper .employee-salary-certificate-letterhead {
                border-bottom: 1px solid #475569;
                padding-bottom: 8px;
            }
            .employee-resignation-letter-paper .employee-salary-certificate-company-name {
                color: #111827;
            }
            .employee-resignation-letter-paper .employee-salary-certificate-document-meta {
                border-color: #64748b;
                background: #ffffff;
            }
            .employee-resignation-letter-paper .employee-print-form-heading {
                border: 0;
                margin: 10px 0 13px;
                padding: 0;
            }
            .employee-resignation-letter-paper .employee-print-form-heading h2 {
                color: #111827;
                font-family: "Khmer OS Muol Light", "Noto Serif Khmer", serif;
                font-size: 17px;
                margin: 0;
            }
            .employee-resignation-title-rule {
                background: #111827;
                height: 1px;
                margin: 4px auto 0;
                width: 66mm;
            }
            .employee-resignation-information {
                border-color: #64748b;
            }
            .employee-resignation-information h3 {
                background: #e5e7eb;
                border-bottom: 1px solid #64748b;
                color: #111827;
            }
            .employee-resignation-addressee {
                align-items: center;
                display: flex;
                flex-direction: column;
                font-size: 11px;
                gap: 2px;
                margin: 13px 0 11px;
                text-align: center;
            }
            .employee-resignation-addressee strong {
                font-family: "Khmer OS Muol Light", "Noto Serif Khmer", serif;
                font-size: 11px;
            }
            .employee-resignation-reference {
                border-bottom: 1px solid #475569;
                border-top: 1px solid #475569;
                display: grid;
                gap: 6px;
                margin: 10px 0 12px;
                padding: 8px 7px;
            }
            .employee-resignation-reference > div {
                display: grid;
                gap: 8px;
                grid-template-columns: 72px minmax(0, 1fr);
            }
            .employee-resignation-body {
                color: #111827;
                font-size: 10.5px;
                line-height: 1.85;
            }
            .employee-resignation-body p {
                margin: 8px 0;
                text-align: justify;
            }
            .employee-resignation-body label {
                display: block;
                font-weight: 800;
                margin-top: 7px;
            }
            .employee-resignation-letter-paper .employee-print-form-textarea {
                background-image: repeating-linear-gradient(to bottom, transparent 0, transparent 22px, #64748b 23px);
            }
            .employee-resignation-last-day,
            .employee-resignation-date {
                align-items: end;
                display: flex;
                gap: 8px;
                justify-content: flex-end;
                margin-top: 9px;
            }
            .employee-resignation-last-day span,
            .employee-resignation-date span {
                font-weight: 800;
            }
            .employee-resignation-last-day input,
            .employee-resignation-date input {
                background: transparent;
                border: 0;
                border-bottom: 1px dotted #475569;
                border-radius: 0;
                min-width: 130px;
                outline: 0;
                padding: 1px 3px;
            }
            .employee-resignation-signatures {
                gap: 28px;
                margin-top: 27mm;
            }
            .employee-resignation-signatures > div {
                border-top-color: #111827;
            }
            @media screen and (max-width: 767.98px) {
                .employee-salary-certificate-letterhead {
                    gap: 12px;
                }
                .employee-salary-certificate-document-meta {
                    grid-template-columns: 1fr;
                }
                .employee-salary-certificate-employee-grid,
                .employee-salary-certificate-facts {
                    grid-template-columns: 1fr;
                }
                .employee-salary-certificate-paper .employee-salary-certificate-letterhead {
                    gap: 0;
                }
                .employee-salary-certificate-paper .employee-salary-certificate-document-meta {
                    grid-template-columns: auto auto;
                }
                .employee-salary-certificate-paper .employee-salary-certificate-employee-grid,
                .employee-salary-certificate-paper .employee-salary-certificate-facts {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                }
                .employee-print-form-grid,
                .employee-print-form-grid-3,
                .employee-print-form-signatures {
                    grid-template-columns: 1fr;
                }
                .employee-resignation-reference > div {
                    grid-template-columns: 1fr;
                }
            }
            .employee-overview-note-item {
                border: 1px solid #e2e8f0;
                border-radius: 4px;
                margin-bottom: 5px;
                padding: 5px 8px;
            }
            .employee-overview-note-text {
                color: #0f172a;
                font-size: 9.5px;
                line-height: 1.45;
                white-space: pre-wrap;
            }
            .employee-overview-note-meta {
                align-items: center;
                display: flex;
                justify-content: space-between;
                margin-top: 3px;
            }
            .employee-overview-note-meta small {
                color: #94a3b8;
                font-size: 8px;
            }
            .employee-overview-note-suggestions {
                display: flex;
                flex-wrap: wrap;
                gap: 4px;
            }
            .employee-overview-note-suggestions .btn {
                white-space: normal;
            }
            @media print {
                .employee-overview-notes-header .btn,
                .employee-overview-note-meta .btn,
                .employee-overview-note-meta form {
                    display: none !important;
                }
            }
            @media (max-width: 575.98px) {
                .employee-360-hero {
                    grid-template-columns: 1fr;
                    text-align: center;
                }
                .employee-360-title {
                    justify-content: center;
                }
                .employee-complete-list,
                .employee-complete-signatures,
                .employee-warning-signatures,
                .employee-contract-signatures,
                .employee-contract-meta {
                    grid-template-columns: 1fr;
                }
                .employee-complete-field {
                    grid-template-columns: 1fr;
                }
                .employee-complete-field span {
                    border-bottom: 1px solid #d7dee8;
                    border-right: 0;
                }
                .employee-complete-meta {
                    grid-template-columns: 1fr;
                }
            }
            @media print {
                @page {
                    size: A4 portrait;
                    margin: 0;
                }
                html,
                body {
                    background: #fff !important;
                    height: auto !important;
                    margin: 0 !important;
                    padding: 0 !important;
                    width: 100% !important;
                }
                body {
                    -webkit-print-color-adjust: exact;
                    print-color-adjust: exact;
                }
                body * {
                    visibility: hidden !important;
                }
                #complete-form,
                #complete-form *,
                #staff-warning-form,
                #staff-warning-form *,
                #contract-form,
                #contract-form *,
                #employeeOverviewPrintRoot,
                #employeeOverviewPrintRoot *,
                #employeeCompletePrintRoot,
                #employeeCompletePrintRoot *,
                #employeeWarningPrintRoot,
                #employeeWarningPrintRoot *,
                #employeeContractPrintRoot,
                #employeeContractPrintRoot *,
                #employeeSalaryCertificatePrintRoot,
                #employeeSalaryCertificatePrintRoot *,
                #employeeEmploymentCertificatePrintRoot,
                #employeeEmploymentCertificatePrintRoot *,
                #employeeLeaveLetterPrintRoot,
                #employeeLeaveLetterPrintRoot *,
                #employeeTimeLeaveLetterPrintRoot,
                #employeeTimeLeaveLetterPrintRoot *,
                #employeeAttendanceDailyReportPrintRoot,
                #employeeAttendanceDailyReportPrintRoot *,
                #employeeResignationLetterPrintRoot,
                #employeeResignationLetterPrintRoot * {
                    visibility: visible !important;
                }
                body.printing-overview-form .main-wrapper,
                body.printing-complete-form .main-wrapper,
                body.printing-warning-form .main-wrapper,
                body.printing-contract-form .main-wrapper,
                body.printing-salary-certificate .main-wrapper,
                body.printing-employment-certificate .main-wrapper,
                body.printing-leave-letter .main-wrapper,
                body.printing-time-leave-letter .main-wrapper,
                body.printing-attendance-daily-report .main-wrapper,
                body.printing-resignation-letter .main-wrapper {
                    display: none !important;
                }
                body.printing-overview-form #employeeOverviewPrintRoot,
                body.printing-complete-form #employeeCompletePrintRoot,
                body.printing-warning-form #employeeWarningPrintRoot,
                body.printing-contract-form #employeeContractPrintRoot,
                body.printing-salary-certificate #employeeSalaryCertificatePrintRoot,
                body.printing-employment-certificate #employeeEmploymentCertificatePrintRoot,
                body.printing-leave-letter #employeeLeaveLetterPrintRoot,
                body.printing-time-leave-letter #employeeTimeLeaveLetterPrintRoot,
                body.printing-attendance-daily-report #employeeAttendanceDailyReportPrintRoot,
                body.printing-resignation-letter #employeeResignationLetterPrintRoot {
                    background: #ffffff !important;
                    display: block !important;
                    margin: 0 !important;
                    padding: 0 !important;
                    position: static !important;
                    visibility: visible !important;
                    width: 100% !important;
                }
                .employee-360-hero,
                #preloader,
                .sidebar,
                .navbar,
                .footer,
                .page-content > :not(.employee-360),
                .employee-360 > .breadcrumb,
                .employee-360 > .alert,
                .employee-360 .card > .card-header,
                .employee-360 .tab-content > .tab-pane:not(#complete-form) {
                    display: none !important;
                }
                .employee-360,
                .main-wrapper,
                .page-wrapper,
                .page-content,
                .employee-360 .card,
                .employee-360 .card-body,
                .employee-360 .tab-content {
                    background: transparent !important;
                    border: 0 !important;
                    box-shadow: none !important;
                    display: block !important;
                    margin: 0 !important;
                    padding: 0 !important;
                    width: 100% !important;
                }
                #complete-form {
                    background: transparent;
                    box-sizing: border-box;
                    display: block !important;
                    opacity: 1 !important;
                    margin: 0 !important;
                    min-height: auto !important;
                    padding: 0 !important;
                    position: static !important;
                    transform: none !important;
                    visibility: visible !important;
                    width: 100% !important;
                }
                #staff-warning-form {
                    background: transparent;
                    box-sizing: border-box;
                    display: block !important;
                    opacity: 1 !important;
                    margin: 0 !important;
                    min-height: auto !important;
                    padding: 0 !important;
                    position: static !important;
                    transform: none !important;
                    visibility: visible !important;
                    width: 100% !important;
                }
                #contract-form {
                    background: transparent;
                    box-sizing: border-box;
                    display: block !important;
                    opacity: 1 !important;
                    margin: 0 !important;
                    min-height: auto !important;
                    padding: 0 !important;
                    position: static !important;
                    transform: none !important;
                    visibility: visible !important;
                    width: 100% !important;
                }
                .employee-complete-toolbar,
                .employee-360-tabs {
                    display: none !important;
                }
                .employee-complete-paper {
                    background: #fff;
                    background-image:
                        linear-gradient(180deg, var(--employee-complete-accent-soft), transparent 170px),
                        linear-gradient(90deg, var(--employee-complete-accent-rail) 0, var(--employee-complete-accent-rail) 5px, transparent 5px);
                    border: 0;
                    border-radius: 0;
                    box-shadow: none;
                    font-size: 10px;
                    line-height: 1.35;
                    margin: 0 !important;
                    max-width: none;
                    min-height: auto;
                    padding: 0 6mm 5mm;
                    position: static !important;
                    width: 100%;
                }
                .employee-complete-logo {
                    height: 22mm;
                    width: 22mm;
                }
                .employee-complete-header::before {
                    height: 26mm;
                    width: 39mm;
                }
                .employee-complete-header {
                    margin-top: 0 !important;
                    padding-top: 0 !important;
                }
                .employee-complete-section {
                    page-break-inside: avoid;
                }
                .employee-complete-table th,
                .employee-complete-table td {
                    font-size: 9.5px;
                }
                .employee-warning-paper {
                    box-sizing: border-box;
                    max-width: none;
                    min-height: 297mm;
                    padding: 8mm 8mm 7mm;
                    width: 210mm;
                }
                .employee-warning-print-value {
                    color: #0f172a;
                    display: block;
                    font-size: 9px;
                    min-height: 20px;
                    overflow-wrap: anywhere;
                    padding: 2px 5px;
                    white-space: pre-wrap;
                }
                #employeeWarningPrintRoot .employee-warning-status-item input {
                    accent-color: #7f1d1d;
                }
                .employee-contract-paper {
                    min-height: 277mm;
                    padding: 8mm 8mm 6mm;
                }
                .employee-leave-letter-paper {
                    min-height: 277mm;
                    padding: 10mm 10mm 8mm;
                }
                @page salary-certificate {
                    size: A4 portrait;
                    /* The paper supplies the narrow margin in preview and print. */
                    margin: 0;
                }
                #employeeSalaryCertificatePrintRoot {
                    page: salary-certificate;
                }
                @page employment-certificate {
                    size: A4 portrait;
                    margin: 0;
                }
                #employeeEmploymentCertificatePrintRoot {
                    page: employment-certificate;
                }
                .employee-employment-certificate-paper,
                .employee-employment-certificate-paper * {
                    break-inside: avoid;
                }
                .employee-salary-certificate-paper .employee-salary-certificate-letterhead,
                .employee-salary-certificate-paper .employee-salary-certificate-employee-grid,
                .employee-salary-certificate-paper .employee-salary-certificate-table tr,
                .employee-salary-certificate-paper .employee-salary-certificate-facts,
                .employee-salary-certificate-paper .employee-salary-certificate-benefits,
                .employee-salary-certificate-paper .employee-salary-certificate-signature {
                    break-inside: avoid;
                }
                .employee-overview-paper {
                    min-height: 277mm;
                    padding: 8mm 8mm 6mm;
                }
            }

            .employee-360-hero-v2 {
                grid-template-columns: auto minmax(0, 1fr) auto;
                gap: 18px;
                align-items: start;
            }
            .employee-360-hero-main {
                min-width: 0;
            }
            .employee-360-hero-ids {
                overflow-wrap: anywhere;
            }
            .employee-360-hero-meta {
                display: flex;
                flex-wrap: wrap;
                gap: 6px 14px;
                margin-top: 8px;
                font-size: 12.5px;
                color: #6c757d;
            }
            .employee-360-hero-meta span {
                display: inline-flex;
                align-items: center;
                gap: 5px;
            }
            .employee-360-hero-actions {
                display: flex;
                flex-direction: column;
                align-items: flex-end;
                gap: 8px;
            }
            .employee-360-hero-nav {
                display: flex;
                gap: 4px;
            }
            .employee-360-hero-buttons .dropdown-item {
                font-size: 12.5px;
            }
            .employee-360-hero-buttons .link-icon,
            .employee-360-hero-nav .link-icon {
                width: 14px;
                height: 14px;
            }

            .emp-kpi-row {
                display: grid;
                grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
                gap: 14px;
                margin-bottom: 16px;
            }
            .emp-kpi-card {
                display: flex;
                align-items: center;
                gap: 12px;
                background: #fff;
                border: 1px solid #e3e8ef;
                border-radius: 8px;
                padding: 14px 16px;
            }
            .emp-kpi-icon {
                display: flex;
                align-items: center;
                justify-content: center;
                width: 42px;
                height: 42px;
                border-radius: 10px;
                flex-shrink: 0;
            }
            .emp-kpi-icon .link-icon {
                width: 20px;
                height: 20px;
            }
            .emp-kpi-teal { background: #e6f7f2; color: #1a8a6f; }
            .emp-kpi-blue { background: #e8f1fd; color: #2b6cb0; }
            .emp-kpi-amber { background: #fdf3e3; color: #d6973b; }
            .emp-kpi-green { background: #e9f7e9; color: #2e9e44; }
            .emp-kpi-purple { background: #efeafb; color: #6d4fc4; }
            .emp-kpi-body {
                min-width: 0;
            }
            .emp-kpi-label {
                font-size: 11.5px;
                text-transform: uppercase;
                letter-spacing: 0.4px;
                color: #8a94a6;
            }
            .emp-kpi-value {
                font-size: 20px;
                font-weight: 700;
                color: #2f3542;
                line-height: 1.3;
            }
            .emp-kpi-value small {
                font-size: 12px;
                font-weight: 500;
                color: #8a94a6;
            }
            .emp-kpi-sub {
                display: flex;
                flex-wrap: wrap;
                gap: 4px 10px;
                font-size: 12px;
                color: #6c757d;
            }
            .emp-kpi-sub span {
                white-space: nowrap;
            }

            .emp-overview-grid2 {
                display: grid;
                grid-template-columns: repeat(auto-fit, minmax(340px, 1fr));
                gap: 16px;
                margin-bottom: 16px;
            }
            .emp-overview-grid2-bottom {
                margin-bottom: 0;
            }
            .emp-overview-card {
                background: #fff;
                border: 1px solid #e3e8ef;
                border-radius: 8px;
                overflow: hidden;
            }
            .emp-card-head {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 8px;
                padding: 12px 16px;
                border-bottom: 1px solid #eef1f5;
                background: #fafbfc;
            }
            .emp-card-head h6 {
                margin: 0;
                font-size: 14px;
                font-weight: 600;
                color: #2f3542;
                display: inline-flex;
                align-items: center;
                gap: 7px;
            }
            .emp-card-head .link-icon {
                width: 16px;
                height: 16px;
                color: #7356bf;
            }
            .emp-card-body {
                padding: 14px 16px;
            }
            .btn-xs {
                padding: 2px 8px;
                font-size: 11.5px;
            }

            .emp-info-grid {
                display: grid;
                grid-template-columns: 1fr 1fr;
                gap: 10px 16px;
            }
            .emp-info-grid > div {
                min-width: 0;
            }
            .emp-info-grid label {
                display: block;
                font-size: 11px;
                text-transform: uppercase;
                letter-spacing: 0.3px;
                color: #8a94a6;
                margin-bottom: 2px;
            }
            .emp-info-grid span {
                display: block;
                font-size: 13px;
                font-weight: 500;
                color: #2f3542;
                overflow: hidden;
                text-overflow: ellipsis;
                white-space: nowrap;
            }

            .emp-chart-block {
                position: relative;
                height: 175px;
                margin-bottom: 12px;
            }
            .emp-stat-row {
                display: grid;
                grid-template-columns: repeat(auto-fit, minmax(110px, 1fr));
                gap: 10px;
                margin-bottom: 14px;
            }
            .emp-stat {
                background: #f7f8fa;
                border: 1px solid #edf0f4;
                border-radius: 6px;
                text-align: center;
                padding: 10px 6px;
            }
            .emp-stat-value {
                display: block;
                font-size: 17px;
                font-weight: 700;
                color: #2f3542;
            }
            .emp-stat-label {
                display: block;
                font-size: 11px;
                color: #8a94a6;
            }

            .emp-progress {
                height: 8px;
                border-radius: 4px;
                background: #eef1f5;
            }
            .emp-leave-summary {
                display: flex;
                align-items: center;
                gap: 16px;
                margin-bottom: 14px;
            }
            .emp-leave-balance {
                text-align: center;
                flex-shrink: 0;
            }
            .emp-leave-balance-value {
                font-size: 26px;
                font-weight: 700;
                color: #2b6cb0;
                line-height: 1.1;
            }
            .emp-leave-balance-label {
                font-size: 11px;
                color: #8a94a6;
            }
            .emp-leave-bar {
                flex: 1;
            }
            .emp-leave-bar-labels {
                display: flex;
                justify-content: space-between;
                font-size: 11.5px;
                color: #8a94a6;
                margin-top: 5px;
            }

            .emp-score-row {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 12px;
                margin-bottom: 12px;
            }
            .emp-score-main {
                display: flex;
                align-items: center;
                gap: 10px;
            }
            .emp-score-value {
                font-size: 26px;
                font-weight: 700;
                color: #2f3542;
            }
            .emp-score-grade {
                font-size: 12px;
                padding: 4px 10px;
            }
            .emp-score-meta {
                font-size: 12px;
                text-align: right;
                color: #6c757d;
            }
            .emp-score-meta div {
                margin-bottom: 2px;
            }
            .emp-score-meta label {
                color: #8a94a6;
                margin-right: 4px;
            }

            .emp-goal-list,
            .emp-list {
                display: flex;
                flex-direction: column;
                gap: 10px;
                max-height: 190px;
                overflow-y: auto;
            }
            .emp-goal-item {
                border-bottom: 1px solid #eef1f5;
                padding-bottom: 8px;
            }
            .emp-goal-top {
                display: flex;
                justify-content: space-between;
                gap: 8px;
                font-size: 13px;
                margin-bottom: 5px;
            }
            .emp-goal-title {
                font-weight: 500;
                color: #2f3542;
            }
            .emp-goal-pct {
                font-weight: 600;
                color: #7356bf;
            }
            .emp-goal-meta {
                display: flex;
                justify-content: space-between;
                gap: 8px;
                font-size: 11.5px;
                color: #8a94a6;
                margin-top: 4px;
            }
            .emp-list-item {
                border: 1px solid #edf0f4;
                border-radius: 6px;
                padding: 8px 10px;
                background: #fafbfc;
            }
            .emp-list-title {
                font-size: 13px;
                font-weight: 500;
                color: #2f3542;
            }
            .emp-list-meta {
                display: flex;
                flex-wrap: wrap;
                gap: 5px 10px;
                font-size: 11.5px;
                color: #8a94a6;
                margin-top: 3px;
            }
            .emp-list-meta .link-icon {
                width: 12px;
                height: 12px;
            }

            .emp-doc-alert {
                margin-top: 12px;
                display: flex;
                flex-direction: column;
                gap: 5px;
            }
            .emp-doc-alert-item {
                display: flex;
                align-items: center;
                gap: 6px;
                font-size: 12.5px;
            }
            .emp-doc-alert-item .link-icon {
                width: 14px;
                height: 14px;
                flex-shrink: 0;
            }
            .emp-doc-alert-item em {
                margin-left: auto;
                font-style: normal;
                font-size: 11.5px;
            }

            .emp-empty {
                display: flex;
                align-items: center;
                justify-content: center;
                gap: 7px;
                padding: 18px 10px;
                color: #8a94a6;
                font-size: 13px;
                text-align: center;
                border: 1px dashed #dde3ea;
                border-radius: 6px;
            }
            .emp-empty .link-icon {
                width: 18px;
                height: 18px;
            }

            .emp-timeline {
                list-style: none;
                margin: 0;
                padding: 0;
            }
            .emp-timeline li {
                position: relative;
                padding-left: 22px;
                padding-bottom: 14px;
            }
            .emp-timeline li:last-child {
                padding-bottom: 0;
            }
            .emp-timeline li::before {
                content: "";
                position: absolute;
                left: 6px;
                top: 8px;
                bottom: 0;
                width: 1px;
                background: #e3e8ef;
            }
            .emp-timeline li:last-child::before {
                display: none;
            }
            .emp-timeline-dot {
                position: absolute;
                left: 2px;
                top: 5px;
                width: 9px;
                height: 9px;
                border-radius: 50%;
                background: #7356bf;
                border: 2px solid #fff;
                box-shadow: 0 0 0 1px #7356bf;
            }
            .emp-timeline-title {
                font-size: 13px;
                font-weight: 500;
                color: #2f3542;
            }
            .emp-timeline-meta {
                display: flex;
                flex-wrap: wrap;
                gap: 4px 12px;
                font-size: 11.5px;
                color: #8a94a6;
                margin-top: 2px;
            }
            .emp-timeline-meta .link-icon {
                width: 12px;
                height: 12px;
            }

            .emp-360-summary {
                display: grid;
                grid-template-columns: 1fr 1fr;
                gap: 12px;
            }
            .emp-360-summary-item {
                display: flex;
                align-items: center;
                gap: 10px;
                border: 1px solid #edf0f4;
                border-radius: 6px;
                padding: 10px 12px;
                background: #fafbfc;
            }
            .emp-360-summary-item > .link-icon {
                width: 20px;
                height: 20px;
                flex-shrink: 0;
            }
            .emp-360-summary-status {
                display: block;
                font-size: 13.5px;
                font-weight: 600;
                color: #2f3542;
            }
            .emp-360-summary-label {
                display: block;
                font-size: 11px;
                color: #8a94a6;
            }

            .emp-quick-actions-card {
                margin-top: 16px;
            }
            .emp-quick-actions {
                display: flex;
                flex-wrap: wrap;
                gap: 8px;
            }
            .emp-quick-actions .link-icon {
                width: 14px;
                height: 14px;
            }

            @media (max-width: 767px) {
                .employee-360-hero-v2 {
                    grid-template-columns: auto minmax(0, 1fr);
                }
                .employee-360-hero-actions {
                    grid-column: 1 / -1;
                    flex-direction: row;
                    justify-content: space-between;
                    align-items: center;
                }
                .emp-info-grid {
                    grid-template-columns: 1fr;
                }
            }
        </style>
        <link rel="stylesheet" href="{{ asset('assets/css/employee-leave-print.css') }}">

        @if(request('employee_modal') === '1' && $activeProfileTab === 'salary')
            <style>
                body { background: #fff; }
                .employee-360 > .card { border: 0; box-shadow: none; margin-bottom: 0; }
                .employee-360 > .card > .card-header { display: none; }
                .employee-360 > .card > .card-body { padding: 0; }
            </style>
        @else
            @include('admin.employees.profile.partials.overview-header')
        @endif

        <div class="card">
            <div class="card-header pb-0">
                <ul class="nav nav-tabs employee-360-tabs" id="employee360Tabs" role="tablist">
                    @foreach($tabs as $tab => $label)
                        <li class="nav-item" role="presentation">
                            <button class="nav-link {{ $activeProfileTab === $tab ? 'active' : '' }}"
                                    id="{{ $tab }}-tab"
                                    data-bs-toggle="tab"
                                    data-bs-target="#{{ $tab }}"
                                    type="button"
                                    role="tab">{{ $label }}</button>
                        </li>
                    @endforeach
                </ul>
            </div>
            <div class="card-body">
                <div class="tab-content">
                    <div class="tab-pane fade {{ $activeProfileTab === 'overview' ? 'show active' : '' }}" id="overview" role="tabpanel">
                        @include('admin.employees.profile.partials.overview-kpi')
                        @include('admin.employees.profile.partials.overview-summaries')
                        @include('admin.employees.profile.partials.overview-activity')
                        @include('admin.employees.profile.partials.overview-quick-actions')
                    </div>

                    <div class="tab-pane fade" id="complete-form" role="tabpanel">
                        @include('admin.employees.profile.partials.complete-form')
                    </div>

                    @if($canViewDocument)
                        <div class="tab-pane fade" id="contract-form" role="tabpanel">
                            @include('admin.employees.profile.partials.contract-form')
                        </div>
                    @endif

                    @if($canViewDiscipline || $canPrintWarningOverview)
                        <div class="tab-pane fade" id="discipline" role="tabpanel">
                            @if($canPrintWarningOverview)
                                @include('admin.employees.profile.partials.overview-print')
                            @endif
                            @if($canViewDiscipline)
                                @include('admin.employees.profile.partials.discipline')
                            @endif
                        </div>
                    @endif

                    @if($canViewWarningForm)
                        <div class="tab-pane fade" id="staff-warning-form" role="tabpanel">
                            @include('admin.employees.profile.partials.staff-warning-form')
                        </div>
                    @endif

                    <div class="tab-pane fade {{ $activeProfileTab === 'personal' ? 'show active' : '' }}" id="personal" role="tabpanel">
                        @if($canViewDocument)
                            @include('admin.employees.profile.partials.documents')
                        @endif

                        <div class="card border-0 shadow-sm mb-4">
                            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                                <h6 class="mb-0 fw-bold text-dark"><i data-feather="user" class="me-2 text-primary"></i>{{ __('index.personal_information') }}</h6>
                                @can('employee.profile.edit')
                                    <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#editPersonalInformationModal">
                                        <i data-feather="edit-2" class="me-1"></i> {{ __('index.edit_personal_information') }}
                                    </button>
                                @endcan
                            </div>
                            <div class="card-body">
                                <div class="row g-3">
                                    <div class="col-lg-3 col-md-6">
                                        <div class="text-muted small mb-1">{{ __('index.national_id') }}</div>
                                        <div class="fw-semibold text-dark">{{ $profile->national_id ?: '—' }}</div>
                                    </div>
                                    <div class="col-lg-3 col-md-6">
                                        <div class="text-muted small mb-1">{{ __('index.national_id_expiry_date') }}</div>
                                        <div class="fw-semibold text-dark">{{ optional($profile->national_id_expiry_date)->format('Y-m-d') ?: '—' }}</div>
                                    </div>
                                    <div class="col-lg-3 col-md-6">
                                        <div class="text-muted small mb-1">{{ __('index.nationality') }}</div>
                                        <div class="fw-semibold text-dark">{{ $profile->nationality ?: '—' }}</div>
                                    </div>
                                    <div class="col-lg-3 col-md-6">
                                        <div class="text-muted small mb-1">{{ __('index.education_level') }}</div>
                                        <div class="fw-semibold text-dark">{{ $profile->education_level ?: '—' }}</div>
                                    </div>
                                    <div class="col-lg-3 col-md-6">
                                        <div class="text-muted small mb-1">{{ __('index.telegram') }}</div>
                                        <div class="fw-semibold text-dark">
                                            @if($profile->telegram)
                                                <a href="https://t.me/{{ ltrim($profile->telegram, '@') }}" target="_blank" class="text-primary text-decoration-none">
                                                    <i data-feather="send" class="feather-xs me-1"></i>{{ $profile->telegram }}
                                                </a>
                                            @else
                                                —
                                            @endif
                                        </div>
                                    </div>
                                    <div class="col-lg-3 col-md-6">
                                        <div class="text-muted small mb-1">{{ __('index.emergency_contact') }}</div>
                                        <div class="fw-semibold text-dark">{{ $profile->emergency_contact_name ?: '—' }}</div>
                                    </div>
                                    <div class="col-lg-3 col-md-6">
                                        <div class="text-muted small mb-1">{{ __('index.relationship') }}</div>
                                        <div class="fw-semibold text-dark">{{ $profile->emergency_contact_relationship ?: '—' }}</div>
                                    </div>
                                    <div class="col-lg-3 col-md-6">
                                        <div class="text-muted small mb-1">{{ __('index.emergency_phone') }}</div>
                                        <div class="fw-semibold text-dark">
                                            @if($profile->emergency_contact_phone)
                                                <a href="tel:{{ $profile->emergency_contact_phone }}" class="text-decoration-none">{{ $profile->emergency_contact_phone }}</a>
                                            @else
                                                —
                                            @endif
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="text-muted small mb-1">{{ __('index.current_address') }}</div>
                                        <div class="fw-semibold text-dark">{{ $profile->current_address ?: ($employee->address ?: '—') }}</div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="text-muted small mb-1">{{ __('index.permanent_address') }}</div>
                                        <div class="fw-semibold text-dark">{{ $profile->permanent_address ?: '—' }}</div>
                                    </div>
                                </div>

                                <hr class="my-4">

                                <div class="d-flex align-items-center justify-content-between mb-3">
                                    <h6 class="fw-bold mb-0 text-dark"><i data-feather="briefcase" class="me-2 text-primary"></i>{{ __('index.employment_information') }}</h6>
                                </div>
                                <div class="row g-3">
                                    <div class="col-lg-3 col-md-6">
                                        <div class="text-muted small mb-1">{{ __('index.employment_status') }}</div>
                                        <div>
                                            @php
                                                $statusColors = [
                                                    'active' => 'bg-success',
                                                    'probation' => 'bg-warning text-dark',
                                                    'suspended' => 'bg-danger',
                                                    'resigned' => 'bg-secondary',
                                                    'terminated' => 'bg-dark',
                                                    'inactive' => 'bg-secondary',
                                                ];
                                                $badgeClass = $statusColors[$profile->employment_status] ?? 'bg-primary';
                                                $statusLabel = \Illuminate\Support\Facades\Lang::has('index.' . $profile->employment_status) ? __('index.' . $profile->employment_status) : ucfirst(str_replace('_', ' ', $profile->employment_status ?: 'active'));
                                            @endphp
                                            <span class="badge {{ $badgeClass }}">{{ $statusLabel }}</span>
                                        </div>
                                    </div>
                                    <div class="col-lg-3 col-md-6">
                                        <div class="text-muted small mb-1">{{ __('index.probation_period') }}</div>
                                        <div class="fw-semibold text-dark">{{ $profile->probation_period ?: '—' }}</div>
                                    </div>
                                    <div class="col-lg-3 col-md-6">
                                        <div class="text-muted small mb-1">{{ __('index.probation_end_date') }}</div>
                                        <div class="fw-semibold text-dark">{{ optional($profile->probation_end_date)->format('Y-m-d') ?: '—' }}</div>
                                    </div>
                                    <div class="col-lg-3 col-md-6">
                                        <div class="text-muted small mb-1">{{ __('index.contract_start_date') }}</div>
                                        <div class="fw-semibold text-dark">{{ optional($profile->contract_start_date)->format('Y-m-d') ?: '—' }}</div>
                                    </div>
                                    <div class="col-lg-3 col-md-6">
                                        <div class="text-muted small mb-1">{{ __('index.contract_end_date') }}</div>
                                        <div class="fw-semibold text-dark">{{ optional($profile->contract_end_date)->format('Y-m-d') ?: '—' }}</div>
                                    </div>
                                    <div class="col-lg-3 col-md-6">
                                        <div class="text-muted small mb-1">{{ __('index.last_working_date') }}</div>
                                        <div class="fw-semibold text-dark">{{ optional($profile->last_working_date)->format('Y-m-d') ?: '—' }}</div>
                                    </div>
                                    <div class="col-lg-3 col-md-6">
                                        <div class="text-muted small mb-1">{{ __('index.weekly_day_off') }}</div>
                                        <div class="fw-semibold text-dark">{{ $profile->weekly_day_off ?: '—' }}</div>
                                    </div>
                                    @if($profile->employment_end_reason)
                                        <div class="col-12">
                                            <div class="text-muted small mb-1">{{ __('index.employment_end_reason') }}</div>
                                            <div class="fw-semibold text-dark">{{ $profile->employment_end_reason }}</div>
                                        </div>
                                    @endif
                                </div>

                                @can('employee.salary.manage')
                                    <hr class="my-4">
                                    <div class="d-flex align-items-center justify-content-between mb-3">
                                        <h6 class="fw-bold mb-0 text-dark"><i data-feather="dollar-sign" class="me-2 text-primary"></i>{{ __('index.salary_and_benefits') }}</h6>
                                    </div>
                                    <div class="row g-3">
                                        <div class="col-lg-3 col-md-6">
                                            <div class="text-muted small mb-1">{{ __('index.starting_salary') }}</div>
                                            <div class="fw-semibold text-dark">{{ $profile->starting_salary ? '$' . number_format((float)$profile->starting_salary, 2) : '—' }}</div>
                                        </div>
                                        <div class="col-lg-3 col-md-6">
                                            <div class="text-muted small mb-1">{{ __('index.current_base_salary') }}</div>
                                            <div class="fw-semibold text-dark">{{ $profile->current_base_salary ? '$' . number_format((float)$profile->current_base_salary, 2) : '—' }}</div>
                                        </div>
                                        <div class="col-lg-3 col-md-6">
                                            <div class="text-muted small mb-1">{{ __('index.allowances') }}</div>
                                            <div class="fw-semibold text-dark">{{ $profile->allowances ? '$' . number_format((float)$profile->allowances, 2) : '—' }}</div>
                                        </div>
                                        <div class="col-lg-3 col-md-6">
                                            <div class="text-muted small mb-1">{{ __('index.commission') }}</div>
                                            <div class="fw-semibold text-dark">{{ $profile->commission ? '$' . number_format((float)$profile->commission, 2) : '—' }}</div>
                                        </div>
                                        <div class="col-lg-3 col-md-6">
                                            <div class="text-muted small mb-1">{{ __('index.attendance_bonus') }}</div>
                                            <div class="fw-semibold text-dark">{{ $profile->attendance_bonus ? '$' . number_format((float)$profile->attendance_bonus, 2) : '—' }}</div>
                                        </div>
                                        <div class="col-lg-3 col-md-6">
                                            <div class="text-muted small mb-1">{{ __('index.punctuality_bonus') }}</div>
                                            <div class="fw-semibold text-dark">{{ $profile->punctuality_bonus ? '$' . number_format((float)$profile->punctuality_bonus, 2) : '—' }}</div>
                                        </div>
                                        <div class="col-lg-3 col-md-6">
                                            <div class="text-muted small mb-1">{{ __('index.overtime') }}</div>
                                            <div class="fw-semibold text-dark">{{ $profile->overtime ? '$' . number_format((float)$profile->overtime, 2) : '—' }}</div>
                                        </div>
                                        <div class="col-lg-3 col-md-6">
                                            <div class="text-muted small mb-1">{{ __('index.payment_method') }}</div>
                                            <div class="fw-semibold text-dark">{{ $profile->payment_method ?: '—' }}</div>
                                        </div>
                                        <div class="col-lg-3 col-md-6">
                                            <div class="text-muted small mb-1">{{ __('index.salary_payment_date') }}</div>
                                            <div class="fw-semibold text-dark">{{ $profile->salary_payment_date ?: '—' }}</div>
                                        </div>
                                        @if($profile->other_benefits)
                                            <div class="col-12">
                                                <div class="text-muted small mb-1">{{ __('index.other_benefits') }}</div>
                                                <div class="fw-semibold text-dark">{{ $profile->other_benefits }}</div>
                                            </div>
                                        @endif
                                    </div>
                                @endcan
                            </div>
                        </div>

                        @can('employee.profile.edit')
                            <div class="modal fade" id="editPersonalInformationModal" tabindex="-1" aria-labelledby="editPersonalInformationModalLabel" aria-hidden="true">
                                <div class="modal-dialog modal-xl modal-dialog-scrollable">
                                    <div class="modal-content">
                                        <form method="post" action="{{ route('admin.employees.profile.update', $employee->id) }}">
                                            @csrf
                                            @method('PUT')
                                            <div class="modal-header">
                                                <h5 class="modal-title fw-bold" id="editPersonalInformationModalLabel">
                                                    <i data-feather="edit-2" class="me-2 text-primary"></i>{{ __('index.edit_personal_information') }}
                                                </h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                            </div>
                                            <div class="modal-body p-4">
                                                <div class="employee-360-section mb-4">
                                                    <h6 class="fw-bold text-primary mb-3">{{ __('index.personal_information') }}</h6>
                                                    <div class="row">
                                                        @foreach([
                                                            'national_id' => __('index.national_id'),
                                                            'nationality' => __('index.nationality'),
                                                            'education_level' => __('index.education_level'),
                                                            'telegram' => __('index.telegram'),
                                                            'emergency_contact_name' => __('index.emergency_contact'),
                                                            'emergency_contact_relationship' => __('index.relationship'),
                                                            'emergency_contact_phone' => __('index.emergency_phone'),
                                                        ] as $field => $label)
                                                            <div class="col-lg-3 col-md-6 mb-3">
                                                                <label class="form-label" for="edit_{{ $field }}">{{ $label }}</label>
                                                                <input class="form-control" id="edit_{{ $field }}" name="{{ $field }}" value="{{ old($field, $profile->{$field}) }}">
                                                            </div>
                                                            @if($field === 'national_id')
                                                                <div class="col-lg-3 col-md-6 mb-3">
                                                                    <label class="form-label" for="edit_nationalIdExpiryDate">{{ __('index.national_id_expiry_date') }}</label>
                                                                    <input class="form-control" type="date" id="edit_nationalIdExpiryDate" name="national_id_expiry_date" value="{{ old('national_id_expiry_date', optional($profile->national_id_expiry_date)->format('Y-m-d')) }}">
                                                                </div>
                                                            @endif
                                                        @endforeach
                                                        <div class="col-md-6 mb-3">
                                                            <label class="form-label">{{ __('index.current_address') }}</label>
                                                            <textarea class="form-control" name="current_address" rows="3">{{ old('current_address', $profile->current_address ?: $employee->address) }}</textarea>
                                                        </div>
                                                        <div class="col-md-6 mb-3">
                                                            <label class="form-label">{{ __('index.permanent_address') }}</label>
                                                            <textarea class="form-control" name="permanent_address" rows="3">{{ old('permanent_address', $profile->permanent_address) }}</textarea>
                                                        </div>
                                                    </div>
                                                </div>

                                                @include('admin.employees.profile.partials.profile-employment-salary-fields')
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('index.cancel') }}</button>
                                                <button type="submit" class="btn btn-primary">
                                                    <i data-feather="check" class="me-1"></i> {{ __('index.save_profile') }}
                                                </button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        @endcan
                    </div>

                    @if($canViewEmployment)
                        <div class="tab-pane fade" id="employment" role="tabpanel">
                            @include('admin.employees.profile.partials.employment')
                        </div>
                    @endif

                    @if($canViewResignationForm)
                        <div class="tab-pane fade {{ $activeProfileTab === 'resignation-letter' ? 'show active' : '' }}" id="resignation-letter" role="tabpanel">
                            @include('admin.employees.profile.partials.resignation-letter')
                        </div>
                    @endif

                    @if($canViewSalary)
                        <div class="tab-pane fade {{ $activeProfileTab === 'salary' ? 'show active' : '' }}" id="salary" role="tabpanel">
                            @include('admin.employees.profile.partials.salary')
                        </div>

                        <div class="tab-pane fade {{ $activeProfileTab === 'salary-certificate' ? 'show active' : '' }}" id="salary-certificate" role="tabpanel">
                            @include('admin.employees.profile.partials.salary-certificate')
                        </div>
                    @endif

                    @if($canViewStaffRequests ?? false)
                        <div class="tab-pane fade {{ $activeProfileTab === 'staff-requests' ? 'show active' : '' }}" id="staff-requests" role="tabpanel">
                            @include('admin.employees.profile.partials.staff-requests')
                        </div>
                    @endif

                    @if($canViewEmploymentCertificate ?? ($canViewEmployment || $canViewSalary || auth('admin')->check()))
                        <div class="tab-pane fade {{ $activeProfileTab === 'employment-certificate' ? 'show active' : '' }}" id="employment-certificate" role="tabpanel">
                            @include('admin.employees.profile.partials.employment-certificate')
                        </div>
                    @endif

                    @if($canViewLeaveRecords)
                        <div class="tab-pane fade {{ $activeProfileTab === 'leave-letter' ? 'show active' : '' }}" id="leave-letter" role="tabpanel">
                            @include('admin.employees.profile.partials.leave-letter')
                        </div>
                    @endif

                    @if($canViewTimeLeaveRecords)
                        <div class="tab-pane fade {{ $activeProfileTab === 'time-leave-letter' ? 'show active' : '' }}" id="time-leave-letter" role="tabpanel">
                            @include('admin.employees.profile.partials.time-leave-letter')
                        </div>
                    @endif

                    @if($canViewAttendanceDailyReport)
                        <div class="tab-pane fade {{ $activeProfileTab === 'attendance-daily-report' ? 'show active' : '' }}" id="attendance-daily-report" role="tabpanel">
                            @include('admin.employees.profile.partials.attendance-daily-report')
                        </div>
                    @endif

                    @if($canViewInterview)
                        <div class="tab-pane fade" id="interview" role="tabpanel">
                            @include('admin.employees.profile.partials.interview')
                        </div>
                    @endif

                    @if($canViewKpi)
                        <div class="tab-pane fade" id="kpi" role="tabpanel">
                            @include('admin.employees.profile.partials.kpi')
                        </div>
                    @endif

                    @if($canViewPerformance)
                        <div class="tab-pane fade {{ $activeProfileTab === 'evaluation' ? 'show active' : '' }}" id="evaluation" role="tabpanel">
                            @include('admin.employees.profile.partials.evaluation')
                        </div>
                    @endif

                    @if($canViewAttendanceDailyReport)
                    <div class="tab-pane fade" id="attendance" role="tabpanel">
                        <div class="employee-360-grid">
                            @foreach($attendanceSummary as $label => $value)
                                @if(!in_array($label, ['from', 'to'], true))
                                    @php
                                        $labelKey = 'index.' . $label;
                                        $displayLabel = \Illuminate\Support\Facades\Lang::has($labelKey)
                                            ? __($labelKey)
                                            : ucwords(str_replace('_', ' ', $label));
                                    @endphp
                                    <div class="employee-360-metric">
                                        <small>{{ $displayLabel }}</small>
                                        <strong>{{ $value }}</strong>
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    </div>

                    @endif
                    @if($canViewTraining)
                        <div class="tab-pane fade" id="training" role="tabpanel">
                            @include('admin.employees.profile.partials.training')
                        </div>
                    @endif

                    @if($canViewReward)
                        <div class="tab-pane fade" id="rewards" role="tabpanel">
                            @include('admin.employees.profile.partials.rewards')
                        </div>
                    @endif

                    <div class="tab-pane fade" id="certificates" role="tabpanel">
                        @include('admin.employees.profile.partials.certificates')
                    </div>

                    @if($canViewGoal)
                        <div class="tab-pane fade" id="goals" role="tabpanel">
                            @include('admin.employees.profile.partials.goals')
                        </div>
                    @endif

                    @if($canViewAudit)
                        <div class="tab-pane fade {{ $activeProfileTab === 'history' ? 'show active' : '' }}" id="history" role="tabpanel">
                            <a id="employeePrintSavedNotice" class="alert alert-success d-none" href="{{ route('admin.employees.profile.show', ['employee' => $employee->id, 'tab' => 'history']) }}">{{ __('index.print_record_saved') }}</a>
                            <div class="table-responsive">
                                <table class="table table-sm employee-360-table">
                                    <thead>
                                    <tr>
                                        <th>{{ __('index.date') }}</th>
                                        <th>{{ __('index.module') }}</th>
                                        <th>{{ __('index.action') }}</th>
                                        <th>{{ __('index.record') }}</th>
                                        <th>{{ __('index.print_record_user') }}</th>
                                        <th>{{ __('index.print_record_details') }}</th>
                                    </tr>
                                    </thead>
                                    <tbody>
                                    @forelse($auditLogs as $log)
                                        <tr>
                                            <td>{{ $log->created_at }}</td>
                                            <td>{{ data_get($log->new_values, 'document_title', ucwords(str_replace('_', ' ', $log->module))) }}</td>
                                            <td>{{ ucwords(str_replace('_', ' ', $log->action)) }}</td>
                                            <td>{{ $log->record_id ?: $log->id }}</td>
                                            <td>{{ data_get($log->new_values, 'performed_by_name') ?: $log->performed_by }}</td>
                                            <td>
                                                @if(in_array($log->module, ['document_print', 'document_form'], true))
                                                    <details>
                                                        <summary>{{ __('index.print_record_details') }}</summary>
                                                        <p class="text-muted mt-2">{{ __('index.print_request_notice') }}</p>
                                                        @if(data_get($log->new_values, 'source_request_id'))
                                                            <p>
                                                                {{ __('index.linked_saved_request') }}:
                                                                @php
                                                                    [$sourceTab, $sourceField] = match (data_get($log->new_values, 'source_request_type')) {
                                                                        'leave' => ['leave-letter', 'leave_request_id'],
                                                                        'resignation' => ['resignation-letter', 'resignation_request_id'],
                                                                        'contract' => ['contract-form', 'contract_id'],
                                                                        default => ['time-leave-letter', 'time_leave_request_id'],
                                                                    };
                                                                @endphp
                                                                <a href="{{ route('admin.employees.profile.show', ['employee' => $employee->id, 'tab' => $sourceTab, $sourceField => data_get($log->new_values, 'source_request_id')]) }}">#{{ data_get($log->new_values, 'source_request_id') }}</a>
                                                            </p>
                                                        @endif
                                                        <div style="white-space: pre-wrap; max-height: 300px; overflow: auto;">{{ data_get($log->new_values, 'document_text') }}</div>
                                                        <table class="table table-sm mt-2">
                                                            @foreach(data_get($log->new_values, 'fields', []) as $field)
                                                                <tr>
                                                                    <th>{{ $field['label'] }}</th>
                                                                    <td>{{ $field['value'] ?? '' }}@if(isset($field['checked'])) ({{ $field['checked'] ? __('index.print_record_checked') : __('index.print_record_unchecked') }})@endif</td>
                                                                </tr>
                                                            @endforeach
                                                        </table>
                                                    </details>
                                                @elseif(in_array($log->module, ['responsibility', 'kpi'], true))
                                                    @include('admin.employees.profile.partials.performance-record-history')
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="6" class="text-center">{{ __('index.no_records_found') }}</td></tr>
                                    @endforelse
                                    </tbody>
                                </table>
                            </div>
                            {{ $auditLogs->links() }}
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </section>
@endsection

@section('scripts')
    <script src="{{ asset('assets/js/employee-salary-history-modal.js') }}?v={{ filemtime(public_path('assets/js/employee-salary-history-modal.js')) }}"></script>
    <script src="{{ asset('assets/js/employee-profile-review.js') }}"></script>
    <script src="https://cdn.jsdelivr.net/npm/docx@8.5.0/build/index.umd.js"></script>
    <script>
        function cleanupEmployeeCompletePrintRoot() {
            document.body.classList.remove('printing-complete-form');
            document.body.classList.remove('printing-overview-form');
            document.body.classList.remove('printing-warning-form');
            document.body.classList.remove('printing-contract-form');
            document.body.classList.remove('printing-salary-certificate');
            document.body.classList.remove('printing-employment-certificate');
            document.body.classList.remove('printing-leave-letter');
            document.body.classList.remove('printing-time-leave-letter');
            document.body.classList.remove('printing-attendance-daily-report');
            document.body.classList.remove('printing-resignation-letter');
            document.getElementById('employeeOverviewPrintRoot')?.remove();
            document.getElementById('employeeCompletePrintRoot')?.remove();
            document.getElementById('employeeWarningPrintRoot')?.remove();
            document.getElementById('employeeContractPrintRoot')?.remove();
            document.getElementById('employeeSalaryCertificatePrintRoot')?.remove();
            document.getElementById('employeeEmploymentCertificatePrintRoot')?.remove();
            document.getElementById('employeeLeaveLetterPrintRoot')?.remove();
            document.getElementById('employeeTimeLeaveLetterPrintRoot')?.remove();
            document.getElementById('employeeAttendanceDailyReportPrintRoot')?.remove();
            document.getElementById('employeeResignationLetterPrintRoot')?.remove();
        }

        const employeeProfilePrintPermissions = {
            complete: @can('employee.complete_form.print') true @else false @endcan,
            overview: @can('employee.warning_overview.print') true @else false @endcan,
            warning: {{ $canPrintWarningForm ? 'true' : 'false' }},
            contract: @can('employee.contract_form.print') true @else false @endcan,
            salaryCertificate: {{ $canViewSalary ? 'true' : 'false' }},
            employmentCertificate: {{ ($canPrintEmploymentCertificate ?? ($canViewEmployment || $canViewSalary || auth('admin')->check())) ? 'true' : 'false' }},
            leaveLetter: {{ $canPrintLeaveForm ? 'true' : 'false' }},
            timeLeaveLetter: {{ $canPrintTimeLeaveForm ? 'true' : 'false' }},
            attendanceDailyReport: {{ $canPrintAttendanceDailyReport ? 'true' : 'false' }},
            resignationLetter: {{ $canPrintResignationForm ? 'true' : 'false' }},
        };

        const employeeProfileExportPermissions = {
            employmentCertificate: {{ ($canExportEmploymentCertificate ?? ($canViewEmployment || $canViewSalary || auth('admin')->check())) ? 'true' : 'false' }},
            leaveForm: {{ $canExportLeaveForm ? 'true' : 'false' }},
            timeLeaveForm: {{ $canExportTimeLeaveForm ? 'true' : 'false' }},
            attendanceDailyReport: {{ $canExportAttendanceDailyReport ? 'true' : 'false' }},
            resignationForm: {{ $canExportResignationForm ? 'true' : 'false' }},
        };

        window.EmployeeFormPrintPermissions = employeeProfilePrintPermissions;
        function fitSalaryCertificate(paper) {
            const content = paper?.querySelector('.employee-salary-certificate-content');
            if (!content || !paper.clientHeight) return;
            const styles = getComputedStyle(paper);
            const availableHeight = paper.clientHeight - parseFloat(styles.paddingTop) - parseFloat(styles.paddingBottom);
            // Leave a pixel for print rounding; measure unscaled content after fonts load.
            const scale = Math.min(1, (availableHeight - 1) / content.scrollHeight);
            paper.style.setProperty('--certificate-scale', String(scale));
        }

        async function fitSalaryCertificatePreview() {
            if (document.fonts) await document.fonts.ready;
            const paper = document.querySelector('#salary-certificate .employee-salary-certificate-paper');
            if (!paper) return;
            await Promise.all(Array.from(paper.querySelectorAll('img')).map(img => img.decode ? img.decode().catch(() => {}) : Promise.resolve()));
            fitSalaryCertificate(paper);
        }

        fitSalaryCertificatePreview();

        function fitEmploymentCertificate(paper) {
            const content = paper?.querySelector('.employee-employment-certificate-content');
            if (!content || !paper.clientHeight) return;
            const styles = getComputedStyle(paper);
            const availableHeight = paper.clientHeight - parseFloat(styles.paddingTop) - parseFloat(styles.paddingBottom);
            // Leave a pixel for print rounding; measure unscaled content after fonts load.
            const scale = Math.min(1, (availableHeight - 1) / content.scrollHeight);
            paper.style.setProperty('--emp-cert-scale', String(scale));
        }

        async function fitEmploymentCertificatePreview() {
            if (document.fonts) await document.fonts.ready;
            const paper = document.querySelector('#employment-certificate .employee-employment-certificate-paper');
            if (!paper) return;
            await Promise.all(Array.from(paper.querySelectorAll('img')).map(img => img.decode ? img.decode().catch(() => {}) : Promise.resolve()));
            fitEmploymentCertificate(paper);
        }

        window.fitEmploymentCertificatePreview = fitEmploymentCertificatePreview;
        fitEmploymentCertificatePreview();

        let employeePrintPending = false;

        async function printEmployeeProfilePaper(sourceSelector, rootId, bodyClass, printType) {
            if (!employeeProfilePrintPermissions[printType] || employeePrintPending) {
                return;
            }

            cleanupEmployeeCompletePrintRoot();

            const paper = document.querySelector(sourceSelector);
            if (!paper) {
                return;
            }
            const linkedPrint = ['leaveLetter', 'timeLeaveLetter', 'resignationLetter', 'contract'].includes(printType);
            const sourceRequestId = linkedPrint ? Number(paper.dataset.sourceRequestId) : null;
            if (linkedPrint && (!Number.isInteger(sourceRequestId) || sourceRequestId < 1)) {
                window.alert(@json(__('index.select_saved_request_before_print')));
                return;
            }

            const savedFormId = linkedPrint ? null : window.EmployeeSavedForms?.recordId(printType, paper);
            if (!linkedPrint && !savedFormId) {
                window.alert(@json(__('index.save_changes_before_print')));
                return;
            }

            const printRoot = document.createElement('div');
            const printPaper = paper.cloneNode(true);
            const sourceFields = paper.querySelectorAll('input, textarea, select');
            const printFields = printPaper.querySelectorAll('input, textarea, select');
            sourceFields.forEach(function (field, index) {
                const printField = printFields[index];
                if (!printField) {
                    return;
                }

                printField.value = field.value;
                if (field.matches('input[type="radio"]') && field.name) {
                    printField.name = `${rootId}_${field.name}`;
                }
                if (field.matches('input[type="checkbox"], input[type="radio"]')) {
                    printField.checked = field.checked;
                }
                if ((linkedPrint || printType === 'warning') && !field.matches('input[type="checkbox"], input[type="radio"], [data-print-static-source]')) {
                    const value = document.createElement(field.matches('textarea') ? 'div' : 'span');
                    value.className = printType === 'warning' ? 'employee-warning-print-value' : 'employee-request-print-value';
                    if (printType === 'warning' && field.matches('.employee-warning-lines')) value.className += ' employee-warning-lines';
                    value.textContent = field.tagName === 'SELECT' ? field.selectedOptions[0]?.textContent || '' : field.value;
                    if (printType === 'warning' && !field.value && field.type === 'date') value.textContent = '____/____/________';
                    if (printType === 'warning' && !field.value && field.type === 'time') value.textContent = '____:____';
                    printField.replaceWith(value);
                }
            });
            printRoot.id = rootId;
            printRoot.appendChild(printPaper);
            document.body.appendChild(printRoot);

            employeePrintPending = true;
            const printButton = paper.closest?.('.tab-pane')?.querySelector('[data-save-linked-print]');
            const printButtonContent = printButton?.innerHTML;
            if (printButton) {
                printButton.disabled = true;
                printButton.setAttribute('aria-busy', 'true');
                printButton.textContent = printButton.dataset.printBusyLabel;
            }
            try {
                const fields = Array.from(sourceFields).map(function (field, index) {
                    return {
                        label: field.getAttribute('aria-label') || field.closest('label')?.textContent?.trim()
                            || field.closest('.employee-print-form-field')?.querySelector('span')?.textContent?.trim()
                            || field.name || field.id || `Field ${index + 1}`,
                        value: field.value.trim() || null,
                        checked: field.matches('input[type="checkbox"], input[type="radio"]') ? field.checked : null,
                    };
                });
                const response = await fetch(@json(route('admin.employees.profile.print-records.store', $employee)), {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': @json(csrf_token()),
                    },
                    body: JSON.stringify({form_type: printType, document_text: linkedPrint ? printPaper.innerText : paper.innerText.trim(), fields,
                        ...(linkedPrint ? {source_request_id: sourceRequestId} : {saved_form_id: savedFormId})}),
                });
                const result = response.ok ? await response.json() : null;
                if (result?.recorded !== true || !Number.isInteger(result.print_record_id) || result.print_record_id < 1) {
                    throw new Error('Print record was not confirmed.');
                }
                if (linkedPrint) {
                    const recordLabel = @json(__('index.print_record_number')) + ': #' + result.print_record_id;
                    printPaper.querySelector('[data-print-record]').textContent = recordLabel;
                    paper.querySelector('[data-print-record]').textContent = recordLabel;
                    const notice = document.querySelector('[data-print-request-result="' + paper.dataset.requestTab + '"]');
                    if (notice) notice.textContent = @json(__('index.linked_print_record_saved')) + ' #' + result.print_record_id;
                }
                const savedNotice = document.getElementById('employeePrintSavedNotice');
                savedNotice?.classList.remove('d-none');
                savedNotice?.classList.add('d-block');
                if (document.fonts) await document.fonts.ready;
                if (linkedPrint || printType === 'salaryCertificate' || printType === 'employmentCertificate' || printType === 'warning') {
                    await Promise.all(Array.from(printPaper.querySelectorAll('img')).map(function (img) {
                        return img.decode ? img.decode().catch(function () {}) : Promise.resolve();
                    }));
                }
                document.body.classList.add(bodyClass);
                if (printType === 'salaryCertificate') {
                    // The cloned root is hidden on screen until explicitly measured.
                    printRoot.style.cssText = 'display:block; position:fixed; left:-10000px; top:0;';
                    fitSalaryCertificate(printPaper);
                    printRoot.style.cssText = '';
                    fitSalaryCertificate(paper);
                }
                if (printType === 'employmentCertificate') {
                    printRoot.style.cssText = 'display:block; position:fixed; left:-10000px; top:0;';
                    fitEmploymentCertificate(printPaper);
                    printRoot.style.cssText = '';
                    fitEmploymentCertificate(paper);
                }
                if (printType === 'warning') {
                    printRoot.style.cssText = 'display:block; position:fixed; left:-10000px; top:0;';
                    window.StaffWarningA4?.fit(printPaper);
                    printRoot.style.cssText = '';
                }
                window.print();
            } catch (error) {
                cleanupEmployeeCompletePrintRoot();
                window.alert(@json(__('index.print_record_failed')));
            } finally {
                employeePrintPending = false;
                if (printButton) {
                    printButton.innerHTML = printButtonContent;
                    printButton.disabled = false;
                    printButton.removeAttribute('aria-busy');
                }
            }
        }

        function printEmployeeCompleteForm() {
            printEmployeeProfilePaper('#complete-form .employee-complete-paper', 'employeeCompletePrintRoot', 'printing-complete-form', 'complete');
        }

        function printOverviewForm() {
            printEmployeeProfilePaper('#discipline .employee-overview-paper', 'employeeOverviewPrintRoot', 'printing-overview-form', 'overview');
        }

        function printStaffWarningForm() {
            printEmployeeProfilePaper('#staff-warning-form .employee-warning-paper', 'employeeWarningPrintRoot', 'printing-warning-form', 'warning');
        }

        function printContractForm() {
            printEmployeeProfilePaper('#contract-form .employee-contract-paper', 'employeeContractPrintRoot', 'printing-contract-form', 'contract');
        }

        async function downloadEmployeeFormWord(button) {
            if (!employeeProfileExportPermissions[button?.dataset.exportType]) {
                return;
            }

            const paper = document.querySelector(button?.dataset.paperSelector || '');
            if (!button || !paper) {
                return;
            }

            const originalContent = button.innerHTML;
            button.disabled = true;
            button.innerHTML = '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span>';

            try {
                if (!window.docx) {
                    throw new Error('The DOCX library is unavailable.');
                }

                const d = window.docx;
                const cleanText = element => (element?.textContent || '').replace(/\s+/g, ' ').trim();
                const fieldValue = element => {
                    if (!element) {
                        return '';
                    }
                    if (element.matches('input[type="checkbox"], input[type="radio"]')) {
                        return element.checked ? 'X' : '';
                    }
                    return String(element.value || '').trim();
                };
                const labelText = label => {
                    const copy = label.cloneNode(true);
                    copy.querySelectorAll('input, textarea, select').forEach(field => field.remove());
                    return cleanText(copy);
                };
                const border = { style: d.BorderStyle.SINGLE, size: 4, color: 'CBD5E1' };
                const noBorder = { style: d.BorderStyle.NIL, size: 0, color: 'FFFFFF' };
                const borders = { top: border, bottom: border, left: border, right: border };
                const noBorders = { top: noBorder, bottom: noBorder, left: noBorder, right: noBorder };
                const cellMargins = { top: 80, right: 120, bottom: 80, left: 120 };

                const paragraph = (text, options = {}) => new d.Paragraph({
                    alignment: options.alignment,
                    spacing: options.spacing || { before: 0, after: 0, line: 276 },
                    border: options.border,
                    children: [new d.TextRun({
                        text: String(text ?? ''),
                        bold: Boolean(options.bold),
                        color: options.color || '1F2937',
                        font: 'Khmer OS Battambang',
                        size: options.size || 18,
                    })],
                });
                const fieldCell = (label, value) => new d.TableCell({
                    borders,
                    margins: cellMargins,
                    verticalAlign: d.VerticalAlign.CENTER,
                    width: { size: 50, type: d.WidthType.PERCENTAGE },
                    children: [
                        paragraph(label, { bold: true, color: '64748B', size: 14 }),
                        paragraph(value || '________________________', { bold: Boolean(value), size: 17 }),
                    ],
                });
                const emptyFieldCell = () => new d.TableCell({
                    borders,
                    margins: cellMargins,
                    width: { size: 50, type: d.WidthType.PERCENTAGE },
                    children: [paragraph(' ')],
                });
                const sectionHeading = title => new d.Table({
                    width: { size: 100, type: d.WidthType.PERCENTAGE },
                    rows: [new d.TableRow({
                        children: [new d.TableCell({
                            borders: noBorders,
                            margins: { top: 70, right: 120, bottom: 70, left: 120 },
                            shading: { fill: 'E2E8F0', type: d.ShadingType.CLEAR, color: 'auto' },
                            children: [paragraph(title, { bold: true, color: '17324D', size: 17 })],
                        })],
                    })],
                });
                const fieldsTable = fields => {
                    const rows = [];
                    for (let index = 0; index < fields.length; index += 2) {
                        const makeCell = field => {
                            if (!field) {
                                return emptyFieldCell();
                            }
                            const label = cleanText(field.querySelector('span, label'));
                            const input = field.querySelector('input, textarea, select');
                            const value = input ? fieldValue(input) : cleanText(field.querySelector('strong'));
                            return fieldCell(label, value);
                        };
                        rows.push(new d.TableRow({ children: [makeCell(fields[index]), makeCell(fields[index + 1])] }));
                    }
                    return new d.Table({
                        width: { size: 100, type: d.WidthType.PERCENTAGE },
                        layout: d.TableLayoutType.FIXED,
                        rows,
                    });
                };
                const optionParagraph = options => {
                    const prefix = cleanText(options.querySelector(':scope > span'));
                    const labels = Array.from(options.querySelectorAll(':scope > label')).map(label => {
                        const input = label.querySelector('input');
                        return `[${input?.checked ? 'X' : ' '}] ${labelText(label)}`;
                    });
                    return paragraph([prefix, ...labels].filter(Boolean).join('   '), {
                        size: 16,
                        spacing: { before: 90, after: 90, line: 276 },
                    });
                };
                const textareaParagraphs = textarea => {
                    const value = fieldValue(textarea);
                    const label = textarea.getAttribute('aria-label') || textarea.getAttribute('placeholder') || '';
                    return [
                        ...(label ? [paragraph(label, { bold: true, color: '64748B', size: 14, spacing: { before: 70, after: 20 } })] : []),
                        paragraph(value || '________________________________________________________________________________', {
                            size: 16,
                            spacing: { before: 0, after: value ? 100 : 180, line: 300 },
                        }),
                        ...(!value ? [paragraph('________________________________________________________________________________', { size: 16, spacing: { before: 0, after: 100 } })] : []),
                    ];
                };

                const children = [];
                const nationalHeading = paper.querySelector('.employee-resignation-national-heading');
                if (nationalHeading) {
                    children.push(
                        paragraph(cleanText(nationalHeading.querySelector('strong')), { alignment: d.AlignmentType.CENTER, bold: true, color: '17324D', size: 22 }),
                        paragraph(cleanText(nationalHeading.querySelector('span')), { alignment: d.AlignmentType.CENTER, bold: true, size: 16, spacing: { before: 0, after: 100 } }),
                    );
                }

                const company = cleanText(paper.querySelector('.employee-salary-certificate-company-name'));
                const department = cleanText(paper.querySelector('.employee-salary-certificate-company-subtitle'));
                const meta = paper.querySelector('.employee-print-form-meta');
                const metaLabels = Array.from(meta?.querySelectorAll(':scope > span') || []);
                const metaFields = Array.from(meta?.querySelectorAll(':scope > input') || []);
                const metaLines = metaLabels.map((label, index) => `${cleanText(label)}: ${fieldValue(metaFields[index]) || '____________'}`);
                children.push(new d.Table({
                    width: { size: 100, type: d.WidthType.PERCENTAGE },
                    borders: noBorders,
                    rows: [new d.TableRow({ children: [
                        new d.TableCell({
                            borders: noBorders,
                            margins: { top: 60, right: 120, bottom: 90, left: 0 },
                            width: { size: 64, type: d.WidthType.PERCENTAGE },
                            children: [
                                paragraph(company, { bold: true, color: '17324D', size: 25 }),
                                paragraph(department, { bold: true, color: '64748B', size: 14 }),
                            ],
                        }),
                        new d.TableCell({
                            borders: noBorders,
                            margins: { top: 60, right: 0, bottom: 90, left: 120 },
                            width: { size: 36, type: d.WidthType.PERCENTAGE },
                            children: metaLines.map(line => paragraph(line, {
                                alignment: d.AlignmentType.RIGHT,
                                bold: true,
                                size: 14,
                                spacing: { before: 0, after: 40 },
                            })),
                        }),
                    ] })],
                }));
                children.push(new d.Paragraph({
                    border: { bottom: { style: d.BorderStyle.SINGLE, size: 8, color: '17324D' } },
                    spacing: { before: 0, after: 120 },
                    children: [],
                }));

                const title = cleanText(paper.querySelector('.employee-print-form-heading h2'));
                children.push(paragraph(title, {
                    alignment: d.AlignmentType.CENTER,
                    bold: true,
                    color: '17324D',
                    size: 30,
                    spacing: { before: 80, after: 160 },
                }));

                Array.from(paper.children).forEach(element => {
                    if (element.matches('.employee-resignation-national-heading, header, .employee-print-form-heading')) {
                        return;
                    }

                    if (element.matches('.employee-print-form-routing')) {
                        children.push(sectionHeading(cleanText(element.querySelector(':scope > strong'))));
                        const routingFields = Array.from(element.querySelectorAll(':scope > div')).map(item => ({
                            label: cleanText(item.querySelector('span')),
                            value: fieldValue(item.querySelector('input')),
                        }));
                        children.push(new d.Table({
                            width: { size: 100, type: d.WidthType.PERCENTAGE },
                            rows: routingFields.map(item => new d.TableRow({
                                children: [fieldCell(item.label, item.value)],
                            })),
                        }));
                        children.push(paragraph(' ', { spacing: { before: 0, after: 60 } }));
                        return;
                    }

                    if (element.matches('.employee-print-form-section')) {
                        children.push(sectionHeading(cleanText(element.querySelector(':scope > h3'))));
                        Array.from(element.children).forEach(sectionChild => {
                            if (sectionChild.matches('h3')) {
                                return;
                            }
                            if (sectionChild.matches('.employee-print-form-grid')) {
                                children.push(fieldsTable(Array.from(sectionChild.querySelectorAll(':scope > .employee-print-form-field'))));
                            } else if (sectionChild.matches('.employee-print-form-options')) {
                                children.push(optionParagraph(sectionChild));
                            } else if (sectionChild.matches('textarea')) {
                                children.push(...textareaParagraphs(sectionChild));
                            }
                        });
                        children.push(paragraph(' ', { spacing: { before: 0, after: 70 } }));
                        return;
                    }

                    if (element.matches('.employee-resignation-addressee')) {
                        children.push(paragraph(cleanText(element.querySelector('span')), { alignment: d.AlignmentType.CENTER, bold: true, size: 16 }));
                        children.push(paragraph(cleanText(element.querySelector('strong')), { alignment: d.AlignmentType.CENTER, bold: true, color: '17324D', size: 19, spacing: { before: 30, after: 130 } }));
                        return;
                    }

                    if (element.matches('.employee-resignation-reference')) {
                        Array.from(element.querySelectorAll(':scope > div')).forEach(item => {
                            children.push(paragraph(cleanText(item), { bold: true, size: 16, spacing: { before: 20, after: 40 } }));
                        });
                        return;
                    }

                    if (element.matches('.employee-resignation-body')) {
                        Array.from(element.children).forEach(bodyChild => {
                            if (bodyChild.matches('p')) {
                                children.push(paragraph(cleanText(bodyChild), { size: 17, spacing: { before: 90, after: 90, line: 300 } }));
                            } else if (bodyChild.matches('label')) {
                                children.push(paragraph(cleanText(bodyChild), { bold: true, color: '64748B', size: 15, spacing: { before: 70, after: 20 } }));
                            } else if (bodyChild.matches('textarea')) {
                                children.push(...textareaParagraphs(bodyChild));
                            } else if (bodyChild.matches('.employee-resignation-last-day')) {
                                children.push(paragraph(`${cleanText(bodyChild.querySelector('span'))}: ${fieldValue(bodyChild.querySelector('input')) || '____________'}`, { bold: true, size: 16, spacing: { before: 80, after: 80 } }));
                            }
                        });
                        return;
                    }

                    if (element.matches('.employee-resignation-date')) {
                        const labels = Array.from(element.querySelectorAll(':scope > span'));
                        const inputs = Array.from(element.querySelectorAll(':scope > input'));
                        const line = labels.map((label, index) => `${cleanText(label)}: ${fieldValue(inputs[index]) || '____________'}`).join('     ');
                        children.push(paragraph(line, { alignment: d.AlignmentType.RIGHT, bold: true, size: 16, spacing: { before: 100, after: 260 } }));
                        return;
                    }

                    if (element.matches('.employee-print-form-signatures')) {
                        const signatures = Array.from(element.querySelectorAll(':scope > div'));
                        children.push(new d.Table({
                            width: { size: 100, type: d.WidthType.PERCENTAGE },
                            layout: d.TableLayoutType.FIXED,
                            borders: noBorders,
                            rows: [new d.TableRow({ children: signatures.map(signature => new d.TableCell({
                                borders: { top: border, right: noBorder, bottom: noBorder, left: noBorder },
                                margins: { top: 90, right: 100, bottom: 0, left: 100 },
                                children: [
                                    paragraph(cleanText(signature.querySelector('span')), { alignment: d.AlignmentType.CENTER, bold: true, color: '17324D', size: 14 }),
                                    paragraph(cleanText(signature.querySelector('strong')) || ' ', { alignment: d.AlignmentType.CENTER, size: 15, spacing: { before: 180, after: 20 } }),
                                    paragraph(cleanText(signature.querySelector('small')), { alignment: d.AlignmentType.CENTER, color: '64748B', size: 13 }),
                                ],
                            })) })],
                        }));
                        return;
                    }

                    if (element.matches('.employee-print-form-notes')) {
                        children.push(paragraph(cleanText(element.querySelector(':scope > strong')), { bold: true, color: '64748B', size: 14, spacing: { before: 130, after: 30 } }));
                        Array.from(element.querySelectorAll('li')).forEach((item, index) => {
                            children.push(paragraph(`${index + 1}. ${cleanText(item)}`, { color: '64748B', size: 13, spacing: { before: 0, after: 20 } }));
                        });
                    }
                });

                const documentFile = new d.Document({
                    styles: {
                        default: {
                            document: {
                                run: { font: 'Khmer OS Battambang', size: 18, color: '1F2937' },
                                paragraph: { spacing: { after: 0, line: 276 } },
                            },
                        },
                    },
                    sections: [{
                        properties: {
                            page: {
                                size: { width: 11906, height: 16838, orientation: d.PageOrientation.PORTRAIT },
                                margin: { top: 567, right: 680, bottom: 567, left: 680, header: 0, footer: 0, gutter: 0 },
                            },
                        },
                        children,
                    }],
                });

                const blob = await d.Packer.toBlob(documentFile);
                const url = URL.createObjectURL(blob);
                const download = document.createElement('a');
                download.href = url;
                download.download = button.dataset.fileName || 'Employee-Form.docx';
                document.body.appendChild(download);
                download.click();
                download.remove();
                window.setTimeout(() => URL.revokeObjectURL(url), 1000);
            } catch (error) {
                console.error('Employee form Word export failed.', error);
                AppDialog.alert('Unable to export the Word document. Please try again.', 'error');
            } finally {
                button.disabled = false;
                button.innerHTML = originalContent;
                if (window.feather) {
                    window.feather.replace();
                }
            }
        }

        async function downloadSalaryCertificateWord() {
            const button = document.getElementById('downloadSalaryCertificateWordButton');
            const dataElement = document.getElementById('salaryCertificateWordData');

            if (!button || !dataElement) {
                return;
            }

            const originalContent = button.innerHTML;
            button.disabled = true;
            button.innerHTML = '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span>';

            try {
                if (!window.docx) {
                    throw new Error('The DOCX library is unavailable.');
                }

                const data = JSON.parse(dataElement.textContent);
                const d = window.docx;
                const border = { style: d.BorderStyle.SINGLE, size: 4, color: 'DBE3EF' };
                const noBorder = { style: d.BorderStyle.NIL, size: 0, color: 'FFFFFF' };
                const borders = { top: border, bottom: border, left: border, right: border };
                const noBorders = { top: noBorder, bottom: noBorder, left: noBorder, right: noBorder };
                const cellMargins = { top: 90, right: 120, bottom: 90, left: 120 };

                const paragraph = (text, options = {}) => new d.Paragraph({
                    alignment: options.alignment,
                    spacing: options.spacing || { before: 0, after: 0 },
                    children: [new d.TextRun({
                        text: String(text ?? ''),
                        bold: Boolean(options.bold),
                        color: options.color || '1E293B',
                        font: 'Khmer OS Battambang',
                        size: options.size || 18,
                    })],
                });

                const detailCell = (label, value, options = {}) => new d.TableCell({
                    borders,
                    margins: cellMargins,
                    shading: options.shading ? { fill: options.shading, type: d.ShadingType.CLEAR, color: 'auto' } : undefined,
                    verticalAlign: d.VerticalAlign.CENTER,
                    width: { size: options.width || 50, type: d.WidthType.PERCENTAGE },
                    children: [
                        paragraph(label, { bold: true, color: '64748B', size: 14 }),
                        paragraph(value, { bold: true, color: options.valueColor || '1E293B', size: 17 }),
                    ],
                });

                const salaryCell = (text, options = {}) => new d.TableCell({
                    borders,
                    margins: { top: 70, right: 120, bottom: 70, left: 120 },
                    shading: options.shading ? { fill: options.shading, type: d.ShadingType.CLEAR, color: 'auto' } : undefined,
                    width: { size: options.width || 50, type: d.WidthType.PERCENTAGE },
                    children: [paragraph(text, {
                        alignment: options.alignment,
                        bold: options.bold,
                        color: options.color,
                        size: 16,
                    })],
                });

                let logoRun = null;
                if (data.logoUrl) {
                    try {
                        const response = await fetch(data.logoUrl);
                        if (response.ok) {
                            const contentType = response.headers.get('content-type') || '';
                            const imageType = contentType.includes('jpeg') || contentType.includes('jpg')
                                ? 'jpg'
                                : 'png';
                            logoRun = new d.ImageRun({
                                type: imageType,
                                data: new Uint8Array(await response.arrayBuffer()),
                                transformation: { width: 52, height: 52 },
                            });
                        }
                    } catch (logoError) {
                        console.warn('Certificate logo could not be added.', logoError);
                    }
                }

                const headerCells = [];
                headerCells.push(new d.TableCell({
                    borders: noBorders,
                    margins: { top: 0, right: 120, bottom: 80, left: 0 },
                    width: { size: 12, type: d.WidthType.PERCENTAGE },
                    verticalAlign: d.VerticalAlign.CENTER,
                    children: [new d.Paragraph({
                        spacing: { before: 0, after: 0 },
                        children: logoRun ? [logoRun] : [],
                    })],
                }));
                headerCells.push(new d.TableCell({
                    borders: noBorders,
                    margins: { top: 0, right: 120, bottom: 80, left: 0 },
                    width: { size: 53, type: d.WidthType.PERCENTAGE },
                    verticalAlign: d.VerticalAlign.CENTER,
                    children: [
                        paragraph(data.company, { bold: true, color: '17324D', size: 27 }),
                        paragraph(data.hrDepartment, { bold: true, color: '64748B', size: 14 }),
                    ],
                }));
                headerCells.push(new d.TableCell({
                    borders: noBorders,
                    margins: { top: 0, right: 0, bottom: 80, left: 100 },
                    width: { size: 35, type: d.WidthType.PERCENTAGE },
                    verticalAlign: d.VerticalAlign.CENTER,
                    children: [
                        paragraph(data.certificateNumberLabel, { alignment: d.AlignmentType.RIGHT, bold: true, color: '64748B', size: 13 }),
                        paragraph(data.certificateNumber, { alignment: d.AlignmentType.RIGHT, bold: true, size: 14 }),
                        paragraph(data.issueDateLabel, { alignment: d.AlignmentType.RIGHT, bold: true, color: '64748B', size: 13, spacing: { before: 70, after: 0 } }),
                        paragraph(data.issueDate, { alignment: d.AlignmentType.RIGHT, bold: true, size: 14 }),
                    ],
                }));

                const detailRows = [];
                for (let index = 0; index < data.details.length; index += 2) {
                    detailRows.push(new d.TableRow({
                        children: [
                            detailCell(data.details[index][0], data.details[index][1]),
                            detailCell(data.details[index + 1][0], data.details[index + 1][1]),
                        ],
                    }));
                }

                const salaryRows = [
                    new d.TableRow({
                        tableHeader: true,
                        children: [
                            salaryCell(data.compensationTitle, { bold: true, color: 'FFFFFF', shading: '17324D' }),
                            salaryCell(data.amountTitle, { alignment: d.AlignmentType.RIGHT, bold: true, color: 'FFFFFF', shading: '17324D' }),
                        ],
                    }),
                    ...data.compensation.map(item => new d.TableRow({
                        children: [
                            salaryCell(item.label),
                            salaryCell(item.amount, { alignment: d.AlignmentType.RIGHT }),
                        ],
                    })),
                    new d.TableRow({
                        children: [
                            salaryCell(data.grossLabel, { bold: true, color: '0F5F59', shading: 'E8F5F2' }),
                            salaryCell(data.grossAmount, { alignment: d.AlignmentType.RIGHT, bold: true, color: '0F5F59', shading: 'E8F5F2' }),
                        ],
                    }),
                ];

                const documentFile = new d.Document({
                    styles: {
                        default: {
                            document: {
                                run: { font: 'Khmer OS Battambang', size: 18, color: '1E293B' },
                                paragraph: { spacing: { after: 0, line: 276 } },
                            },
                        },
                    },
                    sections: [{
                        properties: {
                            page: {
                                size: { width: 11906, height: 16838, orientation: d.PageOrientation.PORTRAIT },
                                margin: { top: 567, right: 680, bottom: 567, left: 680, header: 0, footer: 0, gutter: 0 },
                            },
                        },
                        children: [
                            new d.Table({
                                width: { size: 100, type: d.WidthType.PERCENTAGE },
                                borders: noBorders,
                                rows: [new d.TableRow({ children: headerCells })],
                            }),
                            new d.Paragraph({
                                border: { bottom: { style: d.BorderStyle.SINGLE, size: 6, color: '0F766E' } },
                                spacing: { before: 0, after: 220 },
                                children: [],
                            }),
                            paragraph(data.documentType, { alignment: d.AlignmentType.CENTER, bold: true, color: '0F766E', size: 14 }),
                            paragraph(data.title, { alignment: d.AlignmentType.CENTER, bold: true, color: '17324D', size: 38, spacing: { before: 30, after: 180 } }),
                            new d.Table({
                                width: { size: 100, type: d.WidthType.PERCENTAGE },
                                rows: [new d.TableRow({
                                    children: [new d.TableCell({
                                        borders: { top: noBorder, right: noBorder, bottom: noBorder, left: { style: d.BorderStyle.SINGLE, size: 18, color: '0F766E' } },
                                        margins: { top: 100, right: 150, bottom: 100, left: 150 },
                                        shading: { fill: 'F1F5F9', type: d.ShadingType.CLEAR, color: 'auto' },
                                        children: [
                                            paragraph(data.issuedToLabel, { bold: true, color: '64748B', size: 14 }),
                                            paragraph(data.issuedTo, { bold: true, color: '17324D', size: 17 }),
                                        ],
                                    })],
                                })],
                            }),
                            paragraph(data.intro, { size: 18, spacing: { before: 180, after: 180 } }),
                            new d.Table({
                                width: { size: 100, type: d.WidthType.PERCENTAGE },
                                layout: d.TableLayoutType.FIXED,
                                rows: detailRows,
                            }),
                            new d.Paragraph({ spacing: { before: 0, after: 120 }, children: [] }),
                            new d.Table({
                                width: { size: 100, type: d.WidthType.PERCENTAGE },
                                layout: d.TableLayoutType.FIXED,
                                rows: salaryRows,
                            }),
                            new d.Paragraph({ spacing: { before: 0, after: 120 }, children: [] }),
                            new d.Table({
                                width: { size: 100, type: d.WidthType.PERCENTAGE },
                                layout: d.TableLayoutType.FIXED,
                                rows: [new d.TableRow({
                                    children: [
                                        detailCell(data.paymentMethodLabel, data.paymentMethod),
                                        detailCell(data.paymentDateLabel, data.paymentDate),
                                    ],
                                })],
                            }),
                            new d.Paragraph({ spacing: { before: 0, after: 120 }, children: [] }),
                            new d.Table({
                                width: { size: 100, type: d.WidthType.PERCENTAGE },
                                rows: [new d.TableRow({
                                    children: [new d.TableCell({
                                        borders,
                                        margins: cellMargins,
                                        shading: { fill: 'F8FAFC', type: d.ShadingType.CLEAR, color: 'auto' },
                                        children: [
                                            paragraph(data.benefitsLabel, { bold: true, size: 16 }),
                                            paragraph(data.benefits, { size: 16, spacing: { before: 50, after: 0 } }),
                                        ],
                                    })],
                                })],
                            }),
                            paragraph(data.purpose, { size: 17, spacing: { before: 160, after: 700 } }),
                            new d.Table({
                                width: { size: 100, type: d.WidthType.PERCENTAGE },
                                layout: d.TableLayoutType.FIXED,
                                borders: noBorders,
                                rows: [new d.TableRow({
                                    children: [
                                        new d.TableCell({
                                            borders: { top: border, right: noBorder, bottom: noBorder, left: noBorder },
                                            margins: { top: 90, right: 180, bottom: 0, left: 0 },
                                            children: [
                                                paragraph(data.preparedByLabel, { bold: true, color: '64748B', size: 14 }),
                                                paragraph(data.preparedBy, { bold: true, size: 16 }),
                                                paragraph(data.hrDepartment, { color: '64748B', size: 14 }),
                                            ],
                                        }),
                                        new d.TableCell({
                                            borders: { top: border, right: noBorder, bottom: noBorder, left: noBorder },
                                            margins: { top: 90, right: 0, bottom: 0, left: 180 },
                                            children: [
                                                paragraph(data.authorizedSignatureLabel, { bold: true, color: '64748B', size: 14 }),
                                                paragraph(' ', { bold: true, size: 16 }),
                                                paragraph(data.authorizedRepresentative, { color: '64748B', size: 14 }),
                                            ],
                                        }),
                                    ],
                                })],
                            }),
                            paragraph(data.footer, {
                                alignment: d.AlignmentType.CENTER,
                                bold: true,
                                color: '64748B',
                                size: 13,
                                spacing: { before: 220, after: 0 },
                            }),
                        ],
                    }],
                });

                const blob = await d.Packer.toBlob(documentFile);
                const url = URL.createObjectURL(blob);
                const download = document.createElement('a');
                download.href = url;
                download.download = data.fileName;
                document.body.appendChild(download);
                download.click();
                download.remove();
                window.setTimeout(() => URL.revokeObjectURL(url), 1000);
            } catch (error) {
                console.error('Salary Certificate Word export failed.', error);
                window.location.href = button.dataset.fallbackUrl;
            } finally {
                button.disabled = false;
                button.innerHTML = originalContent;
                if (window.feather) {
                    window.feather.replace();
                }
            }
        }

        function printSalaryCertificate() {
            printEmployeeProfilePaper('#salary-certificate .employee-salary-certificate-paper', 'employeeSalaryCertificatePrintRoot', 'printing-salary-certificate', 'salaryCertificate');
        }

        function printEmploymentCertificate() {
            printEmployeeProfilePaper('#employment-certificate .employee-employment-certificate-paper', 'employeeEmploymentCertificatePrintRoot', 'printing-employment-certificate', 'employmentCertificate');
        }

        function printLeaveLetter() {
            printEmployeeProfilePaper('#leave-letter .employee-leave-letter-paper', 'employeeLeaveLetterPrintRoot', 'printing-leave-letter', 'leaveLetter');
        }

        function printTimeLeaveLetter() {
            printEmployeeProfilePaper('#time-leave-letter .employee-time-leave-letter-paper', 'employeeTimeLeaveLetterPrintRoot', 'printing-time-leave-letter', 'timeLeaveLetter');
        }

        function printAttendanceDailyReport() {
            printEmployeeProfilePaper('#attendance-daily-report .employee-attendance-daily-report-paper', 'employeeAttendanceDailyReportPrintRoot', 'printing-attendance-daily-report', 'attendanceDailyReport');
        }

        function printResignationLetter() {
            printEmployeeProfilePaper('#resignation-letter .employee-resignation-letter-paper', 'employeeResignationLetterPrintRoot', 'printing-resignation-letter', 'resignationLetter');
        }

        function fillOverviewNote(textareaId, text) {
            const el = document.getElementById(textareaId);
            if (!el) {
                return;
            }
            el.value = text;
            el.focus();
        }

        function employeeGotoTab(tabId) {
            const tabButton = document.querySelector(`[data-bs-target="#${CSS.escape(tabId)}"]`);
            if (tabButton && window.bootstrap?.Tab) {
                bootstrap.Tab.getOrCreateInstance(tabButton).show();
            } else {
                window.location.href = `${window.location.pathname}?tab=${encodeURIComponent(tabId)}`;
                return;
            }
            const activePane = document.querySelector('.tab-content .tab-pane.active');
            if (activePane && tabId === activePane.id) {
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        }

        function initOverviewCharts() {
            if (!window.Chart) {
                return;
            }
            const attendanceData = @json($canViewAttendanceDailyReport ? $overview['attendance']['chart'] : null);
            const attendanceCanvas = document.getElementById('attendanceChart');
            if (attendanceCanvas && attendanceData) {
                new Chart(attendanceCanvas, {
                    type: 'doughnut',
                    data: {
                        labels: attendanceData.labels,
                        datasets: [{
                            data: attendanceData.values,
                            backgroundColor: ['#27ae60', '#f39c12', '#e74c3c', '#3498db'],
                            borderWidth: 0,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '62%',
                        plugins: {
                            legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } },
                        },
                    },
                });
            }
            const performanceData = @json($canViewPerformance ? $overview['performance']['chart'] : null);
            const performanceCanvas = document.getElementById('performanceChart');
            if (performanceCanvas && performanceData && performanceData.labels.length) {
                new Chart(performanceCanvas, {
                    type: 'line',
                    data: {
                        labels: performanceData.labels,
                        datasets: [{
                            data: performanceData.scores,
                            label: 'Score',
                            borderColor: '#7356bf',
                            backgroundColor: 'rgba(115, 86, 191, 0.1)',
                            fill: true,
                            tension: 0.3,
                            pointRadius: 4,
                            pointBackgroundColor: '#7356bf',
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: {
                            y: { beginAtZero: true, suggestedMax: 100 },
                        },
                    },
                });
            }
        }

        initOverviewCharts();

        window.addEventListener('afterprint', cleanupEmployeeCompletePrintRoot);

        document.getElementById('employee360Tabs')?.addEventListener('shown.bs.tab', (event) => {
            const tab = event.target.getAttribute('data-bs-target')?.slice(1);
            if (!tab) return;
            if (tab === 'salary-certificate') fitSalaryCertificatePreview();
            if (tab === 'employment-certificate') fitEmploymentCertificatePreview();

            const url = new URL(window.location.href);
            if (tab === 'overview') {
                url.searchParams.delete('tab');
            } else {
                url.searchParams.set('tab', tab);
            }
            window.history.replaceState(window.history.state, '', url);
        });

        const profileParams = new URLSearchParams(window.location.search);
        const requestedTab = profileParams.get('tab') === 'documents' ? 'personal' : profileParams.get('tab');
        if (requestedTab) {
            const tabButton = document.querySelector(`[data-bs-target="#${CSS.escape(requestedTab)}"]`);
            if (tabButton && window.bootstrap?.Tab) {
                bootstrap.Tab.getOrCreateInstance(tabButton).show();
            }
        }

        if (profileParams.get('auto_print') === '1') {
            setTimeout(() => {
                if (requestedTab === 'leave-letter') {
                    printLeaveLetter();
                } else if (requestedTab === 'time-leave-letter') {
                    printTimeLeaveLetter();
                }
            }, 700);
        }

        @if(old('contract_form_modal'))
            employeeGotoTab('contract-form');
            bootstrap.Modal.getOrCreateInstance(document.getElementById('contractEditModal')).show();
        @endif

        @if(old('complete_profile_modal'))
            const completeTabButton = document.querySelector('[data-bs-target="#complete-form"]');
            if (completeTabButton && window.bootstrap?.Tab) {
                bootstrap.Tab.getOrCreateInstance(completeTabButton).show();
            }
            const completeFormUpdateModal = document.getElementById('completeFormUpdateModal');
            if (completeFormUpdateModal && window.bootstrap?.Modal) {
                bootstrap.Modal.getOrCreateInstance(completeFormUpdateModal).show();
            }
        @endif

        document.addEventListener('shown.bs.modal', () => {
            if (window.feather) feather.replace();
        });
        if (window.feather) feather.replace();
    </script>
    @include('admin.employees.profile.partials.saved-print-forms')
@endsection
