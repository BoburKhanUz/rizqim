import 'dart:async';

import 'location_tracker.dart';

/// A [LocationTracker] for tests ("soxta platforma"): what the app asked is recorded, what the phone answers is set
/// by the test.
class FakeLocationTracker implements LocationTracker {
  FakeLocationTracker({
    this.startResult = TrackerStartResult.started,
    this.log = '',
    this.facts = const DeviceFacts(
      manufacturer: 'Test',
      model: 'Phone',
      sdk: 34,
      release: '14',
    ),
  });

  /// What [start] answers.
  TrackerStartResult startResult;

  /// What [fieldTestLog] answers.
  String log;
  DeviceFacts facts;

  /// Whether [share] and [openBatterySettings] find something to open.
  bool canOpen = true;

  final List<TrackerStart> starts = <TrackerStart>[];
  final List<String> shared = <String>[];
  int stops = 0;
  int clears = 0;
  int batterySettingsOpened = 0;
  bool running = false;

  /// Tracking was asked for; stays true when the test "kills" the service by setting [running] to false.
  bool wanted = false;
  String? lastStop;

  /// What the phone says about the permission now (`null`: as [startResult] implies).
  bool? permission;

  /// Whether location is on in the phone (`null`: as [startResult] implies).
  bool? locationEnabled;
  String regime = 'active';
  String? rev;
  bool wasKilled = false;

  /// Calls of [status].
  int reads = 0;

  final StreamController<void> _changes = StreamController<void>.broadcast();

  @override
  Stream<void> get changes => _changes.stream;

  /// The service tells the app to look again.
  void tell() => _changes.add(null);

  /// The service stops by itself, with the token and the points ([reason]: one of [TrackerStop]).
  void end(String reason) {
    running = false;
    wanted = false;
    lastStop = reason;
    tell();
  }

  @override
  Future<TrackerStartResult> start(TrackerStart config) async {
    starts.add(config);
    if (startResult == TrackerStartResult.started) {
      running = true;
      wanted = true;
      lastStop = null;
    }
    return startResult;
  }

  @override
  Future<void> stop() async {
    stops++;
    running = false;
    wanted = false;
    lastStop = TrackerStop.user;
  }

  @override
  Future<TrackerStatus> status() async {
    reads++;
    return _status;
  }

  TrackerStatus get _status => TrackerStatus(
    running: running,
    wanted: wanted,
    mode: starts.isEmpty ? null : starts.last.mode.name,
    source: 'fused',
    regime: regime,
    rev: rev,
    wasKilled: wasKilled,
    lastStop: lastStop,
    permission: permission ?? startResult != TrackerStartResult.permission,
    permissionCoarse: startResult == TrackerStartResult.permissionCoarse,
    locationEnabled:
        locationEnabled ?? startResult != TrackerStartResult.locationOff,
  );

  @override
  Future<String> fieldTestLog() async => log;

  @override
  Future<void> clearFieldTest() async {
    clears++;
    log = '';
  }

  @override
  Future<DeviceFacts> device() async => facts;

  @override
  Future<bool> share(String text, {String? subject}) async {
    shared.add(text);
    return canOpen;
  }

  @override
  Future<bool> openBatterySettings() async {
    batterySettingsOpened++;
    return canOpen;
  }
}
