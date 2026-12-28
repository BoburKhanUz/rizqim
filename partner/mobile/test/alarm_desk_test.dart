import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_partner/src/features/alert/alarm_desk.dart';
import 'package:rizqim_partner/src/platform/alert_platform.dart';

import 'support/harness.dart';
import 'support/shell_harness.dart';

/// The receipt journal on its way to the server, and what a test alarm left in it.
void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  List<Map<Object?, Object?>> sent(ShellWorld w) => <Map<Object?, Object?>>[
    for (final dynamic o in w.server.requestsTo('/staff/alerts/receipts'))
      o.data as Map<Object?, Object?>,
  ];
  List<Object?> items(Map<Object?, Object?> body) =>
      (body['items'] as List<Object?>?) ?? const <Object?>[];

  Future<(ShellWorld, AlarmDesk)> signedIn({String journal = ''}) async {
    final ShellWorld w = ShellWorld();
    w.alerts
      ..current = healthyPhone.copyWith(fieldTest: false)
      ..journal = journal;
    await w.server.signIn(w.data, pushToken: 'fcm-token-0123456789');
    w.server.requests.clear();
    final AlarmDesk desk = AlarmDesk(w.services);
    addTearDown(() async {
      desk.dispose();
      await w.data.dispose();
    });
    return (w, desk);
  }

  test('the lines go once, dated by the server, and leave the phone', () async {
    final (ShellWorld w, AlarmDesk desk) = await signedIn(
      journal: receiptLine() + receiptLine(id: '42', at: 1800000050000),
    );
    await desk.send();
    expect(sent(w), hasLength(2));
    // The empty one asks for the server's time
    expect(items(sent(w).first), isEmpty);
    expect(sent(w).first['channel_enabled'], isTrue);
    expect(items(sent(w).last), hasLength(2));
    final Map<Object?, Object?> first =
        items(sent(w).last).first! as Map<Object?, Object?>;
    expect(first['clock'], 'corrected');
    expect(
      DateTime.parse(first['received_at']! as String)
          .difference(w.server.now)
          .inSeconds,
      closeTo(-100, 1),
    );
    expect(w.alerts.journal, isEmpty);
    await desk.send();
    expect(sent(w), hasLength(2));
  });

  test('no connection: they stay for the next time', () async {
    final (ShellWorld w, AlarmDesk desk) = await signedIn(
      journal: receiptLine(),
    );
    w.server.offline = true;
    await desk.send();
    expect(w.alerts.journal, isNotEmpty);
    w.server.offline = false;
    await desk.send();
    expect(items(sent(w).last), hasLength(1));
    expect(w.alerts.journal, isEmpty);
  });

  test('more than 50 lines go in several calls', () async {
    final (ShellWorld w, AlarmDesk desk) = await signedIn(
      journal: <String>[for (int i = 0; i < 120; i++) receiptLine(seq: i + 1)]
          .join(),
    );
    await desk.send();
    expect(sent(w).map((Map<Object?, Object?> b) => items(b).length), <int>[
      0,
      50,
      50,
      20,
    ]);
    expect(w.alerts.journal, isEmpty);
  });

  test('a channel switched off is told although nothing rang', () async {
    final (ShellWorld w, AlarmDesk desk) = await signedIn();
    await desk.send();
    expect(sent(w).single['channel_enabled'], isTrue);
    w.alerts.current = w.alerts.current.copyWith(notificationsEnabled: false);
    await desk.send();
    expect(sent(w).last['channel_enabled'], isFalse);
    expect(w.device(31).blocked, isTrue);
    // A new sign-in: the server knows nothing of its phone
    desk.forget();
    await desk.send();
    expect(sent(w), hasLength(3));
  });

  test('a phone that does not say its state: nothing is told', () async {
    final (ShellWorld w, AlarmDesk desk) = await signedIn(
      journal: receiptLine(),
    );
    w.alerts.current = const AlertStatus();
    await desk.send();
    expect(sent(w), isEmpty);
    expect(w.alerts.journal, isNotEmpty);
  });

  group('a test alarm', () {
    String note(String name) => 'N;1800000001000;3601000;7;$name;test;1;.\n';
    String line(String outcome, {String source = 'fcm'}) => receiptLine(
      event: 'test',
      id: 'test',
      outcome: outcome,
      source: source,
    );

    for (final (
          String name,
          String outcome,
          List<String> notes,
          TestOutcome expected,
        )
        in <(String, String, List<String>, TestOutcome)>[
          ('V1 locked', 'rang', <String>['test_locked'], TestOutcome.rang),
          (
            'V1 unlocked',
            'rang',
            <String>['test_unlocked'],
            TestOutcome.rangUnlocked,
          ),
          (
            'V2 played',
            'v2_pending',
            <String>['v2_playing', 'test_locked'],
            TestOutcome.rang,
          ),
          (
            'V2 at volume zero',
            'v2_pending',
            <String>['v2_volume0', 'test_locked'],
            TestOutcome.inaudible,
          ),
          (
            'V2 said nothing more',
            'v2_pending',
            <String>['test_locked'],
            TestOutcome.unsure,
          ),
          (
            'no sound',
            'inaudible',
            <String>['test_locked'],
            TestOutcome.inaudible,
          ),
          ('blocked', 'blocked', <String>[], TestOutcome.blocked),
          ('DND', 'silent_dnd', <String>[], TestOutcome.dnd),
          ('in front', 'silent_front', <String>[], TestOutcome.front),
          ('in a call', 'silent_call', <String>[], TestOutcome.call),
          ('something new', 'moon', <String>[], TestOutcome.unsure),
        ]) {
      test('$name -> ${expected.name}', () async {
        final (ShellWorld _, AlarmDesk desk) = await signedIn(
          journal: line(outcome) + notes.map(note).join(),
        );
        await desk.look();
        expect(desk.tests.single.outcome, expected);
      });
    }

    test('one the phone made itself proves nothing about pushes', () async {
      final (ShellWorld _, AlarmDesk desk) = await signedIn(
        journal: line('rang', source: 'local'),
      );
      await desk.look();
      expect(desk.tests, isEmpty);
    });

    test('its result outlives the journal', () async {
      final (ShellWorld w, AlarmDesk desk) = await signedIn(
        journal: line('rang') + note('test_locked'),
      );
      await desk.send();
      expect(w.alerts.journal, isEmpty);
      await desk.look();
      expect(desk.tests.single.outcome, TestOutcome.rang);
    });
  });
}
