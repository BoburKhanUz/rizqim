import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_data/testing.dart';
import 'package:test/test.dart';

import 'offline_test.dart' show OfflineHarness;

/// Review L, finding 8: today's closed orders of the till: the server's list and its search online, what the till holds
/// without internet.
void main() {
  late OfflineHarness h;
  late FakeCashierBackend cashier;

  setUp(() async {
    h = await OfflineHarness.create();
    cashier = FakeCashierBackend(h.state);
    FakeSyncBackend(h.state);
    h.state.openShift();
    await h.signIn();
  });

  tearDown(() => h.pos.dispose());

  PosLineInput tea() => PosLineInput(
    variantUuid: FakePosState.variantUuid(1),
    quantity: PosQuantity.parse('1'),
  );

  Future<void> pay(String uuid, int version) async {
    final PosBill bill = (await h.pos.billing.createBills(
      uuid,
      version: version,
    )).bills.single;
    await h.pos.billing.pay(
      bill.uuid,
      tenders: <PosTenderInput>[PosTenderInput.cash(bill.total)],
    );
  }

  test('the number of the receipt or the talon: the exact one first', () {
    PosOpenOrder row(String code, {int? talon, String? local}) =>
        PosOpenOrder.fromJson(
          PosJson(<String, Object?>{
            'uuid': code,
            'short_code': code,
            'status': 'delivered',
            'channel': 'pos_takeaway',
            'subtotal': '1000.00',
            'total_price': '1000.00',
            'local_number': ?local,
            if (talon != null) 'queue': <String, Object?>{'number': talon},
          }),
        );
    final PosClosedOrders all = PosClosedOrders(
      orders: <PosOpenOrder>[
        row('A17F01', talon: 4),
        row('AB0002', talon: 17),
        row('AB0003', talon: 117, local: 'K1-017'),
      ],
    );
    List<String> found(String q) => <String>[
      for (final PosOpenOrder o in all.byNumber(q)) o.uuid,
    ];
    expect(found('17'), <String>['AB0002', 'A17F01', 'AB0003']);
    expect(found(' # ab 0003'), <String>['AB0003']);
    expect(found('k1-017'), <String>['AB0003']);
    expect(found('5'), isEmpty);
    expect(found(' '), hasLength(3));
  });

  test('online: the server is asked for the number; the kept copy has no customer data', () async {
    final String pickup = cashier.seedTillPickup(handed: true);
    final PosClosedOrders list = await h.pos.orders.closedToday();
    expect(list.held, isFalse);
    expect(list.orders.map((PosOpenOrder o) => o.uuid), contains(pickup));
    await h.pos.orders.closedToday(number: ' #a1 ');
    expect(cashier.closedQueries, <String?>[null, 'A1']);

    final List<Object?> kept =
        h.offline.store.doc(OfflineOrderBook.closedOrdersKey)!.value!
            as List<Object?>;
    expect(kept, hasLength(list.orders.length));
    expect(
      kept.every(
        (Object? r) => !(r! as Map<Object?, Object?>).containsKey('online'),
      ),
      isTrue,
    );
  });

  test('money to give back of a cancelled online order: the server says it, an older one only that it was paid', () {
    PosOpenOrder row(Map<String, Object?> more) => PosOpenOrder.fromJson(
      PosJson(<String, Object?>{
        'uuid': 'a',
        'status': 'canceled',
        'channel': 'telegram',
        'total_price': '226000.00',
        'payment_status': 'paid',
        'closed_at': '2026-12-14T12:05:00Z',
        ...more,
      }),
    );
    PosMoney? due(Map<String, Object?> more) => row(more).tillRefundDue;
    expect(
      due(<String, Object?>{'till_refund_due': '126000.00'}),
      const PosMoney.som(126000),
    );
    // A part payment: the order was never paid
    expect(
      due(<String, Object?>{
        'till_refund_due': '26000.00',
        'payment_status': 'pending',
        'closed_at': null,
      }),
      const PosMoney.som(26000),
    );
    expect(due(<String, Object?>{}), const PosMoney.som(226000));
    expect(due(<String, Object?>{'payment_status': 'refunded'}), isNull);
    expect(due(<String, Object?>{'status': 'delivered'}), isNull);
    expect(due(<String, Object?>{'channel': 'pos_takeaway'}), isNull);
  });

  test('without internet: an online pickup paid here stays in the queue until it is handed over', () async {
    final String pickup = cashier.seedTillPickup();
    final String own = h.state.seedOrder();
    await h.warmUp();
    await h.pos.orders.openOrders();
    for (final String uuid in <String>[pickup, own]) {
      await pay(uuid, (await h.pos.orders.get(uuid)).version);
    }
    await h.goOffline();

    final Map<String, PosOpenOrder> open = <String, PosOpenOrder>{
      for (final PosOpenOrder o in await h.pos.orders.openOrders()) o.uuid: o,
    };
    expect(open.keys, contains(pickup));
    expect(open.keys, isNot(contains(own)));
    // Paid, and nobody is asked for the money again
    expect(open[pickup]!.paidAtTill, isTrue);
    expect(open[pickup]!.tillPayable, isFalse);
    // Its receipt is where every receipt of today is
    expect(
      (await h.pos.orders.closedToday()).orders.map((PosOpenOrder o) => o.uuid),
      containsAll(<String>[pickup, own]),
    );
  });

  test('without internet: the list as last read, what was paid here since, and what is closed offline', () async {
    final String before = h.state.seedOrder();
    final String after = h.state.seedOrder();
    await h.warmUp();
    PosOrder order = await h.pos.orders.get(before);
    await pay(before, order.version);
    await h.pos.orders.closedToday();
    final DateTime read = h.clock.now;
    h.clock.now = read.add(const Duration(minutes: 1));
    order = await h.pos.orders.get(after);
    await pay(after, order.version);
    await h.goOffline();

    PosClosedOrders list = await h.pos.orders.closedToday();
    expect(list.held, isTrue);
    expect(list.cut, isFalse);
    expect(list.takenAt!.isAtSameMomentAs(read), isTrue);
    expect(list.orders.map((PosOpenOrder o) => o.uuid), <String>[
      after,
      before,
    ]);
    expect(h.offline.holdsReceiptOf(after), isTrue);
    // No longer open here: nobody takes its money a second time
    expect(
      (await h.pos.orders.openOrders()).map((PosOpenOrder o) => o.uuid),
      isNot(contains(after)),
    );

    h.clock.now = h.clock.now.add(const Duration(minutes: 1));
    final PosOrder sale = await h.pos.orders.open(
      channel: PosChannel.takeaway,
      items: <PosLineInput>[tea()],
      send: true,
    );
    await pay(sale.uuid, sale.version);
    list = await h.pos.orders.closedToday(number: sale.shortCode);
    expect(list.orders.first.uuid, sale.uuid);
    expect(list.byNumber(sale.shortCode!).single.uuid, sale.uuid);
    expect(h.offline.holdsReceiptOf(sale.uuid), isTrue);

    // The next day they are not today's any more
    h.clock.now = h.clock.now.add(const Duration(hours: 25));
    expect(
      (await h.pos.orders.closedToday()).orders.where(
        (PosOpenOrder o) => o.uuid != sale.uuid,
      ),
      isEmpty,
    );
  });
}
