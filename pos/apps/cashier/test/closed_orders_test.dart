import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_data/testing.dart';
import 'package:rizqim_cashier/src/features/billing/billing_page.dart';
import 'package:rizqim_cashier/src/features/queue/closed_orders.dart';

import 'support/counter.dart';
import 'support/harness.dart';
import 'support/p22.dart';

/// Review L, finding 8: every closed order of today is found at the till by scrolling or by the number on the guest's
/// paper, in the queue and from the counter page; more than 300 - the server is asked; without internet - what the
/// till holds, and it says so.
void main() {
  Finder key(String k) => find.byKey(ValueKey<String>(k));
  Finder row(String uuid) => key('finished-$uuid');

  /// [count] paid orders, the first the oldest: codes C0000..., talon numbers 1...
  List<String> seedClosed(P22 p, int count) => <String>[
    for (var i = 0; i < count; i++)
      () {
        final String uuid = p.state.seedOrder(age: const Duration(hours: 5));
        p.state.orders[uuid]!
          ..['channel'] = 'pos_takeaway'
          ..['type'] = 'pickup'
          ..['status'] = 'delivered'
          ..['short_code'] = 'C${'$i'.padLeft(4, '0')}'
          ..['queue'] = <String, Object?>{'number': i + 1, 'status': 'handed'}
          ..['closed_at'] = p.state
              .now()
              .subtract(Duration(seconds: 30 * (count - i)))
              .toUtc()
              .toIso8601String();
        return uuid;
      }(),
  ];

  Future<void> goOffline(WidgetTester tester, P22 p) async {
    p.h.adapter.offline = true;
    p.h.data.floor.load().ignore();
    for (var i = 0; i < 50 && !p.h.data.offline!.active; i++) {
      await tester.pump(const Duration(milliseconds: 100));
    }
    await tester.pumpAndSettle();
    expect(p.h.data.offline!.active, isTrue);
  }

  Future<void> goOnline(WidgetTester tester, P22 p) async {
    p.h.adapter.offline = false;
    p.h.data.offline!.syncNow().ignore();
    for (var i = 0; i < 300 && p.h.data.offline!.active; i++) {
      await tester.pump(const Duration(milliseconds: 100));
    }
    await tester.pumpAndSettle();
  }

  testWidgets(
    'the queue: the whole list by scrolling, any order by its number',
    (WidgetTester tester) async {
      final P22 p = P22();
      p.state.openShift();
      final List<String> uuids = seedClosed(p, 120);
      await pumpHome(tester, p.h);
      await openSection(tester, 'Navbat');
      expect(find.text('Bugun yopilgan (120)'), findsOneWidget);
      expect(row(uuids.last), findsOneWidget);
      expect(row(uuids.first), findsNothing);

      // Everything is in this list: found without asking the server
      await enter(tester, 'closed-number', '1');
      expect(
        tester.getTopLeft(row(uuids[0])).dy,
        lessThan(tester.getTopLeft(row(uuids[110])).dy),
        reason: 'talon 1 before the codes with a 1',
      );
      await enter(tester, 'closed-number', '#c0004');
      expect(row(uuids[4]), findsOneWidget);
      expect(find.byType(ListTile).evaluate().length, 1);
      expect(p.backend.closedQueries.whereType<String>(), isEmpty);
      await enter(tester, 'closed-number', '999');
      expect(
        find.text('Bugun yopilganlar orasida bunday raqam topilmadi.'),
        findsOneWidget,
      );
      await tester.tap(find.byTooltip('Tozalash'));
      await tester.pumpAndSettle();

      // The oldest one: to the end of the list
      for (var i = 0; i < 20 && row(uuids.first).evaluate().isEmpty; i++) {
        await tester.drag(
          row(uuids.last).hitTestable().evaluate().isEmpty
              ? find.byType(ListTile).hitTestable().first
              : row(uuids.last),
          const Offset(0, -3000),
        );
        await tester.pumpAndSettle();
      }
      expect(row(uuids.first), findsOneWidget);
    },
  );

  testWidgets(
    'more than 300: the number is looked up by the server; an older server says nothing wrong',
    (WidgetTester tester) async {
      final P22 p = P22();
      p.state.openShift();
      final List<String> uuids = seedClosed(p, 305);
      await pumpHome(tester, p.h);
      await openSection(tester, 'Navbat');
      expect(find.text('Bugun yopilgan (300+)'), findsOneWidget);
      await enter(tester, 'closed-number', 'C0002');
      await tester.pump(const Duration(seconds: 1));
      await tester.pumpAndSettle();
      expect(p.backend.closedQueries.last, 'C0002');
      expect(row(uuids[2]), findsOneWidget);

      p.backend.closedSearch = false;
      await enter(tester, 'closed-number', 'C0003');
      await tester.pump(const Duration(seconds: 1));
      await tester.pumpAndSettle();
      expect(find.byType(ListTile), findsNothing);
      expect(
        find.text('Bugun yopilganlar orasida bunday raqam topilmadi.'),
        findsOneWidget,
      );
    },
  );

  testWidgets(
    'the counter page opens the same list; receipt copy and refund from there',
    (WidgetTester tester) async {
      final P22 p = P22();
      p.state.format = formatBlock();
      seedCounterMenu(p.state);
      p.state.openShift();
      final String uuid = p.state.seedOrder(age: const Duration(hours: 1));
      p.state.orders[uuid]!['channel'] = 'pos_takeaway';
      await pumpHome(tester, p.h);
      final PosOrder order = await settle(tester, p.h.data.orders.get(uuid));
      final PosBill bill = (await settle(
        tester,
        p.h.data.billing.createBills(uuid, version: order.version),
      )).bills.single;
      await settle(
        tester,
        p.h.data.billing.pay(
          bill.uuid,
          tenders: <PosTenderInput>[PosTenderInput.cash(bill.total)],
        ),
      );
      await tapKey(tester, 'counter-closed');
      expect(find.byType(ClosedOrdersPage), findsOneWidget);
      await enter(tester, 'closed-number', order.shortCode!);
      await tapKey(tester, 'finished-$uuid');
      expect(find.byType(BillingPage), findsOneWidget);
      expect(find.text('Pulni qaytarish'), findsOneWidget);
      await tester.tap(find.text('Chek nusxasi'));
      await tester.pumpAndSettle();
      expect(p.receipts.last, contains('NUSXA'));
    },
  );

  testWidgets('without internet: what the till holds, and it says so', (
    WidgetTester tester,
  ) async {
    final SyncStore store = await SyncStore.open(MemorySyncStorage());
    final P22 p = P22(offlineStore: store);
    FakeSyncBackend(p.state);
    p.state.openShift();
    final String elsewhere = seedClosed(p, 1).single;
    final String here = p.state.seedOrder(age: const Duration(hours: 1));
    await pumpHome(tester, p.h);
    await openSection(tester, 'Navbat');
    expect(row(elsewhere), findsOneWidget);
    // Paid here after the list was read
    final PosOrder order = await settle(tester, p.h.data.orders.get(here));
    final PosBill bill = (await settle(
      tester,
      p.h.data.billing.createBills(here, version: order.version),
    )).bills.single;
    await settle(
      tester,
      p.h.data.billing.pay(
        bill.uuid,
        tenders: <PosTenderInput>[PosTenderInput.cash(bill.total)],
      ),
    );
    await goOffline(tester, p);
    // The list on the screen is read again by its own timer
    await tester.pump(const Duration(seconds: 16));
    await tester.pumpAndSettle();
    expect(key('closed-held'), findsOneWidget);
    expect(find.textContaining("kassada saqlangan ro'yxat"), findsOneWidget);

    // Closed by another till: its receipt is not here, and it is not opened to be paid again
    await tapKey(tester, 'finished-$elsewhere');
    expect(find.byType(BillingPage), findsNothing);
    expect(
      find.textContaining('cheki shu kassada saqlanmagan'),
      findsOneWidget,
    );
    // This till's own: no longer among the open ones, and its copy is printed
    expect(find.text('Ochiq buyurtmalar (0)'), findsOneWidget);
    await tapKey(tester, 'finished-$here');
    expect(find.byType(BillingPage), findsOneWidget);
    await tester.tap(find.text('Chek nusxasi'));
    await tester.pumpAndSettle();
    expect(p.receipts.last, contains('NUSXA'));
    await goOnline(tester, p);
  });
}
