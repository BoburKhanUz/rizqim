import 'dart:math';

import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_data/testing.dart';
import 'package:test/test.dart';

import 'support/harness.dart';

/// Wave X round 2: the till's side of the server rules added by the audit fixes, against the fake backend (which
/// follows PaymentService, RefundService, UnallocatedPayments, PosOrderService and ShiftReport).
void main() {
  late Harness h;
  late FakeCashierBackend backend;
  late FakeSyncBackend sync;
  late PosData withQueue;

  /// The sync errors' calls live on the offline mode (the till always has one).
  late PosOffline offline;

  setUp(() async {
    h = Harness();
    backend = FakeCashierBackend(h.state);
    sync = FakeSyncBackend(h.state);
    h.state.openShift();
    await h.signIn();
    withQueue = PosData(
      h.client,
      clock: () => h.now,
      random: Random(7),
      offlineStore: await SyncStore.open(MemorySyncStorage()),
    );
    offline = withQueue.offline!;
  });

  tearDown(() => withQueue.dispose());

  Future<T> throws<T extends Object>(Future<Object?> Function() call) async {
    try {
      await call();
    } on T catch (e) {
      return e;
    }
    fail('expected $T');
  }

  Future<String> managerToken(String permission) async =>
      (await h.pos.approvals.request(
        permission: permission,
        userId: 2,
        pin: '5926',
      )).token;

  /// A counter order whose whole total a 100% discount took, and its one bill.
  Future<PosBill> zeroBill() async {
    final String uuid = h.state.seedOrder(
      lines: const <(int, String)>[(4, '3')],
    );
    PosOrder order = await h.pos.orders.get(uuid);
    order = await h.pos.orders.discount(
      uuid,
      version: order.version,
      kind: PosDiscountKind.percent,
      value: '100',
      reason: 'Ega mehmoni',
      approvalToken: await managerToken(PosPermissions.ordersDiscount),
    );
    final PosBilling billing = await h.pos.billing.createBills(
      uuid,
      version: order.version,
    );
    return billing.bills.single;
  }

  group('zero-total bill (100% discount)', () {
    test('tenders: [] settles it: paid, fiscal not_required, the order closes, X shows it as complimentary', () async {
      final PosBill bill = await zeroBill();
      expect(bill.total, PosMoney.zero);
      expect(bill.discount.isPositive, isTrue);

      final PosBillResult r = await h.pos.billing.pay(
        bill.uuid,
        tenders: const <PosTenderInput>[],
      );
      expect(Harness.bodyOf(h.last)['tenders'], <Object?>[]);
      expect(r.bill.isPaid, isTrue);
      expect(r.bill.fiscal.status, 'not_required');
      expect(r.bill.fiscal.receiptUuid, isNull);
      expect(r.bill.payments, isEmpty);
      expect(r.order.isClosed, isTrue);

      final PosShiftReport x = (await h.pos.shifts.current()).report!;
      expect(x.complimentary.count, 1);
      expect(x.complimentary.amount, bill.discount);
    });

    test('a tender on it is refused 422 nothing_to_pay', () async {
      final PosBill bill = await zeroBill();
      final PosRejected e = await throws<PosRejected>(
        () => h.pos.billing.pay(
          bill.uuid,
          tenders: const <PosTenderInput>[
            PosTenderInput.cash(PosMoney.som(1000)),
          ],
        ),
      );
      expect(e.reason, 'nothing_to_pay');
    });

    test(
      'tenders: [] on a bill with something to pay stays tenders_required',
      () async {
        final String uuid = h.state.seedOrder(tableId: 1);
        final PosOrder order = await h.pos.orders.get(uuid);
        final PosBill bill = (await h.pos.billing.createBills(
          uuid,
          version: order.version,
        )).bills.single;
        final PosRejected e = await throws<PosRejected>(
          () => h.pos.billing.pay(bill.uuid, tenders: const <PosTenderInput>[]),
        );
        expect(e.reason, 'tenders_required');
      },
    );
  });

  group('a payment on a bill that is not fully paid', () {
    Future<(PosBill, PosPayment)> partPaid() async {
      final String uuid = h.state.seedOrder(tableId: 1);
      final PosOrder order = await h.pos.orders.get(uuid);
      final PosBill bill = (await h.pos.billing.createBills(
        uuid,
        version: order.version,
      )).bills.single;
      final PosBillResult r = await h.pos.billing.pay(
        bill.uuid,
        tenders: const <PosTenderInput>[
          PosTenderInput.cash(PosMoney.som(50000)),
        ],
      );
      expect(r.bill.dueAmount.isPositive, isTrue);
      return (r.bill, r.bill.payments.single);
    }

    test('is reversed whole: no fiscal refund (not_required), the bill is void, the order unpaid again', () async {
      final (PosBill bill, PosPayment payment) = await partPaid();
      final PosRefund refund = await h.pos.billing.refund(
        paymentUuid: payment.uuid,
        amount: payment.amount,
        reason: "Xato to'lov",
        approvalToken: await managerToken('pos.refund'),
      );
      expect(refund.amount, const PosMoney.som(50000));
      expect(refund.fiscal.status, 'not_required');
      expect(refund.fiscal.receiptUuid, isNull);
      final PosBilling after = await h.pos.billing.bills(
        bill.orderUuid,
        all: true,
      );
      expect(
        after.bills.firstWhere((PosBill b) => b.uuid == bill.uuid).status,
        'void',
      );
      expect(after.order.isClosed, isFalse);
    });

    test(
      'a part of it is refused 422 reversal_must_be_full with what is left',
      () async {
        final (_, PosPayment payment) = await partPaid();
        final PosRejected e = await throws<PosRejected>(
          () async => h.pos.billing.refund(
            paymentUuid: payment.uuid,
            amount: const PosMoney.som(10000),
            reason: "Xato to'lov",
            approvalToken: await managerToken('pos.refund'),
          ),
        );
        expect(e.reason, 'reversal_must_be_full');
        expect(e.data['left'], '50000.00');
      },
    );
  });

  group('unallocated payments of a sync error', () {
    test('listed with the error; attach puts it on the order one bill and resolves the error', () async {
      await h.signIn(userId: 2);
      final String uuid = h.state.seedOrder(
        lines: const <(int, String)>[(4, '3')],
      );
      final PosOrder order = await h.pos.orders.get(uuid);
      final String payment = sync.seedUnallocated(
        orderUuid: uuid,
        amount: order.totalPrice.toApiString(),
      );
      final PosSyncError error = (await offline.serverErrors()).errors.single;
      final PosUnallocatedPayment p = error.unallocatedPayments.single;
      expect(p.uuid, payment);
      expect(p.isOpen, isTrue);
      expect(p.orderClosed, isFalse);
      expect(p.lateSync, isFalse);

      final PosPaymentAttached r = await offline.attachPayment(payment);
      expect(h.last.uri.path, '/api/v1/pos/sync/payments/$payment/attach');
      expect(h.last.headers['Idempotency-Key'], matches(uuidV4));
      expect(r.payment.allocated, isTrue);
      expect(r.bill.status, 'paid');
      expect(r.remainder, isNull);
      expect((await offline.serverErrors()).errors, isEmpty);
    });

    test('a payment larger than the bill is split: the remainder stays to be refunded', () async {
      await h.signIn(userId: 2);
      final String uuid = h.state.seedOrder(
        lines: const <(int, String)>[(4, '3')],
      );
      final PosOrder order = await h.pos.orders.get(uuid);
      const PosMoney extra = PosMoney.som(7000);
      final String payment = sync.seedUnallocated(
        orderUuid: uuid,
        amount: (order.totalPrice + extra).toApiString(),
      );
      final PosPaymentAttached r = await offline.attachPayment(payment);
      expect(r.payment.amount, order.totalPrice);
      expect(r.remainder!.amount, extra);
      expect(r.remainder!.isOpen, isTrue);
      expect(r.remainder!.remainder, isTrue);
      expect(r.payment.remainder, isFalse);
      // The error stays until the remainder is given back; the list names the payment the operation recorded (now
      // on its bill) and the remainder split off it, so a restarted till can still give it back
      final PosSyncError error = (await offline.serverErrors()).errors.single;
      expect(
        error.unallocatedPayments.map((PosUnallocatedPayment x) => x.uuid),
        <String>[payment, r.remainder!.uuid],
      );
      expect(
        error.unallocatedPayments.map((PosUnallocatedPayment x) => x.isOpen),
        <bool>[false, true],
      );

      final PosPaymentGivenBack back = await offline.refundPayment(
        r.remainder!.uuid,
        reason: 'Ortiqcha olingan',
      );
      expect(Harness.bodyOf(h.last), <String, Object?>{
        'reason': 'Ortiqcha olingan',
      });
      expect(back.amount, extra);
      expect(back.method, 'cash');
      expect(back.payment.status, 'refunded');
      expect((await offline.serverErrors()).errors, isEmpty);
    });

    test('several open bills: 422 bill_required names them; the named bill takes it', () async {
      await h.signIn(userId: 2);
      final String uuid = h.state.seedOrder(tableId: 1);
      final PosOrder order = await h.pos.orders.get(uuid);
      final PosBilling billing = await h.pos.billing.createBills(
        uuid,
        version: order.version,
        split: const PosSplit.equal(2),
      );
      final String payment = sync.seedUnallocated(
        orderUuid: uuid,
        amount: '10000.00',
      );
      final PosRejected e = await throws<PosRejected>(
        () => offline.attachPayment(payment),
      );
      expect(e.reason, 'bill_required');
      final List<PosBillChoice> choices = PosBillChoice.of(e.data);
      expect(
        choices.map((PosBillChoice c) => c.uuid),
        billing.bills.map((PosBill b) => b.uuid),
      );
      final PosPaymentAttached r = await offline.attachPayment(
        payment,
        billUuid: choices.last.uuid,
      );
      expect(Harness.bodyOf(h.last), <String, Object?>{
        'bill_uuid': choices.last.uuid,
      });
      expect(r.bill.uuid, choices.last.uuid);
      expect(r.bill.due.isPositive, isTrue);
    });

    test('a closed order: attach is 409 order_closed, the list says order_closed, refund works', () async {
      await h.signIn(userId: 2);
      final String uuid = h.state.seedOrder(
        lines: const <(int, String)>[(4, '3')],
      );
      h.state.orders[uuid]!['status'] = 'canceled';
      final String payment = sync.seedUnallocated(
        orderUuid: uuid,
        lateSync: true,
      );
      final PosUnallocatedPayment p = (await offline.serverErrors())
          .errors
          .single
          .unallocatedPayments
          .single;
      expect(p.orderClosed, isTrue);
      expect(p.lateSync, isTrue);
      final PosConflict e = await throws<PosConflict>(
        () => offline.attachPayment(payment),
      );
      expect(e.reason, 'order_closed');
      final PosPaymentGivenBack back = await offline.refundPayment(
        payment,
        reason: 'Buyurtma bekor qilingan',
      );
      expect(back.payment.status, 'refunded');
    });

    test('a cash refund without an open shift is 409 shift_not_open; without the permission the payment is not found', () async {
      final String uuid = h.state.seedOrder(
        lines: const <(int, String)>[(4, '3')],
      );
      final String payment = sync.seedUnallocated(orderUuid: uuid);
      // The cashier holds neither orders.cancel nor pos.refund
      final PosException hidden = await throws<PosException>(
        () => offline.attachPayment(payment),
      );
      expect(hidden.statusCode, 404);
      await h.signIn(userId: 2);
      h.state.shift = null;
      final PosConflict e = await throws<PosConflict>(
        () => offline.refundPayment(payment, reason: 'Qaytarish'),
      );
      expect(e.reason, 'shift_not_open');
    });

    test(
      'an older server sends no unallocated_payments: the list is empty',
      () {
        final PosSyncError e = PosSyncError.fromJson(
          PosJson.of(<String, Object?>{
            'op_id': 'a',
            'seq': 1,
            'type': 'bill.pay',
            'status': 'conflict',
          }),
        );
        expect(e.unallocatedPayments, isEmpty);
      },
    );
  });

  group('an unavailable pre-order line', () {
    test('carries unavailable_reason; send answers 422 item_unavailable with the line, then goes once it is back', () async {
      final String uuid = h.state.seedOrder(
        tableId: 1,
        lines: const <(int, String)>[(4, '3'), (1, '1')],
        sent: false,
      );
      final Map<String, Object?> row =
          (h.state.orders[uuid]!['items']! as List<Object?>).first!
              as Map<String, Object?>;
      row['unavailable_reason'] = 'Shashlik stop-listda.';
      PosOrder order = await h.pos.orders.get(uuid);
      final PosOrderItem line = order.items.first;
      expect(line.unavailableReason, 'Shashlik stop-listda.');
      expect(line.isUnavailable, isTrue);
      expect(order.items.last.isUnavailable, isFalse);

      final PosRejected e = await throws<PosRejected>(
        () => h.pos.orders.send(uuid, version: order.version),
      );
      expect(e.reason, 'item_unavailable');
      expect(e.data['item_id'], line.id);
      expect(e.message, 'Shashlik stop-listda.');

      h.state.availableAgain.add(line.id);
      order = await h.pos.orders.send(uuid, version: order.version);
      expect(order.items.first.isUnavailable, isFalse);
      expect(order.items.first.wasSent, isTrue);
    });
  });

  group('an unavailable pre-order line that never went to the kitchen', () {
    test(
      'counts 0 in the totals and the bill voids it by the system',
      () async {
        final String uuid = h.state.seedOrder(
          lines: const <(int, String)>[(4, '3'), (1, '1')],
          sent: false,
        );
        final Map<String, Object?> row =
            (h.state.orders[uuid]!['items']! as List<Object?>).first!
                as Map<String, Object?>;
        row['unavailable_reason'] = 'Shashlik stop-listda.';
        PosOrder order = await h.pos.orders.get(uuid);
        final PosOrderItem flagged = order.items.first;
        final PosOrderItem taken = order.items.last;
        order = await h.pos.orders.send(
          uuid,
          version: order.version,
          itemIds: <int>[taken.id],
        );
        // Only the dish the guests got is in the order's totals
        expect(order.subtotal, taken.totalPrice);

        final PosBilling billing = await h.pos.billing.createBills(
          uuid,
          version: order.version,
        );
        expect(billing.bills.single.subtotal, taken.totalPrice);
        expect(billing.bills.single.items.single.orderItemId, taken.id);

        order = await h.pos.orders.get(uuid);
        final PosOrderItem gone = order.items.firstWhere(
          (PosOrderItem i) => i.id == flagged.id,
        );
        expect(gone.isVoid, isTrue);
        expect(gone.voidedBy, isNull);
        expect(
          gone.voidReason,
          startsWith('Mavjud emas, schyotga kiritilmadi'),
        );
        // The automatic void did not move the version the till holds
        expect(order.version, billing.order.version);
      },
    );

    test('a flagged line that was sent after all is billed as usual', () async {
      final String uuid = h.state.seedOrder(
        lines: const <(int, String)>[(4, '3'), (1, '1')],
        sent: false,
      );
      PosOrder order = await h.pos.orders.get(uuid);
      final Map<String, Object?> row =
          (h.state.orders[uuid]!['items']! as List<Object?>).first!
              as Map<String, Object?>;
      row['unavailable_reason'] = 'Shashlik stop-listda.';
      h.state.availableAgain.add(order.items.first.id);
      order = await h.pos.orders.send(uuid, version: order.version);
      final PosBilling billing = await h.pos.billing.createBills(
        uuid,
        version: order.version,
      );
      expect(billing.bills.single.items, hasLength(2));
      expect(billing.bills.single.subtotal, order.subtotal);
    });
  });

  group('a cash debt repayment', () {
    test('without an open shift is 409 repayment_needs_shift; a card one needs none', () async {
      final String account = backend.seedAccount(
        name: 'Qarzdor',
        debt: '50000.00',
      );
      h.state.shift = null;
      final PosConflict e = await throws<PosConflict>(
        () => h.pos.accounts.repay(
          account,
          amount: const PosMoney.som(1000),
          tender: 'cash',
        ),
      );
      expect(e.reason, 'repayment_needs_shift');
      final PosAccountWithEntries ok = await h.pos.accounts.repay(
        account,
        amount: const PosMoney.som(1000),
        tender: 'card',
        cardType: 'uzcard',
        transactionId: 'T1',
      );
      expect(ok.entries, isNotEmpty);
    });
  });

  group('X/Z optional lines', () {
    test('late refunds, pending QR refunds, late payments are read when the server sends them', () async {
      backend
        ..lateRefunds = <String, Object?>{'count': 1, 'amount': '12000.00'}
        ..pendingQrRefunds = <String, Object?>{'count': 2, 'amount': '30000.00'}
        ..latePayments = <String, Object?>{
          'count': 3,
          'amount': '90000.00',
          'cash': '40000.00',
        };
      final PosShiftReport x = (await h.pos.shifts.current()).report!;
      expect(x.lateRefunds.count, 1);
      expect(x.lateRefunds.amount, const PosMoney.som(12000));
      expect(x.pendingQrRefunds.count, 2);
      expect(x.pendingQrRefunds.amount, const PosMoney.som(30000));
      expect(x.latePayments.count, 3);
      expect(x.latePayments.amount, const PosMoney.som(90000));
      expect(x.latePayments.cash, const PosMoney.som(40000));
    });

    test(
      'an older server sends none of the keys: every one reads as empty',
      () {
        final PosShiftReport x = PosShiftReport.fromJson(
          PosJson.of(<String, Object?>{
            'shift_uuid': 'a',
            'refunds': <String, Object?>{'count': 0, 'amount': '0.00'},
            'discounts': <String, Object?>{'count': 0, 'amount': '0.00'},
          }),
        );
        expect(x.lateRefunds.count, 0);
        expect(x.pendingQrRefunds.count, 0);
        expect(x.complimentary.count, 0);
        expect(x.latePayments.count, 0);
      },
    );
  });
}
