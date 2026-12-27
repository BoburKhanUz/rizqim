import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_ui/pos_ui.dart';
import 'package:rizqim_cashier/src/features/order/order_page.dart';

import 'support/harness.dart';

/// Wave X round 2 (audit au1 F3): a pre-ordered dish that cannot be cooked at arrival (stop-list, off the menu)
/// shows its `unavailable_reason` on the line; the send answers 422 `item_unavailable` (nothing reaches the
/// kitchen) and the till points at the line and offers to remove or replace it.
void main() {
  const String reason = "Stop-listda: bugun tugagan.";

  List<Map<String, Object?>> items(Map<String, Object?> order) =>
      (order['items']! as List<Object?>).cast<Map<String, Object?>>();

  /// A table order whose two lines wait for the guests (held, unsent); the first cannot be cooked.
  Future<(CashierHarness, String, int)> arrived(WidgetTester tester) async {
    final CashierHarness h = CashierHarness();
    final String uuid = h.state.seedOrder(
      tableId: 1,
      guests: 2,
      lines: const <(int, String)>[(3, '1'), (4, '2')],
    );
    for (final Map<String, Object?> i in items(h.state.orders[uuid]!)) {
      i
        ..['kitchen_status'] = 'pending'
        ..['fire_mode'] = 'hold'
        ..['sent_at'] = null;
    }
    final Map<String, Object?> off = items(h.state.orders[uuid]!).first;
    off['unavailable_reason'] = reason;
    await pumpHome(tester, h);
    await tester.tap(find.text('1-xona'));
    await tester.pumpAndSettle();
    expect(find.byType(OrderPage), findsOneWidget);
    return (h, uuid, off['id']! as int);
  }

  Finder strip(int id) => find.byKey(ValueKey<String>('item-unavailable-$id'));

  testWidgets('the line tells why the dish is unavailable', (
    WidgetTester tester,
  ) async {
    final (CashierHarness h, String uuid, int id) = await arrived(tester);
    expect(strip(id), findsOneWidget);
    expect(
      find.textContaining("Yo'q edi, hisobga kirmaydi: $reason"),
      findsOneWidget,
    );
    // Not money: the line shows no price (the server counts it 0 and voids it when the bill is created)
    expect(
      tester
          .widget<PosOrderLineTile>(find.byKey(ValueKey<String>('item-$id')))
          .amount,
      isNull,
    );
    expect(
      tester
          .widget<PosOrderLineTile>(
            find.byKey(
              ValueKey<String>(
                'item-${items(h.state.orders[uuid]!).last['id']}',
              ),
            ),
          )
          .amount,
      isNotNull,
    );
    // The other line carries nothing
    final int other = items(h.state.orders[uuid]!).last['id']! as int;
    expect(strip(other), findsNothing);
  });

  testWidgets('send is refused item_unavailable: a dialog names the line; "Olib tashlash" removes it and the rest goes to the '
      'kitchen on the next send', (WidgetTester tester) async {
    final (CashierHarness h, String uuid, int id) = await arrived(tester);
    await tester.tap(find.text('Hozir yuborish'));
    await tester.pumpAndSettle();

    expect(
      find.byKey(const ValueKey<String>('item-unavailable-dialog')),
      findsOneWidget,
    );
    expect(find.textContaining(': mavjud emas'), findsOneWidget);
    expect(find.textContaining(reason), findsWidgets);
    // Nothing was sent
    expect(
      items(h.state.orders[uuid]!)
          .every((Map<String, Object?> i) => i['sent_at'] == null),
      isTrue,
    );

    await tester.tap(find.byKey(const ValueKey<String>('unavailable-remove')));
    await tester.pumpAndSettle();
    final Map<String, Object?> gone = items(h.state.orders[uuid]!)
        .firstWhere((Map<String, Object?> i) => i['id'] == id);
    expect(gone['kitchen_status'], 'void');
    expect(strip(id), findsNothing);

    await tester.tap(find.text('Hozir yuborish'));
    await tester.pumpAndSettle();
    expect(
      find.byKey(const ValueKey<String>('item-unavailable-dialog')),
      findsNothing,
    );
    final Map<String, Object?> sent = items(h.state.orders[uuid]!)
        .firstWhere((Map<String, Object?> i) => i['id'] != id);
    expect(sent['sent_at'], isNotNull);
    await tester.pump(const Duration(seconds: 6));
  });

  testWidgets(
    '"Almashtirish" removes the line and sends the cashier to the menu search',
    (WidgetTester tester) async {
      final (CashierHarness h, String uuid, int id) = await arrived(tester);
      await tester.tap(find.text('Hozir yuborish'));
      await tester.pumpAndSettle();
      await tester.tap(
        find.byKey(const ValueKey<String>('unavailable-replace')),
      );
      await tester.pumpAndSettle();
      expect(
        items(h.state.orders[uuid]!).firstWhere(
          (Map<String, Object?> i) => i['id'] == id,
        )['kitchen_status'],
        'void',
      );
      expect(
        find.textContaining("O'rniga menyudan boshqa taom"),
        findsOneWidget,
      );
      await tester.pump(const Duration(seconds: 6));
    },
  );

  testWidgets('"Yopish" changes nothing: the line and its reason stay', (
    WidgetTester tester,
  ) async {
    final (CashierHarness h, String uuid, int id) = await arrived(tester);
    await tester.tap(find.text('Hozir yuborish'));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(AlertDialog, 'Yopish').first);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Yopish'));
    await tester.pumpAndSettle();
    expect(strip(id), findsOneWidget);
    expect(
      items(
        h.state.orders[uuid]!,
      ).firstWhere((Map<String, Object?> i) => i['id'] == id)['kitchen_status'],
      'pending',
    );
  });
}
