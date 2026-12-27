import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_api/rizqim_api.dart' show ApiException;

import '../../platform/alert_platform.dart';
import '../../services.dart';

/// What really happened to a test alarm on this phone.
enum TestOutcome {
  /// It could be heard, on a locked phone: what the test is for.
  rang,

  /// It could be heard, but the phone was not locked.
  rangUnlocked,

  /// It came and made no sound: the channel was lowered, lost its sound, or the alarm volume was at zero.
  inaudible,

  /// It came and the system showed nothing: notifications are off.
  blocked,

  /// Do Not Disturb.
  dnd,

  /// The app was open.
  front,
  call,

  /// It came, and the phone cannot say whether it was heard.
  unsure,
}

/// A test alarm the phone's journal has.
class TestRing {
  const TestRing(this.seq, this.outcome);

  /// `null`: the line is no test of the server's.
  static TestRing? of(Receipt r, List<ReceiptNote> notes) {
    if (r.event != 'test' || !r.isFcm) return null;
    bool noted(String note) => notes.any(
      (ReceiptNote n) =>
          n.note == note && n.alertId == r.alertId && n.seq == r.seq,
    );
    final bool heard =
        r.outcome == 'rang' ||
        (r.outcome == 'v2_pending' && noted('v2_playing'));
    return TestRing(
      r.seq,
      heard
          ? (noted('test_locked') ? TestOutcome.rang : TestOutcome.rangUnlocked)
          : switch (r.outcome) {
              'inaudible' => TestOutcome.inaudible,
              'v2_pending' when noted('v2_volume0') => TestOutcome.inaudible,
              'blocked' => TestOutcome.blocked,
              'silent_dnd' => TestOutcome.dnd,
              'silent_front' => TestOutcome.front,
              'silent_call' => TestOutcome.call,
              _ => TestOutcome.unsure,
            },
    );
  }

  final int seq;
  final TestOutcome outcome;
}

/// The one reader of the phone's receipt journal in the running app: it keeps the tests for the checks of the alarm
/// and hands the rest to the server (`POST /staff/alerts/receipts`), together with whether the alarm can ring here at
/// all (`channel_enabled`). Lines the server has taken leave the journal, except in a field-test build, whose screen
/// counts from it.
class AlarmDesk extends ChangeNotifier {
  AlarmDesk(this._services);

  final PartnerServices _services;

  AlertPlatform get _phone => _services.alerts;

  /// The phone's state at the last look.
  AlertStatus status = const AlertStatus();

  final Map<int, TestRing> _tests = <int, TestRing>{};

  /// The test alarms that came, the oldest first.
  List<TestRing> get tests =>
      _tests.values.toList()
        ..sort((TestRing a, TestRing b) => a.seq.compareTo(b.seq));

  /// What the server was last told about this phone's channel, for this sign-in.
  bool? _told;

  /// Lines of a field-test build's journal the server has.
  int _taken = 0;
  Future<void> _queue = Future<void>.value();
  bool _disposed = false;

  /// Reads the phone's state and the journal.
  Future<void> look() => _next(_look);

  /// Only the phone's state: Do Not Disturb and the volume change without a word to the app. Not in the queue: it must
  /// not wait for a request to the server.
  Future<void> glance() async {
    final AlertStatus now = await _phone.status();
    if (_disposed) return;
    status = now;
    notifyListeners();
  }

  /// The same as [look], and tells the server what it does not know yet. Never throws: what did not go through stays in the
  /// journal for the next time.
  Future<void> send() => _next(_send);

  /// Somebody else signs in: the server knows nothing of their phone.
  void forget() {
    _told = null;
    _tests.clear();
  }

  Future<void> _next(Future<void> Function() work) =>
      _queue = _queue.then((_) async {
        if (_disposed) return;
        try {
          await work();
        } on ApiException {
          // no connection, a server that failed: next time
        } finally {
          if (!_disposed) notifyListeners();
        }
      });

  Future<ReceiptJournal> _look() async {
    status = await _phone.status();
    final ReceiptJournal journal = ReceiptJournal.parse(
      await _phone.receipts(),
    );
    for (final Receipt r in journal.receipts) {
      final TestRing? test = TestRing.of(r, journal.notes);
      if (test != null) _tests[test.seq] = test;
    }
    return journal;
  }

  Future<void> _send() async {
    final ReceiptJournal journal = await _look();
    final PartnerServer server = _services.server;
    if (!status.known || server.deviceUuid == null) return;
    final bool canRing = status.canRing;
    if (journal.lines <= _taken && _told == canRing) return;
    // The first call has no items: its answer gives the server's time, and every receipt is dated by that
    final PhoneClock? before = await _phone.clock();
    final ServerTime? time = await server.sendReceipts(
      channelEnabled: canRing,
      items: const <ReceiptItem>[],
    );
    final PhoneClock? after = await _phone.clock();
    final bool news = _told != canRing;
    _told = canRing;
    final TimeFix? fix = before == null || after == null || time == null
        ? null
        : TimeFix.measure(before: before, after: after, server: time);
    // An alert of another store or another sign-in is nothing to this server account: it skips what it does not know
    final List<ReceiptItem> items = <ReceiptItem>[
      for (final Receipt r in journal.receipts) ?r.toItem(fix: fix),
    ];
    for (int i = 0; i < items.length; i += PartnerServer.maxReceiptItems) {
      final int end = i + PartnerServer.maxReceiptItems;
      await server.sendReceipts(
        channelEnabled: canRing,
        items: items.sublist(i, end < items.length ? end : items.length),
      );
    }
    if (_services.fieldTest) {
      _taken = journal.lines;
    } else if (journal.lines > 0) {
      await _phone.dropReceipts(journal.lines);
    }
    // Whether this phone counts as ready may be another answer now
    if (news && _services.data.session.bootstrap?.alertReady == !canRing) {
      unawaited(_services.data.refresh());
    }
  }

  @override
  void dispose() {
    _disposed = true;
    super.dispose();
  }
}
