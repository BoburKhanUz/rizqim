import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:partner_data/partner_data.dart';
import 'package:partner_data/testing.dart';
import 'package:rizqim_partner/src/platform/alert_platform.dart';
import 'package:rizqim_partner/src/shell/notice.dart';
import 'package:rizqim_partner/src/shell/sign_out.dart';

import 'support/harness.dart';
import 'support/shell_harness.dart';

/// Whatever keeps this phone silent is said on every screen of the shell, in red and with the way out of it
/// (docs/PHASE8_PLAN.md 4.5): the person must not learn it from an order that nobody heard.
void main() {
  Finder key(String k) => find.byKey(Key(k));
  Notice notice(WidgetTester tester, String k) =>
      tester.widget<Notice>(find.byKey(Key(k)));

  /// The phone was tested, another one of the branch as well: nothing else is wrong.
  Future<ShellWorld> open(
    WidgetTester tester, {
    AlertStatus status = healthyPhone,
  }) async {
    final ShellWorld w = ShellWorld();
    w.alerts.current = status;
    w.server.devices['other'] = FakeDevice('other', 32, w.server.now)
      ..pushToken = 'push-2'
      ..readyAt = w.server.now;
    await openApp(tester, w, signedIn: 31);
    w.device(31).readyAt = w.server.now;
    w.server.markChanged();
    await read(tester, w);
    return w;
  }

  Future<void> comeBack(WidgetTester tester) async {
    setAppState(tester, toBackground);
    setAppState(tester, toFront);
    await settle(tester);
  }

  for (final (String name, AlertStatus status, String k, String word, String to)
      in <(String, AlertStatus, String, String, String)>[
        (
          'Do Not Disturb',
          healthyPhone.copyWith(dnd: true),
          'notice-dnd',
          'Bezovta qilmang',
          'openDndSettings',
        ),
        (
          'alarm volume zero',
          healthyPhone.copyWith(alarmVolume: 0),
          'notice-volume',
          'Budilnik ovozi',
          'openSoundSettings',
        ),
      ]) {
    testWidgets('$name: said over home and orders, with the way out', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = await open(tester, status: status);
      expect(notice(tester, k).tone, NoticeTone.danger);
      expect(notice(tester, k).text, contains(word));
      w.services.tab.value = '/orders';
      await settle(tester);
      expect(key(k), findsOneWidget);
      w.alerts.calls.clear();
      await tapKey(tester, '$k-open');
      expect(w.alerts.calls, contains(to));
      w.alerts.change(healthyPhone);
      await comeBack(tester);
      expect(key(k), findsNothing);
      await closeApp(tester, w);
    });

    testWidgets('$name begins while the app is open: known with the next '
        'answer of the server', (WidgetTester tester) async {
      final ShellWorld w = await open(tester);
      expect(key(k), findsNothing);
      // The volume keys and a schedule of the phone tell the app nothing
      w.alerts.current = status;
      await read(tester, w);
      expect(key(k), findsOneWidget);
      w.alerts.current = healthyPhone;
      await read(tester, w);
      expect(key(k), findsNothing);
      await closeApp(tester, w);
    });
  }

  testWidgets('both at once: both are said', (WidgetTester tester) async {
    final ShellWorld w = await open(
      tester,
      status: healthyPhone.copyWith(dnd: true, alarmVolume: 0),
    );
    expect(key('notice-dnd'), findsOneWidget);
    expect(key('notice-volume'), findsOneWidget);
    await closeApp(tester, w);
  });

  testWidgets('a phone that is well, one that does not say, and somebody off '
      'work: nothing of it', (WidgetTester tester) async {
    final ShellWorld w = await open(tester);
    expect(key('notice-dnd'), findsNothing);
    expect(key('notice-volume'), findsNothing);
    expect(key('notice-alarm-off'), findsNothing);
    w.alerts.current = const AlertStatus();
    await read(tester, w);
    expect(key('notice-volume'), findsNothing);
    expect(key('notice-alarm-off'), findsNothing);
    w.alerts.current = healthyPhone.copyWith(dnd: true, alarmVolume: 0);
    w.server.staff[31]!.awayUntil = w.server.now.add(const Duration(hours: 2));
    w.server.markChanged();
    await read(tester, w);
    expect(key('notice-away'), findsOneWidget);
    expect(key('notice-dnd'), findsNothing);
    expect(key('notice-volume'), findsNothing);
    await closeApp(tester, w);
  });

  group('"Signalsiz davom etish"', () {
    final AlertStatus off = healthyPhone.copyWith(notificationsEnabled: false);

    testWidgets('the alarm is off, and that is what is said', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = await open(tester, status: off);
      expect(w.session.bootstrap!.alertReady, isFalse);
      await tapKey(tester, 'alarm-blocked-go-on');
      expect(notice(tester, 'notice-alarm-off').tone, NoticeTone.danger);
      expect(
        notice(tester, 'notice-alarm-off').text,
        contains("Signal o'chiq"),
      );
      expect(key('notice-not-tested'), findsNothing);
      w.alerts.calls.clear();
      await tapKey(tester, 'notice-alarm-off-fix');
      expect(w.alerts.calls, contains('requestNotifications'));
      w.alerts.change(healthyPhone);
      await comeBack(tester);
      expect(key('notice-alarm-off'), findsNothing);
      await closeApp(tester, w);
    });

    testWidgets('it holds for the day; the next day the page is back', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = await open(tester, status: off);
      await tapKey(tester, 'alarm-blocked-go-on');
      // 13:00 at the store; the same evening
      w.server.advance(const Duration(hours: 9));
      await comeBack(tester);
      expect(key('alarm-blocked'), findsNothing);
      // Past midnight in the app: nobody is interrupted ...
      w.server.advance(const Duration(hours: 4));
      await read(tester, w);
      expect(key('alarm-blocked'), findsNothing);
      // ... the first time they come back to it
      await comeBack(tester);
      expect(key('alarm-blocked'), findsOneWidget);
      await tapKey(tester, 'alarm-blocked-go-on');
      await comeBack(tester);
      expect(key('alarm-blocked'), findsNothing);
      await closeApp(tester, w);
    });

    testWidgets('the count of time stood still in the night: known as soon as '
        'the server answers', (WidgetTester tester) async {
      final ShellWorld w = await open(tester, status: off);
      await tapKey(tester, 'alarm-blocked-go-on');
      w.server.offline = true;
      await comeBack(tester);
      expect(key('alarm-blocked'), findsNothing);
      w.server
        ..offline = false
        ..advance(const Duration(hours: 20));
      await read(tester, w);
      expect(key('alarm-blocked'), findsOneWidget);
      await closeApp(tester, w);
    });
  });

  group('a sign-out that failed', () {
    testWidgets('the person is still signed in, and the phone rings', (
      WidgetTester tester,
    ) async {
      final _BadLive live = _BadLive();
      final ShellWorld w = ShellWorld(live: live);
      await openApp(tester, w, signedIn: 31);
      live.bad = true;
      Object? thrown;
      unawaited(
        signOutHere(w.services).then<void>(
          (_) {},
          onError: (Object e) {
            thrown = e;
          },
        ),
      );
      await settle(tester);
      expect(thrown, isStateError);
      expect(w.session.stage, isNot(SessionStage.signedOut));
      expect(w.alerts.signedInHere, isTrue);
      w.alerts
        ..background()
        ..push(const RingingAlert(alertId: '9001', storeId: '999'));
      expect(w.alerts.sounds, 1);
      await closeApp(tester, w);
    });
  });
}

/// Its channel cannot be closed.
class _BadLive extends FakePartnerLive {
  bool bad = false;

  @override
  Future<void> close() {
    if (bad) {
      bad = false;
      throw StateError('close');
    }
    return super.close();
  }
}
