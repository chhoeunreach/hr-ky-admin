<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ __('employee_presence.employee_title') }}</title>
    <link rel="stylesheet" href="{{ asset('assets/vendors/core/core.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/style.css') }}">
    <style>
        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f4f7fb;
        }

        .tracking-card {
            width: min(520px, calc(100vw - 32px));
            border-radius: 8px;
        }

        .tracking-status {
            min-height: 112px;
        }
    </style>
</head>
<body>
<div class="card tracking-card">
    <div class="card-header">
        <h5 class="mb-1">{{ __('employee_presence.employee_title') }}</h5>
        <small class="text-muted">{{ __('employee_presence.employee_browser_note') }}</small>
    </div>
    <div class="card-body">
        <div class="alert alert-info" role="note">{{ __('employee_presence.employee_disclosure') }}</div>
        <div class="tracking-status border rounded p-3 mb-3">
            <p class="fw-bold mb-1" id="trackingState">{{ __('employee_presence.ready_status') }}</p>
            <div class="text-muted small" id="trackingDetail">{{ __('employee_presence.employee_browser_note') }}</div>
        </div>

        <div class="d-flex gap-2 mb-4">
            <button type="button" class="btn btn-primary" id="startMission">{{ __('employee_presence.start_mission') }}</button>
            <button type="button" class="btn btn-outline-secondary" id="stopMission" hidden>{{ __('employee_presence.stop_mission') }}</button>
        </div>

        <div class="row g-3 small text-muted">
            <div class="col-6">
                <span class="d-block">{{ __('employee_presence.latitude') }}</span>
                <strong class="text-dark" id="latitudeValue">-</strong>
            </div>
            <div class="col-6">
                <span class="d-block">{{ __('employee_presence.longitude') }}</span>
                <strong class="text-dark" id="longitudeValue">-</strong>
            </div>
            <div class="col-6">
                <span class="d-block">{{ __('employee_presence.zone_accuracy') }}</span>
                <strong class="text-dark" id="accuracyValue">-</strong>
            </div>
            <div class="col-6">
                <span class="d-block">{{ __('employee_presence.last_seen') }}</span>
                <strong class="text-dark" id="lastSentValue">-</strong>
            </div>
        </div>
    </div>
</div>

<script>
    const updateUrl = @json(route('track-location.update'));
    const trackingEndsAt = Date.parse(@json($trackingEndsAt));
    const workWindowMessage = {{ Illuminate\Support\Js::from(__('employee_presence.required_work_window')) }};
    const messages = {{ Illuminate\Support\Js::from(__('employee_presence')) }};
    const userId = @json(auth()->id());
    const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    const minimumSendInterval = 5000;
    const forceSendInterval = 30000;
    const minimumMovementMeters = 10;
    let lastSentAt = 0;
    let lastSentPosition = null;
    let watchId = null;
    let batteryLevel = null;

    const state = document.getElementById('trackingState');
    const detail = document.getElementById('trackingDetail');
    const latitudeValue = document.getElementById('latitudeValue');
    const longitudeValue = document.getElementById('longitudeValue');
    const accuracyValue = document.getElementById('accuracyValue');
    const lastSentValue = document.getElementById('lastSentValue');
    const startButton = document.getElementById('startMission');
    const stopButton = document.getElementById('stopMission');

    if (navigator.getBattery) {
        navigator.getBattery().then(function (battery) {
            batteryLevel = Math.round(battery.level * 100);
        }).catch(function () {
            batteryLevel = null;
        });
    }

    function updateText(position) {
        latitudeValue.textContent = position.coords.latitude.toFixed(7);
        longitudeValue.textContent = position.coords.longitude.toFixed(7);
        accuracyValue.textContent = `${Math.round(position.coords.accuracy)} m`;
    }

    function toRadians(value) {
        return value * (Math.PI / 180);
    }

    function distanceInMeters(from, to) {
        if (!from || !to) {
            return Number.POSITIVE_INFINITY;
        }

        const earthRadius = 6371000;
        const latitudeDelta = toRadians(to.latitude - from.latitude);
        const longitudeDelta = toRadians(to.longitude - from.longitude);
        const latitudeA = toRadians(from.latitude);
        const latitudeB = toRadians(to.latitude);

        const haversine = Math.sin(latitudeDelta / 2) * Math.sin(latitudeDelta / 2) +
            Math.cos(latitudeA) * Math.cos(latitudeB) *
            Math.sin(longitudeDelta / 2) * Math.sin(longitudeDelta / 2);

        return earthRadius * 2 * Math.atan2(Math.sqrt(haversine), Math.sqrt(1 - haversine));
    }

    function shouldSend(position) {
        const now = Date.now();
        const currentPosition = {
            latitude: position.coords.latitude,
            longitude: position.coords.longitude
        };
        const movedDistance = distanceInMeters(lastSentPosition, currentPosition);

        if (!lastSentAt) {
            return true;
        }

        if (now - lastSentAt >= forceSendInterval) {
            return true;
        }

        if (now - lastSentAt < minimumSendInterval) {
            return false;
        }

        return movedDistance >= minimumMovementMeters;
    }

    async function sendLocation(position) {
        if (watchId === null || Date.now() >= trackingEndsAt) {
            stopTracking();
            return;
        }
        updateText(position);

        if (!shouldSend(position)) {
            state.textContent = messages.inside_employee;
            detail.textContent = messages.waiting_for_movement;
            return;
        }

        state.textContent = messages.location_sending;

        try {
            const response = await fetch(updateUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({
                    user_id: userId,
                    latitude: position.coords.latitude,
                    longitude: position.coords.longitude,
                    accuracy: position.coords.accuracy,
                    battery_level: batteryLevel,
                    device_name: navigator.userAgent
                })
            });

            if (response.status === 401 || response.status === 403) {
                stopTracking();
                return;
            }
            const payload = await response.json();
            if (!response.ok || !payload.success) {
                throw new Error(payload.message || 'Unable to update location.');
            }

            lastSentAt = Date.now();
            lastSentPosition = {
                latitude: position.coords.latitude,
                longitude: position.coords.longitude
            };
            state.textContent = messages.inside_employee;
            detail.textContent = `${messages.location_sent} ±${Math.round(position.coords.accuracy)} m`;
            lastSentValue.textContent = new Date().toLocaleTimeString();
        } catch (error) {
            state.textContent = messages.location_unavailable;
            detail.textContent = error.message;
        }
    }

    function handleError(error) {
        state.textContent = messages.location_permission_needed;
        detail.textContent = error.message || messages.location_unavailable;
        if (watchId !== null) navigator.geolocation.clearWatch(watchId);
        watchId = null;
        stopButton.hidden = true;
        startButton.hidden = false;
    }

    function stopTracking(message = messages.location_paused) {
        if (watchId !== null) navigator.geolocation.clearWatch(watchId);
        watchId = null;
        stopButton.hidden = true;
        startButton.hidden = Date.now() >= trackingEndsAt;
        state.textContent = Date.now() >= trackingEndsAt ? messages.work_finished : message;
        detail.textContent = Date.now() >= trackingEndsAt ? workWindowMessage : message;
    }

    function startTracking() {
        if (!navigator.geolocation) {
            handleError({message: messages.location_unavailable});
            return;
        }
        if (Date.now() >= trackingEndsAt) {
            stopTracking();
            return;
        }
        if (watchId !== null) navigator.geolocation.clearWatch(watchId);
        watchId = navigator.geolocation.watchPosition(sendLocation, handleError, {
            enableHighAccuracy: true,
            maximumAge: 5000,
            timeout: 10000
        });
        state.textContent = messages.location_sending;
        detail.textContent = workWindowMessage;
        startButton.hidden = true;
        stopButton.hidden = false;
    }

    startButton.addEventListener('click', startTracking);
    stopButton.addEventListener('click', () => stopTracking());

    if (Number.isFinite(trackingEndsAt)) {
        setTimeout(stopTracking, Math.max(0, trackingEndsAt - Date.now()));
    }

    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState !== 'visible' || watchId === null || Date.now() >= trackingEndsAt) {
            return;
        }

        navigator.geolocation.getCurrentPosition(sendLocation, handleError, {
            enableHighAccuracy: true,
            maximumAge: 0,
            timeout: 10000
        });
    });
</script>
</body>
</html>
