# Digital HR Mobile Flutter Client Modules

The main app is in the sibling `hrky-flutter` repository. This directory contains drop-in modular screens, widgets, and API clients in `lib/` for direct integration.

---

## 1. Store Phone & SIM Directory (`lib/store_phone_module.dart`)

Empowers employees and managers to look up branch phone numbers and view their assigned physical SIM cards and eSIMs:

- **Screen:** `StorePhoneDirectoryScreen(baseUrl: '...', authToken: '...')`
- **Tab 1: My SIM Cards (`GET /api/my-sim-cards`)**
  - Displays the active SIM cards assigned to the current authenticated employee.
  - Shows slot name (`SIM 1`, `SIM 2`, `eSIM`), operator badge (Smart, Cellcard, Metfone), purpose, linked hardware device, and ICCID.
- **Tab 2: Store Phone Directory (`GET /api/store-phone-numbers`)**
  - Full company directory with live search query (`?search=...`) and operator filter chips (`?operator=smart`).
  - One-tap dialer integration via `url_launcher` (`tel:`).
  - One-tap copy to clipboard.

---

## 2. Enterprise Company Documents (`lib/company_documents_module.dart`)

Allows employees and management to access official company documents, rules, compliance licenses, and view expiration warnings:

- **Screen:** `CompanyDocumentsScreen(baseUrl: '...', authToken: '...')`
- **Endpoints:**
  - `GET /api/v1/company-documents/alerts`: Fetches expired count and expiring-soon count (displayed in the top warning banner).
  - `GET /api/v1/company-documents?category=...`: Filterable document list with validity dates, document numbers, and one-tap download/open file launcher.

---

## 3. Payday Queue & QR Attendance (`lib/hr_queue_module.dart`)

Enables digital queue management during payroll disbursement and QR attendance:

- **Employee queue flow:**
  1. Employee scans the session QR from the home scanner.
  2. The app calls `POST /api/v1/payroll-queue/join` with the session token.
  3. The `PayrollQueueTicketDialog` polls `GET /api/v1/payroll-queue/ticket/{ticketId}` for real-time queue position and serving counter calling.
- **QR attendance in and out:**
  - Generate a fresh employee pass with `POST /api/v1/hr-queue/qr/generate`.
  - Use `HrAttendanceScannerScreen` to scan IN or OUT with GPS attached to `POST /api/v1/hr-queue/queue/scan`.

---

## Dependencies (for `pubspec.yaml` in Flutter app)

```yaml
dependencies:
  flutter:
    sdk: flutter
  http: ^1.2.0
  url_launcher: ^6.3.0
  qr_flutter: ^4.1.0
  mobile_scanner: ^5.1.0
```

---

## 4. Live GPS Tracking for Go Out & Delivery (`lib/live_tracking_module.dart`)

Records every movement of a Go Out trip or a delivery while balancing battery and mobile data. Requires `geolocator: ^13.0.0`.

```dart
// Go Out: start after the trip is created, stop before submitting completed/cancelled.
final tracker = LiveTrackingRecorder.goOut(routeId, api.postJson);
await tracker.start();
...
await tracker.stop(); // uploads the remaining points

// Delivery
final tracker = LiveTrackingRecorder.delivery(deliveryId, api.postJson);
```

- **Distance filter**: the OS only reports a new point after real movement (default 20 m Go Out, 15 m Delivery), so a parked phone uses almost no GPS.
- **Batch upload**: points are buffered and sent together (Go Out every 60 s / 30 points, Delivery every 15 s / 10 points) instead of one request per point.
- **Offline safe**: failed uploads stay in memory (up to 2,000 points) and are retried with the phone's own timestamps.
- **Server-tuned**: `tracking_config` returned by the APIs (`GET /api/employees/active-branch-route`, `GET /api/v1/delivery/active`, and every upload) updates the settings live. Tune them in the server `.env` (`TRACKING_*`, see `config/tracking.php`) without releasing a new app.
- **Server cleaning**: the server removes GPS jitter, fixes worse than 100 m and impossible jumps, and keeps the full trip (long trips are thinned, never cut).
