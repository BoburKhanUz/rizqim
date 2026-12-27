import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_data/testing.dart';

import 'support/harness.dart';
import 'support/counter.dart';
import 'support/order_helpers.dart';

/// Wave S: the last live line of a `ready`, unpaid COUNTER order is voided (the server takes a void on a ready order
/// only when it is not a hall order: PosOrderService::isReadyUnpaidCounterOrder; a ready table order answers
/// `order_closed`, online and through the offline queue alike). The order would stay `ready` with a total of 0
/// (its number on the customers' board, billing answers `nothing_to_bill`), so the cashier is asked
/// "Buyurtmani bekor qilasizmi?" in the cancel flow's own reason dialog (one dialog, not a question and then a second
/// dialog for the reason; review N1), and the manager's approval follows.
void main() {
  /// A counter (no table) order in the floor page's side list.
  Future<void> openCounterOrder(WidgetTester tester, String uuid) async {
    await tester.tap(find.byKey(ValueKey<String>('untabled-$uuid')));
    await tester.pumpAndSettle();
  }

  Future<int> voidOnlyLine(
    WidgetTester tester,
    CashierHarness h,
    String uuid,
  ) async {
    final int id = items(h.state.orders[uuid]!).single['id']! as int;
    await tester.tap(find.byKey(ValueKey<String>('item-$id')));
    await tester.pumpAndSettle();
    await tester.tap(buttonLabeled("O'chirish"));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(ChoiceChip, 'Mehmon voz kechdi'));
    await tester.pumpAndSettle();
    await tester.tap(buttonLabeled("O'chirish").last);
    await tester.pumpAndSettle();
    await typePin(tester, '5926');
    await tester.pumpAndSettle();
    expect(items(h.state.orders[uuid]!).single['kitchen_status'], 'void');
    return id;
  }

  testWidgets(
    'voiding the last line of a ready order asks once, in the cancel reason dialog; a reason and yes cancel it',
    (WidgetTester tester) async {
      final CashierHarness h = CashierHarness();
      final String uuid = h.state.seedOrder(
        lines: const <(int, String)>[(4, '3')],
      );
      h.state.orders[uuid]!['status'] = 'ready';
      await pumpHome(tester, h);
      await openCounterOrder(tester, uuid);

      await voidOnlyLine(tester, h, uuid);
      // ONE dialog for the one decision (review N1): the cancel flow's own reason dialog, asked as the question
      expect(find.text('Buyurtmani bekor qilasizmi?'), findsOneWidget);
      expect(find.byType(AlertDialog), findsOneWidget);
      expect(find.textContaining("Buyurtmada taom qolmadi"), findsOneWidget);
      expect(find.widgetWithText(ChoiceChip, 'Xato ochildi'), findsOneWidget);
      expect(buttonLabeled('Qoldirish'), findsOneWidget);
      expect(h.state.orders[uuid]!['status'], 'ready');

      // A reason is required before the cancel can be confirmed
      await tester.tap(buttonLabeled('Bekor qilish'));
      await tester.pumpAndSettle();
      expect(find.byType(AlertDialog), findsOneWidget);
      expect(h.state.orders[uuid]!['status'], 'ready');

      await tester.tap(find.widgetWithText(ChoiceChip, 'Xato ochildi'));
      await tester.pumpAndSettle();
      await tester.tap(buttonLabeled('Bekor qilish'));
      await tester.pumpAndSettle();
      // No second question: straight to the manager's approval
      expect(find.widgetWithText(ChoiceChip, 'Xato ochildi'), findsNothing);
      expect(find.text('Buyurtmani bekor qilasizmi?'), findsNothing);
      await typePin(tester, '5926');
      await tester.pumpAndSettle();
      expect(h.state.orders[uuid]!['status'], 'canceled');
    },
  );

  testWidgets('the cashier may leave the emptied ready order as it is', (
    WidgetTester tester,
  ) async {
    final CashierHarness h = CashierHarness();
    final String uuid = h.state.seedOrder(
      lines: const <(int, String)>[(4, '3')],
    );
    h.state.orders[uuid]!['status'] = 'ready';
    await pumpHome(tester, h);
    await openCounterOrder(tester, uuid);

    await voidOnlyLine(tester, h, uuid);
    await tester.tap(buttonLabeled('Qoldirish'));
    await tester.pumpAndSettle();
    expect(find.text('Buyurtmani bekor qilasizmi?'), findsNothing);
    expect(find.text('Buyurtmani bekor qilish'), findsNothing);
    expect(h.state.orders[uuid]!['status'], 'ready');
  });

  testWidgets(
    'no question while a line is left, nor for an order that is not ready',
    (WidgetTester tester) async {
      final CashierHarness h = CashierHarness();
      // An open (not ready) order loses its only line: new lines may still be added, nothing is asked
      final String uuid = h.state.seedOrder(
        tableId: 1,
        lines: const <(int, String)>[(4, '3')],
      );
      await pumpHome(tester, h);
      await openPlace(tester, '1-xona');
      await voidOnlyLine(tester, h, uuid);
      expect(find.text('Buyurtmani bekor qilasizmi?'), findsNothing);
    },
  );

  testWidgets('a ready order with a line left is not asked about', (
    WidgetTester tester,
  ) async {
    final CashierHarness h = CashierHarness();
    final String uuid = h.state.seedOrder(
      lines: const <(int, String)>[(4, '3'), (1, '1')],
    );
    h.state.orders[uuid]!['status'] = 'ready';
    await pumpHome(tester, h);
    await openCounterOrder(tester, uuid);
    final int id = items(h.state.orders[uuid]!).first['id']! as int;
    await tester.tap(find.byKey(ValueKey<String>('item-$id')));
    await tester.pumpAndSettle();
    await tester.tap(buttonLabeled("O'chirish"));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(ChoiceChip, 'Mehmon voz kechdi'));
    await tester.pumpAndSettle();
    await tester.tap(buttonLabeled("O'chirish").last);
    await tester.pumpAndSettle();
    await typePin(tester, '5926');
    await tester.pumpAndSettle();
    expect(items(h.state.orders[uuid]!).first['kitchen_status'], 'void');
    expect(find.text('Buyurtmani bekor qilasizmi?'), findsNothing);
  });

  testWidgets(
    'wave V, offline: the last (unsent) line of a ready order is voided through the queue; the cancel needs the '
    'server, so it is not asked for and the cashier is told',
    (WidgetTester tester) async {
      final SyncStore store = await SyncStore.open(MemorySyncStorage());
      final CashierHarness h = CashierHarness(offlineStore: store);
      FakeSyncBackend(h.state);
      final String uuid = h.state.seedOrder(
        lines: const <(int, String)>[(4, '3')],
        sent: false,
      );
      h.state.orders[uuid]!['status'] = 'ready';
      await pumpHome(tester, h);
      await openCounterOrder(tester, uuid);
      h.adapter.offline = true;

      final int id = items(h.state.orders[uuid]!).single['id']! as int;
      await tester.tap(find.byKey(ValueKey<String>('item-$id')));
      await tester.pumpAndSettle();
      await tester.tap(buttonLabeled("O'chirish"));
      await tester.pumpAndSettle();
      await tester.tap(buttonLabeled("O'chirish").last);
      await tester.pumpAndSettle();

      // Voided on the till, queued for the server
      expect(
        store.pending.map((SyncOperation o) => o.type),
        contains(SyncOpType.orderVoid),
      );
      // The cancel is not a queued operation: no dialog that could only end in "internet kerak"
      expect(find.text('Buyurtmani bekor qilasizmi?'), findsNothing);
      expect(find.byType(AlertDialog), findsNothing);
      expect(
        find.textContaining('internet tiklangach bekor qiling'),
        findsOneWidget,
      );

      h.adapter.offline = false;
      await drive(tester, h.data.offline!.syncNow());
      expect(store.pendingCount, 0);
      expect(items(h.state.orders[uuid]!).single['kitchen_status'], 'void');
    },
  );

  testWidgets('wave X: a ready HALL order takes no void, as on the server: offline the till refuses it with a clear message '
      'and queues nothing', (WidgetTester tester) async {
    final SyncStore store = await SyncStore.open(MemorySyncStorage());
    final CashierHarness h = CashierHarness(offlineStore: store);
    FakeSyncBackend(h.state);
    final String uuid = h.state.seedOrder(
      tableId: 1,
      lines: const <(int, String)>[(4, '3')],
      sent: false,
    );
    h.state.orders[uuid]!['status'] = 'ready';
    await pumpHome(tester, h);
    await openPlace(tester, '1-xona');
    h.adapter.offline = true;

    final int id = items(h.state.orders[uuid]!).single['id']! as int;
    await tester.tap(find.byKey(ValueKey<String>('item-$id')));
    await tester.pumpAndSettle();
    await tester.tap(buttonLabeled("O'chirish"));
    await tester.pumpAndSettle();
    await tester.tap(buttonLabeled("O'chirish").last);
    await tester.pumpAndSettle();

    expect(
      store.pending.map((SyncOperation o) => o.type),
      isNot(contains(SyncOpType.orderVoid)),
    );
    expect(
      find.textContaining(
        "Tayyor bo'lgan stol buyurtmasidan taom o'chirilmaydi",
      ),
      findsOneWidget,
    );
    expect(
      items(h.state.orders[uuid]!).single['kitchen_status'],
      isNot('void'),
    );

    h.adapter.offline = false;
    await drive(tester, h.data.offline!.syncNow());
    expect(store.pendingCount, 0);
    // The error toast and the till.s offline timers run out
    await tester.pump(const Duration(seconds: 30));
    await tester.pumpAndSettle();
  });

  testWidgets(
    'wave X: online the server refuses a void on a ready hall order (order_closed)',
    (WidgetTester tester) async {
      final CashierHarness h = CashierHarness();
      final String uuid = h.state.seedOrder(
        tableId: 1,
        lines: const <(int, String)>[(4, '3')],
        sent: false,
      );
      h.state.orders[uuid]!['status'] = 'ready';
      await pumpHome(tester, h);
      await openPlace(tester, '1-xona');
      final int id = items(h.state.orders[uuid]!).single['id']! as int;
      await tester.tap(find.byKey(ValueKey<String>('item-$id')));
      await tester.pumpAndSettle();
      await tester.tap(buttonLabeled("O'chirish"));
      await tester.pumpAndSettle();
      await tester.tap(buttonLabeled("O'chirish").last);
      await tester.pumpAndSettle();
      expect(
        items(h.state.orders[uuid]!).single['kitchen_status'],
        isNot('void'),
      );
      expect(
        find.textContaining('Buyurtma yopilgan yoki bekor qilingan'),
        findsOneWidget,
      );
      expect(find.text('Buyurtmani bekor qilasizmi?'), findsNothing);
    },
  );
}
