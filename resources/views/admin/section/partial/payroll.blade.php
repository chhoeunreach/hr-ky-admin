@canany(['manage_monthly_rest_days','manage_commission_settings','view_monthly_payroll','view_payroll_list','view_tada_list','view_salary_list','view_advance_salary_list','view_tax_report','view_sell_staff_report','salary_component','salary_group','ssf','pf','bonus','salary_tds','advance_salary_limit','overtime_setting','undertime_setting','payment_method'])
    @php
        $isPayrollSettings = request()->routeIs(
            'admin.salary-components.*',
            'admin.payment-methods.*',
            'admin.salary-groups.*',
            'admin.bonus.*',
            'admin.overtime.*',
            'admin.ssf.*',
            'admin.pf.*',
            'admin.under-time.*',
            'admin.salary-tds.*'
        );

        $isPayrollSection = $isPayrollSettings || request()->routeIs(
            'admin.payroll-dashboard.*',
            'admin.monthly-payroll.*',
            'admin.monthly-rest-days.*',
            'admin.employee-salary.payroll*',
            'admin.employee-salaries.*',
            'admin.advance-salaries.*',
            'admin.tadas.*',
            'admin.payroll.tax-report.*',
            'admin.sell-staff-report.*',
            'admin.commission-settings.*'
        );

        $isPayrollCenter = request()->routeIs('admin.payroll-dashboard.*', 'admin.monthly-payroll.*');
    @endphp
    <li class="nav-item {{ $isPayrollSection ? 'active' : '' }}">
        <a class="nav-link {{ $isPayrollSection ? '' : 'collapsed' }}" data-bs-toggle="collapse"
           href="#payroll"
           data-href="#"
           role="button" aria-expanded="{{ $isPayrollSection ? 'true' : 'false' }}" aria-controls="payroll">
            <i class="link-icon" data-feather="dollar-sign"></i>
            <span class="link-title">{{ __('index.payroll_management') }}</span>
            <i class="link-arrow" data-feather="chevron-down"></i>
        </a>
        <div class="collapse {{ $isPayrollSection ? 'show' : '' }}" id="payroll">
            <ul class="nav sub-menu">

                {{-- Payroll Center: Overview, Current Run, Yearly Summary and History --}}
                @canany(['view_monthly_payroll','view_payroll_list'])
                    <li class="nav-item">
                        <a href="{{ route('admin.payroll-dashboard.index') }}"
                           data-href="{{ route('admin.payroll-dashboard.index') }}"
                           class="nav-link {{ $isPayrollCenter ? 'active' : '' }}">{{ __('index.payroll_center') }}</a>
                    </li>
                @endcanany
                @can('view_payroll_list')
                    <li class="nav-item">
                        <a href="{{ route('admin.employee-salary.payroll') }}"
                           data-href="{{ route('admin.employee-salary.payroll') }}"
                           class="nav-link {{ request()->routeIs('admin.employee-salary.payroll*') ? 'active' : '' }}">{{ __('index.payroll') }}</a>
                    </li>
                @endcan

                {{-- Employee pay --}}
                @can('view_salary_list')
                    <li class="nav-item">
                        <a href="{{ route('admin.employee-salaries.index') }}"
                           data-href="{{ route('admin.employee-salaries.index') }}"
                           class="nav-link {{ request()->routeIs('admin.employee-salaries.*') ? 'active' : '' }}">{{ __('index.employee_salary') }}</a>
                    </li>
                @endcan
                @can('view_advance_salary_list')
                    <li class="nav-item">
                        <a href="{{ route('admin.advance-salaries.index') }}"
                           data-href="{{ route('admin.advance-salaries.index') }}"
                           class="nav-link {{ request()->routeIs('admin.advance-salaries.*') ? 'active' : '' }}">{{ __('index.advance_salary') }}</a>
                    </li>
                @endcan
                @can('view_tada_list')
                    <li class="nav-item">
                        <a href="{{ route('admin.tadas.index') }}"
                           data-href="{{ route('admin.tadas.index') }}"
                           class="nav-link {{ request()->routeIs('admin.tadas.*') ? 'active' : '' }}">{{ __('index.tada') }}</a>
                    </li>
                @endcan
                @can('manage_monthly_rest_days')
                    <li class="nav-item">
                        <a href="{{ route('admin.monthly-rest-days.index') }}"
                           data-href="{{ route('admin.monthly-rest-days.index') }}"
                           class="nav-link {{ request()->routeIs('admin.monthly-rest-days.*') ? 'active' : '' }}">{{ __('rest_days.title') }}</a>
                    </li>
                @endcan

                {{-- Reports --}}
                @can('view_tax_report')
                    <li class="nav-item">
                        <a href="{{ route('admin.payroll.tax-report.index') }}"
                           data-href="{{ route('admin.payroll.tax-report.index') }}"
                           class="nav-link {{ request()->routeIs('admin.payroll.tax-report.*') ? 'active' : '' }}">{{ __('index.tax_report') }}</a>
                    </li>
                @endcan
                @can('view_sell_staff_report')
                    <li class="nav-item">
                        <a href="{{ route('admin.sell-staff-report.index') }}"
                           data-href="{{ route('admin.sell-staff-report.index') }}"
                           class="nav-link {{ request()->routeIs('admin.sell-staff-report.*') ? 'active' : '' }}">{{ __('index.sell_staff_report') }}</a>
                    </li>
                @endcan

                {{-- Configuration --}}
                @can('manage_commission_settings')
                    <li class="nav-item">
                        <a href="{{ route('admin.commission-settings.index') }}"
                           data-href="{{ route('admin.commission-settings.index') }}"
                           class="nav-link {{ request()->routeIs('admin.commission-settings.*') ? 'active' : '' }}">{{ __('commission.title') }}</a>
                    </li>
                @endcan
                @canany(['salary_component','salary_group','ssf','pf','bonus','salary_tds','advance_salary_limit','overtime_setting','undertime_setting','payment_method'])
                    <li class="nav-item">
                        <a href="{{ route('admin.salary-components.index') }}"
                           data-href="{{ route('admin.salary-components.index') }}"
                           class="nav-link {{ $isPayrollSettings ? 'active' : '' }}">{{ __('index.payroll_setting') }}</a>
                    </li>
                @endcanany

            </ul>
        </div>
    </li>
@endcanany
