import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:partner_data/testing.dart';
import 'package:rizqim_partner/src/platform/alert_platform.dart';

import 'support/shell_harness.dart';

/// The Dart side lives on while the phone is locked, and Kotlin tells it of every push there too. What rings then rings
/// for somebody who is not looking: nothing in the app may end it but the server's word.
void main() {
  Finder key(String k) => find.byKey(Key(k));
  int heard(ShellWorld w) => w.alerts.sounds;

  /// What the app told the phone to do; reading its state is nothing of that.
  List<String> told(ShellWorld w) => <String>[
    for (final String c in w.alerts.calls)
      if (c != 'status') c,
  ];

  Future<void> lock(WidgetTester tester, ShellWorld w) async {
    w.alerts.background();
    setAppState(tester, toBackground);
    await settle(tester);
  }

  Future<void> unlock(WidgetTester tester, ShellWorld w) async {
    w.alerts.foreground();
    setAppState(tester, toFront);
    await settle(tester);
  }

  Future<ShellWorld> open(WidgetTester tester) async {
    final ShellWorld w = ShellWorld();
    await openApp(tester, w, signedIn: 31);
    w.alerts.calls.clear();
    return w;
  }

  group('the test alarm', () {
    testWidgets('on the locked phone it rings until the person comes', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = await open(tester);
      await lock(tester, w);
      w.alerts.pushTest();
      expect(heard(w), 1);
      for (int s = 0; s < 44; s++) {
        await tester.pump(const Duration(seconds: 1));
        expect(heard(w), 1, reason: 'after ${s + 1} s');
      }
      expect(w.alerts.calls, isNot(contains('mute:test')));
      await unlock(tester, w);
      expect(heard(w), 0);
      await closeApp(tester, w);
    });

    testWidgets('in the open app a few seconds say that it came', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = await open(tester);
      w.alerts.pushTest();
      expect(heard(w), 1);
      await tester.pump(const Duration(seconds: 4));
      expect(heard(w), 1);
      // The notification shade over the app: it is still on the screen
      setAppState(tester, <AppLifecycleState>[AppLifecycleState.inactive]);
      await tester.pump(const Duration(seconds: 2));
      expect(heard(w), 0);
      await closeApp(tester, w);
    });

    testWidgets('locked while it sounds in the app: it goes on ringing', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = await open(tester);
      w.alerts.pushTest();
      await tester.pump(const Duration(seconds: 2));
      await lock(tester, w);
      await tester.pump(const Duration(seconds: 20));
      expect(heard(w), 1);
      expect(w.alerts.calls, isNot(contains('mute:test')));
      await unlock(tester, w);
      expect(heard(w), 0);
      await closeApp(tester, w);
    });
  });

  group('a ring on the locked phone goes on', () {
    testWidgets('read, and the list has it', (WidgetTester tester) async {
      final ShellWorld w = await open(tester);
      await lock(tester, w);
      final FakeOrder o = w.server.addOrder();
      final String id = '${w.server.alertOf(o.uuid)!.id}';
      w.alerts.push(RingingAlert(alertId: id, orderUuid: o.uuid, storeId: '7'));
      await settle(tester);
      await tester.pump(const Duration(seconds: 70));
      expect(w.data.alarms.open, hasLength(1));
      expect(w.alerts.notified, <String>{id});
      expect(told(w), isEmpty);
      await unlock(tester, w);
      expect(heard(w), 1);
      expect(key('alarm'), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('no connection there', (WidgetTester tester) async {
      final ShellWorld w = await open(tester);
      await lock(tester, w);
      w.server.offline = true;
      w.alerts.push(
        const RingingAlert(alertId: '9001', orderUuid: 'x', storeId: '7'),
      );
      await settle(tester);
      await tester.pump(const Duration(seconds: 70));
      expect(w.alerts.notified, <String>{'9001'});
      expect(told(w), isEmpty);
      // The person comes, and there is still no connection: it is shown by what the push said
      await unlock(tester, w);
      expect(heard(w), 1);
      expect(key('alarm'), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('the server fails', (WidgetTester tester) async {
      final ShellWorld w = await open(tester);
      await lock(tester, w);
      w.server.fault('/staff/alerts', kind: FaultKind.status, times: -1);
      w.alerts.push(const RingingAlert(alertId: '9001', storeId: '7'));
      await settle(tester);
      expect(w.alerts.notified, <String>{'9001'});
      expect(told(w), isEmpty);
      await closeApp(tester, w);
    });

    testWidgets('another store', (WidgetTester tester) async {
      final ShellWorld w = await open(tester);
      await lock(tester, w);
      w.alerts.push(const RingingAlert(alertId: '9001', storeId: '999'));
      await settle(tester);
      await tester.pump(const Duration(seconds: 70));
      expect(w.alerts.notified, <String>{'9001'});
      expect(told(w), isEmpty);
      await closeApp(tester, w);
    });

    testWidgets('... until the server says that it is over', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = await open(tester);
      await lock(tester, w);
      final FakeOrder o = w.server.addOrder();
      final String id = '${w.server.alertOf(o.uuid)!.id}';
      w.server.acceptBy(o.uuid, 32);
      w.alerts.push(RingingAlert(alertId: id, orderUuid: o.uuid, storeId: '7'));
      await settle(tester);
      expect(heard(w), 0);
      expect(told(w), <String>['closed:$id:false']);
      await closeApp(tester, w);
    });
  });
}
