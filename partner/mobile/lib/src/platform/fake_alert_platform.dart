import 'dart:async';

import 'package:partner_data/partner_data.dart';

import 'alert_platform.dart';

/// [AlertPlatform] for tests and for running the app where there is no Kotlin side: it keeps a journal in memory,
/// records what was asked of it, and says what a person would hear by the rules of `AlertHandler.kt` ([sounds]).
class FakeAlertPlatform implements AlertPlatform {
  FakeAlertPlatform({AlertStatus? status, this.journal = ''})
    : current = status ?? const AlertStatus();

  AlertStatus current;
  String journal;
  final List<String> calls = <String>[];
  final List<Map<String, String>> simulated = <Map<String, String>>[];
  final List<String> shared = <String>[];
  final List<String> muted = <String>[];
  bool inAppRinger = false;

  /// The activity is on the screen ([background], [foreground]).
  bool visible = true;

  /// What the open app was last told to sound for, and to keep quiet.
  List<RingingAlert> listed = const <RingingAlert>[];
  List<String> quiet = const <String>[];

  /// Pushes that ring in the open app and that no list has spoken of yet.
  final Map<String, RingingAlert> pushed = <String, RingingAlert>{};

  /// Alerts ringing as notifications (the app is not on the screen, or has no window).
  final Set<String> notified = <String>{};
  final Set<String> stopped = <String>{};

  /// `null`: nobody ever said.
  bool? signedInHere;
  void Function(bool value)? onSignedIn;
  RingState ringState = RingState.off;
  final StreamController<AlertEvent> _events =
      StreamController<AlertEvent>.broadcast(sync: true);

  bool get _front => visible && inAppRinger;

  bool get inAppSounds =>
      _front &&
      !current.dnd &&
      !current.inCall &&
      (listed.isNotEmpty || pushed.isNotEmpty);

  /// How many sounds a person hears now: never more than one.
  int get sounds => (inAppSounds ? 1 : 0) + (notified.isEmpty ? 0 : 1);

  /// A ring push arrives, as `AlertHandler.handle` takes it. The Dart side hears of it wherever the app is: its engine
  /// lives on in the background.
  void push(RingingAlert a) {
    if (signedInHere == false ||
        stopped.contains(a.alertId) ||
        muted.contains(a.alertId)) {
      return;
    }
    _ring(a);
    _events.add(AlertRang(a));
  }

  /// The server's test alarm arrives. Its line in [journal] is the test's own business.
  void pushTest() {
    if (signedInHere == false) return;
    _ring(const RingingAlert(alertId: testId));
    _events.add(const AlertTested());
  }

  static const String testId = 'test';

  void _ring(RingingAlert a) {
    if (current.dnd && current.dndCheck) return;
    if (_front) {
      if (!quiet.contains(a.alertId)) pushed[a.alertId] = a;
      _settle();
    } else if (!current.inCall) {
      notified.add(a.alertId);
    }
  }

  /// A stop push arrives.
  void pushStop(String alertId) {
    stopped.add(alertId);
    _drop(alertId);
    if (signedInHere != false) _events.add(AlertStopped(alertId));
  }

  void tell(AlertEvent event) => _events.add(event);

  /// The activity leaves the screen: what sounded goes on as notifications.
  void background() {
    visible = false;
    _handOver();
  }

  void foreground() {
    visible = true;
    _takeOver();
    // The person is in the app: the test is over (`AlertHandler.appOpened`)
    notified.remove(testId);
  }

  void _handOver() {
    if (_front) return;
    if (!current.dnd && !current.inCall) {
      notified.addAll(<String>[
        for (final RingingAlert a in listed) a.alertId,
        ...pushed.keys,
      ]);
    }
    listed = const <RingingAlert>[];
    quiet = const <String>[];
    pushed.clear();
    _settle();
  }

  void _takeOver() {
    if (!_front) return;
    final List<String> ringing = <String>[
      for (final String id in notified)
        if (id != testId) id,
    ];
    notified.removeAll(ringing);
    for (final String id in ringing) {
      final RingingAlert a = RingingAlert(alertId: id);
      pushed[id] = a;
      _events.add(AlertRang(a));
    }
    _settle();
  }

  void _drop(String alertId) {
    listed = <RingingAlert>[
      for (final RingingAlert a in listed)
        if (a.alertId != alertId) a,
    ];
    pushed.remove(alertId);
    notified.remove(alertId);
    _settle();
  }

  void _settle() {
    final RingState next = listed.isEmpty && pushed.isEmpty
        ? RingState.off
        : current.dnd
        ? RingState.dnd
        : current.inCall
        ? RingState.call
        : current.alarmVolume == 0
        ? RingState.volume
        : RingState.playing;
    if (next == ringState) return;
    ringState = next;
    _events.add(RingStateChanged(next));
  }

  /// The person changed something in the system settings.
  void change(AlertStatus status) {
    current = status;
    _settle();
  }

  bool grantNotifications = true;
  bool shareWorks = true;
  OpenedAlert? opened;

  /// What [clock] answers; `null`: the platform does not answer. The default phone started an hour before
  /// 1800000000000 of its own wall clock and is now 100 s past it.
  PhoneClock? phoneClock = PhoneClock(
    wall: DateTime.fromMillisecondsSinceEpoch(1800000100000, isUtc: true),
    sinceBoot: 3700000,
    boot: '7',
  );

  @override
  Future<AlertStatus> status() async {
    calls.add('status');
    return current;
  }

  @override
  Future<PhoneClock?> clock() async {
    calls.add('clock');
    return phoneClock;
  }

  @override
  Future<void> setServer(String server) async {
    calls.add('setServer:$server');
  }

  @override
  Future<void> forget() async {
    calls.add('forget');
    _silence();
  }

  void _silence() {
    listed = const <RingingAlert>[];
    pushed.clear();
    notified.clear();
    _settle();
  }

  @override
  Future<void> signedIn(bool value) async {
    calls.add('signedIn:$value');
    signedInHere = value;
    onSignedIn?.call(value);
    if (!value) _silence();
  }

  @override
  Future<RingState> ring({
    required List<RingingAlert> ring,
    List<String> quiet = const <String>[],
  }) async {
    if (!_front) return ringState;
    listed = ring;
    this.quiet = quiet;
    for (final RingingAlert a in ring) {
      pushed.remove(a.alertId);
    }
    for (final String id in quiet) {
      pushed.remove(id);
    }
    _settle();
    return ringState;
  }

  @override
  Future<void> closed(String alertId, {required bool known}) async {
    calls.add('closed:$alertId:$known');
    if (known) stopped.add(alertId);
    _drop(alertId);
  }

  @override
  Stream<AlertEvent> get events => _events.stream;

  @override
  Future<void> setMode({String? path, String? v2, bool? dndCheck}) async {
    calls.add('setMode');
    final AlertStatus s = current;
    // as the Kotlin side: only a field-test build keeps a switch
    if (!s.fieldTest) return;
    final String mode = v2 ?? s.v2Mode;
    current = s.copyWith(
      path: path,
      v2Mode: mode,
      v2: mode == 'on',
      dndCheck: dndCheck,
    );
  }

  @override
  Future<void> setInAppRinger(bool value) async {
    inAppRinger = value;
    value ? _takeOver() : _handOver();
  }

  @override
  Future<String> receipts() async => journal;

  @override
  Future<void> clearReceipts() async {
    calls.add('clearReceipts');
    journal = '';
  }

  @override
  Future<void> dropReceipts(int count) async {
    calls.add('dropReceipts:$count');
    // as ReceiptLog.removeFirst: whole lines only, a cut line goes with the ones before it
    final List<String> lines = journal
        .split('\n')
        .where((String l) => l.endsWith(';.'))
        .toList();
    journal = lines.skip(count).map((String l) => '$l\n').join();
  }

  @override
  Future<void> mute(String alertId) async {
    calls.add('mute:$alertId');
    if (alertId == testId) {
      // On the locked phone it is there to be heard
      if (_front) _drop(alertId);
      return;
    }
    muted.add(alertId);
    _drop(alertId);
  }

  @override
  Future<void> simulate(
    Map<String, String> data, {
    Duration delay = Duration.zero,
  }) async {
    calls.add('simulate:${data['event']}:${delay.inSeconds}');
    simulated.add(data);
  }

  @override
  Future<bool> share(String text, {String? subject}) async {
    shared.add(text);
    return shareWorks;
  }

  @override
  Future<bool> openNotificationSettings([String? channel]) async {
    calls.add('openNotificationSettings:${channel ?? 'app'}');
    return true;
  }

  @override
  Future<bool> openBatterySettings() async {
    calls.add('openBatterySettings');
    return true;
  }

  @override
  Future<bool> openAppSettings() async {
    calls.add('openAppSettings');
    return true;
  }

  @override
  Future<bool> openSoundSettings() async {
    calls.add('openSoundSettings');
    return true;
  }

  @override
  Future<bool> openDndSettings() async {
    calls.add('openDndSettings');
    return true;
  }

  @override
  Future<bool> requestNotifications() async {
    calls.add('requestNotifications');
    return grantNotifications;
  }

  @override
  Future<OpenedAlert?> takeOpened() async {
    final OpenedAlert? value = opened;
    opened = null;
    return value;
  }
}
