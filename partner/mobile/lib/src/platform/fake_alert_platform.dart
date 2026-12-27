import 'package:partner_data/partner_data.dart';

import 'alert_platform.dart';

/// [AlertPlatform] for tests and for running the app where there is no Kotlin side: it keeps a journal in memory
/// and records what was asked of it.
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
  }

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
    muted.add(alertId);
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
