import 'package:flutter/services.dart';

/// What the location service does with its uploads.
enum TrackerMode {
  /// The field test (docs/PHASE7_PLAN.md 3.1): a GET to an open health address, numbers kept in a journal.
  test,

  /// `POST /courier/locations` with the shift's ingest token (wave K3).
  ingest,
}

/// What the Kotlin service is started with. It knows nothing else of the session (only the ingest token).
class TrackerStart {
  const TrackerStart({
    required this.mode,
    required this.url,
    this.token,
    this.activeDelivery = false,
    this.trackIdle = true,
    this.keepActive = false,
    this.label = '',
    this.attempt = '',
  });

  final TrackerMode mode;

  /// The health address ([TrackerMode.test]) or the full address of `/courier/locations`.
  final String url;

  /// The ingest token; `null` in the field test.
  final String? token;

  /// A delivery is on its way (`accepted` … `at_customer`): the active sampling (10 s, 25 m).
  final bool activeDelivery;

  /// The store's `track_idle` setting: off means no points without a delivery.
  final bool trackIdle;

  /// Field test only: the service never leaves the active regime (a stop at a crossing must not thin the fixes of
  /// a walking row).
  final bool keepActive;

  /// Field test only: the row of the table and the attempt this run measures. The service writes both into the
  /// journal's `start` line, so a journal is never read as another scenario.
  final String label;
  final String attempt;

  Map<String, Object?> toMap() => <String, Object?>{
    'mode': mode.name,
    'url': url,
    'token': token,
    'activeDelivery': activeDelivery,
    'trackIdle': trackIdle,
    'keepActive': keepActive,
    'label': label,
    'attempt': attempt,
  };
}

/// The answer to [LocationTracker.start].
enum TrackerStartResult {
  /// The service was asked to start (it is in the foreground within a moment).
  started,

  /// Location permission is not granted.
  permission,

  /// Only "approximate" location is granted (Android 12+): every fix would be too coarse to keep.
  permissionCoarse,

  /// Location is switched off on the phone.
  locationOff,

  /// The system refused: the app was not visible (Android 12+ does not start a foreground service from the
  /// background).
  notAllowed,

  /// A wrong configuration: a bug in the caller, or a field test in a build without an `https://` address.
  config,

  /// No service on this platform (tests, a desktop run).
  unsupported,
}

/// Why the service last stopped by itself (`lastStop` of [TrackerStatus]).
abstract final class TrackerStop {
  static const String user = 'user';
  static const String shiftEnded = 'shift_ended';
  static const String ingestInvalid = 'ingest_invalid';
  static const String permission = 'permission';
  static const String refused = 'refused';

  /// A field test nobody stopped ended by itself after a few hours.
  static const String expired = 'expired';
}

/// A snapshot of the service. Never a coordinate.
class TrackerStatus {
  const TrackerStatus({
    this.running = false,
    this.wanted = false,
    this.mode,
    this.source,
    this.regime,
    this.buffered = 0,
    this.lastFixAt,
    this.lastUploadAt,
    this.lastStatus,
    this.lastStop,
    this.rev,
    this.permission = false,
    this.permissionCoarse = false,
    this.locationEnabled = false,
  });

  factory TrackerStatus.fromMap(Map<Object?, Object?> map) {
    DateTime? time(Object? ms) =>
        ms is int ? DateTime.fromMillisecondsSinceEpoch(ms) : null;
    return TrackerStatus(
      running: map['running'] == true,
      wanted: map['wanted'] == true,
      mode: map['mode'] as String?,
      source: map['source'] as String?,
      regime: map['regime'] as String?,
      buffered: (map['buffered'] as int?) ?? 0,
      lastFixAt: time(map['lastFixAt']),
      lastUploadAt: time(map['lastUploadAt']),
      lastStatus: map['lastStatus'] as int?,
      lastStop: map['lastStop'] as String?,
      rev: map['rev'] as String?,
      permission: map['permission'] == true,
      permissionCoarse: map['permissionCoarse'] == true,
      locationEnabled: map['locationEnabled'] == true,
    );
  }

  /// The service is alive in this process.
  final bool running;

  /// Tracking was started and not stopped: when [running] is false the system killed the service, and it comes back
  /// when the app is opened.
  final bool wanted;
  final String? mode;

  /// `fused` (Google Play services) or `manager` (the platform provider).
  final String? source;

  /// `active`, `idle`, `paused` or `silent`.
  final String? regime;

  /// Points waiting in the phone's buffer.
  final int buffered;
  final DateTime? lastFixAt;
  final DateTime? lastUploadAt;

  /// HTTP status of the last upload; 0 when there was no answer.
  final int? lastStatus;

  /// One of [TrackerStop].
  final String? lastStop;

  /// The `rev` of the last upload's answer (wave K3: a change means "ask the server what is new").
  final String? rev;

  /// Precise location is granted.
  final bool permission;

  /// Only "approximate" location is granted.
  final bool permissionCoarse;
  final bool locationEnabled;

  /// Tracking was asked for, the service is gone, and it cannot come back by itself: the permission was taken
  /// away ("only this time" ends when the app is closed) or location was switched off.
  bool get stuck => wanted && !running && (!permission || !locationEnabled);
}

/// Facts about the phone for the field test's report and for error context.
class DeviceFacts {
  const DeviceFacts({
    this.manufacturer = '',
    this.model = '',
    this.sdk = 0,
    this.release = '',
    this.batteryUnrestricted = false,
    this.powerSave = false,
  });

  factory DeviceFacts.fromMap(Map<Object?, Object?> map) => DeviceFacts(
    manufacturer: (map['manufacturer'] as String?) ?? '',
    model: (map['model'] as String?) ?? '',
    sdk: (map['sdk'] as int?) ?? 0,
    release: (map['release'] as String?) ?? '',
    batteryUnrestricted: map['batteryUnrestricted'] == true,
    powerSave: map['powerSave'] == true,
  );

  final String manufacturer;
  final String model;

  /// Android API level.
  final int sdk;

  /// Android version as the phone names it (`14`).
  final String release;

  /// The app is exempt from battery optimisation (the courier chose "unrestricted").
  final bool batteryUnrestricted;

  /// Battery saver is on.
  final bool powerSave;

  /// `Xiaomi Redmi Note 12`.
  String get name => '$manufacturer $model'.trim();
}

/// The app's side of the location service. Android: [MethodChannelLocationTracker] over the Kotlin service
/// (`android/app/src/main/kotlin/uz/rizqim/courier/LocationService.kt`). iOS (stage 7B) will be another
/// implementation; tests use `FakeLocationTracker`.
abstract class LocationTracker {
  /// Starts the service, or gives a running one a new configuration. Call it only from a visible screen.
  Future<TrackerStartResult> start(TrackerStart config);

  Future<void> stop();

  Future<TrackerStatus> status();

  /// The field test's journal as the service wrote it (`track/EventLog.kt` documents the lines).
  Future<String> fieldTestLog();

  /// Empties the journal (and the point buffer, when the service is not running).
  Future<void> clearFieldTest();

  Future<DeviceFacts> device();

  /// Opens the system's share sheet with [text]. False when nothing can take it.
  Future<bool> share(String text, {String? subject});

  /// Opens the system's battery optimisation page (REQUEST_IGNORE_BATTERY_OPTIMIZATIONS is not declared: the
  /// courier changes the setting there themselves).
  Future<bool> openBatterySettings();
}

class MethodChannelLocationTracker implements LocationTracker {
  const MethodChannelLocationTracker([
    this._channel = const MethodChannel('uz.rizqim.courier/tracker'),
  ]);

  final MethodChannel _channel;

  @override
  Future<TrackerStartResult> start(TrackerStart config) async {
    try {
      final String? refusal = await _channel.invokeMethod<String>(
        'start',
        config.toMap(),
      );
      return switch (refusal) {
        null => TrackerStartResult.started,
        'permission' => TrackerStartResult.permission,
        'permission_coarse' => TrackerStartResult.permissionCoarse,
        'location_off' => TrackerStartResult.locationOff,
        'not_allowed' => TrackerStartResult.notAllowed,
        _ => TrackerStartResult.config,
      };
    } on MissingPluginException {
      return TrackerStartResult.unsupported;
    } on PlatformException {
      return TrackerStartResult.notAllowed;
    }
  }

  @override
  Future<void> stop() => _quiet<void>('stop');

  @override
  Future<TrackerStatus> status() async {
    final Map<Object?, Object?>? map = await _quiet<Map<Object?, Object?>>(
      'status',
    );
    return map == null ? const TrackerStatus() : TrackerStatus.fromMap(map);
  }

  @override
  Future<String> fieldTestLog() async =>
      await _quiet<String>('fieldTestLog') ?? '';

  @override
  Future<void> clearFieldTest() => _quiet<void>('fieldTestClear');

  @override
  Future<DeviceFacts> device() async {
    final Map<Object?, Object?>? map = await _quiet<Map<Object?, Object?>>(
      'device',
    );
    return map == null ? const DeviceFacts() : DeviceFacts.fromMap(map);
  }

  @override
  Future<bool> share(String text, {String? subject}) async =>
      await _quiet<bool>('share', <String, Object?>{
        'text': text,
        'subject': subject,
      }) ??
      false;

  @override
  Future<bool> openBatterySettings() async =>
      await _quiet<bool>('openBatterySettings') ?? false;

  /// A platform without the channel (tests, desktop) or a refused call answers `null`: the screen shows "off".
  Future<T?> _quiet<T>(String method, [Object? arguments]) async {
    try {
      return await _channel.invokeMethod<T>(method, arguments);
    } on MissingPluginException {
      return null;
    } on PlatformException {
      return null;
    }
  }
}
