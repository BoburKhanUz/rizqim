import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_data/pos_data.dart';
import 'package:rizqim_cashier/src/features/order/order_page.dart';

import 'support/harness.dart';
import 'support/order_helpers.dart';
import 'support/p22.dart';

/// Review L (LH 7): one dish, or a part of it, to another table from the till.
void main() {
  Future<void> openMove(WidgetTester tester, Object? itemId) async {
    await tester.tap(find.byKey(ValueKey<String>('item-$itemId')));
    await tester.pumpAndSettle();
    await tester.tap(buttonLabeled("Boshqa stolga ko'chirish"));
    await tester.pumpAndSettle();
  }

  testWidgets(
    'a part of a dish goes to another open bill, nothing is printed',
    (WidgetTester tester) async {
      final CashierHarness h = CashierHarness();
      final String from = h.state.seedOrder(
        tableId: 1,
        lines: const <(int, String)>[(1, '3'), (4, '1')],
      );
      final String to = h.state.seedOrder(tableId: 12);
      await pumpHome(tester, h);
      await openPlace(tester, '1-xona');
      final Object? tea = items(h.state.orders[from]!).first['id'];

      await openMove(tester, tea);
      expect(find.text('Qancha: hammasi'), findsOneWidget);
      await tester.tap(find.byIcon(Icons.remove).last);
      await tester.pumpAndSettle();
      expect(find.textContaining('qolgani shu hisobda'), findsOneWidget);
      // The bill the dish stands on is not offered
      expect(find.byKey(ValueKey<String>('move-to-order-$from')), findsNothing);
      await tester.scrollUntilVisible(
        find.byKey(ValueKey<String>('move-to-order-$to')),
        200,
        scrollable: find
            .descendant(
              of: find.byType(AlertDialog),
              matching: find.byType(Scrollable),
            )
            .last,
      );
      await tester.tap(find.byKey(ValueKey<String>('move-to-order-$to')));
      await tester.pumpAndSettle();

      expect(items(h.state.orders[from]!).first['quantity'], 1);
      expect(items(h.state.orders[to]!).last['quantity'], 2);
      expect(items(h.state.orders[to]!).last['moved_from'], '1-xona');
      expect(find.textContaining("ko'chirildi: "), findsOneWidget);
      // The kitchen already has it: no ticket again
      expect(h.printerFor('server-2').received, isEmpty);
      expect(find.byType(OrderPage), findsOneWidget);
    },
  );

  testWidgets("after the guest's bill was printed the manager's PIN is asked", (
    WidgetTester tester,
  ) async {
    final CashierHarness h = CashierHarness();
    final String from = h.state.seedOrder(
      tableId: 1,
      lines: const <(int, String)>[(1, '1'), (4, '1')],
    );
    h.state.billPrinted.add(from);
    await pumpHome(tester, h);
    await openPlace(tester, '1-xona');

    await openMove(tester, items(h.state.orders[from]!).first['id']);
    // One portion: no quantity to choose
    expect(find.textContaining('Qancha:'), findsNothing);
    await tester.tap(find.byKey(const ValueKey<String>('move-to-table-3')));
    await tester.pumpAndSettle();
    expect(find.text("Menejer tasdig'i"), findsOneWidget);
    expect(items(h.state.orders[from]!), hasLength(2));
    await typePin(tester, '5926');
    await tester.pumpAndSettle();

    expect(items(h.state.orders[from]!), hasLength(1));
    final Map<String, Object?> opened = h.state.orders.values.last;
    expect((opened['table']! as Map<String, Object?>)['id'], 3);
    expect(items(opened).single['moved_from'], '1-xona');
  });

  testWidgets('offline the cashier is told at once and the dish stays', (
    WidgetTester tester,
  ) async {
    final P22 p = P22(offlineStore: await SyncStore.open(MemorySyncStorage()));
    p.state.openShift();
    final String from = p.state.seedOrder(tableId: 1);
    await pumpHome(tester, p.h);
    await openPlace(tester, '1-xona');
    p.h.adapter.offline = true;
    final Future<PosFloor> floor = p.h.data.floor.load();
    for (var i = 0; i < 50; i++) {
      await tester.pump(const Duration(milliseconds: 100));
    }
    await floor;
    expect(p.h.data.offline!.active, isTrue);

    await openMove(tester, items(p.state.orders[from]!).first['id']);
    expect(find.textContaining("Internet yo'q: taomni"), findsOneWidget);
    expect(find.byType(AlertDialog), findsNothing);
    expect(p.h.data.offline!.store.pendingCount, 0);

    p.h.adapter.offline = false;
    for (var i = 0; i < 100; i++) {
      await tester.pump(const Duration(milliseconds: 200));
    }
    await tester.pumpAndSettle();
  });
}
