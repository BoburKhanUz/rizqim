/// A sale whose fiscal receipt the provider refused, or never answered for, and the ways out of it
/// (`FISCAL_REFUSED_WAYS_OUT`, off by default), between the till's own data layer and the real server, on the seed's
/// `cheksiz` store. The switch is only in the environment, so this file starts a server of its own beside the stack's
/// ([BackendServer]); every other file keeps the one with it off.
///
/// The till reads why the receipt is missing and what may be done; the table is free; the shift closes once the cashier
/// accepts the missing receipts, and only as many as they were shown; the menu is put right and the receipt goes once.
/// Then a receipt made on another device, the money back (whole, a part, with the answer lost on the way), an answer
/// lost after the receipt was registered, and a refund after the sale's shift is closed. The provider is the sandbox,
/// told by the owner's fiscal settings how to misbehave.
@Timeout(Duration(minutes: 3))
library;

import 'dart:io';

import 'package:dio/dio.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:test/test.dart';

import 'support/backend.dart';
import 'support/menu.dart';
import 'support/pilot.dart';
import 'support/stack.dart';

/// The answer to the next request to [_path] is lost on its way back: the server did the work, the till hears nothing.
class LostAnswer {
  String? _path;
  int lost = 0;

  void next(String path) => _path = path;

  Interceptor get interceptor => InterceptorsWrapper(
    onResponse: (Response<Object?> response, ResponseInterceptorHandler h) {
      final String? path = _path;
      if (path == null || !response.requestOptions.path.endsWith(path)) {
        return h.next(response);
      }
      _path = null;
      lost++;
      h.reject(
        DioException(
          requestOptions: response.requestOptions,
          type: DioExceptionType.connectionError,
          error: const SocketException('e2e: the answer was lost'),
        ),
      );
    },
  );
}

/// The MXIK the owner mistyped: the provider refuses every receipt with it.
const String wrongMxik = '99999999999999999';

/// What `POST /pos/refunds` ends with.
const String refundsPath = '/pos/refunds';

Matcher refusal<T extends PosException>(String reason) =>
    throwsA(isA<T>().having((PosException e) => e.reason, 'reason', reason));

void main() {
  late BackendServer server;
  late PilotDay day;
  late Terminal till;
  late Menu menu;
  late BillingRepository billing;
  final LostAnswer line = LostAnswer();

  /// The dishes' own codes, as the seed has them.
  final Map<String, String> mxik = <String, String>{};

  setUpAll(() async {
    server = await BackendServer.start('refused-ways-out', <String, String>{
      'FISCAL_REFUSED_WAYS_OUT': 'true',
    });
    day = await PilotDay.start(
      'cheksiz',
      profile: 'kafe',
      apiUrl: server.apiUrl,
    );
    till = await day.device(
      'till',
      staffKey: 'cashier',
      offlineStore: await SyncStore.open(MemorySyncStorage()),
    );
    till.client.dio.interceptors.add(line.interceptor);
    billing = till.pos.billing;
    menu = await day.menu(till, PosChannel.takeaway);
    for (final Map<String, Object?> p in asList(
      await day.owner.data('GET', '/v1/owner/products'),
    )) {
      mxik[p['name']! as String] = p['mxik_code']! as String;
    }
  });

  tearDownAll(() async {
    await day.dispose();
    await server.stop();
  });

  // --- The owner's side ---------------------------------------------------------------------------------------------

  Future<void> provider(Map<String, Object?> troubles) => day.owner.object(
    'PUT',
    '/v1/owner/fiscal/settings',
    body: <String, Object?>{
      'fiscal_settings': <String, Object?>{'sandbox': troubles},
    },
  );

  Future<void> code(String dish, String value) => day.owner.object(
    'PATCH',
    '/v1/owner/products/${menu.product(dish).id}/fiscal',
    body: <String, Object?>{'mxik_code': value},
  );
  Future<void> spoil(String dish) => code(dish, wrongMxik);
  Future<void> correct(String dish) => code(dish, mxik[dish]!);

  /// Every receipt of the store, as the accountant sees them.
  Future<List<Map<String, Object?>>> receipts() async => asList(
    (await day.owner.object(
      'GET',
      '/v1/owner/fiscal/receipts',
      query: <String, Object?>{'per_page': 100},
    ))['data'],
  );

  // --- The till's side ----------------------------------------------------------------------------------------------

  Future<PosShiftReport> x() async =>
      (await till.pos.shifts.xReport(day.shift.uuid)).report!;

  /// "Smenani ochish" with [cash] in the drawer.
  Future<void> open(int cash) => day.openShift(till, som(cash));

  /// The bills of the order as the till reads them now.
  Future<PosBilling> bills(PosBill bill) => billing.bills(bill.orderUuid);

  Future<PosBill> payIn(PosBill bill, {bool byCard = false}) async =>
      (await billing.pay(
        bill.uuid,
        tenders: <PosTenderInput>[
          byCard
              ? PilotDay.card(bill.total, '700100200300')
              : PilotDay.cash(bill.total),
        ],
        shiftUuid: day.shift.uuid,
      )).bill;

  /// A sale up to the money: nothing is expected of its receipt.
  Future<PosBill> sell(String dish, Object quantity, {int? tableId}) async {
    final Dish what = Dish.of(dish, quantity);
    final PosOrder order = await till.pos.orders.open(
      channel: tableId == null ? PosChannel.takeaway : PosChannel.hall,
      tableId: tableId,
      guestsCount: tableId == null ? null : 2,
      items: menu.inputs(<Dish>[what]),
      send: true,
    );
    final PosBill bill = (await billing.createBills(
      order.uuid,
      version: order.version,
    )).bills.single;
    expect(bill.total, menu.price(what), reason: '$dish: the bill');
    return payIn(bill);
  }

  /// A sale whose receipt the provider refuses: the money is in, the bill waits.
  Future<PosBill> refusedSale(
    String dish,
    Object quantity, {
    int? tableId,
  }) async {
    final PosBill bill = await sell(dish, quantity, tableId: tableId);
    expect(bill.awaitingReceipt, isTrue, reason: '$dish: waits');
    expect(bill.fiscal.isRefused, isTrue, reason: '$dish: refused');
    expect(bill.waysOut?.mark, isTrue);
    expect(bill.waysOut?.refund, isTrue);
    return bill;
  }

  Future<String> managerToken({
    PosApprovalAction? action,
    String? billUuid,
  }) async => (await till.pos.approvals.request(
    permission: 'pos.refund',
    userId: day.staff('manager').id,
    pin: day.staff('manager').pin!,
    action: action,
    billUuid: billUuid,
  )).token;

  Future<PosRefund> refund(
    PosBill bill,
    PosMoney amount, {
    String? token,
    String? key,
  }) async => billing.refund(
    paymentUuid: bill.payments.single.uuid,
    amount: amount,
    reason: 'Mijoz voz kechdi',
    shiftUuid: day.shift.uuid,
    approvalToken: token ?? await managerToken(),
    idempotencyKey: key,
  );

  /// "Buyurtmani bekor qilish", with the manager's PIN.
  Future<PosOrder> cancel(PosBill bill) async {
    final PosOrder order = await till.pos.orders.get(bill.orderUuid);
    return day.withManager<PosOrder>(
      (String? token) => till.pos.orders.cancel(
        order.uuid,
        version: order.version,
        reason: 'Mijoz ketdi',
        approvalToken: token,
      ),
    );
  }

  Future<PosShift> close(PosMoney counted, {PosUnreceipted? accepted}) =>
      till.pos.shifts.close(
        day.shift.uuid,
        countedBreakdown: banknotes(counted),
        accepted: accepted,
      );

  /// The close is refused for missing receipts only; what the till offers the cashier to accept.
  Future<PosUnreceipted> refusedClose(
    PosMoney counted, {
    PosUnreceipted? accepted,
  }) async {
    try {
      await close(counted, accepted: accepted);
    } on PosConflict catch (e) {
      expect(e.reason, 'shift_has_pending_receipts');
      final PosUnreceipted? offered = PosUnreceipted.offered(e);
      expect(offered, isNotNull, reason: 'the cashier may accept: ${e.data}');
      return offered!;
    }
    fail('the shift closed with receipts missing');
  }

  void isTotal(PosReportTotal total, int count, int sum, String what) {
    expect(total.count, count, reason: '$what: how many');
    expect(total.amount, som(sum), reason: '$what: for how much');
  }

  /// The Z as the server keeps it now.
  Future<PosShiftReport> zOf(PosShift shift) async =>
      (await till.pos.shifts.get(shift.uuid)).summary!;

  test('a refused sale: the shift closes over it, the corrected menu sends it '
      'once', () async {
    await provider(<String, Object?>{
      'reject_mxik': <String>[wrongMxik],
    });
    await spoil('Somsa');
    await open(200000);
    await day.counterSale(
      'a sale the provider takes',
      menu.inputs(<Dish>[Dish.of('Osh', 1)]),
      (PosMoney total) => <PosTenderInput>[PilotDay.cash(total)],
    );
    expect(billing.fiscalWaysOut, isTrue, reason: 'an issued receipt says it');

    // Two somsa at a table: paid, and the provider says no
    final int table = (await till.pos.floor.load()).halls.first.tables.first.id;
    final PosBill first = await refusedSale('Somsa', 2, tableId: table);
    final PosFiscalReceiptDetail why = first.fiscal.receipt!;
    expect(why.failureKind, 'refused');
    expect(why.mayBeRegistered, isFalse, reason: 'a clear no');
    expect(first.fiscal.reasonText, contains(wrongMxik));
    final PosBilling waiting = await bills(first);
    expect(waiting.bills.single.awaitingReceipt, isTrue);
    expect(waiting.bills.single.waysOut?.refund, isTrue);
    expect(waiting.order.fiscalPending, isTrue);
    expect(waiting.order.isClosed, isFalse);
    expect(
      (await till.pos.floor.load()).table(table)!.isFree,
      isTrue,
      reason: 'the guests paid and left',
    );

    PosShiftReport report = await x();
    isTotal(report.unreceipted.sales, 1, 20000, 'X: sales without a receipt');
    isTotal(report.unreceipted.refunds, 0, 0, 'X: refunds without one');
    expect(report.bills, 2, reason: 'a sale all the same');
    expect(report.received, som(60000));
    expect(report.expectedCash, som(260000));

    // The till closes: one is shown; another comes before the cashier accepts it
    final PosUnreceipted one = await refusedClose(som(260000));
    isTotal(one.sales, 1, 20000, 'the close: sales');
    expect(one.count, 1);
    final PosBill second = await refusedSale('Somsa', 1);
    final PosUnreceipted two = await refusedClose(som(270000), accepted: one);
    isTotal(two.sales, 2, 30000, 'the close again: sales');
    final PosShift closed = await close(som(270000), accepted: two);
    expect(closed.status, 'closed');
    expect(closed.difference, PosMoney.zero);
    final PosShiftReport z = closed.summary!;
    isTotal(z.unreceipted.sales, 2, 30000, 'Z: sales without a receipt');
    expect(z.bills, 3);
    expect(z.received, som(70000));
    till.pos.session.updateShift(null);

    // The next shift: the code in the menu is put right and the cashier sends them again
    await open(100000);
    await correct('Somsa');
    for (final PosBill bill in <PosBill>[first, second]) {
      final PosBillResult sent = await billing.fiscalRetry(bill.uuid);
      expect(sent.bill.isPaid, isTrue);
      expect(sent.bill.waysOut, isNull, reason: 'nothing to get out of');
      expect(sent.order.isClosed, isTrue);
      final PosFiscalReceiptDetail receipt = sent.bill.fiscal.receipt!;
      expect(receipt.uuid, bill.fiscal.receiptUuid, reason: 'the same receipt');
      expect(receipt.status, 'issued');
      expect(receipt.failureKind, isNull);
      expect(receipt.total, bill.total);
      expect(receipt.lines.single.mxikCode, mxik['Somsa']);
      expect(
        PosMoney.sum(
          receipt.payments.map((PosFiscalPaymentPart p) => p.amount),
        ),
        bill.total,
      );
    }
    final List<Map<String, Object?>> all = await receipts();
    expect(all, hasLength(3), reason: 'one receipt for each sale');
    expect(all.map((Map<String, Object?> r) => r['status']).toSet(), <String>{
      'issued',
    });

    // Nothing of it is counted again, today or in the closed Z
    report = await x();
    expect(report.bills, 0);
    expect(report.received, PosMoney.zero);
    expect(report.expectedCash, som(100000));
    expect(report.unreceipted.count, 0);
    expect((await zOf(closed)).raw, z.raw, reason: 'Z stays as it was printed');
  });

  test('a receipt made on another device is marked by hand with a manager\'s '
      'PIN for that one bill', () async {
    await spoil('Manti');
    final PosBill bill = await refusedSale('Manti', 1);
    Future<PosBillResult> mark(PosBill of, String number, {String? token}) =>
        billing.fiscalManual(
          of.uuid,
          terminal: 'EP000000000777',
          number: number,
          issuedAt: DateTime.now().toUtc(),
          amount: of.total,
          reason: 'Provayder MXIK kodini olmadi',
          approvalToken: token,
        );
    Future<String> allow(PosBill of) => managerToken(
      action: PosApprovalAction.fiscalManualMark,
      billUuid: of.uuid,
    );

    await expectLater(mark(bill, '118'), throwsA(isA<PosApprovalRequired>()));
    final PosBillResult marked = await mark(
      bill,
      '118',
      token: await allow(bill),
    );
    expect(marked.bill.isPaid, isTrue);
    expect(marked.order.isClosed, isTrue);
    final PosFiscalReceiptDetail receipt = marked.bill.fiscal.receipt!;
    expect(receipt.status, 'issued');
    expect(receipt.isManual, isTrue);
    expect(receipt.terminalId, 'EP000000000777');
    expect(receipt.receiptNumber, '118');
    PosShiftReport report = await x();
    isTotal(report.manualReceipts, 1, 30000, 'X: marked by hand');
    expect(report.unreceipted.count, 0);
    expect(report.expectedCash, som(130000));

    // The same paper is not another sale's; a PIN for one bill is not another's
    final PosBill other = await refusedSale('Manti', 1);
    await expectLater(
      mark(other, '119', token: await allow(bill)),
      refusal<PosException>('approval_invalid'),
    );
    final String token = await allow(other);
    await expectLater(
      mark(other, '118', token: token),
      throwsA(
        isA<PosConflict>()
            .having(
              (PosConflict e) => e.reason,
              'reason',
              'receipt_already_used',
            )
            .having(
              (PosConflict e) => e.data['receipt_uuid'],
              'whose number it is',
              receipt.uuid,
            ),
      ),
    );
    expect((await bills(other)).bills.single.awaitingReceipt, isTrue);
    isTotal((await x()).unreceipted.sales, 1, 30000, 'X: the other waits');
    // The number was mistyped: the manager's yes to this bill is still good
    expect((await mark(other, '119', token: token)).bill.isPaid, isTrue);
    report = await x();
    isTotal(report.manualReceipts, 2, 60000, 'X: both marked');
    expect(report.unreceipted.count, 0);
    expect(report.expectedCash, som(160000));
  });

  test('the whole money back, its answer lost: out of the drawer once, no '
      'receipt, the order is sold anew or cancelled', () async {
    final int before = (await receipts()).length;
    final PosBill bill = await refusedSale('Manti', 1);
    expect((await x()).expectedCash, som(190000));

    final String token = await managerToken();
    line.next(refundsPath);
    String? key;
    try {
      await refund(bill, bill.total, token: token);
      fail('the answer was to be lost');
    } on PosNetworkException catch (e) {
      key = e.idempotencyKey;
    }
    expect(line.lost, 1);
    expect(key, isNotNull, reason: 'the till can ask again with the same key');
    till.pos.connectivity.reportReachable();
    final PosRefund back = await refund(
      bill,
      bill.total,
      token: token,
      key: key,
    );
    expect(back.amount, bill.total);
    expect(back.method, 'cash');
    expect(back.approvedBy!.id, day.staff('manager').id);
    expect(back.fiscal.isWithdrawn, isTrue);
    expect(back.fiscal.receipt, isNull);
    PosShiftReport report = await x();
    expect(report.expectedCash, som(160000), reason: 'the money left once');
    isTotal(report.refundedWithoutReceipt, 1, 30000, 'X: given back');
    expect(report.unreceipted.count, 0);

    // As if never sold: a new bill, paid by card, with the right code
    final PosBilling free = await bills(bill);
    expect(free.refunds, hasLength(1));
    expect(free.givenBackInFull, isTrue);
    expect(free.order.paymentStatus, 'pending');
    expect(free.order.cancelAfterRefund, isTrue);
    expect(free.order.isClosed, isFalse);
    await correct('Manti');
    final PosBill anew = (await billing.createBills(
      bill.orderUuid,
      version: free.order.version,
    )).bills.firstWhere((PosBill b) => b.uuid != bill.uuid);
    expect(anew.total, bill.total);
    final PosBill sold = await payIn(anew, byCard: true);
    expect(sold.isPaid, isTrue);
    expect(sold.fiscal.receipt!.status, 'issued');
    expect((await bills(bill)).order.isClosed, isTrue);

    // Another guest just left: given back and cancelled
    await spoil('Manti');
    final PosBill gone = await refusedSale('Manti', 2);
    expect((await refund(gone, gone.total)).fiscal.isWithdrawn, isTrue);
    expect((await cancel(gone)).status, 'canceled');

    report = await x();
    isTotal(report.refundedWithoutReceipt, 2, 90000, 'X: both given back');
    expect(report.expectedCash, som(160000));
    expect(report.unreceipted.count, 0);
    expect(
      (await receipts())
          .take((await receipts()).length - before)
          .map((Map<String, Object?> r) => '${r['type']} ${r['status']}'),
      unorderedEquals(<String>[
        'sale withdrawn',
        'sale issued',
        'sale withdrawn',
      ]),
      reason: 'the tax hears only of the sale that stands',
    );
  });

  test('a part of the money back: its receipt waits for the sale\'s', () async {
    final PosBill bill = await refusedSale('Manti', 2);
    final PosRefund part = await refund(bill, som(20000));
    expect(part.fiscal.waitsForSale, isTrue);
    final PosBilling now = await bills(bill);
    final PosBill covered = now.bills.single;
    expect(covered.awaitingReceipt, isTrue);
    expect(covered.paidAmount, som(60000), reason: 'the sale stays whole');
    expect(covered.dueAmount, PosMoney.zero);
    expect(now.givenBackInFull, isFalse);
    expect(now.refunds.single.fiscal.waitsForSale, isTrue);
    await expectLater(
      payIn(bill),
      refusal<PosConflict>('bill_awaiting_fiscal'),
    );
    PosShiftReport report = await x();
    isTotal(report.unreceipted.sales, 1, 60000, 'X: the sale waits');
    isTotal(report.unreceipted.refunds, 1, 20000, 'X: so does the refund');
    expect(report.expectedCash, som(200000));

    await correct('Manti');
    final PosBillResult sent = await billing.fiscalRetry(bill.uuid);
    expect(sent.bill.isPaid, isTrue);
    final PosFiscalReceiptDetail sale = sent.bill.fiscal.receipt!;
    expect(sale.status, 'issued');
    expect(sale.total, som(60000), reason: 'the sale as it was');
    final PosRefund followed = (await bills(bill)).refunds.single;
    final PosFiscalReceiptDetail back = await day.receipts.get(
      followed.fiscal.receiptUuid!,
    );
    expect(followed.fiscal.status, 'issued');
    expect(back.receiptType, FiscalReceiptType.refund);
    expect(back.status, 'issued');
    expect(back.total, som(20000));
    expect(back.originalReceiptUuid, sale.uuid);
    report = await x();
    expect(report.unreceipted.count, 0);
    isTotal(report.refundedWithoutReceipt, 2, 90000, 'X: not one of these');
    expect(report.expectedCash, som(200000));
  });

  test('an answer lost after the receipt was registered: the provider is '
      'asked, never sold to twice', () async {
    final int before = (await receipts()).length;
    // First a provider that cannot be reached: nothing was registered, the next send is the one
    await provider(<String, Object?>{'fail_attempts': 1});
    final PosBill unreached = await sell('Osh', 1);
    expect(unreached.awaitingReceipt, isTrue);
    expect(unreached.fiscal.isPending, isTrue);
    expect(unreached.fiscal.isRefused, isFalse);
    expect(unreached.fiscal.receipt!.failureKind, 'unanswered');
    final PosBillResult reached = await billing.fiscalRetry(unreached.uuid);
    expect(reached.bill.isPaid, isTrue);
    expect(reached.bill.fiscal.receiptUuid, unreached.fiscal.receiptUuid);
    expect(reached.bill.fiscal.receipt!.status, 'issued');

    // Then every send loses its answer: only asking can find the receipt
    await provider(<String, Object?>{
      'fail_attempts': 0,
      'lose_answer': 'registered',
      'lose_answer_attempts': 50,
    });
    Future<PosBill> lostSale() async {
      final PosBill bill = await sell('Osh', 1);
      expect(bill.awaitingReceipt, isTrue);
      expect(bill.fiscal.isPending, isTrue);
      expect(bill.fiscal.isRefused, isFalse, reason: 'nobody said no');
      expect(bill.fiscal.receipt!.failureKind, 'unanswered');
      expect(bill.fiscal.receipt!.mayBeRegistered, isTrue);
      return bill;
    }

    final PosBill resent = await lostSale();
    final PosBill marked = await lostSale();
    final PosBill returned = await lostSale();
    isTotal((await x()).unreceipted.sales, 3, 120000, 'X: no answer yet');

    // The cashier sends it again
    final PosBillResult found = await billing.fiscalRetry(resent.uuid);
    expect(found.bill.isPaid, isTrue);
    expect(found.bill.fiscal.receiptUuid, resent.fiscal.receiptUuid);
    expect(found.bill.fiscal.receipt!.status, 'issued');
    expect(found.bill.fiscal.receipt!.receiptNumber, isNotNull);

    // The cashier made a second one elsewhere: the provider holds the first, it is the sale's
    await expectLater(
      billing.fiscalManual(
        marked.uuid,
        terminal: 'EP000000000777',
        number: '120',
        issuedAt: DateTime.now().toUtc(),
        amount: marked.total,
        reason: 'Javob kelmadi',
        confirmMayBeRegistered: true,
        approvalToken: await managerToken(
          action: PosApprovalAction.fiscalManualMark,
          billUuid: marked.uuid,
        ),
      ),
      refusal<PosConflict>('already_issued'),
    );
    final PosBill held = (await bills(marked)).bills.single;
    expect(held.isPaid, isTrue);
    expect(
      (await day.receipts.get(held.fiscal.receiptUuid!)).receiptNumber,
      isNot('120'),
    );

    // The guest wants the money back: the sale was registered, so the refund gets a receipt too
    await provider(<String, Object?>{'lose_answer': null});
    final PosRefund back = await refund(returned, returned.total);
    expect(back.fiscal.receipt!.status, 'issued');
    expect(
      back.fiscal.receipt!.originalReceiptUuid,
      returned.fiscal.receiptUuid,
    );
    // Both receipts are out and the order is open and unpaid: the till says so, the cashier cancels it
    final PosBilling after = await bills(returned);
    expect(after.bills, isEmpty);
    expect(after.order.isClosed, isFalse);
    expect(after.order.paymentStatus, 'pending');
    expect(after.refunds.single.fiscal.status, 'issued');
    expect(after.givenBackInFull, isTrue, reason: 'all of it went back');
    expect(after.order.cancelAfterRefund, isTrue);
    expect((await cancel(returned)).status, 'canceled');

    final List<Map<String, Object?>> all = await receipts();
    expect(
      all
          .take(all.length - before)
          .map((Map<String, Object?> r) => '${r['type']} ${r['status']}'),
      unorderedEquals(<String>[
        'sale issued',
        'sale issued',
        'sale issued',
        'sale issued',
        'refund issued',
      ]),
    );
    final PosShiftReport report = await x();
    expect(report.unreceipted.count, 0);
    isTotal(report.refundedWithoutReceipt, 2, 90000, 'X: not this one');
    isTotal(report.manualReceipts, 2, 60000, 'X: nor marked by hand');
    expect(report.expectedCash, som(320000));
  });

  test('the sale\'s shift is closed, then the money goes back: the sale stays '
      'in its day, the drawer of today gives it', () async {
    await spoil('Chuchvara');
    final PosBill bill = await refusedSale('Chuchvara', 2);
    final PosUnreceipted missing = await refusedClose(som(370000));
    final PosShift closed = await close(som(370000), accepted: missing);
    expect(closed.difference, PosMoney.zero);
    final PosShiftReport z = closed.summary!;
    isTotal(z.unreceipted.sales, 1, 50000, 'Z: sales without a receipt');
    isTotal(z.manualReceipts, 2, 60000, 'Z: marked by hand');
    isTotal(z.refundedWithoutReceipt, 2, 90000, 'Z: given back');
    till.pos.session.updateShift(null);

    // The next day another cashier is at the till (approvals are limited to ten a minute for each)
    await till.signIn('cashier2');
    await open(150000);
    Future<void> cannotCancel() =>
        expectLater(cancel(bill), refusal<PosConflict>('sale_shift_closed'));

    expect((await bills(bill)).order.cancelAfterRefund, isFalse);
    await cannotCancel();
    final PosRefund back = await refund(bill, bill.total);
    expect(back.fiscal.isWithdrawn, isTrue);
    final PosBilling after = await bills(bill);
    expect(after.order.isClosed, isTrue);
    expect(after.order.status, 'delivered');
    expect(after.order.paymentStatus, 'refunded');
    expect(after.order.cancelAfterRefund, isFalse);
    expect(after.givenBackInFull, isTrue);
    await cannotCancel();

    final PosShiftReport report = await x();
    expect(report.bills, 0, reason: 'sold yesterday');
    expect(report.received, PosMoney.zero);
    expect(report.refunded, som(50000));
    isTotal(report.refundedWithoutReceipt, 1, 50000, 'X: given back');
    isTotal(report.lateRefunds, 1, 50000, 'X: of an earlier shift');
    expect(report.unreceipted.count, 0);
    expect(report.expectedCash, som(100000));
    expect((await zOf(closed)).raw, z.raw, reason: 'Z stays as it was printed');

    // Nothing holds this shift
    final PosShift last = await close(som(100000));
    expect(last.status, 'closed');
    expect(last.difference, PosMoney.zero);
    till.pos.session.updateShift(null);
  });
}
