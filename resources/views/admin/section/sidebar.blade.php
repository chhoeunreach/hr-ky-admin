    <!-- sidebar -->
    <nav class="sidebar">
        <div class="sidebar-header">
            <a href="{{route('admin.dashboard')}}" class="sidebar-brand">
                @php
                    $companyLogo = \App\Helpers\AppHelper::getCompanyLogo();

                    $useMark = str_ends_with((string) $companyLogo, 'dhr-logo-01.png');
                @endphp
                <img src="{{ asset($useMark ? 'assets/images/hrms-mark.png' : \App\Models\Company::UPLOAD_PATH.$companyLogo) }}" alt="{{ $useMark ? '' : config('app.name') }}">
                @if($useMark)
                    <strong class="hr-wordmark">HRMS</strong>
                @endif
            </a>
            <button type="button" class="sidebar-toggler not-active" aria-label="Toggle sidebar">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="3"/><path d="M10 4v16"/></svg>
            </button>
        </div>

        <div class="sidebar-body">
            <ul class="nav sidebar-menu">
                {{-- Dashboard --}}
                @include('admin.section.partial.dashboard')

                {{-- I. Core HR --}}
                <li class="nav-item nav-category">{{ __('index.core_hr') }}</li>
                @include('admin.section.partial.company')
                @include('admin.section.partial.companyDocuments')
                @include('admin.section.partial.user')
                @include('admin.section.partial.userManagement')

                {{-- II. Time & Attendance --}}
                <li class="nav-item nav-category">{{ __('index.time_and_attendance') }}</li>
                @include('admin.section.partial.attendance')
                @include('admin.section.partial.shiftManagement')
                @include('admin.section.partial.leave')

                {{-- III. Payroll & Finance --}}
                <li class="nav-item nav-category">{{ __('index.payroll_and_finance') }}</li>
                @include('admin.section.partial.payroll')
                @include('admin.section.partial.payroll-queue')
                @include('admin.section.partial.staffRequest')

                {{-- IV. Talent & Performance --}}
                <li class="nav-item nav-category">{{ __('index.talent_and_performance') }}</li>
                @include('admin.section.partial.staffEvaluation')
                @include('admin.section.partial.trainingManagement')
                @include('admin.section.partial.certificateManagement')
                @include('admin.section.partial.hrAdminSetup')

                {{-- V. Operations & Engagement --}}
                <li class="nav-item nav-category">{{ __('index.operations_and_assets') }}</li>
                @include('admin.daily-records.menu')
                @include('admin.section.partial.projectManagement')
                @include('admin.section.partial.assetManagement')
                @include('admin.section.partial.repairManagement')
                @include('admin.section.partial.notice')
                @include('admin.section.partial.event')
                @include('admin.section.partial.team-meeting')
                @include('admin.section.partial.community')
                @include('admin.section.partial.link')
                @include('admin.section.partial.ticket')

                {{-- VI. System & Settings --}}
                <li class="nav-item nav-category">{{ __('index.system_and_settings') }}</li>
                @include('admin.section.partial.attendanceMethod')
                @include('admin.section.partial.mobileTool')
                @include('admin.section.partial.staticPageContent')
                @include('admin.section.partial.setting')
            </ul>
        </div>
    </nav>
    <!-- partial -->
