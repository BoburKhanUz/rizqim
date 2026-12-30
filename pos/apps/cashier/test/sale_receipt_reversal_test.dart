import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';

import 'support/harness.dart';
import 'support/look.dart';
import 'support/order_helpers.dart';
import 'support/p22.dart';

/// A bill is paid in parts, one part is given back while the bill is open, then the rest is paid: the sale receipt and
/// the counter's receipt on the screen tell the payments that stand (they add up to the total) and their change. A
/// refund of the closed sale changes nothing on a copy of its receipt.
void main() {
  const PosTenderInput card = PosTenderInput.card(
    PosMoney.som(2000),
    cardType: 'uzcard',
    transactionId: 'T-1',
  );
  const PosTenderInput wrong = PosTenderInput.cash(
    PosMoney.som(1000),
    tendered: PosMoney.som(5000),
  );

  Future<PosBill> pay(
    WidgetTester tester,
    P22 p,
    String bill,
    PosTenderInput t,
  ) async => (await settle(
    tester,
    p.h.data.billing.pay(bill, tenders: <PosTenderInput>[t]),
  )).bill;

  Future<void> giveBack(WidgetTester tester, P22 p, PosPayment payment) async {
    await settle(
      tester,
      p.h.data.billing.refund(
        paymentUuid: payment.uuid,
        amount: payment.amount,
        reason: 'Xato',
      ),
    );
  }

  /// 2 000 by card and 1 000 in cash (4 000 change), the 1 000 given back.
  Future<PosBill> reversed(WidgetTester tester, P22 p, String bill) async {
    await pay(tester, p, bill, card);
    final PosBill two = await pay(tester, p, bill, wrong);
    await giveBack(tester, p, two.payments.last);
    return two;
  }

  /// The money part of a printed receipt, spaces squeezed.
  List<String> money(String receipt) => <String>[
    for (final String line in receipt.split('\n'))
      if (RegExp(r'^(Naqd|Karta|Uzcard|UZCARD|Qaytim).*:')
          .hasMatch(line.trim()))
        line.trim().replaceAll(RegExp(r'\s+'), ' '),
  ];

  for (final bool registered in <bool>[true, false]) {
    testWidgets(
      'the copy of the receipt, ${registered ? 'as registered' : 'made from the bill'}: the part given back is not on it, before and after a refund of the sale',
      (WidgetTester tester) async {
        final P22 p = P22();
        p.state.openShift();
        final String uuid = p.state.seedOrder(tableId: 1, guests: 2);
        await pumpHome(tester, p.h, name: 'Malika Rahimova');
        final PosOrder order = await settle(tester, p.h.data.orders.get(uuid));
        final PosBill bill = (await settle(
          tester,
          p.h.data.billing.createBills(uuid, version: order.version),
        )).bills.single;
        await reversed(tester, p, bill.uuid);
        final PosMoney rest = bill.total - const PosMoney.som(2000);
        final PosBill sold = await pay(
          tester,
          p,
          bill.uuid,
          PosTenderInput.cash(rest, tendered: rest + const PosMoney.som(500)),
        );
        expect(sold.isPaid, isTrue);
        if (!registered) {
          p.backend.receipts.clear();
          (p.backend.bills[uuid]!.single['fiscal']! as Map<String, Object?>)
              .remove('receipt');
        }

        Future<List<String>> copy() async {
          final int before = p.receipts.length;
          await openBilling(tester, uuid);
          await tapText(tester, 'Chek nusxasi');
          expect(p.receipts, hasLength(before + 1));
          await tester.pageBack();
          await tester.pumpAndSettle();
          return money(p.receipts.last);
        }

        final List<String> asSold = await copy();
        expect(asSold, <Matcher>[
          endsWith(': 2 000'),
          endsWith(': ${paperAmount(rest)}'),
          equals('Qaytim: 500'),
        ]);

        // The sale is given back, one payment after the other: its receipt still says how it was paid
        for (final PosPayment x in sold.payments) {
          if (x.status == 'refunded') continue;
          await giveBack(tester, p, x);
          expect(await copy(), asSold);
        }
      },
    );
  }

  testWidgets('the counter\'s receipt on the screen says the same', (
    WidgetTester tester,
  ) async {
    final P22 p = await till(counter: true);
    await pumpHome(tester, p.h, name: 'Malika Rahimova');
    await section(tester, 'Tez kassa');
    await tester.tap(menuTile(1));
    await tester.pumpAndSettle();
    await tapKey(tester, 'counter-pay');
    await tester.pageBack();
    await tester.pumpAndSettle();
    final String uuid = p.state.orders.keys.single;
    await reversed(tester, p, '${p.backend.bills[uuid]!.single['uuid']}');
    // Read again, then the rest: 3 000 of 5 000
    await tapKey(tester, 'counter-pay');
    await tester.pageBack();
    await tester.pumpAndSettle();
    await tapKey(tester, 'counter-pay');
    await enter(tester, 'tender-given', '3500');
    await tapKey(tester, 'payment-submit');
    await tapKey(tester, 'counter-receipt');
    final Finder sheet = find.byType(BottomSheet);
    Finder shown(String text) =>
        find.descendant(of: sheet, matching: find.text(text));
    expect(shown(uzs(2000)), findsOneWidget);
    expect(shown(uzs(3000)), findsOneWidget);
    expect(shown(uzs(1000)), findsNothing);
    expect(shown('Qaytim'), findsOneWidget);
    expect(shown(uzs(500)), findsOneWidget);
  });
}
