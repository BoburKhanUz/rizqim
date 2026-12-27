import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_data/testing.dart';
import 'package:rizqim_cashier/src/features/billing/payment_page.dart';
import 'package:rizqim_cashier/src/shell/routes.dart';

import 'support/counter.dart' show drive;
import 'support/harness.dart';
import 'support/p22.dart';

/// Wave X round 2 (audit au3 M2): a bill a 100% discount took whole is closed on the payment page with one button
/// and no tender (`tenders: []`); the slip says no fiscal receipt is due; offline the till says it needs the internet
/// and the order stays; a tender refused `nothing_to_pay` brings the same button.
void main() {
  Map<String, Object?> bodyOf(RequestOptions o) => o.data is Map
      ? (o.data! as Map<Object?, Object?>).cast<String, Object?>()
      : (jsonDecode(o.data! as String) as Map<Object?, Object?>)
            .cast<String, Object?>();

  /// A counter order with a 100% discount and its one bill (total 0).
  Future<(String, PosBill)> zeroBill(WidgetTester tester, P22 p) async {
    final String uuid = p.state.seedOrder(
      lines: const <(int, String)>[(4, '3')],
    );
    final Map<String, Object?> order = p.state.orders[uuid]!;
    final FakeResponse discounted = p.state.handleAsStaff(
      2,
      'POST',
      '/api/v1/pos/orders/$uuid/discount',
      <String, Object?>{
        'version': order['version'],
        'kind': 'percent',
        'value': '100',
        'reason': 'Ega mehmoni',
      },
    );
    expect(discounted.status, 200);
    final PosOrder fresh = await settle(tester, p.h.data.orders.get(uuid));
    final PosBilling billing = await settle(
      tester,
      p.h.data.billing.createBills(uuid, version: fresh.version),
    );
    expect(billing.bills.single.total.isZero, isTrue);
    return (uuid, billing.bills.single);
  }

  Future<Future<PaymentOutcome?>> openPayment(
    WidgetTester tester,
    P22 p,
    String uuid,
    PosBill bill,
  ) async {
    final PosOrder order = await settle(tester, p.h.data.orders.get(uuid));
    final Future<PaymentOutcome?> outcome = CashierRoutes.push<PaymentOutcome>(
      tester.element(find.byType(NavigationRail).first),
      PaymentPage(bill: bill, order: order),
    );
    await tester.pumpAndSettle();
    return outcome;
  }

  final Finder closeFree = find.byKey(
    const ValueKey<String>('payment-close-free'),
  );

  testWidgets(
    'the billing page offers "Yopish, to\'lov yo\'q"; the payment page closes the bill with tenders: [], prints a '
    'slip with no fiscal receipt and leaves the drawer shut',
    (WidgetTester tester) async {
      final P22 p = P22();
      p.state.openShift();
      await pumpHome(tester, p.h);
      final (String uuid, PosBill _) = await zeroBill(tester, p);
      await openBilling(tester, uuid);

      // Nothing to pay: no "To'lash", the one clear action instead
      expect(find.textContaining("To'lash:"), findsNothing);
      await tester.tap(buttonLabeled("Yopish, to'lov yo'q"));
      await tester.pumpAndSettle();
      expect(find.byType(PaymentPage), findsOneWidget);
      expect(find.text("To'lanadigan summa yo'q"), findsOneWidget);
      // No tender form at all
      expect(
        find.byKey(const ValueKey<String>('payment-submit')),
        findsNothing,
      );
      expect(
        find.byKey(const ValueKey<String>('payment-free-offline')),
        findsNothing,
      );

      await tester.tap(closeFree);
      await tester.pumpAndSettle();

      final RequestOptions sent = p.h.adapter.to('POST', '/payments').single;
      expect(bodyOf(sent)['tenders'], <Object?>[]);
      expect(p.state.orders[uuid]!['status'], 'delivered');
      expect(find.byType(PaymentPage), findsNothing);
      // The guest's slip: closed with no payment, never "kutilmoqda", no drawer kick
      expect(p.receipts.last, contains("To'lovsiz yopildi"));
      expect(p.receipts.last, contains('Fiskal chek berilmaydi'));
      expect(p.receipts.last, isNot(contains('kutilmoqda')));
      expect(p.drawerKicks, 0);
    },
  );

  testWidgets('a tender the server refuses nothing_to_pay takes no money: the bill is read again and the page offers the '
      'close without a payment', (WidgetTester tester) async {
    final P22 p = P22();
    p.state.openShift();
    await pumpHome(tester, p.h);
    final String uuid = p.state.seedOrder(
      lines: const <(int, String)>[(4, '3')],
    );
    final PosOrder order = await settle(tester, p.h.data.orders.get(uuid));
    final PosBill bill = (await settle(
      tester,
      p.h.data.billing.createBills(uuid, version: order.version),
    )).bills.single;
    expect(bill.total.isPositive, isTrue);
    final Future<PaymentOutcome?> outcome = await openPayment(
      tester,
      p,
      uuid,
      bill,
    );
    // The page still shows the old total; on the server the discount took it whole meanwhile
    final Map<String, Object?> row = p.backend.bills[uuid]!.single;
    row
      ..['discount'] = row['subtotal']
      ..['total'] = '0.00'
      ..['due_amount'] = '0.00';
    p.state.orders[uuid]!['total_price'] = '0.00';

    await tester.tap(find.byKey(const ValueKey<String>('payment-submit')));
    await tester.pumpAndSettle();

    expect(p.backend.bills[uuid]!.single['payments'], isEmpty);
    expect(find.textContaining("to'lanadigan summa yo'q"), findsWidgets);
    expect(closeFree, findsOneWidget);
    expect(p.drawerKicks, 0);

    await tester.tap(closeFree);
    await tester.pumpAndSettle();
    expect((await outcome)?.orderClosed, isTrue);
    expect(p.state.orders[uuid]!['status'], 'delivered');
    // The toasts close on timers
    await tester.pump(const Duration(seconds: 6));
  });

  testWidgets('offline: the page says plainly that it needs the internet, queues nothing and keeps the order; back online the '
      'same button closes it', (WidgetTester tester) async {
    final SyncStore store = await SyncStore.open(MemorySyncStorage());
    final P22 p = P22(offlineStore: store);
    FakeSyncBackend(p.state);
    p.state.openShift();
    await pumpHome(tester, p.h);
    final (String uuid, PosBill bill) = await zeroBill(tester, p);
    final Future<PaymentOutcome?> outcome = await openPayment(
      tester,
      p,
      uuid,
      bill,
    );
    expect(closeFree, findsOneWidget);

    p.h.adapter.offline = true;
    await drive(
      tester,
      p.h.data.floor.load().then<void>((_) {}, onError: (_) {}),
    );
    await tester.pumpAndSettle();

    expect(
      find.byKey(const ValueKey<String>('payment-free-offline')),
      findsOneWidget,
    );
    expect(
      find.textContaining("To'lovsiz yopish uchun internet kerak"),
      findsOneWidget,
    );
    // The button does nothing offline
    await tester.tap(closeFree, warnIfMissed: false);
    await tester.pumpAndSettle();
    expect(p.h.adapter.to('POST', '/payments'), isEmpty);
    expect(store.pendingCount, 0);
    expect(p.state.orders[uuid]!['status'], isNot('delivered'));
    expect(find.byType(PaymentPage), findsOneWidget);

    p.h.adapter.offline = false;
    await drive(tester, p.h.data.offline!.syncNow());
    // The till's own probe finds the server again and ends the limited mode
    for (var i = 0; i < 12 && p.h.data.offline!.active; i++) {
      await tester.pump(const Duration(seconds: 10));
    }
    await tester.pumpAndSettle();
    expect(
      find.byKey(const ValueKey<String>('payment-free-offline')),
      findsNothing,
    );
    await tester.tap(closeFree);
    await tester.pumpAndSettle();
    expect((await outcome)?.orderClosed, isTrue);
    expect(p.state.orders[uuid]!['status'], 'delivered');
  });

  testWidgets(
    'an answer that never came: the same button sends the same Idempotency-Key, the bill is closed once',
    (WidgetTester tester) async {
      final P22 p = P22();
      p.state.openShift();
      await pumpHome(tester, p.h);
      final (String uuid, PosBill bill) = await zeroBill(tester, p);
      final Future<PaymentOutcome?> outcome = await openPayment(
        tester,
        p,
        uuid,
        bill,
      );
      var lose = true;
      p.h.adapter.respond = (RequestOptions o) {
        if (!lose || o.method != 'POST' || !o.uri.path.endsWith('/payments')) {
          return null;
        }
        lose = false;
        p.state.handle(
          o.method,
          o.uri.path,
          o.uri.queryParameters,
          o.data,
          (o.headers['Authorization'] as String?)?.replaceFirst('Bearer ', ''),
          idempotencyKey: o.headers['Idempotency-Key'] as String?,
        );
        throw DioException.connectionError(requestOptions: o, reason: 'lost');
      };

      await tester.tap(closeFree);
      await tester.pumpAndSettle();
      expect(find.textContaining("Aloqa yo'q"), findsOneWidget);
      expect(find.byType(PaymentPage), findsOneWidget);

      await tester.tap(closeFree);
      await tester.pumpAndSettle();
      final List<RequestOptions> sent = p.h.adapter
          .to('POST', '/payments')
          .toList();
      expect(sent, hasLength(2));
      expect(
        sent.last.headers['Idempotency-Key'],
        sent.first.headers['Idempotency-Key'],
      );
      expect((await outcome)?.orderClosed, isTrue);
      await tester.pump(const Duration(seconds: 6));
    },
  );
}
