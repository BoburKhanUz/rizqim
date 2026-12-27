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
  String? lastStop;

  @override
  Future<TrackerStartResult> start(TrackerStart config) async {
    starts.add(config);
    if (startResult == TrackerStartResult.started) {
      running = true;
      lastStop = null;
    }
    return startResult;
  }

  @override
  Future<void> stop() async {
    stops++;
    running = false;
    lastStop = TrackerStop.user;
  }

  @override
  Future<TrackerStatus> status() async => TrackerStatus(
    running: running,
    wanted: running,
    mode: starts.isEmpty ? null : starts.last.mode.name,
    source: 'fused',
    regime: 'active',
    lastStop: lastStop,
    permission: startResult != TrackerStartResult.permission,
    locationEnabled: startResult != TrackerStartResult.locationOff,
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
