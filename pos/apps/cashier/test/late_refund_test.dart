import 'dart:async';
import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_data/testing.dart';

import 'support/harness.dart';
import 'support/p22.dart';

/// Review L (LH 4), owner's decision: a guest comes back after the shift was closed. The cashier finds the receipt by
/// its number and gives the money back out of today's shift; too little cash in the drawer is a warning.
void main() {
  Map<String, Object?> bodyOf(RequestOptions o) => o.data is Map
      ? (o.data! as Map<Object?, Object?>).cast<String, Object?>()
      : (jsonDecode(o.data! as String) as Map<Object?, Object?>)
            .cast<String, Object?>();

  /// A bill paid in full yesterday, yesterday's Z, and today's shift with [openingCash] in the drawer.
  Future<(P22, String, PosBill)> paidYesterday(
    WidgetTester tester, {
    String tender = 'cash',
    String openingCash = '1000000.00',
    bool pickup = false,
  }) async {
    final P22 p = P22();
    p.state.openShift();
    p.state.shift!['opened_at'] = '2020-01-01T08:00:00.000Z';
    final String uuid = pickup
        ? p.backend.seedTillPickup()
        : p.state.seedOrder(tableId: 1, guests: 2);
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
              ? PosTenderInput.cash(bill.total)
              : PosTenderInput.card(
                  bill.total,
                  cardType: 'uzcard',
                  transactionId: 'T-1',
                ),
        ],
      ),
    );
    final Map<String, Object?> yesterday = p.state.shift!;
    p.backend.closedShifts['${yesterday['uuid']}'] = yesterday
      ..['status'] = 'closed';
    p.state.openShift(openingCash: openingCash);
    p.state.shift!['uuid'] = '44444444-4444-4444-8444-444444444444';
    for (final Map<String, Object?> b in p.backend.bills[uuid]!) {
      b['paid_at'] = '2020-01-01T18:00:00.000Z';
    }
    await settle(tester, p.h.data.session.loadBootstrap());
    return (p, uuid, bill);
  }

  /// "Smena" → "Eski chekni topish" → the number → the bill's page → "Pulni qaytarish".
  Future<void> findAndRefund(
    WidgetTester tester,
    P22 p,
    String uuid, {
    int? number,
  }) async {
    await openSection(tester, 'Smena');
    await openOldReceipt(tester);
    await enter(
      tester,
      'old-receipt-number',
      '#${p.state.orders[uuid]!['short_code']}-1',
    );
    await tapKey(tester, 'old-receipt-search');
    if (number != null) {
      expect(find.textContaining('Raqam $number · '), findsOneWidget);
      expect(
        find.textContaining('#${p.state.orders[uuid]!['short_code']} · '),
        findsOneWidget,
      );
    }
    await tapKey(tester, 'old-receipt-$uuid');
    await tapOn(tester, find.text('Pulni qaytarish'));
  }

  testWidgets(
    "yesterday's bill refunded in full stays that day's sale: no cancel button, the page says why",
    (WidgetTester tester) async {
      final (P22 p, String uuid, PosBill bill) = await paidYesterday(tester);
      p.state.orders[uuid]!['queue'] = <String, Object?>{'number': 21};
      await findAndRefund(tester, p, uuid, number: 21);
      await tapText(tester, 'Taom sifatsiz');
      await tapButton(tester, 'Qaytarish');
      await typePin(tester, '5926');
      await tester.pumpAndSettle();
      expect(p.backend.refunds.single['amount'], bill.total.toApiString());

      expect(find.byKey(const ValueKey<String>('sale-stays')), findsOneWidget);
      expect(
        find.byKey(const ValueKey<String>('cancel-after-refund')),
        findsNothing,
      );
      await tester.pump(const Duration(seconds: 6));
    },
  );

  testWidgets(
    "yesterday's bill is found by its number and refunded from today's shift; a short drawer warns once",
    (WidgetTester tester) async {
      final (P22 p, String uuid, PosBill _) = await paidYesterday(
        tester,
        openingCash: '1000.00',
      );
      await findAndRefund(tester, p, uuid);
      expect(find.textContaining("oldingi smenada to'langan"), findsOneWidget);

      await enterAmount(tester, '5000');
      await tapText(tester, 'Taom sifatsiz');
      await tapButton(tester, 'Qaytarish');
      await typePin(tester, '5926');
      await tester.pumpAndSettle();

      // The drawer should hold 1 000: a warning, and nothing is written yet
      expect(
        find.byKey(const ValueKey<String>('refund-short')),
        findsOneWidget,
      );
      expect(p.backend.refunds, isEmpty);
      // Once more: the same approval (the manager is not asked twice)
      await tapButton(tester, 'Baribir qaytarish');
      expect(find.text("Menejer tasdig'i"), findsNothing);

      final Map<String, Object?> sent = bodyOf(
        p.h.adapter.to('POST', '/refunds').last,
      );
      expect(sent['cash_short_ok'], true);
      expect(sent['approval_token'], isNotNull);
      expect(sent['shift_uuid'], p.state.shift!['uuid']);
      expect(p.backend.refunds.single['method'], 'cash');
      expect(p.receipts.last, contains('QAYTARISH'));
      await tester.pump(const Duration(seconds: 6));

      // Today's X names the bill and its day
      final PosShiftReport x = (await settle(
        tester,
        p.h.data.shifts.xReport('${p.state.shift!['uuid']}'),
      )).report!;
      expect(x.lateRefunds.count, 1);
      expect(
        x.lateRefundItems.single.number,
        '${p.state.orders[uuid]!['short_code']}-1',
      );
    },
  );

  testWidgets(
    'a card payment in cash: the cashier is told to leave the bank terminal alone, the drawer opens',
    (WidgetTester tester) async {
      final (P22 p, String uuid, PosBill _) = await paidYesterday(
        tester,
        tender: 'card',
      );
      final int kicks = p.drawerKicks;
      await findAndRefund(tester, p, uuid);
      expect(find.textContaining("o'sha karta bilan"), findsOneWidget);
      await tapText(tester, 'Naqd qaytarish');
      expect(find.textContaining('ikki marta oladi'), findsOneWidget);
      await enterAmount(tester, '5000');
      await tapText(tester, 'Taom sifatsiz');
      await tapButton(tester, 'Qaytarish');
      await typePin(tester, '5926');
      await tester.pumpAndSettle();
      expect(bodyOf(p.h.adapter.to('POST', '/refunds').last)['method'], 'cash');
      expect(p.backend.refunds.single['method'], 'cash');
      expect(p.drawerKicks, kicks + 1);
      await tester.pump(const Duration(seconds: 6));
    },
  );

  // Review LR, E1: an online pickup paid here yesterday and cancelled since waits in "Mijozga qaytariladigan pul"
  testWidgets(
    'cancelled after the shift was closed: the row opens the bill, the money goes back there once',
    (WidgetTester tester) async {
      final (P22 p, String uuid, PosBill bill) = await paidYesterday(
        tester,
        pickup: true,
      );
      p.state.orders[uuid]!['status'] = 'canceled';
      await openSection(tester, 'Smena');
      await tester.pumpAndSettle();
      expect(find.text('Mijozga qaytariladigan pul'), findsOneWidget);
      expect(find.textContaining(bill.total.format()), findsWidgets);
      expect(find.textContaining('Bekor qilingan buyurtma'), findsOneWidget);
      expect(find.textContaining('RIZQIM qaytarishni'), findsNothing);
      expect(find.text('Pulni berish'), findsNothing);

      final int kicks = p.drawerKicks;
      final Finder open = find.byKey(ValueKey<String>('order-refund-$uuid'));
      await tester.ensureVisible(open);
      await tester.tap(open);
      await tester.pumpAndSettle();
      // The bill's page: nothing was paid by the press itself
      expect(p.h.adapter.to('POST', '/order-refunds'), isEmpty);
      expect(p.backend.refunds, isEmpty);
      expect(p.drawerKicks, kicks);
      expect(find.text('Buyurtma bekor qilingan'), findsOneWidget);
      await tapKey(tester, 'refund-${bill.uuid}');
      await enterAmount(tester, bill.total.toApiString().split('.').first);
      await tapText(tester, 'Taom sifatsiz');
      await tapButton(tester, 'Qaytarish');
      await typePin(tester, '5926');
      await tester.pumpAndSettle();
      expect(p.backend.refunds, hasLength(1));
      await tester.pump(const Duration(seconds: 6));

      tester.state<NavigatorState>(find.byType(Navigator).last).pop();
      await tester.pumpAndSettle();
      expect(find.text('Mijozga qaytariladigan pul'), findsNothing);
    },
  );

  testWidgets("another branch's receipt is told; nothing is offered here", (
    WidgetTester tester,
  ) async {
    final (P22 p, String _, PosBill _) = await paidYesterday(tester);
    p.backend.byNumberNote = 'Bu chek boshqa filialniki (Yunusobod)';
    await openSection(tester, 'Smena');
    await openOldReceipt(tester);
    await enter(tester, 'old-receipt-number', 'POSZZZZZZ');
    await tapKey(tester, 'old-receipt-search');
    expect(find.textContaining('Yunusobod'), findsOneWidget);
  });

  testWidgets(
    'offline: the search says it needs the internet, no request is kept for later',
    (WidgetTester tester) async {
      final SyncStore store = await SyncStore.open(MemorySyncStorage());
      final P22 p = P22(offlineStore: store);
      FakeSyncBackend(p.state);
      p.state.openShift();
      await pumpHome(tester, p.h);
      await openSection(tester, 'Smena');
      p.h.adapter.offline = true;
      await drive(tester, p.h.data.floor.load());
      await openOldReceipt(tester);
      expect(
        find.byKey(const ValueKey<String>('old-receipt-offline')),
        findsOneWidget,
      );
      expect(
        tester
            .widget<TextField>(
              find.byKey(const ValueKey<String>('old-receipt-number')),
            )
            .enabled,
        isFalse,
      );
      Object? refused;
      unawaited(
        p.h.data.orders
            .paidByNumber('POS1')
            .then<void>((_) {}, onError: (Object e) => refused = e),
      );
      await tester.pump();
      expect(refused, isA<PosException>());
      expect(store.pendingCount, 0);
      // Back online: no offline timer left behind
      p.h.adapter.offline = false;
      await drive(tester, p.h.data.offline!.syncNow());
      await tester.pump(const Duration(seconds: 31));
      await tester.pumpAndSettle();
    },
  );
}

/// Runs [future] to the end, moving the fake clock (Dio waits on timers); its error is ignored.
Future<void> drive(WidgetTester tester, Future<Object?> future) async {
  var done = false;
  future.then((_) => done = true, onError: (Object _) => done = true).ignore();
  for (var i = 0; i < 300 && !done; i++) {
    await tester.pump(const Duration(milliseconds: 100));
  }
  await tester.pumpAndSettle();
}

/// The refund dialog's amount.
Future<void> enterAmount(WidgetTester tester, String som) async {
  await tester.enterText(
    find.widgetWithText(TextField, 'Qaytariladigan summa'),
    som,
  );
  await tester.pumpAndSettle();
}
