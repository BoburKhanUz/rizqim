import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_api/rizqim_api.dart';

import '../../platform/alert_platform.dart';
import '../../platform/push.dart';
import '../../services.dart';

/// The rows of the field test table (docs/PHASE8_PLAN.md 4.8), by a short stable name: the shared result carries
/// the name, so results of different phones and languages line up.
const List<String> fieldTestScenarios = <String>[
  'screen_off',
  'swiped',
  'night',
  'silent',
  'dnd',
  'repeat',
  'stop_doze',
  'late_ring',
  'clock',
  'standby_rare',
  'battery_saver',
  'reboot',
  'lock_screen',
  'cold_engine',
  // The questions only a phone can answer (ALERT_NOTES.md, "Faqat telefon javob beradigan savollar")
  'two_orders',
  'keys',
  'in_call',
  'reboot_locked',
  'v2_doze',
  'v2_silence',
  'channel_lowered',
  'app_update',
  'headphones',
  'clock_20s',
  'permission_v2',
  'token_rotated',
];

/// What a failed step shows: a text key of the app, or the server's own words.
class FieldTestError {
  const FieldTestError({this.key, this.reason, this.message});

  final String? key;
  final String? reason;
  final String? message;
}

/// The state of the field test screen. Every number it shows comes from the receipt journal the Kotlin alert module
/// wrote ([FieldTestStats]); nothing is counted here.
class FieldTestController extends ChangeNotifier {
  FieldTestController(this._services) {
    _services.tokens.addListener(_changed);
  }

  final PartnerServices _services;

  AlertStatus status = const AlertStatus();
  ReceiptJournal journal = const ReceiptJournal();
  FieldTestStats stats = FieldTestStats.of(const ReceiptJournal());
  String _rawJournal = '';

  /// What the delays of [stats] were corrected with: measured against the server at every [share] and
  /// [sendReceipts]; `null`: nothing could be measured (signed out, no connection, a phone that cannot say its
  /// clocks). The phone's own clock is never used in its place.
  TimeFix? timeFix;

  /// This install's push token; `null`: push is off or Firebase gave none.
  String? get token => _services.tokens.token;

  /// The server knows [token] (sent with the sign-in or after it).
  bool get tokenSent => _services.tokens.sent;

  /// The build is labelled `field-test`: the three switches and the full-token button exist.
  bool get fieldTest => _services.fieldTest;
  PartnerSignIn? signedIn;
  bool codeSent = false;
  bool busy = false;
  bool loaded = false;
  FieldTestError? error;

  /// A text key for the line under the buttons (`fieldTest.notice.*`).
  String? notice;
  String scenario = fieldTestScenarios.first;

  /// 1: factory settings; 2: after the vendor guide (4.8: "har qator ikki marta").
  int run = 1;

  String? _localAlert;
  int _localSeq = 0;
  bool _disposed = false;

  PartnerServer get _server => _services.server;
  AlertPlatform get _alerts => _services.alerts;

  bool get isFakeServer => _server.isFake;
  bool get pushOn => _services.push.enabled;
  String? get deviceUuid => _server.deviceUuid;
  bool get isSignedIn => deviceUuid != null;

  Future<void> load() async {
    // the app has done this at its start; a screen shown alone (a test) does it here
    await _services.tokens.start();
    await refresh();
    loaded = true;
    _changed();
  }

  /// Reads the phone's state and the journal again.
  Future<void> refresh() async {
    status = await _alerts.status();
    _rawJournal = await _alerts.receipts();
    journal = ReceiptJournal.parse(_rawJournal);
    stats = FieldTestStats.of(journal, fix: timeFix);
    _changed();
  }

  /// Asks the server what time it is, with the phone's count since boot read just before and just after: an
  /// empty receipts call, which also reports whether the alarm can ring. Signed out or without an answer there
  /// is no fix, and no delay is counted.
  Future<void> _measure() async {
    timeFix = null;
    if (!isSignedIn) return;
    final PhoneClock? before = await _alerts.clock();
    if (before == null) return;
    final ServerTime? server;
    try {
      server = await _server.sendReceipts(
        channelEnabled: status.canRing,
        items: const <ReceiptItem>[],
      );
    } on ApiException {
      return;
    }
    final PhoneClock? after = await _alerts.clock();
    if (server == null || after == null) return;
    timeFix = TimeFix.measure(before: before, after: after, server: server);
  }

  Future<void> sendCode(String phone) => _run(() async {
    if (PhoneLoginDevice.normalizePhone(phone) == null) {
      throw const _Local('fieldTest.error.phone');
    }
    await _server.sendCode(phone);
    codeSent = true;
    notice = 'fieldTest.notice.codeSent';
  });

  Future<void> verify(String phone, String code) => _run(() async {
    if (code.trim().isEmpty) throw const _Local('fieldTest.error.code');
    signedIn = await _server.verifyCode(
      phone: phone,
      code: code.trim(),
      device: PartnerDevice(
        name: '${status.manufacturer} ${status.model}'.trim(),
        appVersion: _services.buildName.split(' ').first,
        pushToken: token,
      ),
    );
    codeSent = false;
    // another person, or the same one again: what the phone saw and stopped before belongs to nobody now
    await _alerts.forget();
    await _alerts.signedIn(true);
    await _services.tokens.signedIn(sentToken: token);
    notice = 'fieldTest.notice.signedIn';
  });

  Future<void> signOut() => _run(() async {
    // before the request: it may never get through
    await _alerts.signedIn(false);
    await _server.signOut();
    signedIn = null;
    await _alerts.forget();
    _services.tokens.signedOut();
    timeFix = null;
    codeSent = false;
    notice = null;
  });

  /// The three switches exist only in a field-test build ([fieldTest]); elsewhere they do nothing, as on the
  /// Kotlin side.
  Future<void> setPath(String path) =>
      _switch(() => _alerts.setMode(path: path));

  Future<void> setV2(String mode) => _switch(() => _alerts.setMode(v2: mode));

  Future<void> setDndCheck(bool value) =>
      _switch(() => _alerts.setMode(dndCheck: value));

  Future<void> _switch(Future<Object?> Function() change) async {
    if (fieldTest) await _mode(change);
  }

  Future<void> askNotifications() => _mode(_alerts.requestNotifications);

  /// A ring made on the phone itself, through the code a push takes, after [delay] (time to lock the screen).
  /// Repeats of one alert with a rising `seq`, until [localStop]. Journalled as `local`: in no delivery number.
  /// [title] and [body] say that it is a test: nobody must take it for an order.
  Future<void> localRing({
    required String title,
    required String body,
    Duration delay = const Duration(seconds: 10),
  }) async {
    final String id = _localAlert ??=
        'L${_services.clock().millisecondsSinceEpoch ~/ 1000}';
    await _alerts.simulate(<String, String>{
      'type': 'order_alert',
      'event': 'ring',
      'alert_id': id,
      'seq': '${++_localSeq}',
      'kind': 'accept',
      'title': title,
      'body': body,
    }, delay: delay);
    notice = 'fieldTest.notice.localRing';
    _changed();
  }

  /// The `stop` of the local alert: the ring must end and the quiet notice take its place.
  Future<void> localStop({required String title, required String body}) async {
    final String? id = _localAlert;
    if (id == null) return;
    await _alerts.simulate(<String, String>{
      'type': 'order_alert',
      'event': 'stop',
      'alert_id': id,
      'reason': 'accepted',
      'title': title,
      'body': body,
    });
    _localAlert = null;
    _localSeq = 0;
    notice = 'fieldTest.notice.localStop';
    _changed();
  }

  /// Asks the server for the test alert (`POST /staff/alerts/test`: it arrives 15 s later). The made-up server
  /// sends nothing, so its test is played on the phone after the same 15 s, journalled as `local`.
  Future<void> serverTest() => _run(() async {
    await _server.requestTest();
    final PartnerServer server = _server;
    if (server is DemoPartnerServer) {
      await _alerts.simulate(
        server.testPayload(),
        delay: const Duration(seconds: 15),
      );
      notice = 'fieldTest.notice.fakeTest';
    } else {
      notice = 'fieldTest.notice.testAsked';
    }
  });

  /// A local alert is ringing or was rung: [localStop] has something to stop.
  bool get hasLocalAlert => _localAlert != null;

  /// "Eshitdim": `POST /staff/alerts/test/confirm`.
  Future<void> confirmHeard() => _run(() async {
    await _server.confirmTest();
    notice = 'fieldTest.notice.confirmed';
  });

  /// Sends the journal's real rings to the server, 50 a call (`POST /staff/alerts/receipts`). Nothing is removed
  /// from the journal: the field test still needs it, and the server ignores a receipt it already has.
  ///
  /// The first call is empty: it reports whether the alarm can ring and its answer gives the server's time, with
  /// which every receipt's time is corrected ([TimeFix]). A receipt that cannot be corrected goes with the
  /// phone's clock and says so (`clock`).
  Future<void> sendReceipts() => _run(() async {
    await refresh();
    final PhoneClock? before = await _alerts.clock();
    final ServerTime? server = await _server.sendReceipts(
      channelEnabled: status.canRing,
      items: const <ReceiptItem>[],
    );
    final PhoneClock? after = await _alerts.clock();
    timeFix = before == null || after == null || server == null
        ? null
        : TimeFix.measure(before: before, after: after, server: server);
    stats = FieldTestStats.of(journal, fix: timeFix);
    final List<ReceiptItem> items = <ReceiptItem>[
      for (final Receipt r in journal.receipts) ?r.toItem(fix: timeFix),
    ];
    for (int i = 0; i < items.length; i += PartnerServer.maxReceiptItems) {
      final int end = i + PartnerServer.maxReceiptItems;
      await _server.sendReceipts(
        channelEnabled: status.canRing,
        items: items.sublist(i, end > items.length ? items.length : end),
      );
    }
    notice = 'fieldTest.notice.receiptsSent';
  });

  /// A new run: the journal starts empty.
  Future<void> newRun() async {
    await _alerts.clearReceipts();
    _localAlert = null;
    _localSeq = 0;
    notice = null;
    await refresh();
  }

  void chooseScenario(String value) {
    scenario = value;
    _changed();
  }

  void chooseRun(int value) {
    run = value;
    _changed();
  }

  /// Shares [report]. The server's time is measured first, so the delays in it are not the phone clock's.
  Future<bool> share() async {
    await refresh();
    await _measure();
    stats = FieldTestStats.of(journal, fix: timeFix);
    _changed();
    return _alerts.share(report(), subject: 'RIZQIM partner field test');
  }

  /// The full token, for a sender that has no server yet (the Firebase console). Never part of [report], and
  /// only in a field-test build.
  Future<bool> shareToken() async {
    final String? value = token;
    if (value == null || !fieldTest) return false;
    return _alerts.share(value, subject: 'FCM token');
  }

  /// The result as text: the build, the phone, its settings, the numbers and the journal they were counted from.
  /// Plain keys, no translation; ids, counters and times only (the journal holds nothing else), the token shortened.
  String report() {
    final AlertStatus s = status;
    String yes(bool value) => value ? 'yes' : 'no';
    String channel(AlertChannelState c) => !c.exists
        ? 'missing'
        : 'importance=${c.importance} sound=${c.sound ? (c.ownSound ? 'own' : 'other') : 'none'} '
              'vibration=${yes(c.vibration)}';
    // whole lines, as both sides count them (ReceiptJournal.countLines)
    final List<String> lines = _rawJournal
        .split('\n')
        .where((String l) => l.endsWith(';.'))
        .toList();
    const int keep = 400;
    return <String>[
      'RIZQIM partner field test',
      'build=${_services.buildName}',
      'server=${isFakeServer ? 'fake' : 'real'}',
      'device=${s.manufacturer} ${s.model} android=${s.release} sdk=${s.sdk}',
      'scenario=$scenario run=$run',
      'field_test=${yes(fieldTest)} path=${s.path} v2=${yes(s.v2)} '
          'v2_mode=${s.v2Mode} dnd_check=${yes(s.dndCheck)}',
      'can_ring=${yes(s.canRing)}',
      'notifications=${yes(s.notificationsEnabled)} dnd_filter=${s.interruptionFilter}',
      'channel_alarm: ${channel(s.alarm)}',
      'channel_plain: ${channel(s.plain)}',
      'channel_service: ${channel(s.service)}',
      'alarm_volume=${s.alarmVolume}/${s.alarmVolumeMax} '
          'notification_volume=${s.notificationVolume} ringer_mode=${s.ringerMode}',
      'battery_unrestricted=${yes(s.batteryUnrestricted)} power_save=${yes(s.powerSave)}',
      'push=${yes(pushOn)} token=${shortToken(token)} token_sent=${yes(tokenSent)}',
      'device_uuid=${deviceUuid ?? '-'}',
      'shared_at=${_services.clock().toUtc().toIso8601String()}',
      '',
      ...stats.lines(),
      '',
      'journal (${lines.length} lines${lines.length > keep ? ', last $keep' : ''}):',
      ...lines.skip(lines.length > keep ? lines.length - keep : 0),
    ].join('\n');
  }

  Future<void> _mode(Future<Object?> Function() change) async {
    await change();
    await refresh();
  }

  Future<void> _run(Future<void> Function() step) async {
    if (busy) return;
    busy = true;
    error = null;
    _changed();
    try {
      await step();
    } on _Local catch (e) {
      error = FieldTestError(key: e.key);
    } on ApiException catch (e) {
      error = e.statusCode == null
          ? const FieldTestError(key: 'common.noConnection')
          : FieldTestError(reason: e.reason, message: e.message);
    } finally {
      busy = false;
      _changed();
    }
  }

  void _changed() {
    if (!_disposed) notifyListeners();
  }

  @override
  void dispose() {
    _disposed = true;
    _services.tokens.removeListener(_changed);
    super.dispose();
  }
}

class _Local implements Exception {
  const _Local(this.key);

  final String key;
}
