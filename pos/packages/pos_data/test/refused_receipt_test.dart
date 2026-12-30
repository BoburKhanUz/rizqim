import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_data/testing.dart';
import 'package:test/test.dart';

import 'offline_test.dart' show OfflineHarness;
import 'support/harness.dart';

/// The ways out of a sale whose receipt was refused (`fiscal.refused_ways_out`): what the till reads of them, the close
/// of a shift with receipts missing, the mark by hand; and status words of a newer server.
void main() {
  final DateTime paperTime = DateTime.utc(2026, 10, 22, 12, 40);

  group('with the backend', () {
    late Harness h;
    late FakeCashierBackend backend;

    setUp(() async {
      h = Harness();
      backend = FakeCashierBackend(h.state)
        ..refusedWaysOut = true
        ..fiscalMode = FakeFiscalMode.refused;
      h.state.openShift();
      await h.signIn();
    });

    Future<PosBill> covered() async {
      final String uuid = h.state.seedOrder(tableId: 1, guests: 2);
      final PosOrder order = await h.pos.orders.get(uuid);
      final PosBill bill = (await h.pos.billing.createBills(
        uuid,
        version: order.version,
      )).bills.single;
      return (await h.pos.billing.pay(
        bill.uuid,
        tenders: <PosTenderInput>[PosTenderInput.cash(bill.total)],
      )).bill;
    }

    Future<PosBillResult> mark(
      PosBill bill, {
      String number = '118',
      PosMoney? amount,
      String? token,
      String? key,
      bool confirm = false,
    }) => h.pos.billing.fiscalManual(
      bill.uuid,
      terminal: 'EP000000000777',
      number: number,
      issuedAt: paperTime,
      amount: amount ?? bill.total,
      reason: 'Internet uzilgan edi',
      confirmMayBeRegistered: confirm,
      approvalToken: token,
      idempotencyKey: key,
    );

    Future<String> manager(PosBill bill) async =>
        (await h.pos.approvals.request(
          permission: 'pos.refund',
          userId: 2,
          pin: '5926',
          action: PosApprovalAction.fiscalManualMark,
          billUuid: bill.uuid,
        )).token;

    Matcher refused(String reason) => throwsA(
      isA<PosException>().having(
        (PosException e) => e.reason,
        'reason',
        reason,
      ),
    );

    test(
      'a refusal is told from a missing answer; an older server tells nothing',
      () async {
        PosBill bill = await covered();
        expect(bill.awaitingReceipt, isTrue);
        expect(bill.fiscal.isRefused, isTrue);
        expect(bill.fiscal.reasonText, "MXIK kodi noto'g'ri");
        expect(bill.fiscal.receipt!.mayBeRegistered, isFalse);
        expect(h.pos.billing.fiscalWaysOut, isTrue);

        backend.fiscalMode = FakeFiscalMode.unanswered;
        bill = await covered();
        expect(bill.fiscal.isPending, isTrue);
        expect(bill.fiscal.isRefused, isFalse);
        expect(bill.fiscal.receipt!.mayBeRegistered, isTrue);

        backend
          ..refusedWaysOut = false
          ..fiscalMode = FakeFiscalMode.refused;
        bill = await covered();
        expect(bill.fiscal.isPending, isTrue);
        expect(bill.fiscal.isRefused, isFalse);
        expect(h.pos.billing.fiscalWaysOut, isFalse);
      },
    );

    test('a mark by hand: the manager allows it, the bill is paid and the order closes', () async {
      final PosBill bill = await covered();
      await expectLater(mark(bill), throwsA(isA<PosApprovalRequired>()));
      final PosBillResult r = await mark(bill, token: await manager(bill));
      final Map<String, Object?> body = Harness.bodyOf(h.last);
      expect(h.last.uri.path, '/api/v1/pos/bills/${bill.uuid}/fiscal-manual');
      expect(body['issued_at'], '2026-10-22T12:40:00.000Z');
      expect(body['amount'], bill.total.toApiString());
      expect(body.containsKey('sign'), isFalse);
      expect(body.containsKey('confirm_may_be_registered'), isFalse);
      expect(r.bill.isPaid, isTrue);
      expect(r.order.isClosed, isTrue);
      expect(r.bill.fiscal.receipt!.isManual, isTrue);
      expect(r.bill.fiscal.receipt!.receiptNumber, '118');
      expect(r.bill.fiscal.receipt!.qrUrl, isNull);

      final PosBill second = await covered();
      // A PIN typed for one bill, or for a refund, marks no other
      for (final String token in <String>[
        await manager(bill),
        (await h.pos.approvals.request(
          permission: 'pos.refund',
          userId: 2,
          pin: '5926',
        )).token,
      ]) {
        await expectLater(
          mark(second, number: '120', token: token),
          refused('approval_invalid'),
        );
      }
      await expectLater(
        mark(second, token: await manager(second)),
        refused('receipt_already_used'),
      );
    });

    test(
      'a lost answer: the same key and body give the first answer again',
      () async {
        final PosBill bill = await covered();
        final String token = await manager(bill);
        await mark(bill, token: token, key: 'k-1');
        final PosBillResult again = await mark(bill, token: token, key: 'k-1');
        expect(again.bill.isPaid, isTrue);
        expect(backend.manualMarks, hasLength(1));
      },
    );

    test(
      'each refusal keeps its reason; the second yes goes through',
      () async {
        backend.fiscalMode = FakeFiscalMode.unanswered;
        final PosBill bill = await covered();
        final String token = await manager(bill);
        await expectLater(
          mark(bill, token: token, amount: bill.total + const PosMoney.som(1)),
          refused('amount_mismatch'),
        );
        await expectLater(
          mark(bill, token: token),
          refused('may_be_registered'),
        );
        final PosBillResult r = await mark(bill, token: token, confirm: true);
        expect(r.bill.isPaid, isTrue);

        backend.providerHoldsReceipt = true;
        final PosBill held = await covered();
        await expectLater(
          mark(held, number: '119', token: await manager(held)),
          refused('already_issued'),
        );
        expect(
          (await h.pos.billing.bills(held.orderUuid)).bills.single.isPaid,
          isTrue,
        );
        for (final String reason in <String>[
          'owner_only',
          'already_issued',
          'may_be_registered',
          'receipt_already_used',
          'receipt_withdrawn',
          'receipt_busy',
          'platform_receipt',
          'amount_mismatch',
          'issued_at_invalid',
        ]) {
          expect(PosReasons.describe(reason), isNotNull, reason: reason);
        }
      },
    );

    group('the money of a covered sale goes back', () {
      Future<PosRefund> refund(PosBill bill, PosMoney amount) async =>
          h.pos.billing.refund(
            paymentUuid: bill.payments.single.uuid,
            amount: amount,
            reason: 'Mijoz voz kechdi',
            approvalToken: (await h.pos.approvals.request(
              permission: 'pos.refund',
              userId: 2,
              pin: '5926',
            )).token,
          );

      test('whole: neither receipt goes, the order may be cancelled', () async {
        final PosBill bill = await covered();
        expect(bill.waysOut!.mark, isTrue);
        expect(bill.waysOut!.refund, isTrue);
        final PosRefund r = await refund(bill, bill.total);
        expect(r.fiscal.isWithdrawn, isTrue);
        final PosBilling after = await h.pos.billing.bills(bill.orderUuid);
        expect(after.bills, isEmpty);
        expect(after.order.paymentStatus, 'pending');
        expect(after.givenBackInFull, isTrue);
        expect(after.order.cancelAfterRefund, isTrue);
        expect(after.order.fiscalPending, isFalse);
      });

      test(
        'a part, or whole with no answer known: the receipt goes after',
        () async {
          final PosBill bill = await covered();
          final PosRefund r = await refund(bill, const PosMoney.som(1000));
          expect(r.fiscal.waitsForSale, isTrue);
          final PosBilling after = await h.pos.billing.bills(bill.orderUuid);
          expect(after.givenBackInFull, isFalse);
          final PosBill now = after.bills.single;
          expect(now.awaitingReceipt, isTrue);
          expect(now.waysOut!.refund, isTrue);

          backend.fiscalMode = FakeFiscalMode.unanswered;
          final PosBill lost = await covered();
          expect((await refund(lost, lost.total)).fiscal.waitsForSale, isTrue);
          expect(
            (await h.pos.billing.bills(lost.orderUuid)).givenBackInFull,
            isTrue,
          );
        },
      );

      test('not told by a server of before, nor for a paid bill', () async {
        backend.tellsWaysOut = false;
        final PosBill bill = await covered();
        expect(bill.waysOut, isNull);
        expect(h.pos.billing.fiscalWaysOut, isTrue);
        await expectLater(
          refund(bill, bill.total),
          refused('bill_not_fiscalized'),
        );
        backend
          ..tellsWaysOut = true
          ..fiscalMode = FakeFiscalMode.issued;
        expect((await covered()).waysOut, isNull);
      });

      test('whole, and the lost sale was found registered: the order still waits for the cashier', () {
        // Both receipts go; the bill is void, the order open and unpaid
        PosBilling billing(String refundReceipt) => PosBilling.fromJson(
          PosJson(<String, Object?>{
            'order': <String, Object?>{
              'uuid': 'o',
              'status': 'preparing',
              'payment_status': 'pending',
              'version': 5,
              'closed_at': null,
            },
            'bills': const <Object?>[],
            'refunds': <Object?>[
              <String, Object?>{
                'uuid': 'r',
                'amount': '40000.00',
                'fiscal': <String, Object?>{'status': refundReceipt},
              },
            ],
          }),
        );
        for (final String sent in <String>['issued', 'pending', 'failed']) {
          expect(billing(sent).givenBackInFull, isTrue, reason: sent);
        }
        // A payment reversed on an unpaid bill is not a sale given back
        expect(billing('not_required').givenBackInFull, isFalse);
      });

      test('a bill with no receipt at all tells the ways out too', () {
        final PosBill bill = PosBill.fromJson(
          const PosJson(<String, Object?>{
            'uuid': 'b',
            'status': 'printed',
            'total': '5000.00',
            'paid_amount': '5000.00',
            'due_amount': '0.00',
            'ways_out': <String, Object?>{'mark': true, 'refund': false},
            'fiscal': <String, Object?>{
              'status': 'failed',
              'receipt_uuid': null,
              'error': 'MXIK kodi yo\'q',
              'receipt': null,
            },
          }),
        );
        expect(bill.waysOut!.mark, isTrue);
        expect(bill.waysOut!.refund, isFalse);
      });
    });

    test(
      'a shift closes with receipts missing once the cashier accepts it',
      () async {
        final PosBill bill = await covered();
        final String shift = '${h.state.shift!['uuid']}';
        PosConflict? no;
        try {
          await h.pos.shifts.close(
            shift,
            countedBreakdown: const <int, int>{50000: 2},
          );
        } on PosConflict catch (e) {
          no = e;
        }
        final PosUnreceipted missing = PosUnreceipted.offered(no!)!;
        expect(missing.sales.count, 1);
        expect(missing.sales.amount, bill.total);
        expect(missing.refunds.count, 0);

        final PosShift closed = await h.pos.shifts.close(
          shift,
          countedBreakdown: const <int, int>{50000: 2},
          accepted: missing,
        );
        expect(Harness.bodyOf(h.last)['accept_unreceipted'], isTrue);
        expect(Harness.bodyOf(h.last)['accepted_count'], 1);
        expect(Harness.bodyOf(h.last).containsKey('force'), isFalse);
        expect(closed.summary!.unreceipted.sales.count, 1);
        expect(closed.summary!.unreceipted.sales.amount, bill.total);
      },
    );

    test(
      'an older server, or an order still open: nothing to accept',
      () async {
        await covered();
        h.state.seedOrder(tableId: 2);
        final String shift = '${h.state.shift!['uuid']}';
        Future<PosConflict> refusal() async {
          try {
            await h.pos.shifts.close(
              shift,
              countedBreakdown: const <int, int>{},
            );
          } on PosConflict catch (e) {
            return e;
          }
          throw StateError('closed');
        }

        PosConflict e = await refusal();
        expect(e.reason, 'shift_has_open_orders');
        expect(PosUnreceipted.offered(e), isNull);
        backend.refusedWaysOut = false;
        e = await refusal();
        expect(PosUnreceipted.offered(e), isNull);
      },
    );
  });

  test('X/Z lines: absent, empty or odd values read as nothing', () {
    PosShiftReport report(Map<String, Object?> more) =>
        PosShiftReport.fromJson(PosJson(<String, Object?>{...more}));
    for (final Map<String, Object?> more in <Map<String, Object?>>[
      <String, Object?>{},
      <String, Object?>{'unreceipted': null, 'manual_receipts': <Object?>[]},
      <String, Object?>{
        'unreceipted': <String, Object?>{'sales': 'x', 'refunds': 3},
        'refunded_without_receipt': 'yo\'q',
      },
    ]) {
      final PosShiftReport r = report(more);
      expect(r.unreceipted.sales.count, 0);
      expect(r.unreceipted.refunds.count, 0);
      expect(r.manualReceipts.count, 0);
      expect(r.refundedWithoutReceipt.count, 0);
    }
    final PosShiftReport r = report(<String, Object?>{
      'manual_receipts': <String, Object?>{'count': 2, 'amount': '90000.00'},
      'refunded_without_receipt': <String, Object?>{
        'count': 1,
        'amount': '5000.00',
      },
    });
    expect(r.manualReceipts.count, 2);
    expect(r.manualReceipts.amount, const PosMoney.som(90000));
    expect(r.refundedWithoutReceipt.amount, const PosMoney.som(5000));
  });

  group('a status word this till does not know', () {
    const List<String> words = <String>[
      'withdrawn',
      'waiting_sale',
      'held_by_ofd_2031',
    ];

    test('of a bill, a refund, a deposit, an event', () {
      for (final String word in words) {
        final PosFiscalState f = PosFiscalState.fromJson(
          PosJson(<String, Object?>{
            'status': word,
            'receipt_uuid': 'r-1',
            'error': null,
            'receipt': <String, Object?>{
              'uuid': 'r-1',
              'type': 'sale',
              'status': word,
              'provider': 'manual',
              'failure_kind': 'eaten_by_a_dog',
              'may_be_registered': null,
            },
          }),
        );
        expect(f.status, word);
        expect(f.isPending, isFalse);
        expect(f.isRefused, isFalse);
        expect(f.isWithdrawn, word == 'withdrawn');
        expect(f.waitsForSale, word == 'waiting_sale');
        expect(f.receipt!.isIssued, isFalse);
        expect(f.receipt!.isManual, isTrue);
        expect(f.receipt!.mayBeRegistered, isFalse);

        final PosEvent e = PosEvent.fromWire(
          'fiscal.receipt_updated',
          <String, Object?>{
            'receipt': <String, Object?>{
              'uuid': 'r-1',
              'type': 'sale',
              'status': word,
              'store_id': 1,
              'branch_id': 1,
            },
          },
        );
        expect(e, isA<PosFiscalReceiptUpdated>());
      }
    });

    test('kept for the time without internet: the till opens the bill, takes money and goes on', () async {
      for (final String word in words) {
        final OfflineHarness h = await OfflineHarness.create();
        final FakeCashierBackend cashier = FakeCashierBackend(h.state)
          ..refusedWaysOut = true
          ..fiscalMode = FakeFiscalMode.refused;
        FakeSyncBackend(h.state);
        h.state.openShift();
        await h.signIn();
        await h.warmUp();
        final String uuid = h.state.seedOrder(tableId: 1);
        final String next = h.state.seedOrder(tableId: 2);
        final PosBill bill = (await h.pos.billing.createBills(
          uuid,
          version: (await h.pos.orders.get(uuid)).version,
        )).bills.single;
        await h.pos.billing.pay(
          bill.uuid,
          tenders: <PosTenderInput>[PosTenderInput.cash(bill.total)],
        );
        final Map<String, Object?> fiscal =
            cashier.bills[uuid]!.single['fiscal']! as Map<String, Object?>;
        fiscal['status'] = word;
        (fiscal['receipt']! as Map<String, Object?>)['status'] = word;
        await h.pos.billing.bills(uuid);
        await h.pos.orders.get(next);
        await h.pos.orders.openOrders();

        await h.goOffline();
        final PosBilling kept = await h.pos.billing.bills(uuid);
        expect(kept.bills.single.fiscal.status, word);
        expect(kept.bills.single.awaitingReceipt, isTrue);
        final PosBill other = (await h.pos.billing.createBills(
          next,
          version: 1,
        )).bills.single;
        final PosBillResult paid = await h.pos.billing.pay(
          other.uuid,
          tenders: <PosTenderInput>[PosTenderInput.cash(other.total)],
        );
        expect(paid.bill.dueAmount.isZero, isTrue);
        await expectLater(
          h.pos.billing.fiscalManual(
            bill.uuid,
            terminal: 'T',
            number: '1',
            issuedAt: paperTime,
            amount: bill.total,
            reason: 'sinov',
          ),
          throwsA(isA<PosOfflineUnavailable>()),
          reason: 'never queued',
        );
        await h.pos.dispose();
      }
    });
  });
}
