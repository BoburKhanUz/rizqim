import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_courier/src/features/field_test/field_test_log.dart';
import 'package:rizqim_courier/src/features/field_test/field_test_stats.dart';

/// Builds a journal the way the Kotlin service writes it. Times are seconds from the run's start.
class Journal {
  static const int t0 = 1798000000000;
  final StringBuffer _out = StringBuffer();

  int _ms(num s) => t0 + (s * 1000).round();

  void start() => _out.writeln('S;${_ms(0)};start;.');
  void stop(num s) => _out.writeln('S;${_ms(s)};stop;.');
  void resume(num s) => _out.writeln('S;${_ms(s)};resume;.');
  void fix(num s, {int acc = 12, bool kept = true}) =>
      _out.writeln('P;${_ms(s)};$acc;${kept ? 1 : 0};.');
  void request(num s, {bool ok = true}) =>
      _out.writeln('R;${_ms(s)};${ok ? 1 : 0};${ok ? 200 : 0};180;.');
  void memory(num s, int mb) => _out.writeln('M;${_ms(s)};${mb * 1024};.');
  void battery(num s, int level, {bool charging = false, bool saver = false}) =>
      _out.writeln('B;${_ms(s)};$level;${charging ? 1 : 0};${saver ? 1 : 0};.');

  /// Fixes every [every] seconds in [from, to), except inside [holes].
  void fixes(
    int from,
    int to, {
    int every = 10,
    List<(int, int)> holes = const <(int, int)>[],
  }) {
    for (int s = from; s < to; s += every) {
      if (holes.any(((int, int) h) => s >= h.$1 && s < h.$2)) continue;
      fix(s);
    }
  }

  void requests(int from, int to, {int every = 30, bool Function(int s)? ok}) {
    for (int s = from; s < to; s += every) {
      request(s, ok: ok?.call(s) ?? true);
    }
  }

  DateTime at(num s) => DateTime.fromMillisecondsSinceEpoch(_ms(s));

  List<FieldEvent> get events => parseFieldLog(_out.toString());

  @override
  String toString() => _out.toString();
}

FieldRow row(FieldReport report, FieldRowKind kind) =>
    report.rows.firstWhere((FieldRow r) => r.kind == kind);

void main() {
  group('journal', () {
    test('reads every kind of line', () {
      final Journal j = Journal()
        ..start()
        ..fix(10, acc: 8, kept: false)
        ..request(30, ok: false)
        ..memory(60, 90)
        ..battery(60, 77, saver: true)
        ..stop(120);
      final List<FieldEvent> events = j.events;
      expect(events.map((FieldEvent e) => e.runtimeType), <Type>[
        ServiceEvent,
        FixEvent,
        RequestEvent,
        MemoryEvent,
        BatteryEvent,
        ServiceEvent,
      ]);
      expect((events[1] as FixEvent).accuracyM, 8);
      expect((events[1] as FixEvent).kept, isFalse);
      expect((events[2] as RequestEvent).ok, isFalse);
      expect((events[3] as MemoryEvent).pssKb, 90 * 1024);
      expect((events[4] as BatteryEvent).saver, isTrue);
    });

    test('a line cut by a kill, an unknown line and rubbish are skipped', () {
      final List<FieldEvent> events = parseFieldLog(
        'S;1798000000000;start;.\n'
        'P;1798000010000;12;1;.\n'
        'X;1798000011000;new;.\n'
        'P;abc;12;1;.\n'
        'R;1798000012000;1;.\n'
        '\n'
        'P;1798000020000;1', // the process died in the middle of the line
      );
      expect(events, hasLength(2));
    });
  });

  group('walk, 60 minutes', () {
    Journal good() => Journal()
      ..start()
      ..fixes(5, 3600)
      ..requests(30, 3600)
      ..memory(0, 120)
      ..memory(1800, 141)
      ..battery(0, 80)
      ..battery(3600, 76);

    test('a clean hour is green in every row', () {
      final Journal j = good()..stop(3600);
      final FieldReport report = computeFieldReport(
        j.events,
        FieldScenario.walk60,
        j.at(4000),
      );
      expect(report.rows.map((FieldRow r) => r.kind), <FieldRowKind>[
        FieldRowKind.duration,
        FieldRowKind.share,
        FieldRowKind.gap,
        FieldRowKind.https,
        FieldRowKind.battery,
        FieldRowKind.memory,
      ]);
      expect(
        report.passed,
        isTrue,
        reason: report.rows
            .map((FieldRow r) => '${r.kind}:${r.state}')
            .join(' '),
      );
      expect(row(report, FieldRowKind.share).value, '100%');
      expect(row(report, FieldRowKind.battery).value, '4.0%/h');
      expect(row(report, FieldRowKind.memory).value, '141 MB');
    });

    test('a hole of more than 120 s is red, at once', () {
      final Journal j = Journal()
        ..start()
        ..fixes(5, 900, holes: <(int, int)>[(300, 430)]);
      final FieldReport report = computeFieldReport(
        j.events,
        FieldScenario.walk60,
        j.at(900),
      );
      expect(row(report, FieldRowKind.gap).state, RowState.fail);
      expect(row(report, FieldRowKind.gap).value, '140 s');
      // the hour is not over: the other rows are not decided yet
      expect(row(report, FieldRowKind.duration).state, RowState.pending);
      expect(row(report, FieldRowKind.share).state, RowState.pending);
      expect(report.failed, isTrue);
      expect(report.passed, isFalse);
    });

    test('a gap of exactly 120 s still passes', () {
      final Journal j = Journal()
        ..start()
        ..fixes(0, 3600, holes: <(int, int)>[(310, 420)])
        ..stop(3600);
      final FieldReport report = computeFieldReport(
        j.events,
        FieldScenario.walk60,
        j.at(3600),
      );
      expect(row(report, FieldRowKind.gap).value, '120 s');
      expect(row(report, FieldRowKind.gap).state, RowState.pass);
    });

    test(
      'silence since the last fix counts as a gap while the run goes on',
      () {
        final Journal j = Journal()
          ..start()
          ..fixes(5, 600);
        final FieldReport report = computeFieldReport(
          j.events,
          FieldScenario.walk60,
          j.at(900),
        );
        expect(row(report, FieldRowKind.gap).state, RowState.fail);
      },
    );

    test('fewer than 90% of the expected points is red', () {
      // a fix every 12 s: 83%, and never a gap over 120 s
      final Journal j = Journal()
        ..start()
        ..fixes(5, 3600, every: 12)
        ..requests(30, 3600)
        ..memory(0, 100)
        ..battery(0, 80)
        ..battery(3600, 78)
        ..stop(3600);
      final FieldReport report = computeFieldReport(
        j.events,
        FieldScenario.walk60,
        j.at(3600),
      );
      expect(row(report, FieldRowKind.share).state, RowState.fail);
      expect(row(report, FieldRowKind.share).value, '83%');
      expect(row(report, FieldRowKind.gap).state, RowState.pass);
    });

    test('exactly 90% passes', () {
      final Journal j = Journal()..start();
      for (int i = 0; i < 324; i++) {
        j.fix(5 + i * 11);
      }
      j.stop(3600);
      final FieldReport report = computeFieldReport(
        j.events,
        FieldScenario.walk60,
        j.at(3600),
      );
      expect(row(report, FieldRowKind.share).value, '90%');
      expect(row(report, FieldRowKind.share).state, RowState.pass);
    });

    test('HTTPS success under 95% is red; 95% passes', () {
      Journal run(int failEvery) => Journal()
        ..start()
        ..fixes(5, 3600)
        ..requests(30, 3630, ok: (int s) => (s ~/ 30) % failEvery != 0)
        ..memory(0, 100)
        ..battery(0, 80)
        ..battery(3600, 78)
        ..stop(3630);
      Journal j = run(10); // 90%
      expect(
        row(
          computeFieldReport(j.events, FieldScenario.walk60, j.at(3630)),
          FieldRowKind.https,
        ).state,
        RowState.fail,
      );
      j = run(20); // 95%
      final FieldRow https = row(
        computeFieldReport(j.events, FieldScenario.walk60, j.at(3630)),
        FieldRowKind.https,
      );
      expect(https.value, '95% (114/120)');
      expect(https.state, RowState.pass);
    });

    test('no request at all is red once the run is over', () {
      final Journal j = Journal()
        ..start()
        ..fixes(5, 3600)
        ..stop(3600);
      final FieldReport report = computeFieldReport(
        j.events,
        FieldScenario.walk60,
        j.at(3600),
      );
      expect(row(report, FieldRowKind.https).state, RowState.fail);
      expect(row(report, FieldRowKind.memory).state, RowState.fail);
      expect(row(report, FieldRowKind.battery).state, RowState.fail);
    });

    test(
      'battery over 6% an hour is red; on a charger the row does not count',
      () {
        Journal j = good()
          ..battery(3601, 73)
          ..stop(3602);
        expect(
          row(
            computeFieldReport(j.events, FieldScenario.walk60, j.at(3602)),
            FieldRowKind.battery,
          ).state,
          RowState.fail,
        );
        j = Journal()
          ..start()
          ..fixes(5, 3600)
          ..battery(0, 80)
          ..battery(1800, 81, charging: true)
          ..stop(3600);
        final FieldRow battery = row(
          computeFieldReport(j.events, FieldScenario.walk60, j.at(3600)),
          FieldRowKind.battery,
        );
        expect(battery.state, RowState.fail);
        expect(battery.value, '⚡');
      },
    );

    test('memory over 180 MB is red', () {
      final Journal j = good()
        ..memory(2000, 181)
        ..stop(3600);
      final FieldRow memory = row(
        computeFieldReport(j.events, FieldScenario.walk60, j.at(3600)),
        FieldRowKind.memory,
      );
      expect(memory.state, RowState.fail);
      expect(memory.value, '181 MB');
    });

    test('a run stopped before its time is red, not green', () {
      final Journal j = Journal()
        ..start()
        ..fixes(5, 600)
        ..requests(30, 600)
        ..memory(0, 100)
        ..battery(0, 80)
        ..battery(600, 80)
        ..stop(600);
      final FieldReport report = computeFieldReport(
        j.events,
        FieldScenario.walk60,
        j.at(9000),
      );
      expect(report.finished, isTrue);
      expect(row(report, FieldRowKind.duration).state, RowState.fail);
      expect(report.passed, isFalse);
      expect(
        report.rows.every((FieldRow r) => r.state == RowState.fail),
        isTrue,
      );
    });
  });

  test('the run is what follows the last start line', () {
    final Journal j = Journal()
      ..start()
      ..fix(10)
      ..stop(20);
    final String second =
        (Journal()
              ..start()
              ..fixes(5, 100))
            .toString()
            .replaceAll(
              '${Journal.t0 ~/ 100000}',
              '${Journal.t0 ~/ 100000 + 1}',
            );
    final List<FieldEvent> events = parseFieldLog('$j$second');
    final FieldReport report = computeFieldReport(
      events,
      FieldScenario.walk60,
      DateTime.fromMillisecondsSinceEpoch(Journal.t0 + 100000 * 1000 + 100000),
    );
    expect(report.finished, isFalse);
    expect(report.fixes, 10);
  });

  test('an empty journal has no table', () {
    final FieldReport report = computeFieldReport(
      const <FieldEvent>[],
      FieldScenario.walk60,
      DateTime(2026),
    );
    expect(report.rows, isEmpty);
    expect(report.started, isNull);
    expect(report.passed, isFalse);
    expect(report.failed, isFalse);
  });

  group('after the app is swiped away, 30 minutes', () {
    test('points that go on are green', () {
      final Journal j = Journal()
        ..start()
        ..fixes(5, 1800)
        ..requests(30, 1800)
        ..memory(0, 60)
        ..stop(1800);
      final FieldReport report = computeFieldReport(
        j.events,
        FieldScenario.swiped30,
        j.at(1800),
      );
      expect(report.passed, isTrue);
    });

    test('points that stopped with the app are red', () {
      final Journal j = Journal()
        ..start()
        ..fixes(5, 200)
        ..requests(30, 200)
        ..memory(0, 60);
      final FieldReport report = computeFieldReport(
        j.events,
        FieldScenario.swiped30,
        j.at(1800),
      );
      expect(row(report, FieldRowKind.gap).state, RowState.fail);
      expect(report.failed, isTrue);
    });
  });

  group('lying still, 90 minutes', () {
    Journal still({required bool saver, int requestEvery = 300}) => Journal()
      ..start()
      ..fixes(5, 180)
      ..requests(30, 5400, every: requestEvery)
      ..memory(0, 70)
      ..battery(0, 60, saver: saver)
      ..battery(5400, 58, saver: saver)
      ..stop(5400);

    test('a successful request at least every 10 minutes is green', () {
      final Journal j = still(saver: false);
      final FieldReport report = computeFieldReport(
        j.events,
        FieldScenario.still90,
        j.at(5400),
      );
      expect(
        report.passed,
        isTrue,
        reason: report.rows
            .map((FieldRow r) => '${r.kind}:${r.state}')
            .join(' '),
      );
      expect(row(report, FieldRowKind.successGap).value, '5 min');
    });

    test('more than 10 minutes between successes is red; failed requests do not count', () {
      final Journal j = Journal()
        ..start()
        ..requests(30, 5400, every: 300, ok: (int s) => s < 1500 || s > 2300)
        ..memory(0, 70)
        ..battery(0, 60)
        ..stop(5400);
      final FieldReport report = computeFieldReport(
        j.events,
        FieldScenario.still90,
        j.at(5400),
      );
      expect(row(report, FieldRowKind.successGap).state, RowState.fail);
    });

    test('a charger makes the run invalid', () {
      final Journal j = Journal()
        ..start()
        ..requests(30, 5400, every: 300)
        ..memory(0, 70)
        ..battery(0, 60)
        ..battery(100, 61, charging: true)
        ..battery(5400, 60)
        ..stop(5400);
      final FieldReport report = computeFieldReport(
        j.events,
        FieldScenario.still90,
        j.at(5400),
      );
      expect(row(report, FieldRowKind.notCharging).state, RowState.fail);
      expect(report.passed, isFalse);
    });

    test('the battery saver row needs the saver on all the time', () {
      Journal j = still(saver: true);
      FieldReport report = computeFieldReport(
        j.events,
        FieldScenario.stillSaver90,
        j.at(5400),
      );
      expect(report.passed, isTrue);
      j = still(saver: false);
      report = computeFieldReport(
        j.events,
        FieldScenario.stillSaver90,
        j.at(5400),
      );
      expect(row(report, FieldRowKind.saverOn).state, RowState.fail);
    });
  });

  group('reopened after "clear all"', () {
    test('a fix within 15 s of the return is green', () {
      final Journal j = Journal()
        ..start()
        ..fixes(5, 60)
        ..resume(300)
        ..fix(309);
      final FieldReport report = computeFieldReport(
        j.events,
        FieldScenario.reopen,
        j.at(400),
      );
      expect(row(report, FieldRowKind.recovery).value, '9 s');
      expect(report.passed, isTrue);
    });

    test('a fix after more than 15 s is red', () {
      final Journal j = Journal()
        ..start()
        ..resume(300)
        ..fix(316);
      final FieldReport report = computeFieldReport(
        j.events,
        FieldScenario.reopen,
        j.at(400),
      );
      expect(row(report, FieldRowKind.recovery).state, RowState.fail);
      expect(row(report, FieldRowKind.recovery).value, '16 s');
    });

    test('no fix yet: undecided for 15 s, then red', () {
      final Journal j = Journal()
        ..start()
        ..resume(300);
      expect(
        row(
          computeFieldReport(j.events, FieldScenario.reopen, j.at(310)),
          FieldRowKind.recovery,
        ).state,
        RowState.pending,
      );
      expect(
        row(
          computeFieldReport(j.events, FieldScenario.reopen, j.at(316)),
          FieldRowKind.recovery,
        ).state,
        RowState.fail,
      );
    });

    test('before the app was killed and reopened the row waits', () {
      final Journal j = Journal()
        ..start()
        ..fixes(5, 60);
      final FieldReport report = computeFieldReport(
        j.events,
        FieldScenario.reopen,
        j.at(60),
      );
      expect(row(report, FieldRowKind.recovery).state, RowState.pending);
    });
  });
}
