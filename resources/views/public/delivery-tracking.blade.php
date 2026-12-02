<!DOCTYPE html>
<html lang="km">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>តាមដានការដឹកជញ្ជូន (Live Delivery Tracking) | {{ $delivery->tracking_code }}</title>
    
    <!-- Leaflet CSS -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin=""/>
    <!-- Google Fonts (Kantumruy Pro & Plus Jakarta Sans) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Kantumruy+Pro:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        html {
            width: 100%;
            height: 100%;
            height: 100dvh;
        }
        body {
            font-family: 'Kantumruy Pro', 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background-color: #f8fafc;
            color: #1e293b;
            height: 100vh;
            height: 100dvh;
            min-height: 100%;
            width: 100%;
            overflow: hidden;
            position: relative;
        }
        #map {
            position: fixed;
            inset: 0;
            width: 100%;
            height: 100vh;
            height: 100dvh;
            z-index: 1;
        }

        /* Top Header Bar */
        .top-bar {
            position: absolute;
            top: max(12px, env(safe-area-inset-top));
            left: max(12px, env(safe-area-inset-left));
            right: max(12px, env(safe-area-inset-right));
            gap: 8px;
            z-index: 1000;
            display: flex;
            justify-content: space-between;
            align-items: center;
            pointer-events: none;
        }
        .brand-badge {
            pointer-events: auto;
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            padding: 8px 16px;
            border-radius: 999px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
            display: flex;
            align-items: center;
            gap: 8px;
            font-weight: 700;
            font-size: 14px;
            color: #0f172a;
            border: 1px solid rgba(226, 232, 240, 0.8);
        }
        .brand-logo-dot {
            width: 10px;
            height: 10px;
            background-color: #059669;
            border-radius: 50%;
            display: inline-block;
            box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.2);
            animation: pulse-dot 1.8s infinite;
        }
        @keyframes pulse-dot {
            0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(5, 150, 105, 0.5); }
            70% { transform: scale(1); box-shadow: 0 0 0 8px rgba(5, 150, 105, 0); }
            100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(5, 150, 105, 0); }
        }

        .status-pill {
            pointer-events: auto;
            background: #0284c7;
            color: white;
            font-weight: 600;
            font-size: 13px;
            padding: 8px 16px;
            border-radius: 999px;
            box-shadow: 0 4px 15px rgba(2, 132, 199, 0.3);
            display: flex;
            align-items: center;
            gap: 6px;
            transition: all 0.3s ease;
        }
        .status-pill.delivered {
            background: #059669;
            box-shadow: 0 4px 15px rgba(5, 150, 105, 0.3);
        }
        .status-pill.cancelled {
            background: #dc2626;
            box-shadow: 0 4px 15px rgba(220, 38, 38, 0.3);
        }

        /* Re-center floating button */
        .recenter-btn {
            position: absolute;
            bottom: calc(var(--card-height, 270px) + max(24px, env(safe-area-inset-bottom)) + 12px);
            right: max(12px, env(safe-area-inset-right));
            z-index: 999;
            width: 44px;
            height: 44px;
            background: white;
            border-radius: 50%;
            border: 1px solid #e2e8f0;
            box-shadow: 0 4px 12px rgba(0,0,0,0.12);
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            font-size: 20px;
            color: #1e293b;
            transition: transform 0.2s;
        }
        .recenter-btn:active {
            transform: scale(0.92);
        }

        /* Bottom Floating Card */
        .bottom-card {
            position: absolute;
            bottom: max(12px, env(safe-area-inset-bottom));
            left: max(12px, env(safe-area-inset-left));
            right: max(12px, env(safe-area-inset-right));
            max-width: 520px;
            max-height: 64vh;
            max-height: min(64dvh, 560px);
            overflow-y: auto;
            overscroll-behavior: contain;
            -webkit-overflow-scrolling: touch;
            margin: 0 auto;
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(12px);
            border-radius: 24px;
            padding: clamp(12px, 3vw, 20px);
            box-shadow: 0 10px 35px rgba(0, 0, 0, 0.15);
            z-index: 1000;
            border: 1px solid rgba(226, 232, 240, 0.9);
            transition: all 0.3s ease;
        }

        /* Stepper progress */
        .stepper-container {
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: relative;
            margin-bottom: 16px;
            padding: 0 8px;
        }
        .stepper-line-bg {
            position: absolute;
            top: 14px;
            left: 24px;
            right: 24px;
            height: 3px;
            background: #e2e8f0;
            z-index: 1;
        }
        .stepper-line-fill {
            position: absolute;
            top: 14px;
            left: 24px;
            height: 3px;
            background: #059669;
            z-index: 2;
            transition: width 0.4s ease;
        }
        .step-node {
            position: relative;
            z-index: 3;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 4px;
        }
        .step-circle {
            width: 28px;
            height: 28px;
            border-radius: 50%;
            background: white;
            border: 3px solid #cbd5e1;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 11px;
            font-weight: 700;
            color: #64748b;
            transition: all 0.3s ease;
        }
        .step-node.active .step-circle {
            border-color: #059669;
            background: #059669;
            color: white;
            box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.2);
        }
        .step-node.completed .step-circle {
            border-color: #059669;
            background: #059669;
            color: white;
        }
        .step-label {
            font-size: 11px;
            font-weight: 600;
            color: #64748b;
            white-space: nowrap;
        }
        .step-node.active .step-label {
            color: #059669;
            font-weight: 700;
        }

        .route-metrics {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 8px;
            margin: 8px 0 12px;
        }
        .route-metric {
            min-width: 0;
            padding: 10px 7px;
            border-radius: 14px;
            text-align: center;
            background: #eff6ff;
        }
        .route-metric:nth-child(2) { background: #ecfdf5; }
        .route-metric:nth-child(3) { background: #fff1f2; }
        .route-metric-label {
            display: block;
            color: #64748b;
            font-size: 10px;
            line-height: 1.35;
        }
        .route-metric-value {
            display: block;
            margin-top: 3px;
            color: #0f172a;
            font: 800 18px 'Plus Jakarta Sans', sans-serif;
            white-space: nowrap;
        }
        .route-metric-note {
            margin: -4px 0 10px;
            color: #64748b;
            font-size: 10px;
            text-align: center;
        }
        .map-legend {
            position: absolute;
            left: max(12px, env(safe-area-inset-left));
            bottom: calc(var(--card-height, 270px) + max(24px, env(safe-area-inset-bottom)) + 12px);
            z-index: 999;
            display: flex;
            gap: 8px;
            padding: 8px 10px;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            background: rgba(255,255,255,.96);
            box-shadow: 0 4px 12px rgba(15,23,42,.12);
            font-size: 10px;
        }
        .legend-item { display: flex; align-items: center; gap: 4px; white-space: nowrap; }
        .legend-dot { width: 10px; height: 10px; border-radius: 50%; }
        .legend-start { background: #16a34a; }
        .legend-driver { background: #2563eb; }
        .legend-destination { background: #ef4444; }

        /* Driver card row */
        .driver-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 12px 0;
            border-top: 1px solid #f1f5f9;
            border-bottom: 1px solid #f1f5f9;
            margin-bottom: 14px;
        }
        .driver-info {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .driver-avatar {
            width: 48px;
            height: 48px;
            border-radius: 50%;
            background: #e2e8f0;
            object-fit: cover;
            border: 2px solid #059669;
        }
        .driver-avatar-fallback {
            width: 48px;
            height: 48px;
            border-radius: 50%;
            background: #ecfdf5;
            color: #059669;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
            border: 2px solid #a7f3d0;
        }
        .driver-name {
            font-weight: 700;
            font-size: 15px;
            color: #0f172a;
        }
        .driver-sub {
            font-size: 12px;
            color: #64748b;
        }
        .action-call-btn {
            background: #059669;
            color: white;
            padding: 10px 16px;
            border-radius: 12px;
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 6px;
            box-shadow: 0 4px 10px rgba(5, 150, 105, 0.25);
            transition: all 0.2s;
        }
        .action-call-btn:active {
            transform: scale(0.95);
        }

        /* Order Info details */
        .order-meta-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            font-size: 12px;
        }
        .meta-item {
            display: flex;
            flex-direction: column;
            gap: 2px;
        }
        .meta-label {
            color: #94a3b8;
            font-size: 11px;
            font-weight: 500;
        }
        .meta-value {
            color: #1e293b;
            font-weight: 600;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .address-box {
            grid-column: span 2;
            background: #f8fafc;
            border-radius: 8px;
            padding: 8px 10px;
            display: flex;
            align-items: flex-start;
            gap: 8px;
            border: 1px solid #f1f5f9;
        }
        .address-text {
            font-size: 12px;
            color: #334155;
            line-height: 1.4;
        }

        /* Custom Leaflet Marker Icons */
        .driver-marker-icon {
            background: #059669;
            border: 3px solid white;
            border-radius: 50%;
            width: 44px;
            height: 44px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.3);
            transition: transform 0.3s ease;
        }
        .dest-marker-icon {
            background: #ef4444;
            border: 3px solid white;
            border-radius: 50%;
            width: 38px;
            height: 38px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.3);
        }
        .origin-marker-icon {
            background: #3b82f6;
            border: 3px solid white;
            border-radius: 50%;
            width: 36px;
            height: 36px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.3);
        }

        /* Delivered Modal */
        .modal-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(15, 23, 42, 0.6);
            backdrop-filter: blur(6px);
            z-index: 2000;
            align-items: center;
            justify-content: center;
            padding: max(16px, env(safe-area-inset-top)) max(16px, env(safe-area-inset-right)) max(16px, env(safe-area-inset-bottom)) max(16px, env(safe-area-inset-left));
        }
        .modal-card {
            background: white;
            border-radius: 24px;
            padding: 24px;
            max-width: 400px;
            width: 100%;
            max-height: calc(100vh - env(safe-area-inset-top) - env(safe-area-inset-bottom) - 32px);
            max-height: calc(100dvh - env(safe-area-inset-top) - env(safe-area-inset-bottom) - 32px);
            overflow-y: auto;
            text-align: center;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.2);
            animation: popIn 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275);
        }
        @keyframes popIn {
            from { transform: scale(0.85); opacity: 0; }
            to { transform: scale(1); opacity: 1; }
        }
        .modal-icon {
            width: 64px;
            height: 64px;
            background: #ecfdf5;
            color: #059669;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 32px;
            margin-bottom: 12px;
        }
        .proof-img {
            width: 100%;
            max-height: 180px;
            object-fit: cover;
            border-radius: 12px;
            margin: 12px 0;
            border: 1px solid #e2e8f0;
        }

        @media (max-width: 480px) {
            .top-bar { gap: 6px; }
            .brand-badge {
                min-width: 0;
                max-width: 46%;
                padding: 7px 10px;
                gap: 6px;
                font-size: 11px;
                overflow: hidden;
                white-space: nowrap;
            }
            .brand-logo-dot { flex: 0 0 8px; width: 8px; height: 8px; }
            .brand-badge span:last-child,
            .status-pill span:last-child {
                min-width: 0;
                overflow: hidden;
                text-overflow: ellipsis;
                white-space: nowrap;
            }
            .status-pill {
                min-width: 0;
                max-width: 48%;
                padding: 7px 10px;
                font-size: 11px;
                overflow: hidden;
                white-space: nowrap;
                text-overflow: ellipsis;
            }
            .bottom-card {
                max-height: 64vh;
                max-height: min(64dvh, 560px);
                padding: 13px;
                border-radius: 18px;
            }
            .stepper-container { padding: 0 2px; margin-bottom: 12px; }
            .step-label { font-size: 9px; }
            .driver-row { gap: 8px; margin-bottom: 10px; }
            .route-metric { padding: 8px 4px; }
            .route-metric-value { font-size: 15px; }
            .map-legend { gap: 5px; padding: 7px; font-size: 9px; }
            .driver-info { min-width: 0; gap: 8px; }
            .driver-name, .driver-sub { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
            .action-call-btn { flex: 0 0 auto; padding: 8px 10px; font-size: 12px; }
            .order-meta-grid { gap: 8px; font-size: 11px; }
            .recenter-btn { width: 40px; height: 40px; }
            .modal-card { padding: 20px 16px; border-radius: 20px; }
        }

        @media (max-height: 600px) {
            .bottom-card { max-height: 46vh; max-height: 46dvh; }
        }
    </style>
</head>
<body>

    <!-- Leaflet Map Container -->
    <div id="map"></div>

    <!-- Top Floating Header -->
    <div class="top-bar">
        <div class="brand-badge">
            <span class="brand-logo-dot"></span>
            <span>KNEAYERNG DELIVERY</span>
        </div>
        <div class="status-pill {{ $delivery->status === 'delivered' ? 'delivered' : ($delivery->status === 'cancelled' ? 'cancelled' : '') }}" id="statusPill">
            <span id="statusIcon">{{ $delivery->status === 'delivered' ? '✅' : '🛵' }}</span>
            <span id="statusText">{{ $delivery->status_label }}</span>
        </div>
    </div>

    <!-- Recenter Map Button -->
    <button class="recenter-btn" onclick="fitDeliveryBounds()" title="បង្ហាញទាំងស្រុង">
        🎯
    </button>
    <div class="map-legend" aria-label="សញ្ញាផែនទី">
        <span class="legend-item"><i class="legend-dot legend-start"></i>A ចេញ</span>
        <span class="legend-item"><i class="legend-dot legend-driver"></i>B អ្នកដឹក</span>
        <span class="legend-item"><i class="legend-dot legend-destination"></i>C គោលដៅ</span>
    </div>

    <!-- Bottom Tracking Info Card -->
    <div class="bottom-card">
        <!-- Compact status; map and distance metrics show route progress. -->
        <div class="stepper-container" style="display:none">
            <div class="stepper-line-bg"></div>
            <div class="stepper-line-fill" id="stepperLineFill" style="width: 33%;"></div>
            
            <div class="step-node completed" id="step1">
                <div class="step-circle">1</div>
                <div class="step-label">រៀបចំ</div>
            </div>
            <div class="step-node {{ in_array($delivery->status, ['in_transit', 'arrived', 'delivered']) ? 'completed' : ($delivery->status === 'pending' ? 'active' : '') }}" id="step2">
                <div class="step-circle">2</div>
                <div class="step-label">ចេញដំណើរ</div>
            </div>
            <div class="step-node {{ in_array($delivery->status, ['arrived', 'delivered']) ? 'completed' : ($delivery->status === 'in_transit' ? 'active' : '') }}" id="step3">
                <div class="step-circle">3</div>
                <div class="step-label">មកដល់</div>
            </div>
            <div class="step-node {{ $delivery->status === 'delivered' ? 'active completed' : '' }}" id="step4">
                <div class="step-circle">4</div>
                <div class="step-label">បានប្រគល់</div>
            </div>
        </div>

        <!-- Driver Info Row -->
        <div class="driver-row">
            <div class="driver-info">
                @if($delivery->driver_selfie_url)
                    <img src="{{ $delivery->driver_selfie_url }}" alt="Driver Selfie" class="driver-avatar" style="border: 2px solid #059669;">
                @elseif($delivery->user && $delivery->user->avatar_url)
                    <img src="{{ $delivery->user->avatar_url }}" alt="Driver" class="driver-avatar">
                @else
                    <div class="driver-avatar-fallback">🛵</div>
                @endif
                <div>
                    <div class="driver-name" id="driverName">{{ $delivery->user?->name ?? 'អ្នកដឹកជញ្ជូន' }}</div>
                    <div class="driver-sub" id="driverSpeedDuration">
                        {{ $delivery->delivery_type === 'branch' ? '🏢 ដឹកអីវ៉ាន់ផ្ទេរតាមសាខា' : ($delivery->is_active ? 'កំពុងធ្វើដំណើរជិតដល់ហើយ' : 'ការដឹកជញ្ជូនត្រូវបានបញ្ចប់') }}
                    </div>
                    <div class="driver-sub" id="locationUpdatedAt" aria-live="polite">
                        កំពុងពិនិត្យទីតាំងថ្មី...
                    </div>
                </div>
            </div>
            @if($delivery->user && $delivery->user->phone)
                <a href="tel:{{ $delivery->user->phone }}" class="action-call-btn">
                    <span>📞</span>
                    <span>ទូរស័ព្ទ</span>
                </a>
            @endif
        </div>

        <div class="route-metrics" aria-label="ចម្ងាយការដឹកជញ្ជូន">
            <div class="route-metric">
                <span class="route-metric-label">បានធ្វើដំណើរ</span>
                <strong class="route-metric-value" id="travelledDistance">— km</strong>
            </div>
            <div class="route-metric">
                <span class="route-metric-label">ទៅគោលដៅ</span>
                <strong class="route-metric-value" id="remainingDistance">— km</strong>
            </div>
            <div class="route-metric">
                <span class="route-metric-label">ពេលប៉ាន់ស្មាន</span>
                <strong class="route-metric-value" id="estimatedArrival">—</strong>
            </div>
        </div>
        <div class="route-metric-note">ចម្ងាយទៅគោលដៅគិតតាមបន្ទាត់ត្រង់ · ពេលវេលាជាការប៉ាន់ស្មាន</div>

        @if($delivery->product_photo_urls && count($delivery->product_photo_urls) > 0)
        <!-- Product / Parcel Photos Thumbnails -->
        <div style="margin-bottom: 12px;">
            <div style="font-size: 11px; font-weight: 600; color: #64748b; margin-bottom: 6px;">📦 រូបថតកញ្ចប់ទំនិញ (Package Photos):</div>
            <div style="display: flex; gap: 8px; overflow-x: auto; padding-bottom: 4px;">
                @foreach($delivery->product_photo_urls as $photoUrl)
                    <a href="{{ $photoUrl }}" target="_blank" style="display: block;">
                        <img src="{{ $photoUrl }}" alt="Product" style="width: 54px; height: 54px; border-radius: 8px; object-fit: cover; border: 1.5px solid #cbd5e1;">
                    </a>
                @endforeach
            </div>
        </div>
        @endif

        <!-- Order & Recipient Metadata -->
        <div class="order-meta-grid">
            <div class="meta-item">
                <span class="meta-label">លេខវិក្កយបត្រ (Invoice)</span>
                <span class="meta-value">{{ $delivery->invoice_number ?: $delivery->tracking_code }}</span>
            </div>
            <div class="meta-item">
                <span class="meta-label">អ្នកទទួល (Recipient)</span>
                <span class="meta-value">{{ $delivery->customer_name }}</span>
            </div>
            <div class="address-box">
                <span>📍</span>
                <span class="address-text">{{ $delivery->destination_address ?: 'ទីតាំងអតិថិជន' }}</span>
            </div>
        </div>
    </div>

    <!-- Completed Celebration Modal -->
    <div class="modal-overlay" id="deliveredModal">
        <div class="modal-card">
            <div class="modal-icon">🎉</div>
            <h3 style="font-size: 20px; font-weight: 700; margin-bottom: 6px; color: #0f172a;">ទំនិញត្រូវបានប្រគល់រួចរាល់!</h3>
            <p style="font-size: 13px; color: #64748b; margin-bottom: 12px;">សូមអរគុណសម្រាប់ការប្រើប្រាស់សេវាកម្មរបស់យើងខ្ញុំ។</p>
            <div id="proofContainer"></div>
            <button onclick="document.getElementById('deliveredModal').style.display='none'" style="width: 100%; padding: 12px; background: #059669; color: white; border: none; border-radius: 12px; font-weight: 600; cursor: pointer; font-size: 14px;">
                យល់ព្រម
            </button>
        </div>
    </div>

    <!-- Leaflet JS -->
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>

    <script>
        // Delivery data from server
        const token = "{{ $delivery->tracking_token }}";
        const initialStatus = "{{ $delivery->status }}";
        
        // Coordinates
        let driverLat = {{ $delivery->current_latitude ?? ($delivery->origin_latitude ?? 11.5564) }};
        let driverLng = {{ $delivery->current_longitude ?? ($delivery->origin_longitude ?? 104.9282) }};
        const destLat = {{ $delivery->destination_latitude ?? 'null' }};
        const destLng = {{ $delivery->destination_longitude ?? 'null' }};
        const originLat = {{ $delivery->origin_latitude ?? 'null' }};
        const originLng = {{ $delivery->origin_longitude ?? 'null' }};

        // Initialize Map
        const map = L.map('map', {
            zoomControl: false,
            attributionControl: false
        }).setView([driverLat, driverLng], 15);

        const bottomCard = document.querySelector('.bottom-card');
        const syncMobileLayout = () => {
            if (bottomCard) {
                document.documentElement.style.setProperty('--card-height', `${bottomCard.getBoundingClientRect().height}px`);
            }
            map.invalidateSize({ pan: false });
        };
        if (bottomCard && 'ResizeObserver' in window) {
            new ResizeObserver(syncMobileLayout).observe(bottomCard);
        }
        window.addEventListener('resize', syncMobileLayout, { passive: true });
        window.addEventListener('orientationchange', () => setTimeout(syncMobileLayout, 150), { passive: true });
        requestAnimationFrame(syncMobileLayout);

        // Add OpenStreetMap tiles
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
        }).addTo(map);

        // Custom HTML Marker Icons
        const driverIcon = L.divIcon({
            className: 'driver-marker-wrapper',
            html: '<div class="driver-marker-icon" id="driverPinIcon">🛵<small style="position:absolute;right:-7px;bottom:-7px;background:#2563eb;color:#fff;border:2px solid #fff;border-radius:50%;width:18px;height:18px;font:700 10px sans-serif;display:grid;place-items:center">B</small></div>',
            iconSize: [44, 44],
            iconAnchor: [22, 22]
        });

        const destIcon = L.divIcon({
            className: 'dest-marker-wrapper',
            html: '<div class="dest-marker-icon">C</div>',
            iconSize: [38, 38],
            iconAnchor: [19, 19]
        });

        const originIcon = L.divIcon({
            className: 'origin-marker-wrapper',
            html: '<div class="origin-marker-icon">A</div>',
            iconSize: [36, 36],
            iconAnchor: [18, 18]
        });

        // Add Markers
        let driverMarker = L.marker([driverLat, driverLng], { icon: driverIcon }).addTo(map);
        let destMarker = null;
        let originMarker = null;
        const locationHistory = @json($locationHistory);
        const routePoints = locationHistory
            .map(point => [Number(point.latitude), Number(point.longitude)])
            .filter(point => Number.isFinite(point[0]) && Number.isFinite(point[1]));
        let lastHistoryTimestamp = locationHistory.length
            ? locationHistory[locationHistory.length - 1].recorded_at
            : null;

        if (destLat && destLng) {
            destMarker = L.marker([destLat, destLng], { icon: destIcon }).addTo(map);
        }

        if (originLat && originLng) {
            originMarker = L.marker([originLat, originLng], { icon: originIcon }).addTo(map);
        }

        // A→B is the recorded GPS breadcrumb. B→C is a dashed direction line;
        // distance-to-destination is labelled straight-line until a routing
        // provider is configured for road distance and traffic-aware ETA.
        const travelledLine = L.polyline([], {
            color: '#2563eb', weight: 5, opacity: 0.9,
            lineCap: 'round', lineJoin: 'round'
        }).addTo(map);
        const remainingLine = L.polyline([], {
            color: '#2563eb', weight: 4, opacity: 0.8, dashArray: '8, 8'
        }).addTo(map);

        function distanceMeters(a, b) {
            const toRad = value => value * Math.PI / 180;
            const dLat = toRad(b[0] - a[0]);
            const dLng = toRad(b[1] - a[1]);
            const lat1 = toRad(a[0]);
            const lat2 = toRad(b[0]);
            const h = Math.sin(dLat / 2) ** 2 +
                Math.cos(lat1) * Math.cos(lat2) * Math.sin(dLng / 2) ** 2;
            return 6371000 * 2 * Math.atan2(Math.sqrt(h), Math.sqrt(1 - h));
        }

        function updateRouteLine() {
            const current = [driverLat, driverLng];
            const driven = [];
            if (originLat !== null && originLng !== null) driven.push([originLat, originLng]);
            driven.push(...routePoints);
            if (!driven.length || distanceMeters(driven[driven.length - 1], current) > 5) {
                driven.push(current);
            }
            travelledLine.setLatLngs(driven);
            let remaining = null;
            if (destLat !== null && destLng !== null) {
                remainingLine.setLatLngs([current, [destLat, destLng]]);
                remaining = distanceMeters(current, [destLat, destLng]);
                document.getElementById('remainingDistance').innerText =
                    remaining >= 1000 ? '~' + (remaining / 1000).toFixed(1) + ' km' : '~' + Math.round(remaining) + ' m';
            } else {
                remainingLine.setLatLngs([]);
                document.getElementById('remainingDistance').innerText = '—';
            }
            let travelled = 0;
            for (let i = 1; i < driven.length; i++) travelled += distanceMeters(driven[i - 1], driven[i]);
            document.getElementById('travelledDistance').innerText = (travelled / 1000).toFixed(1) + ' km';
            const speedMps = Number(window.currentDeliverySpeed || 0);
            const eta = speedMps > 1 && remaining !== null
                ? Math.ceil(remaining / Math.max(speedMps * 0.7, 1) / 60)
                : 0;
            document.getElementById('estimatedArrival').innerText = eta > 0 ? '~' + eta + ' នាទី' : 'កំពុងគណនា';
        }
        updateRouteLine();

        // Fit map bounds to show both Driver and Destination
        function fitDeliveryBounds() {
            const markers = [];
            if (driverMarker) markers.push(driverMarker.getLatLng());
            if (destMarker) markers.push(destMarker.getLatLng());
            if (originMarker) markers.push(originMarker.getLatLng());

            if (markers.length > 1) {
                const bounds = L.latLngBounds(markers);
                map.fitBounds(bounds, { padding: [60, 60], maxZoom: 17 });
            } else {
                map.setView([driverLat, driverLng], 16);
            }
        }
        fitDeliveryBounds();

        // Update Stepper Line & Active Nodes
        function updateStepper(status) {
            const lineFill = document.getElementById('stepperLineFill');
            const step2 = document.getElementById('step2');
            const step3 = document.getElementById('step3');
            const step4 = document.getElementById('step4');

            if (status === 'pending') {
                lineFill.style.width = '10%';
                step2.className = 'step-node active';
                step3.className = 'step-node';
                step4.className = 'step-node';
            } else if (status === 'in_transit') {
                lineFill.style.width = '45%';
                step2.className = 'step-node completed';
                step3.className = 'step-node active';
                step4.className = 'step-node';
            } else if (status === 'arrived') {
                lineFill.style.width = '75%';
                step2.className = 'step-node completed';
                step3.className = 'step-node completed';
                step4.className = 'step-node active';
            } else if (status === 'delivered') {
                lineFill.style.width = '100%';
                step2.className = 'step-node completed';
                step3.className = 'step-node completed';
                step4.className = 'step-node active completed';
            }
        }

        // Live Polling every 5 seconds
        let pollingInterval = null;
        let isPolling = false;
        let isDeliveredShown = initialStatus === 'delivered';

        function pollLiveTracking() {
            if (isPolling) return;
            isPolling = true;
            fetch(`/api/v1/delivery/public-track/${token}`, {
                cache: 'no-store',
                headers: { 'Cache-Control': 'no-cache' }
            })
                .then(res => res.json())
                .then(res => {
                    if (!res.status || !res.data) return;
                    const d = res.data;

                    // Update coordinates if changed
                    if (d.current_latitude !== null && d.current_latitude !== undefined &&
                        d.current_longitude !== null && d.current_longitude !== undefined) {
                        driverLat = parseFloat(d.current_latitude);
                        driverLng = parseFloat(d.current_longitude);
                        driverMarker.setLatLng([driverLat, driverLng]);
                        if (d.last_ping_at && d.last_ping_at !== lastHistoryTimestamp) {
                            const nextPoint = [driverLat, driverLng];
                            const lastPoint = routePoints.length
                                ? routePoints[routePoints.length - 1]
                                : (originLat !== null && originLng !== null ? [originLat, originLng] : null);
                            if (!lastPoint || distanceMeters(lastPoint, nextPoint) >= 5) {
                                routePoints.push(nextPoint);
                                lastHistoryTimestamp = d.last_ping_at;
                            }
                        }
                        window.currentDeliverySpeed = d.speed;
                        updateRouteLine();
                    }

                    const locationUpdatedAt = document.getElementById('locationUpdatedAt');
                    if (locationUpdatedAt) {
                        if (d.last_ping_at) {
                            const pingTime = new Date(d.last_ping_at);
                            const secondsAgo = Math.max(0, Math.floor((Date.now() - pingTime.getTime()) / 1000));
                            const age = secondsAgo < 60
                                ? `${secondsAgo} វិនាទីមុន`
                                : `${Math.floor(secondsAgo / 60)} នាទីមុន`;
                            locationUpdatedAt.innerText = secondsAgo > 120
                                ? `មិនទាន់មានទីតាំងថ្មី (ទីតាំងចុងក្រោយ៖ ${age})`
                                : `ទីតាំង update៖ ${age}`;
                        } else if (d.delivery_status === 'delivered') {
                            locationUpdatedAt.innerText = 'ការតាមដានទីតាំងអតិថិជនបានបញ្ចប់';
                        } else {
                            locationUpdatedAt.innerText = 'កំពុងរង់ចាំទីតាំងថ្មីពីអ្នកដឹក';
                        }
                    }

                    // Rotate driver icon if heading available
                    if (d.heading !== null && d.heading !== undefined) {
                        const pinEl = document.getElementById('driverPinIcon');
                        if (pinEl) pinEl.style.transform = `rotate(${d.heading}deg)`;
                    }

                    // Update status label
                    const statusText = document.getElementById('statusText');
                    const statusPill = document.getElementById('statusPill');
                    if (statusText) statusText.innerText = d.status_label;

                    updateStepper(d.delivery_status);

                    if (d.delivery_status === 'delivered') {
                        statusPill.className = 'status-pill delivered';
                        document.getElementById('statusIcon').innerText = '✅';
                        document.getElementById('driverSpeedDuration').innerText = 'បានប្រគល់ជូនត្រឹមត្រូវ';

                        if (!isDeliveredShown) {
                            isDeliveredShown = true;
                            if (d.proof_photo_url) {
                                document.getElementById('proofContainer').innerHTML = 
                                    `<img src="${d.proof_photo_url}" class="proof-img" alt="Proof of delivery">`;
                            }
                            document.getElementById('deliveredModal').style.display = 'flex';
                        }
                        // Stop polling when finished
                        clearInterval(pollingInterval);
                    } else if (d.delivery_status === 'cancelled') {
                        statusPill.className = 'status-pill cancelled';
                        document.getElementById('statusIcon').innerText = '❌';
                        clearInterval(pollingInterval);
                    }
                })
                .catch(err => {
                    console.log('Tracking update check:', err);
                })
                .finally(() => {
                    isPolling = false;
                });
        }

        if (initialStatus !== 'delivered' && initialStatus !== 'cancelled') {
            pollLiveTracking();
            pollingInterval = setInterval(pollLiveTracking, 5000);
        }
    </script>
</body>
</html>
