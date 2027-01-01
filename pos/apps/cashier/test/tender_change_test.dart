import 'dart:async';
import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_core/pos_core.dart' show PosTender;
import 'package:pos_data/pos_data.dart';
import 'package:pos_data/testing.dart';

import 'support/harness.dart';
import 'support/p22.dart';

/// Review L (LH 3), owner's decision: "Naqd" was pressed, the guest paid by card. The payment's type is put right on
/// the paid bill with the manager's PIN and a reason; the order is not touched, the X follows, the receipt is printed
/// again with the right type.
void main() {
  Map<String, Object?> bodyOf(RequestOptions o) => o.data is Map
      ? (o.data! as Map<Object?, Object?>).cast<String, Object?>()
      : (jsonDecode(o.data! as String) as Map<Object?, Object?>)
            .cast<String, Object?>();

  /// A bill paid in cash on this till's open shift, its page open.
  Future<(P22, String, PosBill)> paidInCash(
    WidgetTester tester, {
    P22? till,
  }) async {
    final P22 p = till ?? P22();
    p.backend.nonFiscal = false;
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
        tenders: <PosTenderInput>[PosTenderInput.cash(bill.total)],
      ),
    );
    await settle(tester, p.h.data.session.loadBootstrap());
    return (p, uuid, bill);
  }

  /// "Smena" → "Eski chekni topish" → the number → the bill's page → "To'lov turini o'zgartirish".
  Future<void> openDialog(WidgetTester tester, P22 p, String uuid) async {
    await openSection(tester, 'Smena');
    await openOldReceipt(tester);
    await enter(
      tester,
      'old-receipt-number',
      '${p.state.orders[uuid]!['short_code']}',
    );
    await tapKey(tester, 'old-receipt-search');
    await tapKey(tester, 'old-receipt-$uuid');
    await tapOn(tester, find.text("To'lov turini o'zgartirish"));
  }

  Future<void> toCard(WidgetTester tester) async {
    await tapText(tester, 'Karta');
    await tapText(tester, 'Uzcard');
    await enter(tester, 'tender-txn', '402100000001');
    await tapText(tester, 'Xato tur bosilgan');
    await tapKey(tester, 'tender-change-save');
  }

  testWidgets(
    'cash becomes a card with the PIN and a reason; the X follows and the receipt says both types',
    (WidgetTester tester) async {
      final (P22 p, String uuid, PosBill bill) = await paidInCash(tester);
      final Map<String, Object?> order = Map<String, Object?>.of(
        p.state.orders[uuid]!,
      );
      await openDialog(tester, p, uuid);
      await tapKey(tester, 'tender-change-save');
      expect(find.text("To'g'ri to'lov turini tanlang."), findsOneWidget);
      await toCard(tester);
      await typePin(tester, '5926');
      await tester.pumpAndSettle();

      final Map<String, Object?> sent = bodyOf(
        p.h.adapter.to('POST', '/tender').last,
      );
      expect(sent['from'], 'cash');
      expect(sent['to'], 'card');
      expect(sent['card_type'], 'uzcard');
      expect(sent['transaction_id'], '402100000001');
      expect(sent['reason'], 'Xato tur bosilgan');
      expect(sent['approval_token'], isNotNull);

      final int printed = p.receipts.length;
      await tapKey(tester, 'tender-change-print');
      expect(p.receipts.length, printed + 1);
      expect(p.receipts.last, contains('Karta'));
      expect(p.receipts.last, contains('fiskal chekda 509'));
      await tester.pump(const Duration(seconds: 6));

      expect(p.state.orders[uuid]!['version'], order['version']);
      expect(p.state.orders[uuid]!['total'], order['total']);
      final PosShiftReport x = (await settle(
        tester,
        p.h.data.shifts.xReport('${p.state.shift!['uuid']}'),
      )).report!;
      expect(x.byTender['card'], bill.total);
      expect(x.byTender['cash']!.isZero, isTrue);
    },
  );

  testWidgets(
    'somebody else changed it first: told in the dialog, nothing is overwritten',
    (WidgetTester tester) async {
      final (P22 p, String uuid, PosBill _) = await paidInCash(tester);
      await openDialog(tester, p, uuid);
      final Map<String, Object?> payment =
          (p.backend.bills[uuid]!.single['payments']! as List<Object?>).single!
              as Map<String, Object?>;
      payment['tender'] = 'qr';
      await toCard(tester);
      expect(find.textContaining("hozirgina o'zgartirilgan"), findsOneWidget);
      expect(payment['tender'], 'qr');
      await tapText(tester, 'Bekor qilish');
    },
  );

  testWidgets(
    'a payment of an earlier shift is not offered; offline nothing is offered or kept',
    (WidgetTester tester) async {
      final SyncStore store = await SyncStore.open(MemorySyncStorage());
      final P22 p = P22(offlineStore: store);
      FakeSyncBackend(p.state);
      final (P22 _, String uuid, PosBill _) = await paidInCash(tester, till: p);
      final PosBill bill = (await settle(
        tester,
        p.h.data.billing.bills(uuid),
      )).bills.single;
      expect(bill.isPaid, isTrue);

      p.h.adapter.offline = true;
      await drive(tester, p.h.data.floor.load());
      Object? refused;
      unawaited(
        p.h.data.billing
            .changeTender(
              bill.payments.single.uuid,
              from: 'cash',
              to: PosTender.qr,
              reason: 'Xato',
            )
            .then<void>((_) {}, onError: (Object e) => refused = e),
      );
      await tester.pump();
      expect(refused, isA<PosException>());
      expect('$refused', contains('internet'));
      expect(store.pendingCount, 0);
      p.h.adapter.offline = false;
      await drive(tester, p.h.data.offline!.syncNow());
      await tester.pump(const Duration(seconds: 31));
      await tester.pumpAndSettle();

      // A new shift: yesterday's payment stays as the Z counted it
      p.state.shift!['opened_at'] = DateTime.now()
          .toUtc()
          .add(const Duration(days: 400))
          .toIso8601String();
      await settle(tester, p.h.data.session.loadBootstrap());
      await openSection(tester, 'Smena');
      await openOldReceipt(tester);
      await enter(
        tester,
        'old-receipt-number',
        '${p.state.orders[uuid]!['short_code']}',
      );
      await tapKey(tester, 'old-receipt-search');
      await tapKey(tester, 'old-receipt-$uuid');
      expect(find.text('Pulni qaytarish'), findsOneWidget);
      expect(find.text("To'lov turini o'zgartirish"), findsNothing);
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
