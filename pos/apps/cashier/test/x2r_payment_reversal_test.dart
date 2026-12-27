import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_data/testing.dart';

import 'support/harness.dart';
import 'support/p22.dart';

/// Wave X round 2 (audit au3 M1): a payment on a bill that is not fully paid is given back whole from the billing
/// page ("To'lovni qaytarish"): a reason, the manager's approval as for any refund, no refund receipt
/// (`fiscal.status` = `not_required`), cash leaves the drawer; the bill left without a payment is void.
void main() {
  Map<String, Object?> bodyOf(RequestOptions o) => o.data is Map
      ? (o.data! as Map<Object?, Object?>).cast<String, Object?>()
      : (jsonDecode(o.data! as String) as Map<Object?, Object?>)
            .cast<String, Object?>();

  /// A table order billed once, 50 000 so'm of it paid in cash: the billing page open.
  Future<(P22, String, PosBill)> partPaid(
    WidgetTester tester, {
    String tender = 'cash',
  }) async {
    final P22 p = P22();
    p.state.openShift();
    final String uuid = p.state.seedOrder(tableId: 1, guests: 2);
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
        tenders: <PosTenderInput>[
          tender == 'cash'
              ? const PosTenderInput.cash(PosMoney.som(50000))
              : const PosTenderInput.card(
                  PosMoney.som(50000),
                  cardType: 'uzcard',
                  transactionId: 'T-1',
                ),
        ],
      ),
    );
    await openBilling(tester, uuid);
    return (p, uuid, bill);
  }

  final Finder reverse = find.byKey(const ValueKey<String>('bill-reverse-1'));

  testWidgets('the whole payment goes back: fixed amount, reason, manager PIN; no refund receipt, the drawer opens, the bill '
      'is void', (WidgetTester tester) async {
    final (P22 p, String uuid, PosBill _) = await partPaid(tester);
    final int receiptsBefore = p.receipts.length;
    final int kicksBefore = p.drawerKicks;
    // A paid bill's "Pulni qaytarish" is not this
    expect(buttonLabeled('Pulni qaytarish'), findsNothing);

    await tester.tap(reverse);
    await tester.pumpAndSettle();
    expect(
      find.widgetWithText(AlertDialog, "To'lovni qaytarish"),
      findsOneWidget,
    );
    expect(find.textContaining("faqat to'liq qaytariladi"), findsOneWidget);
    // The amount is not typed: the whole of the payment
    expect(
      find.widgetWithText(TextField, 'Qaytariladigan summa'),
      findsNothing,
    );
    expect(
      find.byKey(const ValueKey<String>('reversal-amount')),
      findsOneWidget,
    );

    // A reason is required
    await tapButton(tester, 'Qaytarish');
    expect(find.text('Sababini yozing.'), findsOneWidget);
    expect(p.backend.refunds, isEmpty);

    await tester.tap(find.text("Xato to'lov"));
    await tester.pumpAndSettle();
    await tapButton(tester, 'Qaytarish');
    // The cashier has no pos.refund: the manager approves, as for any refund
    expect(find.text("Menejer tasdig'i"), findsOneWidget);
    await typePin(tester, '5926');
    await tester.pumpAndSettle();

    final Map<String, Object?> sent = bodyOf(
      p.h.adapter.to('POST', '/refunds').last,
    );
    expect(sent['amount'], '50000.00');
    expect(sent['reason'], "Xato to'lov");
    expect(sent['approval_token'], isNotNull);
    final Map<String, Object?> refund = p.backend.refunds.single;
    expect(
      (refund['fiscal']! as Map<String, Object?>)['status'],
      'not_required',
    );
    expect(p.backend.bills[uuid]!.single['status'], 'void');
    // No refund receipt is printed; the cash leaves the drawer
    // (the drawer kick is a job of its own, with no text)
    expect(p.receipts.skip(receiptsBefore).join().trim(), isEmpty);
    expect(p.drawerKicks, kicksBefore + 1);
    expect(find.textContaining('Qaytarish cheki chiqmaydi'), findsOneWidget);
    expect(find.byType(AlertDialog), findsNothing);
    await tester.pump(const Duration(seconds: 6));
  });

  testWidgets('a card payment is reversed without touching the drawer', (
    WidgetTester tester,
  ) async {
    final (P22 p, String _, PosBill _) = await partPaid(tester, tender: 'card');
    final int kicksBefore = p.drawerKicks;
    await tester.tap(reverse);
    await tester.pumpAndSettle();
    await tester.tap(find.text("Xato to'lov"));
    await tester.pumpAndSettle();
    await tapButton(tester, 'Qaytarish');
    await typePin(tester, '5926');
    await tester.pumpAndSettle();
    expect(p.backend.refunds.single['method'], 'card');
    expect(p.drawerKicks, kicksBefore);
    await tester.pump(const Duration(seconds: 6));
  });

  testWidgets(
    'reversal_must_be_full: the server tells what is left; the dialog stays and shows it',
    (WidgetTester tester) async {
      final (P22 p, String _, PosBill _) = await partPaid(tester);
      p.h.adapter.respond = (RequestOptions o) =>
          o.method == 'POST' && o.uri.path.endsWith('/refunds')
          ? const FakeResponse(422, <String, Object?>{
              'success': false,
              'message': "To'lanmagan schyotdagi to'lov faqat to'liq qaytariladi: 50000.00 so'm.",
              'data': <String, Object?>{
                'reason': 'reversal_must_be_full',
                'left': '50000.00',
              },
            })
          : null;
      await tester.tap(reverse);
      await tester.pumpAndSettle();
      await tester.tap(find.text("Xato to'lov"));
      await tester.pumpAndSettle();
      await tapButton(tester, 'Qaytarish');
      await tester.pumpAndSettle();
      expect(
        find.textContaining("faqat to'liq qaytariladi: 50000.00"),
        findsOneWidget,
      );
      expect(
        find.widgetWithText(AlertDialog, "To'lovni qaytarish"),
        findsOneWidget,
      );
      expect(p.backend.refunds, isEmpty);
    },
  );

  testWidgets('no action on a bill nobody paid into, nor offline', (
    WidgetTester tester,
  ) async {
    final P22 p = P22();
    p.state.openShift();
    final String uuid = p.state.seedOrder(tableId: 1, guests: 2);
    await pumpHome(tester, p.h);
    final PosOrder order = await settle(tester, p.h.data.orders.get(uuid));
    await settle(
      tester,
      p.h.data.billing.createBills(uuid, version: order.version),
    );
    await openBilling(tester, uuid);
    expect(reverse, findsNothing);
  });
}
