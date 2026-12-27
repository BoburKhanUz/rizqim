import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_data/testing.dart';
import 'package:rizqim_cashier/src/features/order/order_page.dart';
import 'package:rizqim_cashier/src/shell/limited_mode.dart';

import 'offline_test.dart' show drive;
import 'support/harness.dart';
import 'support/order_helpers.dart';
import 'support/p22.dart';

/// Audit F9: the cashier is told about a wrong device clock (also online with an empty queue), and goes on selling.
void main() {
  testWidgets(
    'a device clock 5 hours ahead of the server: the banner says so while online, the sale is not stopped',
    (WidgetTester tester) async {
      final SyncStore store = await SyncStore.open(MemorySyncStorage());
      final P22 p = P22(offlineStore: store);
      p.state.openShift();
      // The server's clock is right, the device's (the harness clock) is 5 hours ahead
      final DateTime server = p.h.now.subtract(const Duration(hours: 5));
      p.state.now = () => server;
      p.state.seedOrder(tableId: 1, guests: 3);
      await pumpHome(tester, p.h);

      expect(find.text("Diqqat: qurilma soati noto'g'ri"), findsOneWidget);
      expect(
        find.textContaining("Qurilma soati noto'g'ri: serverdan farqi"),
        findsOneWidget,
      );
      expect(find.textContaining('Internetsiz rejim'), findsNothing);
      expect(p.h.data.offline!.status.clockIssue, TillClockIssue.skew);

      // Selling goes on: a round on the room
      await openPlace(tester, '1-xona');
      await tester.tap(menuTile(1));
      await tester.pumpAndSettle();
      await tester.tap(sendButton);
      await tester.pumpAndSettle();
      expect(p.h.data.offline!.status.canOpenOrders, isTrue);
      expect(p.h.adapter.to('POST', '/pos/orders/'), isNotEmpty);
    },
  );

  testWidgets(
    'a device clock set back during an outage: the banner names it next to the limited mode lines',
    (WidgetTester tester) async {
      final SyncStore store = await SyncStore.open(MemorySyncStorage());
      final P22 p = P22(offlineStore: store);
      p.state.openShift();
      // (the server's clock stays right when the device's is moved)
      final DateTime server = p.h.now;
      p.state.now = () => server;
      await pumpHome(tester, p.h);
      expect(find.textContaining('Qurilma soati'), findsNothing);

      p.h.adapter.offline = true;
      await drive(tester, p.h.data.floor.load());
      p.h.now = p.h.now.subtract(const Duration(hours: 3));
      // (the next reading of the clock finds it: here the check of the connection)
      await drive(tester, p.h.data.floor.load());
      await tester.pump(const Duration(seconds: 61));
      await tester.pumpAndSettle();

      expect(p.h.data.offline!.status.clockIssue, TillClockIssue.setBack);
      expect(
        find.textContaining('Qurilma soati orqaga surilgan'),
        findsOneWidget,
      );
      expect(p.h.data.offline!.status.canOpenOrders, isTrue);

      // Back online: the server's time shows the device clock 3 hours behind
      p.h.adapter.offline = false;
      // (the probe of the limited mode finds the server)
      for (var i = 0; i < 20 && p.h.data.offline!.active; i++) {
        await tester.pump(const Duration(seconds: 30));
      }
      await tester.pumpAndSettle();
      expect(p.h.data.offline!.active, isFalse);
      expect(p.h.data.offline!.status.clockIssue, TillClockIssue.skew);
      expect(
        clockWarningLine(p.h.data.offline!.status),
        contains("Qurilma soati noto'g'ri: serverdan farqi (3 soat)"),
      );
    },
  );

  testWidgets(
    'a device clock 5 hours ahead, offline: the age of the queue is the real one, and nobody is told to change the clock',
    (WidgetTester tester) async {
      final SyncStore store = await SyncStore.open(MemorySyncStorage());
      final P22 p = P22(offlineStore: store);
      p.state.openShift();
      DateTime server = p.h.now.subtract(const Duration(hours: 5));
      p.state.now = () => server;
      p.state.seedOrder(tableId: 1, guests: 3);
      await pumpHome(tester, p.h);
      p.h.adapter.offline = true;
      await drive(tester, p.h.data.floor.load());
      await tester.pumpAndSettle();
      await openPlace(tester, '1-xona');
      await tester.tap(menuTile(1));
      await tester.pumpAndSettle();
      await tester.tap(sendButton);
      await tester.pumpAndSettle();
      Navigator.of(tester.element(find.byType(OrderPage))).pop();
      await tester.pumpAndSettle();

      // Ten minutes pass on both clocks
      server = server.add(const Duration(minutes: 10));
      p.h.now = p.h.now.add(const Duration(minutes: 10));
      await tester.pump(const Duration(seconds: 31));
      await tester.pumpAndSettle();
      expect(find.textContaining('eng eskisi 10 daqiqa oldin'), findsOneWidget);
      expect(find.textContaining("o'zi to'g'rilanadi"), findsOneWidget);
      expect(find.textContaining("Planshet soatini to'g'rilang"), findsNothing);

      // Back online, the queue drains: now the cashier may put the tablet right
      FakeSyncBackend(p.state);
      p.h.adapter.offline = false;
      await drive(tester, p.h.data.offline!.syncNow());
      await tester.pumpAndSettle();
      expect(p.h.data.offline!.active, isFalse);
      expect(
        find.textContaining("Planshet soatini to'g'rilang"),
        findsOneWidget,
      );
    },
  );

  testWidgets(
    'a device clock 5 hours ahead: what the till prints is dated by the till\'s time, not the tablet\'s',
    (WidgetTester tester) async {
      final SyncStore store = await SyncStore.open(MemorySyncStorage());
      final P22 p = P22(offlineStore: store);
      p.state.openShift();
      final DateTime server = p.h.now.subtract(const Duration(hours: 5));
      p.state.now = () => server;
      await pumpHome(tester, p.h);
      // (receipts, the X and Z reports, labels and talons all take their "Chop etildi" time from here)
      expect(p.h.services.now(), server);
    },
  );

  test('the lines of the three cases', () {
    OfflineStatus s(TillClockIssue issue, {bool online = true}) =>
        OfflineStatus.evaluate(
          now: DateTime.utc(2026, 10, 22, 13),
          limits: const OfflineLimits(),
          online: online,
          queueSize: 0,
          queuedOrders: 0,
          errorsCount: 0,
          clockIssue: issue,
          clockIssueBy: const Duration(hours: 3),
        );
    expect(
      clockWarningLine(s(TillClockIssue.skew)),
      contains('serverdan farqi (3 soat)'),
    );
    expect(
      clockWarningLine(s(TillClockIssue.setBack)),
      contains('orqaga surilgan (3 soat)'),
    );
    expect(
      clockWarningLine(s(TillClockIssue.changed)),
      contains("aloqa yo'q paytida o'zgargan (3 soat)"),
    );
    expect(s(TillClockIssue.none).clockWarning, isFalse);
    for (final TillClockIssue issue in <TillClockIssue>[
      TillClockIssue.skew,
      TillClockIssue.setBack,
      TillClockIssue.changed,
    ]) {
      expect(
        clockWarningLine(s(issue)),
        contains("Planshet soatini to'g'rilang."),
      );
      expect(
        clockWarningLine(s(issue, online: false)),
        allOf(contains("o'zgartirmang"), isNot(contains("to'g'rilang."))),
      );
    }
  });
}
