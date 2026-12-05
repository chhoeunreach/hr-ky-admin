// Battery-balanced live GPS recorder for Go Out (branch route) and Delivery.
//
// Add to the main app's pubspec:  geolocator: ^13.0.0
// Android: ACCESS_FINE_LOCATION, ACCESS_BACKGROUND_LOCATION, FOREGROUND_SERVICE(_LOCATION).
// iOS: NSLocationWhenInUse/AlwaysAndWhenInUseUsageDescription + UIBackgroundModes "location".
//
// How it saves battery and data while still recording every move:
//  * distanceFilter  -> the OS only wakes the app after the phone really moved
//                       (no GPS events at all while standing still);
//  * batching        -> points are buffered and uploaded together (one request
//                       per ~minute instead of one per point; the radio sleeps);
//  * offline buffer  -> failed uploads are kept and retried, with the phone's own
//                       timestamps, so nothing is lost in dead zones;
//  * server config   -> the API returns `tracking_config`, so the balance can be
//                       tuned in the server .env without releasing a new app.
// The server also drops jitter, bad fixes and GPS jumps (App\Support\GpsTrack).
import 'dart:async';
import 'dart:io' show Platform;

import 'package:geolocator/geolocator.dart';

/// Mirrors `tracking_config` from the API (config/tracking.php on the server).
class LiveTrackingConfig {
  const LiveTrackingConfig({
    this.highAccuracy = true,
    this.distanceFilterM = 20,
    this.movingIntervalS = 15,
    this.uploadIntervalS = 60,
    this.uploadBatchSize = 30,
  });

  /// Go Out default; Delivery uploads more often because customers watch live.
  static const goOut = LiveTrackingConfig();
  static const delivery = LiveTrackingConfig(distanceFilterM: 15, movingIntervalS: 8, uploadIntervalS: 15, uploadBatchSize: 10);

  final bool highAccuracy;
  final int distanceFilterM;
  final int movingIntervalS;
  final int uploadIntervalS;
  final int uploadBatchSize;

  factory LiveTrackingConfig.fromJson(Map<String, dynamic>? json, LiveTrackingConfig fallback) {
    if (json == null) return fallback;
    int read(String key, int def) => (json[key] as num?)?.toInt() ?? def;
    return LiveTrackingConfig(
      highAccuracy: (json['accuracy'] ?? 'high') == 'high',
      distanceFilterM: read('distance_filter_m', fallback.distanceFilterM),
      movingIntervalS: read('moving_interval_s', fallback.movingIntervalS),
      uploadIntervalS: read('upload_interval_s', fallback.uploadIntervalS),
      uploadBatchSize: read('upload_batch_size', fallback.uploadBatchSize),
    );
  }

  bool sameStream(LiveTrackingConfig other) =>
      other.highAccuracy == highAccuracy &&
      other.distanceFilterM == distanceFilterM &&
      other.movingIntervalS == movingIntervalS;
}

/// Uploads a batch and returns the API's `tracking_config` (or null).
/// Throw on network/server errors so the batch is kept and retried.
typedef LiveTrackingUpload = Future<Map<String, dynamic>?> Function(List<Map<String, dynamic>> points);

class LiveTrackingRecorder {
  LiveTrackingRecorder({required this.upload, LiveTrackingConfig config = LiveTrackingConfig.goOut})
      : _config = config;

  /// Go Out: POST /api/v1/daily-records/work-records/branch-routes/{routeId}/track-points
  /// `post` is the app's authenticated API client; it returns the decoded JSON body.
  factory LiveTrackingRecorder.goOut(
    String routeId,
    Future<Map<String, dynamic>> Function(String path, Map<String, dynamic> body) post,
  ) =>
      LiveTrackingRecorder(
        config: LiveTrackingConfig.goOut,
        upload: (points) async {
          final res = await post('/api/v1/daily-records/work-records/branch-routes/$routeId/track-points', {'points': points});
          return (res['data'] as Map?)?['tracking_config'] as Map<String, dynamic>?;
        },
      );

  /// Delivery: POST /api/v1/delivery/{id}/ping-location with a `points` batch.
  factory LiveTrackingRecorder.delivery(
    int deliveryId,
    Future<Map<String, dynamic>> Function(String path, Map<String, dynamic> body) post,
  ) =>
      LiveTrackingRecorder(
        config: LiveTrackingConfig.delivery,
        upload: (points) async {
          final res = await post('/api/v1/delivery/$deliveryId/ping-location', {'points': points});
          return (res['data'] as Map?)?['tracking_config'] as Map<String, dynamic>?;
        },
      );

  final LiveTrackingUpload upload;
  LiveTrackingConfig _config;
  StreamSubscription<Position>? _positions;
  Timer? _uploadTimer;
  final List<Map<String, dynamic>> _buffer = [];
  bool _uploading = false;

  /// Points kept while offline; the oldest are dropped beyond this (~8h of driving).
  static const _maxBuffered = 2000;

  bool get isRunning => _positions != null;

  Future<void> start() async {
    if (isRunning) return;
    var permission = await Geolocator.checkPermission();
    if (permission == LocationPermission.denied) {
      permission = await Geolocator.requestPermission();
    }
    if (permission == LocationPermission.denied || permission == LocationPermission.deniedForever) {
      throw StateError('Location permission is required for live tracking.');
    }
    _listen();
    _uploadTimer = Timer.periodic(Duration(seconds: _config.uploadIntervalS), (_) => flush());
  }

  /// Upload what is left; call before submitting the completed / cancelled trip.
  Future<void> stop() async {
    await _positions?.cancel();
    _positions = null;
    _uploadTimer?.cancel();
    _uploadTimer = null;
    await flush();
  }

  Future<void> flush() async {
    if (_uploading || _buffer.isEmpty) return;
    _uploading = true;
    final batch = List<Map<String, dynamic>>.of(_buffer.take(200)); // API accepts up to 200 (delivery) / 500 (Go Out)
    try {
      final serverConfig = await upload(batch);
      _buffer.removeRange(0, batch.length);
      _applyConfig(LiveTrackingConfig.fromJson(serverConfig, _config));
    } catch (_) {
      // Offline or server error: keep the points, retry on the next tick.
    } finally {
      _uploading = false;
    }
    if (_buffer.length >= _config.uploadBatchSize) unawaited(flush());
  }

  void _listen() {
    _positions = Geolocator.getPositionStream(locationSettings: _settings()).listen((p) {
      _buffer.add({
        'recorded_at': p.timestamp.toUtc().toIso8601String(),
        'latitude': p.latitude,
        'longitude': p.longitude,
        'accuracy_meters': p.accuracy, // Go Out
        'accuracy': p.accuracy, // Delivery
        if (p.speed >= 0) 'speed': p.speed,
        if (p.heading >= 0) 'heading': p.heading,
      });
      // Never trim while a batch is in flight: flush() removes that batch by position.
      if (!_uploading && _buffer.length > _maxBuffered) _buffer.removeRange(0, _buffer.length - _maxBuffered);
      if (_buffer.length >= _config.uploadBatchSize) unawaited(flush());
    });
  }

  void _applyConfig(LiveTrackingConfig next) {
    final restartStream = !next.sameStream(_config);
    final restartTimer = next.uploadIntervalS != _config.uploadIntervalS;
    _config = next;
    if (restartStream && _positions != null) {
      _positions!.cancel();
      _listen();
    }
    if (restartTimer && _uploadTimer != null) {
      _uploadTimer!.cancel();
      _uploadTimer = Timer.periodic(Duration(seconds: next.uploadIntervalS), (_) => flush());
    }
  }

  LocationSettings _settings() {
    final accuracy = _config.highAccuracy ? LocationAccuracy.high : LocationAccuracy.medium;
    if (Platform.isAndroid) {
      return AndroidSettings(
        accuracy: accuracy,
        distanceFilter: _config.distanceFilterM,
        intervalDuration: Duration(seconds: _config.movingIntervalS),
        // Keeps recording with the screen off without the OS killing the app.
        foregroundNotificationConfig: const ForegroundNotificationConfig(
          notificationTitle: 'កំពុងតាមដានទីតាំង',
          notificationText: 'កំពុងកត់ត្រាដំណើរការងារ',
          enableWakeLock: false,
        ),
      );
    }
    if (Platform.isIOS) {
      return AppleSettings(
        accuracy: accuracy,
        distanceFilter: _config.distanceFilterM,
        activityType: ActivityType.automotiveNavigation,
        // Not true: iOS would not resume in the background after a long stop.
        // distanceFilter already stops events while parked.
        pauseLocationUpdatesAutomatically: false,
        allowBackgroundLocationUpdates: true,
        showBackgroundLocationIndicator: true,
      );
    }
    return LocationSettings(accuracy: accuracy, distanceFilter: _config.distanceFilterM);
  }
}
