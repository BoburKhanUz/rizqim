import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_data/pos_data.dart';
import 'package:rizqim_cashier/src/features/billing/billing_page.dart';
import 'package:rizqim_cashier/src/features/billing/payment_page.dart';

import 'support/harness.dart';
import 'support/p22.dart';

/// Review L, finding 2: a cash pickup of the Mini App or the customer app is paid at the till: "Pulni olish" in the
/// queue, the bill and the receipt of the till, a line of its own on X, the refund from today's closed orders.
void main() {
  Finder key(String k) => find.byKey(ValueKey<String>(k));

  testWidgets('its cash is taken from the queue, shown on X and given back', (
    WidgetTester tester,
  ) async {
    final P22 p = P22();
    p.state.openShift();
    final String uuid = p.backend.seedTillPickup();
    final String other = p.backend.seedOnlineOrder(emit: false);
    p.backend.onlineOrders.single['status'] = 'accepted';
    await pumpHome(tester, p.h);
    await openSection(tester, 'Navbat');
    // An online order the server does not name (paid online, a delivery, an older server) offers nothing
    expect(key('take-money-$other'), findsNothing);

    await tapKey(tester, 'take-money-$uuid');
    expect(find.byType(BillingPage), findsOneWidget);
    expect(find.text('Schyot tuzish'), findsNothing);
    expect(key('billing-discount'), findsNothing);
    await tapKey(tester, 'take-online-money');
    expect(find.byType(PaymentPage), findsOneWidget);
    await tapKey(tester, 'payment-submit');

    // Back in the queue: paid, not handed over
    expect(find.byType(BillingPage), findsNothing);
    expect(
      find.textContaining('Endi buyurtmani mijozga topshiring'),
      findsOneWidget,
    );
    expect(p.state.orders[uuid]!['status'], 'preparing');
    expect(p.receipts.last, contains('SOTUV CHEKI'));
    expect(key('take-money-$uuid'), findsNothing);
    expect(find.text('Puli olingan'), findsOneWidget);

    await openSection(tester, 'Smena');
    await tapKey(tester, 'x-report');
    expect(key('x-online-Onlayn buyurtma puli'), findsOneWidget);
    expect(find.text('Onlayn buyurtma puli (1)'), findsOneWidget);
    await tapButton(tester, 'Chop etish');
    expect(p.receipts.last, contains('TUSHUM ICHIDA'));
    expect(p.receipts.last, contains('Onlayn buyurtma puli'));
    await tapButton(tester, 'Yopish');

    // Its receipt and refund: from the closed list, and from its open row
    await openSection(tester, 'Navbat');
    await tapKey(tester, 'finished-$uuid');
    expect(find.text('Puli olingan'), findsOneWidget);
    expect(find.text('Onlayn buyurtma hali topshirilmagan.'), findsOneWidget);
    expect(find.text('Chek nusxasi'), findsOneWidget);
    expect(find.text('Pulni qaytarish'), findsOneWidget);
    expect(find.text('Zalga qaytish'), findsNothing);
  });

  testWidgets('handed over without the money: still to be taken today', (
    WidgetTester tester,
  ) async {
    final P22 p = P22();
    p.state.openShift();
    final String uuid = p.backend.seedTillPickup(handed: true);
    await pumpHome(tester, p.h);
    await openSection(tester, 'Navbat');
    expect(find.text('Puli olinmagan'), findsOneWidget);
    await tapKey(tester, 'finished-$uuid');
    await tapKey(tester, 'take-online-money');
    await tapKey(tester, 'payment-submit');
    expect(find.textContaining('pul olindi.'), findsOneWidget);
    expect(p.state.orders[uuid]!['closed_at'], isNotNull);
    expect(find.text('Puli olinmagan'), findsNothing);
  });

  Future<PosBill> paid(WidgetTester tester, P22 p, String uuid) async {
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
    return bill;
  }

  Future<void> giveBack(WidgetTester tester, PosBill bill) async {
    await tapKey(tester, 'refund-${bill.uuid}');
    await tester.tap(find.text("Xato to'lov"));
    await tester.pumpAndSettle();
    await tapButton(tester, 'Qaytarish');
    await typePin(tester, '5926');
    await tester.pumpAndSettle();
  }

  testWidgets(
    'cancelled after its money was taken: the row says to give it back',
    (WidgetTester tester) async {
      final P22 p = P22();
      p.state.openShift();
      final String uuid = p.backend.seedTillPickup();
      await pumpHome(tester, p.h);
      final PosBill bill = await paid(tester, p, uuid);
      p.state.orders[uuid]!['status'] = 'canceled';

      await openSection(tester, 'Navbat');
      expect(find.text('Pul qaytarilmagan'), findsOneWidget);
      expect(find.text('Bekor qilingan'), findsNothing);
      expect(
        find.textContaining('mijozga ${bill.total.format()} qaytaring'),
        findsOneWidget,
      );

      await tapKey(tester, 'finished-$uuid');
      await giveBack(tester, bill);
      expect(p.backend.refunds, hasLength(1));
      tester.state<NavigatorState>(find.byType(Navigator).last).pop();
      await tester.pumpAndSettle();
      expect(find.text('Pul qaytarilmagan'), findsNothing);
      expect(find.text('Bekor qilingan'), findsOneWidget);
    },
  );

  testWidgets('a wrong tender given back: the money is taken again', (
    WidgetTester tester,
  ) async {
    final P22 p = P22();
    p.state.openShift();
    final String uuid = p.backend.seedTillPickup();
    await pumpHome(tester, p.h);
    final PosBill bill = await paid(tester, p, uuid);

    await openSection(tester, 'Navbat');
    await tapKey(tester, 'finished-$uuid');
    await giveBack(tester, bill);
    // The same screen offers the money again
    expect(key('take-online-money'), findsOneWidget);
    await tapKey(tester, 'take-online-money');
    await tapKey(tester, 'payment-submit');
    expect(p.state.orders[uuid]!['closed_at'], isNotNull);
    expect(p.backend.bills[uuid], hasLength(2));
  });

  testWidgets('without internet it says so and queues nothing', (
    WidgetTester tester,
  ) async {
    final SyncStore store = await SyncStore.open(MemorySyncStorage());
    final P22 p = P22(offlineStore: store);
    p.state.openShift();
    final String uuid = p.backend.seedTillPickup();
    await pumpHome(tester, p.h);
    await openSection(tester, 'Navbat');
    // The order and its bill are on this till already
    final PosOrder order = await settle(tester, p.h.data.orders.get(uuid));
    final PosBill bill = (await settle(
      tester,
      p.h.data.billing.createBills(uuid, version: order.version),
    )).bills.single;

    p.h.adapter.offline = true;
    p.h.data.floor.load().ignore();
    for (var i = 0; i < 50 && !p.h.data.offline!.active; i++) {
      await tester.pump(const Duration(milliseconds: 100));
    }
    await tester.pumpAndSettle();
    await tapKey(tester, 'take-money-$uuid');
    expect(find.byType(BillingPage), findsNothing);
    expect(find.text(PosOffline.onlineOrderMoney), findsOneWidget);

    // Nor under the screen
    final Matcher refused = throwsA(
      isA<PosOfflineUnavailable>().having(
        (PosOfflineUnavailable e) => e.reason,
        'reason',
        'online_order_offline',
      ),
    );
    await expectLater(
      p.h.data.billing.createBills(uuid, version: order.version),
      refused,
    );
    await expectLater(
      p.h.data.billing.pay(
        bill.uuid,
        tenders: <PosTenderInput>[PosTenderInput.cash(bill.total)],
      ),
      refused,
    );
    expect(store.pending, isEmpty);

    p.h.adapter.offline = false;
    p.h.data.offline!.syncNow().ignore();
    for (var i = 0; i < 300 && p.h.data.offline!.active; i++) {
      await tester.pump(const Duration(milliseconds: 100));
    }
    await tester.pumpAndSettle();
  });
}
