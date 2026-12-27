import 'package:partner_data/partner_data.dart';
import 'package:test/test.dart';

/// A line exactly as `ReceiptLog.kt` writes it (its own test pins the same text).
String line({
  int at = 1800000000000,
  int? sinceBoot,
  String boot = '7',
  int audible = -1,
  String event = 'ring',
  String id = '41',
  int seq = 1,
  String outcome = 'rang',
  int shown = 1,
  String priority = 'high',
  String original = 'high',
  int dnd = 0,
  int front = 0,
  String path = 'alarm',
  int v2 = 0,
  int flutter = 0,
  String sentAt = '',
  String source = 'fcm',
}) =>
    // the phone started at 1800000000000 - 3600000 on its own clock, unless a test says otherwise
    'R;$at;${sinceBoot ?? at - 1800000000000 + 3600000};$boot;$event;$id;$seq;'
    '$outcome;$shown;${audible < 0 ? (outcome == 'rang' ? 1 : 0) : audible};'
    '$priority;$original;$dnd;$front;$path;$v2;$flutter;$sentAt;$source;.';

String note(String text, {String id = '41', int seq = 1, int at = 1}) =>
    'N;$at;$at;7;$text;$id;$seq;.';

/// The phone's clocks at [phoneMs] of its own wall time (it started an hour before 1800000000000).
PhoneClock phone(int phoneMs, {String boot = '7'}) => PhoneClock(
  wall: DateTime.fromMillisecondsSinceEpoch(phoneMs, isUtc: true),
  sinceBoot: phoneMs - 1800000000000 + 3600000,
  boot: boot,
);

/// A fix measured at phone time 1800000100000 against a server that is [aheadMs] ahead of the phone.
TimeFix fixAhead(int aheadMs, {String source = 'server_time'}) =>
    TimeFix.measure(
      before: phone(1800000100000),
      after: phone(1800000100000),
      server: ServerTime(
        DateTime.fromMillisecondsSinceEpoch(
          1800000100000 + aheadMs,
          isUtc: true,
        ),
        source,
      ),
    )!;

void main() {
  test('a line of the Kotlin journal is read field by field', () {
    final ReceiptJournal journal = ReceiptJournal.parse(
      'R;1800000000003;60003;7;ring;41;3;rang;1;1;high;high;0;0;alarm;0;0;'
      '2026-12-27T10:15:00+05:00;fcm;.\nN;7;8;9;v2_failed;41;3;.\n',
    );
    expect(journal.unreadable, 0);
    expect(journal.lines, 2);
    expect(journal.receipts.single.sinceBoot, 60003);
    expect(journal.receipts.single.boot, '7');
    expect(journal.receipts.single.audible, isTrue);
    final ReceiptNote n = journal.notes.single;
    expect(
      <Object?>[n.sinceBoot, n.boot, n.note, n.alertId, n.seq],
      <Object?>[8, '9', 'v2_failed', '41', 3],
    );
    final Receipt r = journal.receipts.single;
    expect(r.receivedAt.millisecondsSinceEpoch, 1800000000003);
    expect(
      <Object?>[r.event, r.alertId, r.seq, r.outcome, r.shown, r.priority],
      <Object?>['ring', '41', 3, 'rang', true, 'high'],
    );
    expect(
      <Object?>[r.dnd, r.front, r.path, r.v2, r.flutter, r.source],
      <Object?>[false, false, 'alarm', 0, false, 'fcm'],
    );
    expect(r.sentAt, DateTime.utc(2026, 12, 27, 5, 15));
    // a `sent_at` without a zone is not a time the server sent (it would be read in the phone's zone)
    expect(
      ReceiptJournal.parse(line(sentAt: '2026-12-27T10:15:00'))
          .receipts
          .single
          .sentAt,
      isNull,
    );
    expect(
      ReceiptJournal.parse(line(sentAt: '2026-12-27T05:15:00Z'))
          .receipts
          .single
          .sentAt,
      DateTime.utc(2026, 12, 27, 5, 15),
    );
    expect(journal.notes.single.note, 'v2_failed');
  });

  test('cut and foreign lines are counted, not guessed at', () {
    final ReceiptJournal journal = ReceiptJournal.parse(
      <String>[
        line(),
        'R;1800000000002;60002;7;ring;41;2;ra',
        'garbage',
        'R;x;1;7;ring;41;2;rang;1;1;high;high;0;0;alarm;0;0;;fcm;.',
        'R;1;1;7;ring;41;2;rang;7;1;high;high;0;0;alarm;0;0;;fcm;.',
        'R;1;1;7;ring;41;2;rang;1;high;.',
        // a line of the journal before the time since boot was written
        'R;1;ring;41;2;rang;1;high;high;0;0;alarm;0;0;;fcm;.',
        'N;x;1;7;note;41;1;.',
        '',
        line(seq: 2),
      ].join('\n'),
    );
    expect(journal.receipts, hasLength(2));
    expect(journal.unreadable, 7);
    // a line is a piece that closes with `;.`: the two cut ones are not lines
    expect(journal.lines, 7);
    expect(ReceiptJournal.parse('').receipts, isEmpty);
  });

  test('a line is counted the same way on both sides', () {
    // the very text of StoresTest.aLineIsCountedTheSameWayOnBothSides (ReceiptLog.countLines says 4 too)
    const String text =
        'R;1;2;3;ring;41;1;rang;1;1;high;high;0;0;alarm;0;0;;fcm;.\n'
        'N;1;2;3;v2_playing;41;1;.\n'
        'R;1800000000002;60002;7;ring;41;2;ra\n'
        '\n'
        'garbage;.\n'
        'R;5;6;7;stop;41;0;replaced;1;0;high;high;0;0;alarm;0;0;;fcm;.\n'
        'N;9;9;9;cut';
    expect(ReceiptJournal.countLines(text), 4);
    expect(ReceiptJournal.parse(text).lines, 4);
    expect(ReceiptJournal.countLines(''), 0);
  });

  group('the phone\'s clock is never trusted', () {
    test('the offset to the server is measured around one answer', () {
      // The request left at phone time ...100000 and the answer came 400 ms later; the server, 20 s ahead of the
      // phone, stamped it in the middle
      final TimeFix fix = TimeFix.measure(
        before: phone(1800000100000),
        after: phone(1800000100400),
        server: ServerTime(
          DateTime.fromMillisecondsSinceEpoch(1800000120200, isUtc: true),
          'server_time',
        ),
      )!;
      expect(fix.offset, const Duration(seconds: -20));
      expect(fix.uncertainty, const Duration(milliseconds: 200));
      expect(fix.source, 'server_time');
      // a receipt written 100 s before the measurement, by the count since boot
      final Receipt r = ReceiptJournal.parse(line()).receipts.single;
      expect(fix.at(r), DateTime.utc(2027, 1, 15, 8, 0, 20));
      // the HTTP Date header has whole seconds: it is read as the middle of its second, half a second either way
      final TimeFix coarse = TimeFix.measure(
        before: phone(1800000100000),
        after: phone(1800000100400),
        server: ServerTime(
          DateTime.fromMillisecondsSinceEpoch(1800000120000, isUtc: true),
          'date_header',
        ),
      )!;
      expect(coarse.offset, const Duration(milliseconds: -20300));
      expect(coarse.uncertainty, const Duration(milliseconds: 700));
    });

    test('nothing is measured across a restart or without a boot number', () {
      final ServerTime server = ServerTime(DateTime.utc(2027), 'server_time');
      expect(
        TimeFix.measure(
          before: phone(1800000100000),
          after: phone(1800000100400, boot: '8'),
          server: server,
        ),
        isNull,
      );
      expect(
        TimeFix.measure(
          before: phone(1800000100000, boot: 'x'),
          after: phone(1800000100400, boot: 'x'),
          server: server,
        ),
        isNull,
      );
      expect(
        TimeFix.measure(
          before: phone(1800000100400),
          after: phone(1800000100000),
          server: server,
        ),
        isNull,
      );
    });

    test('the wall clock of a receipt changes no corrected time', () {
      final TimeFix fix = fixAhead(0);
      // the same moment since boot; the phone's own clock said three different things
      for (final int wall in <int>[1800000000000, 1800003600000, 5]) {
        final Receipt r = ReceiptJournal.parse(
          line(at: wall, sinceBoot: 3600000),
        ).receipts.single;
        expect(fix.at(r), DateTime.utc(2027, 1, 15, 8));
      }
      // another start of the phone, or an unknown one: no corrected time
      expect(
        fix.at(ReceiptJournal.parse(line(boot: '6')).receipts.single),
        isNull,
      );
      expect(
        fix.at(ReceiptJournal.parse(line(boot: 'x')).receipts.single),
        isNull,
      );
    });

    test('a delay that cannot be corrected or is negative is clock_suspect, never within', () {
      String sent(int msBefore) => DateTime.fromMillisecondsSinceEpoch(
        1800000000000 - msBefore,
        isUtc: true,
      ).toIso8601String();
      final String journal = <String>[
        // 2 s, 12 s and 31 s after the server sent them
        line(seq: 1, sentAt: sent(2000)),
        line(seq: 2, sentAt: sent(12000)),
        line(seq: 3, sentAt: sent(31000)),
        // "received before it was sent" by a full second: not a delivery time
        line(seq: 4, sentAt: sent(-1000)),
        // written before the phone was restarted: its count since boot is of another start
        line(seq: 5, sentAt: sent(3000), boot: '6'),
        // no sent_at at all: not timed and not suspect
        line(seq: 6),
      ].join('\n');
      // with no measurement nothing counts
      final FieldTestStats none = FieldTestStats.of(
        ReceiptJournal.parse(journal),
      );
      expect(none.timed, 0);
      expect(none.clockSuspect, 5);
      expect(
        <int>[none.within10s, none.within15s, none.within30s],
        <int>[0, 0, 0],
      );
      expect(none.medianDelay, isNull);
      expect(none.lines().join('\n'), contains('clock=uncorrected'));
      // measured: the phone's clock agrees with the server
      final FieldTestStats exact = FieldTestStats.of(
        ReceiptJournal.parse(journal),
        fix: fixAhead(0),
      );
      expect(exact.timed, 3);
      expect(exact.clockSuspect, 2);
      expect(
        <int>[exact.within10s, exact.within15s, exact.within30s],
        <int>[1, 2, 2],
      );
      expect(exact.medianDelay, const Duration(seconds: 12));
      expect(exact.maxDelay, const Duration(seconds: 31));
      expect(
        exact.lines().join('\n'),
        contains(
          'clock=corrected clock_source=server_time clock_offset_ms=0 '
          'clock_uncertainty_ms=0 clock_suspect=2',
        ),
      );
      // The phone is 20 s behind the server (so every receipt was really 20 s later than its wall clock says):
      // the uncorrected numbers would have been 2, 12, 31 s; the true ones are 22, 32, 51 s
      final FieldTestStats late = FieldTestStats.of(
        ReceiptJournal.parse(journal),
        fix: fixAhead(20000),
      );
      expect(late.timed, 4);
      expect(late.clockSuspect, 1);
      expect(
        <int>[late.within10s, late.within15s, late.within30s],
        <int>[0, 0, 2],
      );
      expect(late.maxDelay, const Duration(seconds: 51));
      // 20 s ahead: 2 s becomes -18 s, which no uncertainty explains
      final FieldTestStats early = FieldTestStats.of(
        ReceiptJournal.parse(journal),
        fix: fixAhead(-20000),
      );
      expect(early.timed, 1);
      expect(early.clockSuspect, 4);
      expect(early.maxDelay, const Duration(seconds: 11));
      // within the measurement's own uncertainty a small negative delay is zero, not a suspect
      final FieldTestStats coarse = FieldTestStats.of(
        ReceiptJournal.parse(line(sentAt: sent(-300))),
        fix: fixAhead(-500, source: 'date_header'),
      );
      expect(coarse.timed, 1);
      expect(coarse.clockSuspect, 0);
      expect(coarse.maxDelay, Duration.zero);
    });

    test('what goes to the server says whether its time is corrected', () {
      final Receipt r = ReceiptJournal.parse(line(seq: 4)).receipts.single;
      expect(r.toItem()!.toJson()['clock'], 'phone');
      expect(r.toItem()!.toJson()['received_at'], '2027-01-15T08:00:00.000Z');
      final Map<String, Object?> fixed = r
          .toItem(fix: fixAhead(20000))!
          .toJson();
      expect(fixed['clock'], 'corrected');
      expect(fixed['received_at'], '2027-01-15T08:00:20.000Z');
      // another start of the phone: the phone's own time, said as such
      final Receipt old = ReceiptJournal.parse(line(boot: '6')).receipts.single;
      expect(old.toItem(fix: fixAhead(20000))!.toJson()['clock'], 'phone');
    });
  });

  test('only a real ring of a real alert becomes a server item', () {
    final Receipt ring = ReceiptJournal.parse(
      line(seq: 4, priority: 'normal', dnd: 1, shown: 0, outcome: 'silent_dnd'),
    ).receipts.single;
    expect(ring.toItem()!.toJson(), <String, Object?>{
      'alert_id': 41,
      'seq': 4,
      'received_at': '2027-01-15T08:00:00.000Z',
      'clock': 'phone',
      'shown': false,
      'priority': 'normal',
      'dnd': true,
    });
    for (final String other in <String>[
      line(source: 'local'),
      line(event: 'test', id: 'test'),
      line(event: 'stop', seq: 0, outcome: 'replaced'),
      line(event: 'bad', id: '', seq: 0, outcome: 'bad'),
    ]) {
      expect(ReceiptJournal.parse(other).receipts.single.toItem(), isNull);
    }
  });

  test('V2 heard under nothing visible is not a ring', () {
    // notifications refused, V2 on: the service may play, but nobody was shown an order
    final FieldTestStats stats = FieldTestStats.of(
      ReceiptJournal.parse(
        <String>[
          line(v2: 1, outcome: 'v2_pending', shown: 0),
          note('v2_playing'),
          line(seq: 2, v2: 1, outcome: 'v2_pending'),
          note('v2_playing', seq: 2),
        ].join('\n'),
      ),
    );
    expect(stats.rings, 2);
    expect(stats.rang, 1);
    expect(stats.notShown, 1);
    expect(stats.v2Playing, 2);
  });

  group('field test numbers', () {
    test('every number is a count of journal lines', () {
      String sent(int secondsBefore) => DateTime.fromMillisecondsSinceEpoch(
        1800000000000 - secondsBefore * 1000,
        isUtc: true,
      ).toIso8601String().replaceAll('.000', '');
      final FieldTestStats stats = FieldTestStats.of(
        fix: fixAhead(0),
        ReceiptJournal.parse(
          <String>[
            line(seq: 1, sentAt: sent(2)),
            line(seq: 1, outcome: 'duplicate', shown: 0, sentAt: sent(40)),
            // seq 2 never arrived
            line(seq: 3, sentAt: sent(12), priority: 'normal'),
            line(
              id: '42',
              seq: 1,
              sentAt: sent(31),
              v2: 1,
              flutter: 1,
              outcome: 'v2_pending',
            ),
            note('v2_playing', id: '42'),
            line(id: '42', seq: 2, v2: 2),
            line(id: '42', event: 'stop', seq: 0, outcome: 'replaced'),
            line(id: '42', seq: 3, outcome: 'stopped', shown: 0),
            line(id: '43', outcome: 'silent_dnd', dnd: 1),
            line(id: '44', outcome: 'silent_front', front: 1, flutter: 1),
            line(id: '45', shown: 0, outcome: 'blocked'),
            // V2 started and its player never said that it plays
            line(id: '47', v2: 1, outcome: 'v2_pending'),
            line(id: '47', seq: 2, v2: 1, outcome: 'v2_pending'),
            note('v2_volume0', id: '47', seq: 2),
            line(id: '47', seq: 3, v2: 1, outcome: 'v2_pending'),
            note('v2_playing', id: '47', seq: 3),
            note('v2_silenced', id: '47', seq: 3),
            line(id: '47', seq: 4, outcome: 'silent_call'),
            line(id: '48', outcome: 'inaudible'),
            line(id: '48', seq: 2, outcome: 'muted'),
            // the first repeats of 49 never came (the phone was off): 5, 6, 8 arrived, so only 7 is a gap
            line(id: '49', seq: 5),
            line(id: '49', seq: 6),
            line(id: '49', seq: 8),
            line(event: 'test', id: 'test', seq: 1),
            line(event: 'bad', id: '', seq: 0, outcome: 'bad', shown: 0),
            line(
              event: 'unknown',
              id: '',
              seq: 0,
              outcome: 'unknown',
              shown: 0,
            ),
            line(id: '46', outcome: 'error', shown: 0),
            line(id: '900', source: 'local'),
            line(id: '900', seq: 2, source: 'local'),
            note('v2_failed', id: '42', seq: 2),
            note('v2_timeout'),
            note('seen_unwritable', id: '', seq: 0),
            'R;cut',
          ].join('\n'),
        ),
      );
      expect(stats.pushes, 23);
      expect(stats.rings, 20);
      // audible: 41/1, 41/3, 42/2 (V1 after the refusal), the test, 49 x3; and V2 whose player said so: 42/1, 47/3
      expect(stats.rang, 9);
      expect(stats.inaudible, 1);
      expect(stats.blocked, 1);
      expect(stats.muted, 1);
      expect(stats.silentCall, 1);
      expect(
        <int>[stats.v2Playing, stats.v2Volume0, stats.v2Silenced],
        <int>[2, 1, 1],
      );
      // 47/1 started and never played; 47/2 played at volume zero
      expect(stats.v2Unheard, 2);
      expect(stats.seenUnwritable, 1);
      expect(stats.silentDnd, 1);
      expect(stats.silentFront, 1);
      expect(stats.duplicates, 1);
      expect(stats.afterStop, 1);
      expect(stats.stops, 1);
      expect(stats.rejected, 2);
      expect(stats.errors, 1);
      expect(stats.notShown, 1);
      expect(stats.high, 22);
      expect(stats.normal, 1);
      expect(stats.downgraded, 1);
      expect(<int>[stats.v2Started, stats.v2Refused], <int>[4, 1]);
      expect(<int>[stats.v2Failed, stats.v2Timeouts], <int>[1, 1]);
      expect(<int>[stats.withEngine, stats.withoutEngine], <int>[2, 21]);
      expect(stats.alerts, 9);
      // alert 41 has 1 and 3: one repeat is missing; alert 42 has 1, 2, 3; alert 49 has 5, 6, 8: one more. The
      // numbers before the first one received are not counted: nobody knows that they were for this phone
      expect(stats.missingRepeats, 2);
      expect(stats.clockSuspect, 0);
      expect(stats.timed, 3);
      expect(
        <int>[stats.within10s, stats.within15s, stats.within30s],
        <int>[1, 2, 2],
      );
      expect(stats.medianDelay, const Duration(seconds: 12));
      expect(stats.maxDelay, const Duration(seconds: 31));
      expect(stats.local, 2);
      expect(stats.unreadable, 1);
    });

    test('rings made on the phone itself are in no delivery number', () {
      final FieldTestStats stats = FieldTestStats.of(
        ReceiptJournal.parse(
          <String>[
            line(source: 'local'),
            line(seq: 2, source: 'local'),
            line(event: 'test', id: 'test', source: 'local'),
          ].join('\n'),
        ),
      );
      expect(stats.local, 3);
      expect(
        <int>[stats.pushes, stats.rings, stats.rang, stats.alerts, stats.timed],
        <int>[0, 0, 0, 0, 0],
      );
      expect(stats.withoutEngine, 0);
      expect(stats.first, isNull);
    });

    test('an empty journal is all zeros and no delay', () {
      final FieldTestStats stats = FieldTestStats.of(const ReceiptJournal());
      expect(stats.pushes, 0);
      expect(stats.medianDelay, isNull);
      expect(stats.lines().join('\n'), contains('delay_median_ms=-'));
      expect(stats.lines(), hasLength(15));
    });
  });
}
