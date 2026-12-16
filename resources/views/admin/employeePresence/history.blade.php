@extends('layouts.master')

@section('title', 'Employee Location History')

@section('main-content')
<section class="content">
    <nav class="page-breadcrumb d-flex justify-content-between align-items-center">
        <ol class="breadcrumb mb-0">
            <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">{{ __('index.dashboard') }}</a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.employee-presence.index') }}">{{ __('employee_presence.title') }}</a></li>
            <li class="breadcrumb-item active">Location history</li>
        </ol>
        <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.employee-presence.index') }}">Presence dashboard</a>
    </nav>

    <div class="card mb-4">
        <div class="card-header"><h5 class="mb-0">Employee location history</h5></div>
        <div class="card-body">
            <form method="GET" action="{{ route('admin.employee-presence.history') }}" class="row g-3 align-items-end">
                <div class="col-md-5">
                    <label class="form-label" for="user_id">Employee</label>
                    <select class="form-select" name="user_id" id="user_id" required>
                        <option value="">Select employee</option>
                        @foreach($users as $user)
                            <option value="{{ $user->id }}" @selected((string)request('user_id') === (string)$user->id)>{{ $user->name }}{{ $user->employee_code ? ' ('.$user->employee_code.')' : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="date_range">{{ __('index.date_range') }}</label>
                    <input class="form-control" type="text" id="date_range" value="{{ $from }} - {{ $to }}" autocomplete="off" readonly>
                    <input type="hidden" name="from" id="from" value="{{ $from }}">
                    <input type="hidden" name="to" id="to" value="{{ $to }}">
                </div>
                <div class="col-md-3"><button class="btn btn-primary">Show history on map</button></div>
            </form>
        </div>
    </div>

    @if($selectedUser)
        @if($points->isEmpty())
            <div class="alert alert-info">No recorded location history for {{ $selectedUser->name }} in this date range. New points are saved after location-history migration is deployed and tracking is active.</div>
        @else
            <div class="alert alert-light border">{{ $points->count() }} location points for {{ $selectedUser->name }} (maximum 5,000 points shown). The map connects recorded points in time order.</div>
            <div class="card mb-4"><div class="card-body p-0"><div id="presenceHistoryMap" style="height: min(68vh, 680px); min-height: 380px;"></div></div></div>
            <div class="card"><div class="card-header"><h5 class="mb-0">Recorded points</h5></div><div class="card-body table-responsive">
                <table class="table table-sm align-middle"><thead><tr><th>Time</th><th>Status</th><th>Distance from branch</th><th>GPS accuracy</th><th>Coordinates</th></tr></thead><tbody>
                @foreach($points->reverse() as $point)
                    <tr><td>{{ $point->recorded_at->timezone(config('app.timezone'))->format('Y-m-d H:i:s') }}</td><td>{{ str_replace('_', ' ', $point->status) }}</td><td>{{ $point->distance_m }}m</td><td>{{ $point->accuracy_m === null ? '—' : $point->accuracy_m.'m' }}</td><td>{{ $point->latitude }}, {{ $point->longitude }}</td></tr>
                @endforeach
                </tbody></table>
            </div></div>
        @endif
    @endif
</section>
@endsection

@if($selectedUser && $points->isNotEmpty())
    @section('styles')
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css">
    @endsection
@endif

@section('scripts')
    <script src="https://cdn.jsdelivr.net/momentjs/latest/moment.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/daterangepicker@4.0.2/daterangepicker.min.js"></script>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/daterangepicker@4.0.2/daterangepicker.css">
    <script>
        $(function () {
            // Use the server's date so "Today" matches the app timezone.
            const today = moment(@json(now()->toDateString()), 'YYYY-MM-DD');
            const lastMonth = today.clone().subtract(1, 'month');

            $('#date_range').daterangepicker({
                startDate: $('#from').val(),
                endDate: $('#to').val(),
                ranges: {
                    @json(__('index.today')): [today.clone(), today.clone()],
                    @json(__('employee_presence.yesterday')): [today.clone().subtract(1, 'day'), today.clone().subtract(1, 'day')],
                    @json(__('index.this_month')): [today.clone().startOf('month'), today.clone().endOf('month')],
                    @json(__('index.last_month')): [lastMonth.clone().startOf('month'), lastMonth.clone().endOf('month')],
                    @json(__('index.this_year')): [today.clone().startOf('year'), today.clone().endOf('year')]
                },
                locale: {
                    format: 'YYYY-MM-DD',
                    applyLabel: @json(__('index.apply')),
                    cancelLabel: @json(__('index.cancel')),
                    customRangeLabel: @json(__('employee_presence.custom_date'))
                }
            }).on('hide.daterangepicker', function (event, picker) {
                $('#from').val(picker.startDate.format('YYYY-MM-DD'));
                $('#to').val(picker.endDate.format('YYYY-MM-DD'));
            });
        });

        // Select2 is loaded after this section, so wait for the page to be ready.
        document.addEventListener('DOMContentLoaded', function () {
            if (!window.jQuery || !window.jQuery.fn.select2) {
                return;
            }

            window.jQuery('#user_id').select2({
                placeholder: 'Search employee by name or code',
                allowClear: true,
                width: '100%'
            }).on('select2:open', function () {
                document.querySelector('.select2-container--open .select2-search__field')?.focus();
            });
        });
    </script>
    @if($selectedUser && $points->isNotEmpty())
        <script src="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js"></script>
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const points = {{ Illuminate\Support\Js::from($points->map(fn ($point) => [
                    'lat' => (float) $point->latitude,
                    'lng' => (float) $point->longitude,
                    'time' => $point->recorded_at->timezone(config('app.timezone'))->format('Y-m-d H:i:s'),
                    'status' => $point->status,
                    'distance' => $point->distance_m,
                    'accuracy' => $point->accuracy_m,
                ])->values()) }};
                const map = L.map('presenceHistoryMap').setView([points[0].lat, points[0].lng], 15);
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    maxZoom: 19,
                    attribution: '&copy; OpenStreetMap contributors'
                }).addTo(map);
                const path = points.map(point => [point.lat, point.lng]);
                L.polyline(path, {color: '#2563eb', weight: 4, opacity: 0.8}).addTo(map);
                points.forEach((point, index) => {
                    const marker = L.circleMarker([point.lat, point.lng], {
                        radius: index === 0 || index === points.length - 1 ? 8 : 5,
                        color: point.status === 'outside' ? '#dc2626' : '#2563eb',
                        fillOpacity: 0.9
                    }).addTo(map);
                    marker.bindPopup(`<strong>${index === 0 ? 'Start · ' : ''}${point.time}</strong><br>Status: ${point.status}<br>Branch distance: ${point.distance ?? '—'}m<br>GPS accuracy: ${point.accuracy ?? '—'}m`);
                });
                map.fitBounds(L.latLngBounds(path), {padding: [24, 24], maxZoom: 16});
                setTimeout(() => map.invalidateSize(), 150);
            });
        </script>
    @endif
@endsection
