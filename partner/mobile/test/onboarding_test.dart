import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:partner_data/testing.dart';
import 'package:rizqim_partner/src/features/onboarding/checks_page.dart';
import 'package:rizqim_partner/src/features/onboarding/maker_guide.dart';
import 'package:rizqim_partner/src/features/onboarding/routes.dart';
import 'package:rizqim_partner/src/platform/alert_platform.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'support/harness.dart';
import 'support/shell_harness.dart';

/// The checks of the alarm on this phone and its test on a locked screen.
void main() {
  setUp(() => SharedPreferences.setMockInitialValues(<String, Object>{}));

  Finder key(String k) => find.byKey(Key(k));
  CheckCard card(WidgetTester tester, String k) =>
      tester.widget<CheckCard>(find.byKey(Key(k), skipOffstage: false));

  Future<void> go(WidgetTester tester, String route) async {
    tester
        .state<NavigatorState>(find.byType(Navigator).first)
        .pushNamed<Object?>(route);
    await settle(tester);
  }

  Future<ShellWorld> checks(
    WidgetTester tester, {
    AlertStatus status = healthyPhone,
    bool push = true,
  }) async {
    final ShellWorld w = ShellWorld(push: push);
    w.alerts.current = status;
    // Tall: every card is built
    await openApp(tester, w, signedIn: 31, size: const Size(412, 4000));
    if (key('alarm-blocked').evaluate().isNotEmpty) {
      await tapKey(tester, 'alarm-blocked-go-on');
    }
    await go(tester, onboardingRoute);
    return w;
  }

  Future<void> press(WidgetTester tester, String cardKey) async {
    final Finder button = find.descendant(
      of: key(cardKey),
      matching: find.byType(OutlinedButton),
    );
    await tester.tap(button);
    await settle(tester);
  }

  testWidgets(
    'a healthy phone: only the test and the maker\'s steps are left',
    (WidgetTester tester) async {
      final ShellWorld w = await checks(
        tester,
        status: healthyPhone.copyWith(batteryUnrestricted: true),
      );
      for (final String k in <String>[
        'check-notifications',
        'check-push',
        'check-volume',
        'check-dnd',
        'check-call',
        'check-battery',
      ]) {
        expect(card(tester, k).tone, CheckTone.good, reason: k);
        expect(card(tester, k).actionLabel, isNull, reason: k);
      }
      expect(card(tester, 'check-test').tone, CheckTone.bad);
      // Both silences are said although neither is on
      expect(card(tester, 'check-dnd').text, contains('ovoz chiqarmaydi'));
      expect(card(tester, 'check-call').text, contains('ovoz chiqarmaydi'));
      await closeApp(tester, w);
    },
  );

  for (final (
        String name,
        AlertStatus status,
        String cardKey,
        CheckTone tone,
        String call,
      )
      in <(String, AlertStatus, String, CheckTone, String)>[
        (
          'notifications off',
          healthyPhone.copyWith(notificationsEnabled: false),
          'check-notifications',
          CheckTone.bad,
          'requestNotifications',
        ),
        (
          'the channel off',
          healthyPhone.copyWith(
            alarm: const AlertChannelState(exists: true, importance: 0),
          ),
          'check-notifications',
          CheckTone.bad,
          'openNotificationSettings:alarm',
        ),
        (
          'alarm volume zero',
          healthyPhone.copyWith(alarmVolume: 0),
          'check-volume',
          CheckTone.bad,
          'openSoundSettings',
        ),
        (
          'alarm volume low',
          healthyPhone.copyWith(alarmVolume: 2),
          'check-volume',
          CheckTone.warning,
          'openSoundSettings',
        ),
        (
          'Do Not Disturb',
          healthyPhone.copyWith(dnd: true),
          'check-dnd',
          CheckTone.warning,
          'openDndSettings',
        ),
        (
          'battery restricted',
          healthyPhone.copyWith(batteryUnrestricted: false),
          'check-battery',
          CheckTone.warning,
          'openBatterySettings',
        ),
        (
          'power save',
          healthyPhone.copyWith(batteryUnrestricted: true, powerSave: true),
          'check-battery',
          CheckTone.warning,
          'openBatterySettings',
        ),
      ]) {
    testWidgets('$name: said, and its button opens the right page', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = await checks(tester, status: status);
      expect(card(tester, cardKey).tone, tone);
      w.alerts.calls.clear();
      await press(tester, cardKey);
      expect(w.alerts.calls, contains(call));
      // Put right there: the page knows as soon as the person is back
      w.alerts.change(healthyPhone.copyWith(batteryUnrestricted: true));
      setAppState(tester, toBackground);
      setAppState(tester, toFront);
      await settle(tester);
      expect(card(tester, cardKey).tone, CheckTone.good);
      await closeApp(tester, w);
    });
  }

  testWidgets('nothing is promised before the phone has passed its test', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = await checks(
      tester,
      status: healthyPhone.copyWith(batteryUnrestricted: true),
    );
    String text(String k) => card(tester, k).text;
    expect(text('check-notifications'), contains('sinov'));
    expect(text('check-notifications'), isNot(contains('ham chaladi')));
    expect(text('check-battery'), contains('sinov'));
    expect(text('check-battery'), isNot(contains("cheklovi yo'q")));
    w.device(31).readyAt = w.server.now;
    w.server.markChanged();
    await read(tester, w);
    expect(text('check-notifications'), contains('ham chaladi'));
    expect(text('check-battery'), contains("cheklovi yo'q"));
    await closeApp(tester, w);
  });

  testWidgets('a call is on: said, nothing to press', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = await checks(
      tester,
      status: healthyPhone.copyWith(inCall: true),
    );
    expect(card(tester, 'check-call').tone, CheckTone.warning);
    expect(card(tester, 'check-call').actionLabel, isNull);
    await closeApp(tester, w);
  });

  testWidgets('the push token is not at the server: said, tried again', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = ShellWorld();
    w.server.fault('/push-token', kind: FaultKind.noAnswer, times: -1);
    await openApp(tester, w, signedIn: 31, size: const Size(412, 4000));
    await go(tester, onboardingRoute);
    expect(w.services.tokens.missing, isTrue);
    expect(
      find.byKey(const Key('notice-no-token'), skipOffstage: false),
      findsOneWidget,
    );
    expect(card(tester, 'check-push').tone, CheckTone.bad);
    w.server.faults.clear();
    await press(tester, 'check-push');
    expect(w.services.tokens.sent, isTrue);
    expect(card(tester, 'check-push').tone, CheckTone.good);
    await closeApp(tester, w);
  });

  testWidgets('no token from Google', (WidgetTester tester) async {
    final ShellWorld w = await checks(tester, push: false);
    expect(card(tester, 'check-push').tone, CheckTone.bad);
    expect(card(tester, 'check-push').text, contains('Google'));
    await closeApp(tester, w);
  });

  testWidgets('"Bajardim" is remembered; the app\'s page opens', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = await checks(tester);
    expect(card(tester, 'check-guide').title, contains('Xiaomi'));
    expect(card(tester, 'check-guide').tone, CheckTone.warning);
    await press(tester, 'check-guide');
    expect(w.alerts.calls, contains('openAppSettings'));
    await tapKey(tester, 'guide-done');
    expect(card(tester, 'check-guide').tone, CheckTone.good);
    await goBack(tester);
    await go(tester, onboardingRoute);
    expect(card(tester, 'check-guide').tone, CheckTone.good);
    await closeApp(tester, w);
  });

  test('whose phone it is', () {
    expect(Maker.of('Xiaomi'), Maker.xiaomi);
    expect(Maker.of('Redmi'), Maker.xiaomi);
    expect(Maker.of('POCO'), Maker.xiaomi);
    expect(Maker.of('samsung'), Maker.samsung);
    expect(Maker.of('OPPO'), Maker.oppo);
    expect(Maker.of('realme'), Maker.oppo);
    expect(Maker.of('vivo'), Maker.vivo);
    expect(Maker.of('HUAWEI'), Maker.huawei);
    expect(Maker.of('HONOR'), Maker.huawei);
    expect(Maker.of('TECNO MOBILE LIMITED'), Maker.tecno);
    expect(Maker.of('INFINIX MOBILITY LIMITED'), Maker.tecno);
    expect(Maker.of('Google'), Maker.other);
    expect(Maker.of(''), Maker.other);
  });

  group('the test alarm', () {
    Future<ShellWorld> page(WidgetTester tester, {bool push = true}) async {
      final ShellWorld w = ShellWorld(push: push);
      w.alerts.current = healthyPhone.copyWith(fieldTest: false);
      await openApp(tester, w, signedIn: 31);
      await go(tester, alarmTestRoute);
      return w;
    }

    Future<void> comes(
      WidgetTester tester,
      ShellWorld w,
      String outcome, {
      String? note,
      int seq = 1,
    }) async {
      w.server.advance(const Duration(seconds: 16));
      w.alerts.journal +=
          receiptLine(event: 'test', id: 'test', seq: seq, outcome: outcome) +
          (note == null ? '' : 'N;1800000001000;3601000;7;$note;test;$seq;.\n');
      await tester.pump(const Duration(seconds: 2));
      await settle(tester);
    }

    testWidgets('it rang on the locked phone; "Eshitdim" makes it ready', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = await page(tester);
      await tapKey(tester, 'test-start');
      expect(key('test-lock-now'), findsOneWidget);
      expect(find.textContaining('0:1'), findsOneWidget);
      expect(key('test-heard'), findsNothing);
      await comes(tester, w, 'rang', note: 'test_locked');
      expect(key('test-rang'), findsOneWidget);
      // Nothing is ready until the person says so and the server answers
      expect(w.device(31).readyAt, isNull);
      w.server.fault('/confirm', kind: FaultKind.noAnswer);
      await tapKey(tester, 'test-heard');
      expect(key('test-done'), findsNothing);
      expect(key('test-problem'), findsOneWidget);
      await tapKey(tester, 'test-heard');
      expect(key('test-done'), findsOneWidget);
      expect(w.device(31).readyAt, w.server.now);
      expect(w.session.bootstrap!.alertReady, isTrue);
      await closeApp(tester, w);
    });

    for (final (String outcome, String? note, String result)
        in <(String, String?, String)>[
          ('inaudible', 'test_locked', 'test-inaudible'),
          ('blocked', null, 'test-blocked'),
          ('silent_dnd', null, 'test-dnd'),
          ('silent_front', null, 'test-front'),
          ('silent_call', null, 'test-call'),
        ]) {
      testWidgets('$outcome: said as it was, no "Eshitdim"', (
        WidgetTester tester,
      ) async {
        final ShellWorld w = await page(tester);
        await tapKey(tester, 'test-start');
        await comes(tester, w, outcome, note: note);
        expect(key(result), findsOneWidget);
        expect(key('test-heard'), findsNothing);
        expect(key('test-start'), findsOneWidget);
        await closeApp(tester, w);
      });
    }

    testWidgets('the phone was not locked: again, or a phone without a lock', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = await page(tester);
      await tapKey(tester, 'test-start');
      await comes(tester, w, 'rang', note: 'test_unlocked');
      expect(key('test-rangUnlocked'), findsOneWidget);
      await tapKey(tester, 'test-start');
      // The result before does not answer for the new one
      expect(key('test-lock-now'), findsOneWidget);
      await comes(tester, w, 'rang', note: 'test_locked', seq: 2);
      expect(key('test-rang'), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('it did not come: said, by the server\'s clock', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = await page(tester);
      await tapKey(tester, 'test-start');
      await tester.pump(const Duration(minutes: 5));
      expect(key('test-late'), findsNothing);
      w.server.advance(const Duration(seconds: 76));
      await tester.pump(const Duration(seconds: 2));
      await settle(tester);
      expect(key('test-late'), findsOneWidget);
      expect(key('test-heard'), findsNothing);
      await closeApp(tester, w);
    });

    testWidgets('the server has no phone to send it to', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = await page(tester, push: false);
      await tapKey(tester, 'test-start');
      expect(key('test-no-device'), findsOneWidget);
      expect(key('test-lock-now'), findsNothing);
      await closeApp(tester, w);
    });

    testWidgets('too many tests, no connection: why is said', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = await page(tester);
      w.server.fault(
        '/alerts/test',
        kind: FaultKind.status,
        status: 429,
        headers: const <String, String>{'retry-after': '3600'},
      );
      await tapKey(tester, 'test-start');
      expect(key('test-problem'), findsOneWidget);
      w.server.offline = true;
      await tapKey(tester, 'test-start');
      expect(key('test-problem'), findsOneWidget);
      expect(key('test-lock-now'), findsNothing);
      await closeApp(tester, w);
    });

    const String oldRing = 'N;1800000001000;3601000;7;test_locked;test;1;.\n';
    final String oldTest = '${receiptLine(event: 'test', id: 'test')}$oldRing';

    testWidgets(
      'a test of another day is no answer: no result, no "Eshitdim"',
      (WidgetTester tester) async {
        final ShellWorld w = ShellWorld();
        w.alerts.journal = oldTest;
        await openApp(tester, w, signedIn: 31);
        await go(tester, alarmTestRoute);
        expect(key('test-rang'), findsNothing);
        expect(key('test-heard'), findsNothing);
        expect(key('test-start'), findsOneWidget);
        // Nor when the phone is looked at again
        setAppState(tester, toBackground);
        setAppState(tester, toFront);
        await settle(tester);
        expect(key('test-heard'), findsNothing);
        await closeApp(tester, w);
      },
    );

    testWidgets('its own notification tapped while the page is open', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = await page(tester);
      w.alerts.journal = oldTest;
      expect(key('test-heard'), findsNothing);
      w.alerts
        ..opened = const OpenedAlert(alertId: 'test')
        ..tell(const AlertOpened());
      await settle(tester);
      expect(key('test-rang'), findsOneWidget);
      expect(key('test-heard'), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('the alarm was switched off after it rang: no "Eshitdim"', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = await page(tester);
      await tapKey(tester, 'test-start');
      await comes(tester, w, 'rang', note: 'test_locked');
      expect(key('test-heard'), findsOneWidget);
      for (final AlertStatus status in <AlertStatus>[
        healthyPhone.copyWith(notificationsEnabled: false),
        // The phone does not say what it can do
        const AlertStatus(),
      ]) {
        w.alerts.change(status);
        setAppState(tester, toBackground);
        setAppState(tester, toFront);
        await settle(tester);
        if (key('alarm-blocked').evaluate().isNotEmpty) {
          await tapKey(tester, 'alarm-blocked-go-on');
        }
        expect(key('test-heard'), findsNothing, reason: '$status');
      }
      await closeApp(tester, w);
    });

    testWidgets('a tapped test notification opens its result', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = ShellWorld();
      w.alerts
        ..journal =
            '${receiptLine(event: 'test', id: 'test')}'
            'N;1800000001000;3601000;7;test_locked;test;1;.\n'
        ..opened = const OpenedAlert(
          alertId: 'test',
          orderUuid: '',
          storeId: '',
        );
      await openApp(tester, w, signedIn: 31);
      expect(key('test-rang'), findsOneWidget);
      await closeApp(tester, w);
    });
  });

  testWidgets('a phone that was never tested: the shell says so', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = ShellWorld();
    await openApp(tester, w, signedIn: 31);
    w.device(31).readyAt = null;
    await read(tester, w);
    // The only phone of the branch; with another one that rings it is the notice of this phone
    await tapKey(tester, 'notice-no-phone-open');
    expect(key('check-test'), findsOneWidget);
    await goBack(tester);
    w.server.devices['other'] = FakeDevice('other', 32, w.server.now)
      ..pushToken = 'push-2'
      ..readyAt = w.server.now;
    w.server.markChanged();
    await read(tester, w);
    await tapKey(tester, 'notice-not-tested-open');
    expect(key('check-test'), findsOneWidget);
    await closeApp(tester, w);
  });
}
