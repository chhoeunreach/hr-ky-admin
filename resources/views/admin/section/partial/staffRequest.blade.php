@canany(['view_staff_request_list', 'create_staff_request'])
    @php
        $isStaffRequestSection = request()->routeIs('admin.staff-requests.*');
    @endphp
    <li class="nav-item {{ $isStaffRequestSection ? 'active' : '' }}">
        <a href="{{ route('admin.staff-requests.index') }}"
           data-href="{{ route('admin.staff-requests.index') }}"
           class="nav-link {{ $isStaffRequestSection ? 'active' : '' }}">
            <i class="link-icon" data-feather="clipboard"></i>
            <span class="link-title">{{ __('index.staff_and_budget_requests') }}</span>
        </a>
    </li>
@endcanany
