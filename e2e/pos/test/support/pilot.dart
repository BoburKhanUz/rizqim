/// Wave R (pilot readiness): what every "one working day" scenario shares — the owner choosing the format on the first
/// day, the staff at their devices, the till's shift, paying a bill with its fiscal receipt checked, a refund with the
/// manager's PIN, and the end of the day: the X report against everything that was paid, then Z with a banknote count.
library;

import 'dart:async';

import 'package:dio/dio.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:test/test.dart';

import 'kitchen.dart';
import 'menu.dart';
import 'stack.dart';

Map<String, Object?> asMap(Object? value) =>
    (value! as Map<Object?, Object?>).cast<String, Object?>();

List<Map<String, Object?>> asList(Object? value) => <Map<String, Object?>>[
  for (final Object? e in (value as List<Object?>?) ?? const <Object?>[])
    asMap(e),
];

PosMoney money(Object? value) => PosMoney.parse(value);

PosMoney som(int value) => PosMoney.som(value);

/// Banknotes for an amount (whole 100 so'm), largest first.
Map<int, int> banknotes(PosMoney amount) {
  final Map<int, int> notes = <int, int>{};
  var rest = amount.tiyin;
  for (final int note in <int>[
    200000,
    100000,
    50000,
    20000,
    10000,
    5000,
    2000,
    1000,
    500,
    200,
    100,
  ]) {
    final int count = rest ~/ (note * 100);
    if (count > 0) notes[note] = count;
    rest -= count * note * 100;
  }
  expect(rest, 0, reason: 'cash in whole 100 so\'m');
  return notes;
}

/// The partner web of one signed-in person (the owner, a manager, a cook): `/v1/owner/...` over plain HTTP.
class Panel {
  Panel(String apiUrl, String token)
    : dio = Dio(
        BaseOptions(
          baseUrl: apiUrl,
          headers: <String, Object?>{
            'Authorization': 'Bearer $token',
            'Accept': 'application/json',
          },
          validateStatus: (_) => true,
        ),
      );

  final Dio dio;

  /// The whole answer, refusals too. A write carries an `Idempotency-Key`.
  Future<Response<Object?>> send(
    String method,
    String path, {
    Map<String, Object?>? body,
    Map<String, Object?>? query,
  }) => dio.request<Object?>(
    path,
    data: body,
    queryParameters: query,
    options: Options(
      method: method,
      headers: <String, Object?>{
        if (method != 'GET') 'Idempotency-Key': newIdempotencyKey(),
      },
    ),
  );

  /// The answer's `data` of a call that must succeed.
  Future<Object?> data(
    String method,
    String path, {
    Map<String, Object?>? body,
    Map<String, Object?>? query,
  }) async {
    final Response<Object?> r = await send(
      method,
      path,
      body: body,
      query: query,
    );
    expect(
      r.statusCode,
      inInclusiveRange(200, 201),
      reason: '$method $path: ${r.data}',
    );
    return asMap(r.data)['data'];
  }

  Future<Map<String, Object?>> object(
    String method,
    String path, {
    Map<String, Object?>? body,
    Map<String, Object?>? query,
  }) async => asMap(await data(method, path, body: body, query: query));

  void close() => dio.close();
}

/// One paid bill: what the till asked for and the fiscal receipt that came back.
class PaidBill {
  PaidBill(this.what, this.bill, this.tenders, this.receipt);

  final String what;
  final PosBill bill;
  final List<PosTenderInput> tenders;
  final PosFiscalReceiptDetail receipt;
}

/// One counter sale: the order, its queue number (where the format numbers) and the paid bill.
class CounterSale {
  CounterSale(this.uuid, this.number, this.paid);

  final String uuid;
  final int? number;
  final PaidBill paid;
}

/// One store's working day.
class PilotDay {
  PilotDay._(this.config, this.seed, this.owner);

  /// The seed's store [section]; the owner chooses [profile] for the branch over the owner API (with [modules]
  /// switched over the profile), as on the first day of a pilot. [apiUrl]: another server of the same stack (one the
  /// test started itself with `BackendServer`), for everybody of the day.
  static Future<PilotDay> start(
    String section, {
    required String profile,
    Map<String, bool> modules = const <String, bool>{},
    String? apiUrl,
  }) async {
    final StackConfig main = StackConfig.fromEnvironment();
    final StackConfig stack = apiUrl == null
        ? main
        : main.through(apiUrl: apiUrl, reverbUrl: main.reverbUrl);
    final Seed seed = stack.seed.section(section);
    final PilotDay day = PilotDay._(
      stack.withSeed(seed),
      seed,
      Panel(stack.apiUrl, seed.ownerToken),
    );
    day.format = await day.owner.object(
      'PUT',
      '/v1/owner/pos/format',
      body: <String, Object?>{
        'branch_id': seed.branchId,
        'profile': profile,
        'modules': modules,
      },
    );
    expect(day.format['profile'], profile);
    return day;
  }

  final StackConfig config;
  final Seed seed;
  final Panel owner;

  /// `PUT /owner/pos/format` as it answered.
  late Map<String, Object?> format;

  final List<Terminal> _terminals = <Terminal>[];
  late Terminal till;
  late PosShift shift;
  late PosMoney openingCash;
  late FiscalReceiptRepository receipts;
  CookWorker? cook;

  /// Everything paid at the till today, and what went back.
  final List<PaidBill> paid = <PaidBill>[];
  PosMoney refunded = PosMoney.zero;
  PosMoney cashRefunded = PosMoney.zero;

  /// Cash deposits of pre-orders taken today (ADVANCE receipts): in the drawer, not a sale until the bill is paid.
  PosMoney depositsCash = PosMoney.zero;
  int refunds = 0;

  Staff staff(String key) => seed.staff(key);

  /// A seeded device with [staffKey] on its PIN pad (`null`: a customer display, no staff).
  Future<Terminal> device(
    String key, {
    String? staffKey,
    bool listen = false,
    SyncStore? offlineStore,
  }) async {
    final Terminal t = await Terminal.open(
      config,
      key,
      offlineStore: offlineStore,
    );
    _terminals.add(t);
    if (staffKey != null) await t.signIn(staffKey);
    if (listen) await t.listen();
    return t;
  }

  /// The cook at the kitchen display, bumping every line that reaches it.
  Future<Terminal> kitchen({
    String key = 'kds',
    String staffKey = 'cook',
  }) async {
    final Terminal kds = await device(key, staffKey: staffKey);
    cook = CookWorker(kds)..start();
    return kds;
  }

  /// The hall channel's menu as [who] sees it.
  Future<Menu> menu(
    Terminal who, [
    PosChannel channel = PosChannel.hall,
  ]) async => Menu(
    await who.pos.catalog.load(
      channel,
      menuVersion: who.bootstrap.menuVersion,
      force: true,
    ),
  );

  /// "Smenani ochish" at [at] with [cash] in the drawer.
  Future<PosShift> openShift(Terminal at, PosMoney cash) async {
    till = at;
    openingCash = cash;
    receipts = FiscalReceiptRepository(at.pos.http);
    shift = await at.pos.shifts.open(openingCash: cash, note: 'Sinov kuni');
    at.pos.session.updateShift(shift.toSummary());
    expect(shift.status, 'open');
    return shift;
  }

  /// The manager types the PIN when the server asks for an approval.
  Future<T> withManager<T>(
    Future<T> Function(String? token) action, {
    Terminal? at,
  }) => runWithApproval<T>(
    action,
    approve: (String permission, PosException cause) =>
        (at ?? till).pos.approvals.request(
          permission: permission,
          userId: staff('manager').id,
          pin: staff('manager').pin!,
        ),
  );

  /// Pays [bill] at the till and checks its fiscal receipt: a SALE receipt of exactly the bill, paid as it was paid.
  Future<PaidBill> pay(
    String what,
    PosBill bill,
    List<PosTenderInput> tenders,
  ) async {
    final PosBillResult result = await till.pos.billing.pay(
      bill.uuid,
      tenders: tenders,
      shiftUuid: shift.uuid,
    );
    final PosBill done = result.bill;
    expect(done.isPaid, isTrue, reason: '$what: the bill is paid');
    expect(
      PosMoney.sum(tenders.map((PosTenderInput t) => t.amount)),
      done.total,
      reason: '$what: the tenders are the bill',
    );
    expect(
      done.fiscal.receiptUuid,
      isNotNull,
      reason: '$what: a fiscal receipt (sandbox)',
    );
    final PosFiscalReceiptDetail receipt = await receipts.get(
      done.fiscal.receiptUuid!,
    );
    expect(receipt.receiptType, FiscalReceiptType.sale, reason: what);
    expect(receipt.status, 'issued', reason: what);
    expect(receipt.total, done.total, reason: '$what: the receipt is the bill');
    expect(
      PosMoney.sum(receipt.lines.map((l) => l.amount)),
      done.total,
      reason: '$what: the receipt\'s lines add up to it',
    );
    expect(
      PosMoney.sum(receipt.payments.map((p) => p.amount)),
      done.total,
      reason: '$what: the receipt\'s payments are the bill\'s',
    );
    final PaidBill row = PaidBill(what, done, tenders, receipt);
    paid.add(row);
    return row;
  }

  /// One bill for the whole order, paid.
  Future<PaidBill> payOrder(
    String what,
    PosOrder order,
    List<PosTenderInput> Function(PosMoney total) tenders, {
    PosMoney? expectTotal,
  }) async {
    final PosBilling billing = await till.pos.billing.createBills(
      order.uuid,
      version: order.version,
    );
    final PosBill bill = billing.bills.firstWhere(
      (PosBill b) => !b.isPaid && b.status != 'void',
    );
    if (expectTotal != null) {
      expect(bill.total, expectTotal, reason: '$what: the bill');
    }
    return pay(what, bill, tenders(bill.total));
  }

  /// A counter sale, "avval to'lov": the order is opened and sent to the kitchen, one bill, paid; the order closes.
  /// Where the format numbers its counter orders, the talon carries the number.
  Future<CounterSale> counterSale(
    String what,
    List<PosLineInput> items,
    List<PosTenderInput> Function(PosMoney total) tenders, {
    String? tableLabel,
    PosMoney? expectTotal,
    bool numbered = false,
  }) async {
    final PosOrder order = await till.pos.orders.open(
      channel: PosChannel.takeaway,
      items: items,
      send: true,
      tableLabel: tableLabel,
    );
    if (numbered) {
      expect(order.queue, isNotNull, reason: '$what: a numbered order');
      expect(order.queue!.status, PosPickupStatus.preparing, reason: what);
    }
    final PaidBill bill = await payOrder(
      what,
      order,
      tenders,
      expectTotal: expectTotal,
    );
    if (numbered) {
      expect(
        bill.bill.ticket?.number,
        order.queue!.number,
        reason: '$what: the talon on the receipt',
      );
    }
    final PosOrder after = await till.pos.orders.get(order.uuid);
    expect(after.status, 'delivered', reason: '$what: paid and closed');
    return CounterSale(order.uuid, order.queue?.number, bill);
  }

  /// The number on the wall: the kitchen marked everything ready → "Tayyor" on the board → the cashier calls it again
  /// → "Berildi". [pressReady]: the order has a line of a station without a display (pastry from the display case,
  /// tea), so the kitchen's "ready" never completes it: once the display's lines are ready the cashier presses
  /// "Raqam N tayyor" at the till.
  Future<void> handOver(CounterSale sale, {bool pressReady = false}) async {
    final PosQueueRepository queue = PosQueueRepository(till.pos.http);
    if (pressReady) {
      final Set<int> display = <int>{
        for (final PosStation s in till.bootstrap.stations)
          if (s.showOnKds) s.id,
      };
      await eventually<PosOrder>(() async {
        final PosOrder o = await till.pos.orders.get(sale.uuid);
        final bool cooking = o.items.any(
          (PosOrderItem i) =>
              i.kitchenStatus == PosKitchenStatus.sent &&
              display.contains(i.stationId),
        );
        return cooking ? null : o;
      }, what: 'the display\'s lines of number ${sale.number} ready');
      expect(
        (await queue.board()).preparing.map((PosQueueEntry e) => e.number),
        contains(sale.number),
        reason: 'a line without a display keeps the number "tayyorlanmoqda"',
      );
      final PosQueueEntry ready = await queue.ready(sale.uuid);
      expect(ready.status, PosPickupStatus.ready);
    }
    await eventually<PosQueueEntry>(() async {
      for (final PosQueueEntry e in (await queue.board()).ready) {
        if (e.number == sale.number) return e;
      }
      return null;
    }, what: 'number ${sale.number} ready on the board (${sale.paid.what})');
    await queue.call(sale.uuid);
    final PosQueueEntry handed = await queue.handed(sale.uuid);
    expect(handed.number, sale.number);
    final PosQueueBoard board = await queue.board();
    expect(
      <int>[
        ...board.preparing.map((PosQueueEntry e) => e.number),
        ...board.ready.map((PosQueueEntry e) => e.number),
      ],
      isNot(contains(sale.number)),
      reason: 'a handed number leaves the board',
    );
  }

  /// Cash with change from the next 10 000.
  static PosTenderInput cash(PosMoney total) => PosTenderInput.cash(
    total,
    tendered: PosMoney.som((total.tiyin / 100 / 10000).ceil() * 10000),
  );

  /// The bank terminal's slip: card type, RRN and the last four digits.
  static PosTenderInput card(PosMoney total, String rrn) => PosTenderInput.card(
    total,
    cardType: 'uzcard',
    transactionId: rrn,
    cardLast4: '4821',
  );

  /// "Qaytarish" of [amount] from one payment, with the manager's PIN ([byManager]): a REFUND receipt linked to the sale's.
  Future<PosRefund> refund(
    PaidBill from,
    PosMoney amount,
    String reason, {
    bool byManager = true,
  }) async {
    final PosPayment payment = from.bill.payments.first;
    final PosRefund refund = await withManager<PosRefund>(
      (String? token) => till.pos.billing.refund(
        paymentUuid: payment.uuid,
        amount: amount,
        reason: reason,
        shiftUuid: shift.uuid,
        approvalToken: token,
      ),
    );
    expect(refund.amount, amount);
    // The owner at the till refunds on their own right; anybody else with the manager's PIN
    if (byManager) expect(refund.approvedBy!.id, staff('manager').id);
    final PosFiscalReceiptDetail receipt = refund.fiscal.receipt!;
    expect(receipt.receiptType, FiscalReceiptType.refund);
    expect(receipt.status, 'issued');
    expect(receipt.total, amount);
    expect(receipt.originalReceiptUuid, from.receipt.uuid);
    refunded += amount;
    refunds++;
    if (payment.tender == 'cash') cashRefunded += amount;
    return refund;
  }

  PosMoney paidBy(PosTender tender) => PosMoney.sum(<PosMoney>[
    for (final PaidBill p in paid)
      for (final PosTenderInput t in p.tenders)
        if (t.tender == tender) t.amount,
  ]);

  PosMoney get billsTotal =>
      PosMoney.sum(paid.map((PaidBill p) => p.bill.total));

  /// The end of the day: the X report is exactly what was paid and refunded today (bills, totals, by tender, the
  /// receipts), the drawer is the opening cash plus the cash sales less the cash refunds (and [cashOut]); Z with a
  /// banknote count closes the shift without a difference. Returns the closed shift.
  Future<PosShift> closeDay({
    PosMoney cashOut = PosMoney.zero,
    PosBankTerminalInput? bankTerminal,
  }) async {
    expect(
      PosMoney.sum(paid.map((PaidBill p) => p.receipt.total)),
      billsTotal,
      reason: 'the SALE receipts add up to the bills',
    );
    final PosShiftWithReport x = await till.pos.shifts.xReport(shift.uuid);
    final PosShiftReport report = x.report!;
    final Map<String, Object?> sales = asMap(report.raw['sales']);
    expect(sales['bills'], paid.length, reason: 'X: bills');
    expect(money(sales['bills_total']), billsTotal, reason: 'X: bills total');
    expect(money(sales['received']), billsTotal, reason: 'X: received');
    expect(money(sales['refunded']), refunded, reason: 'X: refunded');
    expect(money(sales['net']), billsTotal - refunded, reason: 'X: net');
    final Map<String, PosMoney> byTender = <String, PosMoney>{
      for (final Map<String, Object?> row in asList(report.raw['by_tender']))
        row['tender']! as String: money(row['amount']),
    };
    for (final PosTender t in <PosTender>[
      PosTender.cash,
      PosTender.card,
      PosTender.qr,
      PosTender.prepayment,
    ]) {
      expect(
        byTender[t.wire] ?? PosMoney.zero,
        paidBy(t),
        reason: 'X: ${t.wire}',
      );
    }
    final PosMoney expected =
        openingCash +
        depositsCash +
        paidBy(PosTender.cash) -
        cashRefunded -
        cashOut;
    expect(report.expectedCash, expected, reason: 'X: the drawer');

    final PosShift z = await till.pos.shifts.close(
      shift.uuid,
      countedBreakdown: banknotes(expected),
      bankTerminal: bankTerminal,
    );
    expect(z.status, 'closed');
    expect(z.difference, PosMoney.zero, reason: 'Z: the drawer is right');
    final Map<String, Object?> frozen = asMap(z.summary!.raw['sales']);
    expect(money(frozen['bills_total']), billsTotal, reason: 'Z: bills total');
    expect(money(frozen['net']), billsTotal - refunded, reason: 'Z: net');
    till.pos.session.updateShift(null);
    return z;
  }

  /// The bank terminal's own day total as the cashier types it at Z (every card sale of the day, nothing missing).
  PosBankTerminalInput bankSlip() => PosBankTerminalInput(
    total: paidBy(PosTender.card),
    count: <PosTenderInput>[
      for (final PaidBill p in paid)
        for (final PosTenderInput t in p.tenders)
          if (t.tender == PosTender.card) t,
    ].length,
    terminalRef: 'TID-PILOT',
  );

  Future<void> dispose() async {
    await cook?.stop();
    for (final Terminal t in _terminals) {
      await t.close();
    }
    owner.close();
  }
}

/// Waits until every line of [uuid] that cooks at a kitchen display is ready, then marks everything served (a line of
/// a station without a display is served straight from `sent`). Returns the order as it is then.
Future<PosOrder> cookAndServe(Terminal who, String uuid) async {
  final Set<int> display = <int>{
    for (final PosStation s in who.bootstrap.stations)
      if (s.showOnKds) s.id,
  };
  final Stopwatch watch = Stopwatch()..start();
  while (true) {
    PosOrder order = await who.pos.orders.get(uuid);
    var cooking = 0;
    for (final PosOrderItem item in order.items) {
      if (item.isVoid) continue;
      final bool serveNow =
          item.kitchenStatus == PosKitchenStatus.ready ||
          (item.kitchenStatus == PosKitchenStatus.sent &&
              !display.contains(item.stationId));
      if (serveNow) {
        order = await who.pos.orders.markServed(
          order.uuid,
          item.id,
          version: order.version,
        );
      } else if (item.kitchenStatus == PosKitchenStatus.sent) {
        cooking++;
      }
    }
    if (cooking == 0) return order;
    if (watch.elapsed > const Duration(seconds: 40)) {
      throw TimeoutException('$uuid: $cooking lines still cooking after 40s');
    }
    await Future<void>.delayed(const Duration(milliseconds: 120));
  }
}
