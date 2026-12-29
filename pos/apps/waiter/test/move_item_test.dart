import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_waiter/src/features/order/order_page.dart';
import 'package:rizqim_waiter/src/shell/approval_dialog.dart';

import 'support/harness.dart';

/// Review L (LH 7): one dish, or a part of it, to another table from the waiter's phone.
void main() {
  List<Map<String, Object?>> items(WaiterHarness h, String uuid) =>
      (h.state.orders[uuid]!['items']! as List<Object?>)
          .cast<Map<String, Object?>>();

  Future<String> open(
    WidgetTester tester,
    WaiterHarness h, {
    bool printed = false,
  }) async {
    final String uuid = seedWaiterOrder(
      h,
      tableId: 1,
      lines: const <(int, String)>[(1, '2'), (4, '1')],
    );
    if (printed) h.state.billPrinted.add(uuid);
    await pumpHome(tester, h);
    await tester.tap(find.text('1-xona'));
    await tester.pumpAndSettle();
    expect(find.byType(OrderPage), findsOneWidget);
    return uuid;
  }

  Future<void> tapMove(WidgetTester tester, Object? id) async {
    final Finder f = find.byKey(ValueKey<String>('move-item-$id'));
    await tester.ensureVisible(f);
    await tester.pumpAndSettle();
    await tester.tap(f);
    await tester.pumpAndSettle();
  }

  testWidgets('one of two portions goes to a new bill at a free table', (
    WidgetTester tester,
  ) async {
    final WaiterHarness h = WaiterHarness();
    final String uuid = await open(tester, h);
    await tapMove(tester, items(h, uuid).first['id']);
    await tester.tap(find.byIcon(Icons.remove).last);
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const ValueKey<String>('move-to-table-3')));
    await tester.pumpAndSettle();

    final Map<String, Object?> body = bodies(h, 'POST', '/move').single;
    expect(body['quantity'], '1.000');
    expect(body['to_table_id'], 3);
    expect(items(h, uuid).first['quantity'], 1);
    expect(find.textContaining("ko'chirildi: 3-xona"), findsOneWidget);
    expect(find.byType(OrderPage), findsOneWidget);
  });

  testWidgets('after the bill was printed a manager approves', (
    WidgetTester tester,
  ) async {
    final WaiterHarness h = WaiterHarness();
    final String uuid = await open(tester, h, printed: true);
    await tapMove(tester, items(h, uuid).first['id']);
    await tester.tap(find.byKey(const ValueKey<String>('move-to-table-3')));
    for (var i = 0; i < 4; i++) {
      await tester.pump(const Duration(milliseconds: 250));
    }
    expect(find.byType(ManagerApprovalDialog), findsOneWidget);
    expect(items(h, uuid), hasLength(2));
    await typePin(tester, '5926');
    await tester.pumpAndSettle();
    expect(items(h, uuid), hasLength(1));
  });

  testWidgets('the last dish: what is lost is named before it goes', (
    WidgetTester tester,
  ) async {
    final WaiterHarness h = WaiterHarness();
    final String uuid = await open(tester, h);
    final String to = seedWaiterOrder(h, tableId: 3);
    h.state.moveLoses = <String, Object?>{
      'total_before': '94400.00',
      'total_after': '103400.00',
      'lost': <String, Object?>{
        'discount': '18000.00',
        'discount_reason': 'Doimiy mijoz',
        'waived': <Object?>[
          <String, Object?>{
            'charge': 'service_charge',
            'label': 'Xizmat haqi',
            'amount': '9000.00',
          },
        ],
      },
      'discount': <String, Object?>{'before': '0.00', 'after': '0.00'},
    };
    final Object? id = items(h, uuid).first['id'];
    final Finder target = find.byKey(ValueKey<String>('move-to-order-$to'));

    await tapMove(tester, id);
    await tester.ensureVisible(target);
    await tester.tap(target);
    await tester.pumpAndSettle();
    expect(
      find.textContaining("chegirmasi bekor bo'ladi: 18\u00a0000"),
      findsOneWidget,
    );
    await tester.tap(find.text('Bekor qilish').last);
    await tester.pumpAndSettle();
    expect(items(h, uuid), hasLength(2));

    await tapMove(tester, id);
    await tester.ensureVisible(target);
    await tester.tap(target);
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const ValueKey<String>('move-loses-yes')));
    await tester.pumpAndSettle();
    expect(items(h, uuid), hasLength(1));
    expect(
      bodies(h, 'POST', '/move').map((Map<String, Object?> b) => b['ask_lost']),
      <Object?>[true, true, null],
    );
    expect(find.textContaining('chegirma u bilan yopildi'), findsOneWidget);
  });

  testWidgets('without the internet the button is off', (
    WidgetTester tester,
  ) async {
    final WaiterHarness h = WaiterHarness();
    final String uuid = await open(tester, h);
    h.adapter.offline = true;
    await tester.tap(find.byTooltip('Yangilash'));
    await tester.pumpAndSettle();
    final IconButton b = tester.widget<IconButton>(
      find.byKey(ValueKey<String>('move-item-${items(h, uuid).first['id']}')),
    );
    expect(b.onPressed, isNull);
    h.adapter.offline = false;
    await tester.tap(find.text('Qayta urinish'));
    await tester.pumpAndSettle();
  });
}
