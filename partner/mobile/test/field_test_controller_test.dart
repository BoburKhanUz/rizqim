import 'package:flutter_test/flutter_test.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_api/rizqim_api.dart';
import 'package:rizqim_partner/src/features/field_test/field_test_controller.dart';
import 'package:rizqim_partner/src/platform/alert_platform.dart';
import 'package:rizqim_partner/src/platform/fake_alert_platform.dart';

import 'support/harness.dart';

Future<FieldTestController> signedIn(Harness h) async {
  final FieldTestController c = FieldTestController(h.services);
  await c.load();
  await c.sendCode('+998901112233');
  await c.verify('+998901112233', h.server.code);
  expect(c.error, isNull);
  return c;
}

void main() {
  test(
    'the counters are the journal\'s lines, read again on refresh',
    () async {
      final Harness h = Harness();
      final FieldTestController c = FieldTestController(h.services);
      await c.load();
      expect(c.stats.rings, 0);
      expect(c.loaded, isTrue);
      h.alerts.journal =
          receiptLine() +
          receiptLine(seq: 2, outcome: 'duplicate') +
          receiptLine(id: '42', outcome: 'silent_dnd', dnd: 1) +
          receiptLine(id: '900', source: 'local');
      await c.refresh();
      expect(c.stats.rings, 3);
      expect(c.stats.rang, 1);
      expect(c.stats.silentDnd, 1);
      expect(c.stats.duplicates, 1);
      expect(c.stats.local, 1);
    },
  );

  test('a ring made on the phone goes through the phone\'s alert code and says it is a test', () async {
    final Harness h = Harness(clock: () => DateTime.utc(2027, 1, 1, 12));
    final FieldTestController c = FieldTestController(h.services);
    await c.load();
    expect(c.hasLocalAlert, isFalse);
    await c.localRing(title: 'Sinov: yangi buyurtma', body: 'Haqiqiy emas');
    await c.localRing(title: 'Sinov: yangi buyurtma', body: 'Haqiqiy emas');
    expect(c.hasLocalAlert, isTrue);
    expect(
      h.alerts.calls.where((String s) => s.startsWith('simulate')),
      <String>['simulate:ring:10', 'simulate:ring:10'],
    );
    // one alert, repeated with a rising seq, as the server repeats
    expect(
      h.alerts.simulated[0]['alert_id'],
      h.alerts.simulated[1]['alert_id'],
    );
    expect(
      h.alerts.simulated.map((Map<String, String> m) => m['seq']),
      <String>['1', '2'],
    );
    expect(h.alerts.simulated[0]['title'], 'Sinov: yangi buyurtma');
    expect(h.alerts.simulated[0]['type'], 'order_alert');
    await c.localStop(title: 'Sinov', body: 'Javob berildi');
    expect(h.alerts.simulated.last['event'], 'stop');
    expect(
      h.alerts.simulated.last['alert_id'],
      h.alerts.simulated[0]['alert_id'],
    );
    expect(c.hasLocalAlert, isFalse);
    // nothing to stop: nothing is sent
    await c.localStop(title: 'x', body: 'y');
    expect(h.alerts.simulated, hasLength(3));
  });

  test(
    'sign-in: the phone is checked, the code is asked, the token goes with it',
    () async {
      final Harness h = Harness(push: FakePush());
      final FieldTestController c = FieldTestController(h.services);
      await c.load();
      expect(c.token, isNotNull);
      expect(c.isSignedIn, isFalse);
      expect(c.tokenSent, isFalse);
      await c.sendCode('90 111 22 33');
      expect(c.error?.key, 'fieldTest.error.phone');
      expect(h.server.calls, isEmpty);
      await c.sendCode('+998 90 111 22 33');
      expect(c.codeSent, isTrue);
      await c.verify('+998901112233', '');
      expect(c.error?.key, 'fieldTest.error.code');
      await c.verify('+998901112233', '00000');
      expect(c.error?.reason, 'code_invalid');
      expect(c.error?.message, isNotEmpty);
      expect(c.isSignedIn, isFalse);
      await c.verify('+998901112233', h.server.code);
      expect(c.error, isNull);
      expect(c.deviceUuid, DemoPartnerServer.fakeDeviceUuid);
      expect(h.server.pushToken, c.token);
      expect(c.tokenSent, isTrue);
      // Firebase replaces the token: the server is told
      (h.services.push as FakePush).changes.add('new-token-0123456789');
      await Future<void>.delayed(Duration.zero);
      await Future<void>.delayed(Duration.zero);
      expect(h.server.pushToken, 'new-token-0123456789');
      expect(c.tokenSent, isTrue);
      // the phone's memory of alerts starts empty with the sign-in, and again with the sign-out
      expect(h.alerts.calls.where((String s) => s == 'forget'), hasLength(1));
      await c.signOut();
      expect(c.isSignedIn, isFalse);
      expect(c.tokenSent, isFalse);
      expect(h.alerts.calls.where((String s) => s == 'forget'), hasLength(2));
      // a sign-in that failed forgets nothing
      await c.sendCode('+998901112233');
      await c.verify('+998901112233', '00000');
      expect(h.alerts.calls.where((String s) => s == 'forget'), hasLength(2));
      c.dispose();
    },
  );

  test('no connection is shown as that, not as a server refusal', () async {
    final Harness h = Harness();
    final FieldTestController c = FieldTestController(h.services);
    await c.load();
    h.server.failNext = const ApiException(
      message: "Serverga ulanib bo'lmadi.",
    );
    await c.sendCode('+998901112233');
    expect(c.error?.key, 'common.noConnection');
    expect(c.busy, isFalse);
  });

  test('the made-up server\'s test alert is played on the phone after 15 s, as local', () async {
    final Harness h = Harness();
    final FieldTestController c = await signedIn(h);
    await c.serverTest();
    expect(h.server.calls, contains('requestTest'));
    expect(h.alerts.calls.last, 'simulate:test:15');
    expect(c.notice, 'fieldTest.notice.fakeTest');
    await c.confirmHeard();
    expect(h.server.testConfirmedAt, isNotNull);
    // the server's limit reaches the screen as the server words it
    for (int i = 0; i < 5; i++) {
      await c.serverTest();
    }
    await c.serverTest();
    expect(c.error?.message, contains("ko'p"));
  });

  test('receipts: only real rings go to the server, 50 a call, and the journal stays', () async {
    final Harness h = Harness();
    final FieldTestController c = await signedIn(h);
    final StringBuffer journal = StringBuffer();
    for (int i = 1; i <= 120; i++) {
      journal.write(receiptLine(id: '${40 + i % 3}', seq: i));
    }
    journal
      ..write(receiptLine(id: '900', source: 'local'))
      ..write(receiptLine(event: 'test', id: 'test'))
      ..write(receiptLine(event: 'stop', seq: 0, outcome: 'replaced'));
    h.alerts.journal = journal.toString();
    await c.sendReceipts();
    expect(c.error, isNull);
    // one empty call first (it asks the server's time), then the three batches
    expect(
      h.server.calls.where((String s) => s == 'sendReceipts'),
      hasLength(4),
    );
    expect(h.server.receipts, hasLength(120));
    expect(h.server.channelEnabled, isTrue);
    expect(h.alerts.calls, isNot(contains('clearReceipts')));
    expect(h.alerts.journal, journal.toString());
  });

  test('a blocked channel is reported to the server as not enabled', () async {
    final Harness h = Harness(alerts: FakeAlertPlatform());
    final FieldTestController c = await signedIn(h);
    await c.sendReceipts();
    expect(
      h.server.calls.where((String s) => s == 'sendReceipts'),
      hasLength(1),
    );
    expect(h.server.channelEnabled, isFalse);
  });

  test(
    'channel_enabled means that the alarm can ring, not only that it is shown',
    () async {
      const AlertChannelState ringing = AlertChannelState(
        exists: true,
        importance: 4,
        sound: true,
        ownSound: true,
      );
      Future<bool?> reported(AlertStatus status) async {
        final Harness h = Harness(alerts: FakeAlertPlatform(status: status));
        final FieldTestController c = await signedIn(h);
        await c.sendReceipts();
        return h.server.channelEnabled;
      }

      expect(await reported(healthyPhone), isTrue);
      // default importance still makes the sound
      expect(
        await reported(
          healthyPhone.copyWith(
            alarm: const AlertChannelState(
              exists: true,
              importance: 3,
              sound: true,
            ),
          ),
        ),
        isTrue,
      );
      // lowered: shown, silent
      expect(
        await reported(
          healthyPhone.copyWith(
            alarm: const AlertChannelState(
              exists: true,
              importance: 2,
              sound: true,
            ),
          ),
        ),
        isFalse,
      );
      // the sound was taken away
      expect(
        await reported(
          healthyPhone.copyWith(
            alarm: const AlertChannelState(exists: true, importance: 4),
          ),
        ),
        isFalse,
      );
      expect(
        await reported(healthyPhone.copyWith(notificationsEnabled: false)),
        isFalse,
      );
      // the plain path answers for its own channel
      expect(
        await reported(
          healthyPhone.copyWith(
            path: 'plain',
            plain: const AlertChannelState(exists: true, importance: 2),
          ),
        ),
        isFalse,
      );
      // V2: the player makes the sound; the alert's channel has none by design and must still interrupt
      expect(
        await reported(
          healthyPhone.copyWith(
            v2: true,
            alarm: const AlertChannelState(exists: true, importance: 0),
          ),
        ),
        isTrue,
      );
      expect(
        await reported(
          healthyPhone.copyWith(
            v2: true,
            alarm: ringing,
            service: const AlertChannelState(exists: true, importance: 2),
          ),
        ),
        isFalse,
      );
    },
  );

  test('receipt times are corrected with the server\'s time, never taken from the phone\'s clock', () async {
    // The server says 08:01:40; the phone's wall clock says 08:01:20 at that moment: 20 s behind
    final Harness h = Harness(clock: () => DateTime.utc(2027, 1, 15, 8, 1, 40));
    final FieldTestController c = await signedIn(h);
    h.alerts.phoneClock = PhoneClock(
      wall: DateTime.utc(2027, 1, 15, 8, 1, 20),
      sinceBoot: 3680000,
      boot: '7',
    );
    h.alerts.journal =
        // the phone's clock said 08:00:00; it really was 08:00:20, 5 s after the server sent it
        receiptLine(seq: 1, sentAt: '2027-01-15T08:00:15Z') +
        // written before the phone was restarted: no count to correct it with
        receiptLine(seq: 2, boot: '6', sentAt: '2027-01-15T08:00:15Z');
    await c.sendReceipts();
    expect(c.error, isNull);
    final List<Map<String, Object?>> sent = <Map<String, Object?>>[
      for (final ReceiptItem r in h.server.receipts) r.toJson(),
    ];
    expect(sent[0]['clock'], 'corrected');
    expect(sent[0]['received_at'], '2027-01-15T08:00:20.000Z');
    expect(sent[1]['clock'], 'phone');
    expect(sent[1]['received_at'], '2027-01-15T08:00:00.000Z');
    // the shared result prints the offset and counts only the corrected delay
    expect(await c.share(), isTrue);
    final String text = h.alerts.shared.single;
    expect(
      text,
      contains(
        'clock=corrected clock_source=server_time clock_offset_ms=-20000 '
        'clock_uncertainty_ms=0 clock_suspect=1',
      ),
    );
    expect(text, contains('timed=1 within_10s=1'));
    expect(text, contains('delay_median_ms=5000'));
    expect(c.stats.clockSuspect, 1);
    // the phone that cannot say its clocks, or a server that cannot be reached: nothing is corrected, nothing
    // counts as within, and the receipts still go (marked as the phone's time)
    h.alerts.phoneClock = null;
    h.alerts.shared.clear();
    await c.share();
    expect(
      h.alerts.shared.single,
      contains('clock=uncorrected clock_suspect=2'),
    );
    expect(h.alerts.shared.single, contains('timed=0 within_10s=0'));
  });

  test(
    'signed out, nothing can be measured: every timed ring is clock_suspect',
    () async {
      final Harness h = Harness();
      h.alerts.journal = receiptLine(sentAt: '2027-01-15T07:59:58Z');
      final FieldTestController c = FieldTestController(h.services);
      await c.load();
      expect(await c.share(), isTrue);
      expect(h.server.calls, isNot(contains('sendReceipts')));
      expect(
        h.alerts.shared.single,
        contains('clock=uncorrected clock_suspect=1'),
      );
      expect(c.stats.within10s, 0);
    },
  );

  test('a normal build has no switches and shares no full token', () async {
    final Harness h = Harness(push: FakePush(), fieldTest: false);
    final FieldTestController c = FieldTestController(h.services);
    await c.load();
    expect(c.fieldTest, isFalse);
    await c.setPath('plain');
    await c.setV2('on');
    await c.setDndCheck(false);
    expect(h.alerts.calls, isNot(contains('setMode')));
    expect(
      <Object>[c.status.path, c.status.v2Mode, c.status.v2, c.status.dndCheck],
      <Object>['alarm', 'auto', false, true],
    );
    expect(await c.shareToken(), isFalse);
    expect(h.alerts.shared, isEmpty);
    // a platform that still claims a stored switch (a field-test build was installed before) is not believed
    // by the label of the result
    expect(c.report(), contains('field_test=no'));
  });

  test('a new run empties the journal', () async {
    final Harness h = Harness();
    h.alerts.journal = receiptLine();
    final FieldTestController c = FieldTestController(h.services);
    await c.load();
    expect(c.stats.rings, 1);
    await c.newRun();
    expect(c.stats.rings, 0);
    expect(h.alerts.journal, '');
  });

  test('the mode switches reach the phone and come back from it', () async {
    final Harness h = Harness();
    final FieldTestController c = FieldTestController(h.services);
    await c.load();
    expect(
      <Object>[c.status.path, c.status.v2Mode, c.status.dndCheck],
      <Object>['alarm', 'auto', true],
    );
    await c.setPath('plain');
    await c.setV2('on');
    await c.setDndCheck(false);
    expect(
      <Object>[c.status.path, c.status.v2Mode, c.status.v2, c.status.dndCheck],
      <Object>['plain', 'on', true, false],
    );
  });

  test('the shared result: the build, the phone, the numbers, the journal; no full token', () async {
    final Harness h = Harness(
      push: FakePush(),
      clock: () => DateTime.utc(2027, 1, 1, 12),
    );
    h.alerts.journal = receiptLine() + receiptLine(seq: 2, priority: 'normal');
    final FieldTestController c = await signedIn(h);
    c
      ..chooseScenario('swiped')
      ..chooseRun(2);
    expect(await c.share(), isTrue);
    final String text = h.alerts.shared.single;
    for (final String part in <String>[
      'build=0.1.0+1 · field-test · 1a2b3c4',
      'server=fake',
      'device=Xiaomi 2201117TG android=14 sdk=34',
      'scenario=swiped run=2',
      'field_test=yes path=alarm v2=no v2_mode=auto dnd_check=yes',
      'notifications=yes dnd_filter=1',
      'channel_alarm: importance=4 sound=own vibration=yes',
      'alarm_volume=5/7',
      'push=yes token=fcm-toke…ghij token_sent=yes',
      'device_uuid=${DemoPartnerServer.fakeDeviceUuid}',
      'shared_at=2027-01-01T12:00:00.000Z',
      'pushes=2 rings=2 rang=2',
      'priority_high=1 priority_other=1 downgraded=1',
      'clock=corrected clock_source=server_time',
      'journal (2 lines):',
      receiptLine().trim(),
    ]) {
      expect(text, contains(part));
    }
    expect(text, isNot(contains('fcm-token-0123456789-abcdefghij')));
    expect(text, isNot(contains('+998')));
    // the full token is shared only when asked for by itself
    expect(await c.shareToken(), isTrue);
    expect(h.alerts.shared.last, 'fcm-token-0123456789-abcdefghij');
    h.alerts.shareWorks = false;
    expect(await c.share(), isFalse);
  });

  test('a long journal is shared by its last 400 lines, and says so', () async {
    final Harness h = Harness();
    final StringBuffer journal = StringBuffer();
    for (int i = 1; i <= 450; i++) {
      journal.write(receiptLine(seq: i));
    }
    h.alerts.journal = journal.toString();
    final FieldTestController c = FieldTestController(h.services);
    await c.load();
    final String text = c.report();
    expect(text, contains('journal (450 lines, last 400):'));
    expect(text, isNot(contains(receiptLine(seq: 50).trim())));
    expect(text, contains(receiptLine(seq: 51).trim()));
    expect(text, contains('pushes=450'));
  });

  test('every scenario of the table has its text', () {
    expect(fieldTestScenarios, hasLength(26));
    expect(fieldTestScenarios.toSet(), hasLength(26));
    // the reviewer's phone-only questions are rows of their own
    expect(
      fieldTestScenarios,
      containsAll(<String>[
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
      ]),
    );
  });

  test('signing out silences the phone before the server is asked', () async {
    final Harness h = Harness();
    final FieldTestController c = await signedIn(h);
    expect(h.alerts.signedInHere, isTrue);
    bool? asked;
    h.alerts.onSignedIn = (bool _) =>
        asked = h.server.calls.contains('signOut');
    await c.signOut();
    expect(h.alerts.signedInHere, isFalse);
    expect(asked, isFalse);
    expect(h.server.calls, contains('signOut'));
    c.dispose();
  });
}
