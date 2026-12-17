@extends('layouts.master')

@section('title', __('index.live_staff_map'))

@section('nav-head', __('index.live_staff_map'))

@section('action', __('index.live_staff_map'))

@section('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css">
    <style>
        .live-map-shell {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 360px;
            gap: 16px;
            min-height: 72vh;
        }

        #staffLiveMap {
            min-height: 72vh;
            border-radius: 8px;
            overflow: hidden;
            background: #eef2f6;
        }

        .live-map-panel {
            min-height: 72vh;
            max-height: 72vh;
            overflow: hidden;
        }

        .live-map-list {
            max-height: calc(72vh - 164px);
            overflow-y: auto;
        }

        .staff-location-item {
            border-bottom: 1px solid rgba(0, 0, 0, .08);
            cursor: pointer;
            transition: background-color .15s ease;
        }

        .staff-location-item:hover,
        .staff-location-item.active {
            background: rgba(15, 118, 110, .08);
        }

        .staff-location-avatar {
            width: 42px;
            height: 42px;
            object-fit: cover;
            flex: 0 0 42px;
        }

        .live-map-empty {
            min-height: 220px;
        }

        .live-map-filter-actions .btn {
            width: auto;
            white-space: nowrap;
        }

        .live-map-marker {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            background: var(--primary-color);
            border: 3px solid #fff;
            box-shadow: 0 8px 20px rgba(0, 0, 0, .28);
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 13px;
        }

        .live-map-marker.outside-zone {
            background: #dc2626;
        }

        @media (max-width: 991.98px) {
            .live-map-shell {
                grid-template-columns: 1fr;
            }

            #staffLiveMap,
            .live-map-panel {
                min-height: 55vh;
                max-height: none;
            }

            .live-map-list {
                max-height: 360px;
            }
        }
    </style>
@endsection

@section('main-content')
    <section class="content">
        @include('admin.section.flash_message')
        @include('admin.employees.common.breadcrumb')

        <div class="card mb-4">
            <div class="card-header">
                <h6 class="card-title mb-0">{{ __('index.select_live_map_date') }}</h6>
            </div>
            <form class="forms-sample card-body pb-0" action="{{ route('admin.live-map') }}" method="get">
                <div class="row align-items-center">
                    @if(count($presenceBranchIds) !== 1 || \App\Helpers\AppHelper::canAccessAllBranches())
                        <div class="col-lg-3 col-md-6 mb-4">
                            <select class="form-select" id="branch_id" name="branch_id" data-branch-switchable="true">
                                <option selected disabled>{{ __('index.select_branch') }}</option>
                                @if(isset($companyDetail))
                                    @foreach($companyDetail->branches()->get() as $branch)
                                        @if(in_array((int) $branch->id, $presenceBranchIds, true))
                                        <option value="{{ $branch->id }}"
                                            {{ (isset($filterData['branch_id']) && (string) $filterData['branch_id'] === (string) $branch->id) ? 'selected' : '' }}>
                                            {{ ucfirst($branch->name) }}
                                        </option>
                                        @endif
                                    @endforeach
                                @endif
                            </select>
                        </div>
                    @endif
                    <div class="col-lg-3 col-md-6 mb-4">
                        <select class="form-select" name="department_id" id="department_id">
                            <option selected disabled>{{ __('index.select_department') }}</option>
                        </select>
                    </div>
                    <div class="col-lg-3 col-md-6 mb-4">
                        <select class="form-select" name="employee_id" id="employee_id">
                            <option selected disabled>{{ __('index.select_employee') }}</option>
                        </select>
                    </div>
                    @if($bsEnabled)
                        <div class="col-lg-3 col-md-6 mb-4">
                            <input type="text"
                                   id="date"
                                   class="form-control nepaliDate"
                                   name="date"
                                   value="{{ $filterData['date'] ?? \App\Helpers\AppHelper::getCurrentDateInBS() }}">
                        </div>
                    @else
                        <div class="col-lg-3 col-md-6 mb-4">
                            <input type="date"
                                   class="form-control"
                                   id="date"
                                   name="date"
                                   value="{{ $filterData['date'] ?? now()->format('Y-m-d') }}">
                        </div>
                    @endif
                    <div class="col-lg-auto col-md-6 d-flex flex-wrap gap-2 live-map-filter-actions mb-4">
                        <button type="submit" class="btn btn-success">
                            {{ __('index.filter') }}
                        </button>
                        <a class="btn btn-primary" href="{{ route('admin.live-map') }}">
                            {{ __('index.reset') }}
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <div class="row row-cols-2 row-cols-md-3 row-cols-xl-5 g-3 mb-3" id="staffStatusFilters" role="group" aria-label="{{ __('employee_presence.status') }}" hidden>
            @foreach (['online' => 'success', 'offline' => 'secondary', 'inside' => 'primary', 'outside' => 'danger', 'work_finished' => 'dark'] as $status => $color)
                <div class="col">
                    <button type="button" class="btn btn-outline-{{ $color }} w-100 text-start h-100" data-staff-status="{{ $status }}" aria-pressed="false">
                        <span>{{ __('employee_presence.'.$status) }}</span>
                        <strong class="d-block fs-4" data-status-count>—</strong>
                    </button>
                </div>
            @endforeach
        </div>

        <p class="small text-muted mb-3" id="staffZoneRules" hidden>
            {{ __('employee_presence.zone_rules', ['accuracy' => \App\Models\EmployeePresenceState::MAX_ZONE_ACCURACY_METERS]) }}
        </p>
        <div class="alert alert-info" id="staffGpsNotice" hidden>{{ __('employee_presence.no_live_gps') }}</div>

        <div class="live-map-shell">
            <div class="card mb-0">
                <div class="card-header d-flex flex-wrap gap-2 align-items-center justify-content-between">
                    <div>
                        <h6 class="card-title mb-1">{{ __('index.live_map') }}</h6>
                        <small class="text-muted" id="staffMapDescription">{{ __('employee_presence.live_map_description') }}</small>
                    </div>
                    <button type="button" class="btn btn-primary btn-sm" id="refreshLiveMap">
                        <i class="link-icon" data-feather="refresh-cw"></i>
                        {{ __('index.refresh') ?? 'Refresh' }}
                    </button>
                </div>
                <div class="card-body p-0">
                    <div id="staffLiveMap"></div>
                </div>
            </div>

            <div class="card live-map-panel mb-0">
                <div class="card-header">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <h6 class="card-title mb-0">{{ __('employee_presence.live_map_staff') }}</h6>
                        <span class="badge bg-primary" id="staffLocationCount">0</span>
                    </div>
                    <input type="search" class="form-control" id="staffLocationSearch" placeholder="{{ __('index.search_staff_branch_dept') }}">
                    <button type="button" class="btn btn-sm btn-outline-secondary mt-2" id="resetStaffStatus" hidden>{{ __('employee_presence.show_all_staff') }}</button>
                    <button type="button" class="btn btn-sm btn-outline-primary mt-2" id="stopFollowingStaff" hidden>{{ __('employee_presence.stop_following') }}</button>
                    <small class="text-muted d-block mt-2" id="liveMapUpdatedAt">{{ __('index.loading_scan_in_pins') }}</small>
                </div>
                <div class="card-body p-0">
                    <div class="live-map-list" id="staffLocationList"></div>
                    <div class="live-map-empty d-none align-items-center justify-content-center text-center p-4" id="staffLocationEmpty">
                        <div>
                            <i class="link-icon text-muted mb-2" data-feather="map-pin"></i>
                            <p class="mb-0 fw-bold">{{ __('employee_presence.no_matching_staff') }}</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection

@php
    $broadcastConfig = [
        'driver' => config('broadcasting.default'),
        'key' => config('broadcasting.connections.pusher.key'),
        'cluster' => env('PUSHER_APP_CLUSTER', 'mt1'),
        'custom_host' => env('PUSHER_HOST'),
        'host' => config('broadcasting.connections.pusher.options.host'),
        'port' => config('broadcasting.connections.pusher.options.port'),
        'scheme' => config('broadcasting.connections.pusher.options.scheme'),
    ];
@endphp

@section('scripts')
    <script src="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js"></script>
    <script src="https://js.pusher.com/8.2.0/pusher.min.js"></script>
    @include('admin.attendance.common.filter_scripts')
    <script>
        const locationsUrl = @json(route('admin.live-map.locations'));
        const broadcastConfig = @json($broadcastConfig);
        const labels = {{ Illuminate\Support\Js::from(__('employee_presence')) }};
        const initialDate = @json($filterData['date'] ?? date('Y-m-d'));
        const todayDate = @json($todayDate);
        const initialEmployeeId = @json($filterData['employee_id'] ?? null);
        const presenceBranchIds = @json($presenceBranchIds);
        const isBsEnabled = {{ \App\Helpers\AppHelper::ifDateInBsEnabled() ? 'true' : 'false' }};
        const fallbackCenter = [11.5564, 104.9282];
        const hasLeaflet = typeof L !== 'undefined';
        const map = hasLeaflet ? L.map('staffLiveMap', {zoomControl: true}).setView(fallbackCenter, 12) : null;
        const markers = new Map();
        const statusFilters = document.getElementById('staffStatusFilters');
        const staffList = document.getElementById('staffLocationList');
        const resetStatus = document.getElementById('resetStaffStatus');
        const stopFollowing = document.getElementById('stopFollowingStaff');
        let allLocations = [];
        let activeMarkerId = null;
        let followingEmployeeId = null;
        let statusFilter = null;
        let isLive = false;
        let fitMapOnRender = true;
        let currentRequest;
        let employeeFilterFallback = initialEmployeeId;
        let realtimeConnected = false;
        let pollCount = 0;

        if (hasLeaflet) {
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; OpenStreetMap contributors'
            }).addTo(map);
        } else {
            document.getElementById('staffLiveMap').innerHTML = `
                <div class="live-map-empty d-flex align-items-center justify-content-center text-center p-4 h-100">
                    <div>
                        <i class="link-icon text-muted mb-2" data-feather="map"></i>
                        <p class="mb-1 fw-bold">មិនអាចបង្ហាញផែនទីបានទេ</p>
                        <small class="text-muted">ទិន្នន័យ GPS បុគ្គលិកនៅតែបង្ហាញក្នុងបញ្ជី។ សូមពិនិត្យការតភ្ជាប់អ៊ីនធឺណិត។</small>
                    </div>
                </div>
            `;
        }

        function selectedFilters() {
            return {
                branch_id: $('#branch_id').val() || null,
                department_id: $('#department_id').val(),
                employee_id: $('#employee_id').val() || employeeFilterFallback,
                date: $('#date').val() || initialDate
            };
        }

        function buildLocationsUrl() {
            const params = new URLSearchParams();
            Object.entries(selectedFilters()).forEach(([key, value]) => {
                if (value) {
                    params.append(key, value);
                }
            });

            return params.toString() ? `${locationsUrl}?${params.toString()}` : locationsUrl;
        }

        function initials(name) {
            return (name || '?')
                .split(' ')
                .filter(Boolean)
                .slice(0, 2)
                .map(part => part[0])
                .join('')
                .toUpperCase();
        }

        function escapeHtml(value) {
            return String(value ?? '').replace(/[&<>"']/g, character => ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            }[character]));
        }

        function markerIcon(location) {
            if (!hasLeaflet) {
                return null;
            }

            return L.divIcon({
                className: '',
                html: `<div class="live-map-marker ${location.presence_status === 'outside' ? 'outside-zone' : ''}">${escapeHtml(initials(location.name))}</div>`,
                iconSize: [34, 34],
                iconAnchor: [17, 17],
                popupAnchor: [0, -18]
            });
        }

        function popupHtml(location) {
            const meta = [location.department, location.branch].filter(Boolean).join(' / ');
            return `
                <div class="d-flex gap-2 align-items-center">
                    <img src="${escapeHtml(location.avatar)}" class="rounded-circle" style="width:36px;height:36px;object-fit:cover" alt="">
                    <div>
                        <strong>${escapeHtml(location.name)}</strong>
                        <div class="text-muted small">${escapeHtml(meta || 'No department')}</div>
                    </div>
                </div>
                <div class="small mt-2">${escapeHtml(location.location_source === 'gps' ? labels.gps_report_at : labels.map_check_in)} · ${escapeHtml(location.last_seen_human || '—')}</div>
                ${location.presence_status ? `<div class="small">${escapeHtml(labels[location.presence_status])}</div>${zoneMeasurements(location)}` : ''}
                <a class="small" target="_blank" rel="noopener" href="${escapeHtml(location.map_url)}">Google Maps</a>
            `;
        }

        function zoneMeasurements(location) {
            if (location.distance_m == null || location.allowed_radius_m == null) return '';
            const accuracy = Number(location.accuracy) > 0 ? `±${escapeHtml(location.accuracy)} m` : '—';
            return `<div class="small text-muted">${escapeHtml(labels.zone_distance)} ≈ ${escapeHtml(location.distance_m)} m · ${escapeHtml(labels.zone_radius)} ${escapeHtml(location.allowed_radius_m)} m · ${escapeHtml(labels.zone_accuracy)} ${accuracy}</div>`;
        }

        function renderMap(locations) {
            if (!map) {
                return;
            }

            const mappableLocations = locations.filter(location => location.has_location);
            const visibleIds = new Set(mappableLocations.map(markerIdFor));

            markers.forEach((marker, markerId) => {
                if (!visibleIds.has(String(markerId))) {
                    map.removeLayer(marker);
                    markers.delete(markerId);
                }
            });

            const bounds = [];
            mappableLocations.forEach(location => {
                const position = [location.latitude, location.longitude];
                const markerId = markerIdFor(location);
                bounds.push(position);

                if (markers.has(markerId)) {
                    markers.get(markerId)
                        .setLatLng(position)
                        .setIcon(markerIcon(location))
                        .setPopupContent(popupHtml(location));
                    return;
                }

                const marker = L.marker(position, {icon: markerIcon(location)})
                    .addTo(map)
                    .bindPopup(popupHtml(location));
                markers.set(markerId, marker);
            });

            const followed = mappableLocations.find(location => String(location.employee_id) === followingEmployeeId && location.presence_status === 'outside');
            if (followed) {
                map.panTo(markers.get(markerIdFor(followed)).getLatLng());
            } else if (fitMapOnRender && bounds.length === 1) {
                map.setView(bounds[0], 15);
            } else if (fitMapOnRender && bounds.length > 1) {
                map.fitBounds(bounds, {padding: [40, 40], maxZoom: 16});
            }
            if (bounds.length) fitMapOnRender = false;
        }

        function markerIdFor(location) {
            return isLive ? `employee-${location.employee_id}` : `attendance-${location.attendance_id}`;
        }

        function matchesStatus(location, status) {
            if (status === 'online') return location.is_online;
            if (status === 'offline') return !location.is_online;
            if (status === 'work_finished') return location.work_status === 'work_finished';
            return location.presence_status === status;
        }

        function staffItem(location) {
            const meta = [location.department, location.branch].filter(Boolean).join(' / ');
            const itemId = markerIdFor(location);
            const activeClass = activeMarkerId === itemId ? ' active' : '';
            const zoneOrWorkStatus = location.presence_status || location.work_status;
            const locationText = location.has_location
                ? `${location.location_source === 'gps' ? '' : `${labels.map_check_in} · `}${location.latitude.toFixed(6)}, ${location.longitude.toFixed(6)}`
                : '';
            const badgeClass = location.has_location ? 'bg-light text-dark' : 'bg-warning text-dark';
            const connectionBadge = location.is_online ? 'bg-success' : 'bg-secondary';
            const zoneBadge = {
                inside: 'bg-primary', outside: 'bg-danger', unknown: 'bg-warning text-dark', work_finished: 'bg-dark text-white',
            }[zoneOrWorkStatus] || 'bg-light text-dark';
            const isFollowed = String(location.employee_id) === followingEmployeeId;

            return `
                <div class="staff-location-item p-3${activeClass}" data-attendance-id="${itemId}">
                    <div class="d-flex gap-3">
                        <img src="${escapeHtml(location.avatar)}" class="rounded-circle staff-location-avatar" alt="">
                        <div class="min-w-0 flex-grow-1">
                            <div class="d-flex align-items-start justify-content-between gap-2">
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <strong class="text-truncate">${escapeHtml(location.name)}</strong>
                                    ${isLive ? `<span class="badge ${connectionBadge}">${escapeHtml(labels[location.is_online ? 'online' : 'offline'])}</span>
                                    <span class="badge ${zoneBadge}">${escapeHtml(labels[zoneOrWorkStatus] || labels.map_no_gps)}</span>` : ''}
                                </div>
                                <span class="badge ${badgeClass}">${escapeHtml(location.last_seen_human || '-')}</span>
                            </div>
                            <div class="text-muted small text-truncate">${escapeHtml(meta || 'No department')}</div>
                            ${!isLive ? `<div class="text-muted small">${escapeHtml(location.attendance_date || '—')}</div>` : ''}
                            <div class="text-muted small">${escapeHtml(locationText)}</div>
                            ${isLive ? zoneMeasurements(location) : ''}
                            ${map && location.presence_status === 'outside' && location.has_location
                                ? `<button class="btn btn-sm btn-outline-danger mt-2" type="button" data-follow-employee="${location.employee_id}" aria-pressed="${isFollowed}">${escapeHtml(labels[isFollowed ? 'following' : 'follow_live'])}</button>` : ''}
                        </div>
                    </div>
                </div>
            `;
        }

        function renderList() {
            const search = document.getElementById('staffLocationSearch').value.toLowerCase().trim();
            const matching = allLocations.filter(location => {
                return [location.name, location.branch, location.department, location.email, location.phone]
                    .filter(Boolean)
                    .join(' ')
                    .toLowerCase()
                    .includes(search);
            });
            if (followingEmployeeId && !allLocations.some(location => String(location.employee_id) === followingEmployeeId && location.presence_status === 'outside')) {
                followingEmployeeId = null;
            }
            statusFilters.hidden = !isLive;
            document.getElementById('staffZoneRules').hidden = !isLive;
            document.getElementById('staffGpsNotice').hidden = !isLive || matching.length === 0 || matching.some(location => location.presence_status);
            statusFilters.querySelectorAll('[data-staff-status]').forEach(button => {
                const status = button.dataset.staffStatus;
                button.setAttribute('aria-pressed', String(status === statusFilter));
                button.classList.toggle('active', status === statusFilter);
                button.querySelector('[data-status-count]').textContent = matching.filter(location => matchesStatus(location, status)).length;
            });
            resetStatus.hidden = !statusFilter;
            stopFollowing.hidden = !followingEmployeeId;
            const filtered = statusFilter ? matching.filter(location => matchesStatus(location, statusFilter)) : matching;

            staffList.innerHTML = filtered.map(staffItem).join('');
            document.getElementById('staffLocationCount').textContent = filtered.length;
            document.getElementById('staffLocationEmpty').classList.toggle('d-none', filtered.length !== 0);
            document.getElementById('staffLocationEmpty').classList.toggle('d-flex', filtered.length === 0);
            renderMap(filtered);
        }

        function mergeLocation(location) {
            const index = allLocations.findIndex(item => String(item.employee_id) === String(location.employee_id));
            if (index < 0) return;

            const current = allLocations[index];
            if (Date.parse(location.last_seen_at) < Date.parse(current.last_seen_at)) return;
            if (current.work_status === 'work_finished' && String(current.attendance_id) === String(location.attendance_id)) return;
            allLocations[index] = {
                ...current,
                ...location,
            };
            renderList();
        }

        async function loadLocations() {
            currentRequest?.abort();
            const request = new AbortController();
            currentRequest = request;
            try {
                const response = await fetch(buildLocationsUrl(), {
                    headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
                    credentials: 'same-origin',
                    signal: request.signal,
                });
                const payload = await response.json();
                if (request.signal.aborted) return;

                if (!payload.success) {
                    throw new Error(payload.message || 'Unable to load live employee locations.');
                }

                isLive = payload.is_live;
                if (!isLive) statusFilter = null;
                allLocations = payload.locations || [];
                document.getElementById('staffMapDescription').textContent = isLive ? labels.live_map_description : labels.map_history_description;
                document.getElementById('liveMapUpdatedAt').textContent = `Updated ${new Date(payload.updated_at).toLocaleString()} for ${selectedFilters().date}`;
                renderList();
            } catch (error) {
                if (!request.signal.aborted) document.getElementById('liveMapUpdatedAt').textContent = error.message;
            }
        }

        staffList.addEventListener('click', function (event) {
            const item = event.target.closest('.staff-location-item');
            if (!item) {
                return;
            }

            const followButton = event.target.closest('[data-follow-employee]');
            const requestedEmployee = followButton?.dataset.followEmployee;
            followingEmployeeId = requestedEmployee && requestedEmployee !== followingEmployeeId ? requestedEmployee : null;
            activeMarkerId = item.dataset.attendanceId;
            const marker = markers.get(activeMarkerId);
            if (marker && map) {
                map.setView(marker.getLatLng(), 16);
                marker.openPopup();
            } else {
                document.getElementById('liveMapUpdatedAt').textContent = labels.map_no_gps;
            }
            renderList();
        });

        function filterByStatus(status) {
            statusFilter = status;
            followingEmployeeId = null;
            fitMapOnRender = true;
            renderList();
        }

        statusFilters.addEventListener('click', event => {
            const button = event.target.closest('[data-staff-status]');
            if (button) filterByStatus(button.dataset.staffStatus === statusFilter ? null : button.dataset.staffStatus);
        });
        resetStatus.addEventListener('click', () => filterByStatus(null));
        stopFollowing.addEventListener('click', () => {
            followingEmployeeId = null;
            renderList();
        });

        document.getElementById('staffLocationSearch').addEventListener('input', () => {
            fitMapOnRender = !followingEmployeeId;
            renderList();
        });
        document.getElementById('refreshLiveMap').addEventListener('click', loadLocations);
        $('#branch_id').on('change', function () {
            employeeFilterFallback = null;
        });
        $('#department_id').on('change', function () {
            employeeFilterFallback = null;
            fitMapOnRender = true;
            loadLocations();
        });
        $('#employee_id').on('change', function () {
            employeeFilterFallback = null;
            fitMapOnRender = true;
            loadLocations();
        });
        $('#date').on('change', () => {
            fitMapOnRender = true;
            loadLocations();
        });

        if (isBsEnabled) {
            $('.nepaliDate').nepaliDatePicker({
                language: "english",
                dateFormat: "YYYY-MM-DD",
                ndpYear: true,
                ndpMonth: true,
                ndpYearCount: 20,
                disableAfter: "2089-12-30",
            });
        }

        function initializeRealtime() {
            if (!window.Pusher || !broadcastConfig.key || broadcastConfig.driver === 'null') {
                document.getElementById('liveMapUpdatedAt').textContent = 'Realtime WebSocket is not configured. Polling is active.';
                return;
            }

            const options = {
                cluster: broadcastConfig.cluster || 'mt1',
                forceTLS: broadcastConfig.scheme === 'https',
                authEndpoint: '{{ url('/broadcasting/auth') }}',
                auth: {
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    }
                }
            };

            if (broadcastConfig.custom_host) {
                options.wsHost = broadcastConfig.custom_host;
                options.wsPort = Number(broadcastConfig.port || 80);
                options.wssPort = Number(broadcastConfig.port || 443);
                options.enabledTransports = ['ws', 'wss'];
            }

            const pusher = new Pusher(broadcastConfig.key, options);
            pusher.connection.bind('state_change', function (state) {
                realtimeConnected = state.current === 'connected';
                if (realtimeConnected) loadLocations();
            });

            presenceBranchIds.forEach(branchId => {
                pusher.subscribe(`private-presence.locations.${branchId}`)
                    .bind('PresenceLocationUpdated', function (location) {
                        const filters = selectedFilters();
                        if (!isLive || filters.date !== todayDate) return;
                        if (filters.employee_id && String(filters.employee_id) !== String(location.employee_id)) return;
                        if (filters.branch_id && String(filters.branch_id) !== String(location.branch_id)) return;
                        if (filters.department_id && String(filters.department_id) !== String(location.department_id)) return;
                        mergeLocation(location);
                    });
            });
        }

        setTimeout(loadLocations, 300);
        initializeRealtime();
        setInterval(() => {
            if (document.visibilityState !== 'visible') return;
            pollCount++;
            if (realtimeConnected && pollCount % 2 !== 0) return;
            loadLocations();
        }, 30000);
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible') loadLocations();
        });
    </script>
@endsection
