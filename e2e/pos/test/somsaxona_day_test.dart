/// Wave R "bir ish kuni": a somsaxona on the real stack (the seed's `somsaxona` store), from the owner choosing the
/// format to Z.
///
/// Somsaxona (`somsaxona`: counter, phone mode, the tandir's bakes as batches with their write-off, pre-orders): the
/// baker takes a bake of each somsa out of the tandir (go'shtli 40, qovoqli 20); somsa is sold by the piece with the
/// ×N buttons (cash, card, QR). The number of a bake is a guess: with 25 left the Mini App is refused 26, the till sells a
/// big order of 27 and one piece more, then "Tugadi" ends the bake and the next piece is refused until the second bake
/// comes out; a customer orders 30 pieces for later with a cash deposit (an ADVANCE receipt),
/// comes and pays the rest; the evening's leftovers are written off by the cashier with the manager's PIN (unsold,
/// and two dropped); a refund; the yield report says what came out of every bake; X and Z.
@Timeout(Duration(minutes: 6))
library;

import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:test/test.dart';

import 'support/menu.dart';
import 'support/mini_app.dart';
import 'support/pilot.dart';
import 'support/stack.dart';

const String meat = "Go'shtli somsa";
const String pumpkin = 'Qovoqli somsa';
const String chicken = 'Tovuqli somsa';

void main() {
  late PilotDay day;
  late Terminal till;
  late Menu menu;
  late MiniApp app;
  final Map<String, int> bakes = <String, int>{};
  final Map<String, int> sold = <String, int>{meat: 0, pumpkin: 0};
  var produced = 0;
  var writtenOff = 0;
  late int firstBake;
  const PosMoney deposit = PosMoney.som(100000);

  /// The baker's sign-in to the panel is the owner's here: a bake of [dish] is out of the tandir.
  Future<int> bake(String dish, int pieces, String label) async {
    final Map<String, Object?> batch = await day.owner.object(
      'POST',
      '/v1/owner/batches',
      body: <String, Object?>{
        'branch_id': day.seed.branchId,
        'product_id': day.seed.product(dish).productId,
        'quantity': '$pieces',
        'label': label,
      },
    );
    expect(batch['quantity_left'], pieces);
    produced += pieces;
    return bakes[dish] = (batch['id']! as num).toInt();
  }

  Future<CounterSale> sell(
    String what,
    List<Dish> dishes,
    List<PosTenderInput> Function(PosMoney total) tenders,
  ) {
    for (final Dish d in dishes) {
      if (sold.containsKey(d.name)) {
        sold[d.name] = sold[d.name]! + d.quantity.milli ~/ 1000;
      }
    }
    return day.counterSale(
      what,
      menu.inputs(dishes),
      tenders,
      expectTotal: menu.total(dishes),
    );
  }

  setUpAll(() async {
    day = await PilotDay.start('somsaxona', profile: 'somsaxona');
    till = await day.device('till', staffKey: 'cashier');
    menu = await day.menu(till, PosChannel.takeaway);
    app = MiniApp(day.config, day.seed);
  });

  tearDownAll(() async {
    app.close();
    await day.dispose();
  });

  group('Somsaxona: bir ish kuni', () {
    test('the owner chose "somsaxona": the counter, the tandir\'s bakes, pre-orders; the ×N buttons on somsa', () async {
      final PosFormat f = till.bootstrap.format;
      expect(f.profile, 'somsaxona');
      expect(f.firstScreen, PosFirstScreen.quickCounter);
      expect(
        f.modules.hasAll(<PosModule>[
          PosModule.quickCounter,
          PosModule.phoneMode,
          PosModule.batches,
          PosModule.batchWriteoff,
          PosModule.bookings,
        ]),
        isTrue,
        reason: '${f.modules.enabled}',
      );
      expect(f.modules.has(PosModule.kds), isFalse);
      expect(f.modules.has(PosModule.queueNumbers), isFalse);
      expect(menu.product(meat).quickMultipliers, <int>[2, 3, 5, 10]);
    });

    test('the first bakes are out of the tandir; the shift opens', () async {
      await bake(meat, 40, '1-tandir');
      await bake(pumpkin, 20, '1-tandir');
      await day.openShift(till, som(100000));
      final List<PosBatchInfo> open = await till.pos.batches.open(
        branchId: day.seed.branchId,
      );
      expect(open.map((PosBatchInfo b) => b.id).toSet(), bakes.values.toSet());
    });

    test('somsa by the piece with ×N: cash, card and QR', () async {
      await sell('×10', <Dish>[
        Dish.of(meat, 10),
      ], (PosMoney t) => <PosTenderInput>[PilotDay.cash(t)]);
      await sell('aralash', <Dish>[
        Dish.of(meat, 5),
        Dish.of(pumpkin, 5),
        Dish.of('Ayron', 2),
      ], (PosMoney t) => <PosTenderInput>[PilotDay.card(t, '402500000001')]);
      await sell(
        'tovuqli',
        <Dish>[Dish.of(chicken, 3), Dish.of('Choy', 1)],
        (PosMoney t) => <PosTenderInput>[
          PosTenderInput.qr(t, reference: 'QR-SOMSA-1'),
        ],
      );
      expect(day.paid.first.bill.total, som(90000));
    });

    test('a big order takes more than the bake\'s number: the Mini App stops, the till sells on until "Tugadi"; then the second bake', () async {
      // 25 left of 40: a customer is refused more than that whole, the till sells what is really in the basket
      final String uuid = menu.variant(meat).uuid;
      expect(await app.soldOut(meat), isFalse);
      await app.refused(uuid, 26, message: 'faqat 25 ta qoldi');
      await sell('katta buyurtma', <Dish>[
        Dish.of(meat, 27),
      ], (PosMoney t) => <PosTenderInput>[PilotDay.cash(t)]);
      expect(await app.soldOut(meat), isTrue);
      await app.refused(uuid, 1, message: 'tugadi');
      await sell('oxirgi dona', <Dish>[
        Dish.of(meat, 1),
      ], (PosMoney t) => <PosTenderInput>[PilotDay.cash(t)]);

      await day.owner.object(
        'POST',
        '/v1/owner/batches/${bakes[meat]}/close',
        body: <String, Object?>{'branch_id': day.seed.branchId, 'empty': true},
      );
      await expectLater(
        till.pos.orders.open(
          channel: PosChannel.takeaway,
          items: menu.inputs(<Dish>[Dish.of(meat, 1)]),
          send: true,
        ),
        throwsA(
          isA<PosException>()
              .having((PosException e) => e.statusCode, 'status', 422)
              .having(
                (PosException e) => e.message,
                'message',
                contains('tugadi'),
              ),
        ),
      );
      // The other somsa is still sold meanwhile
      await sell('qovoqli', <Dish>[
        Dish.of(pumpkin, 3),
      ], (PosMoney t) => <PosTenderInput>[PilotDay.cash(t)]);

      firstBake = bakes[meat]!;
      expect(
        lastYield(
          await day.owner.object(
            'GET',
            '/v1/owner/batches',
            query: <String, Object?>{'branch_id': day.seed.branchId},
          ),
          day.seed.product(meat).productId,
        ),
        (written: 40, gave: 43),
      );
      await bake(meat, 40, '2-tandir');
      expect(await app.soldOut(meat), isFalse);
      await sell('yangi tandir', <Dish>[
        Dish.of(meat, 6),
      ], (PosMoney t) => <PosTenderInput>[PilotDay.card(t, '402500000002')]);
    });

    test('30 pieces ordered for later with a cash deposit (ADVANCE receipt); the customer comes and pays the rest', () async {
      final DateTime at = DateTime.now().toUtc().add(const Duration(hours: 3));
      PosBooking booking = await till.pos.bookings.create(
        PosBookingInput(
          startsAt: at,
          guestsPlanned: 1,
          contactName: 'Mahalla oqsoqoli',
          contactPhone: '+998901115151',
          source: 'phone',
          note: '30 ta go\'shtli somsa, soat 17:00 ga',
          confirm: true,
        ),
      );
      booking = await till.pos.bookings.addItem(
        booking.uuid,
        productVariantUuid: menu.variant(meat).uuid,
        quantity: const PosQuantity.whole(30),
        dueAt: at,
      );
      expect(booking.items.single.quantity, const PosQuantity.whole(30));
      final PosDepositResult taken = await till.pos.bookings.takeDeposit(
        booking.uuid,
        amount: deposit,
        tender: 'cash',
      );
      expect(taken.fiscal.receipt!.receiptType, FiscalReceiptType.advance);
      expect(taken.fiscal.receipt!.total, deposit);
      day.depositsCash += deposit;

      // The customer comes: the pre-order becomes an order, the deposit is on it
      final PosArrival arrival = await till.pos.bookings.arrive(booking.uuid);
      PosOrder order = await till.pos.orders.get(arrival.orderUuid);
      expect(order.depositAvailable, deposit);
      order = await till.pos.orders.send(
        order.uuid,
        version: order.version,
        itemIds: <int>[for (final PosOrderItem i in order.items) i.id],
      );
      sold[meat] = sold[meat]! + 30;
      final PaidBill bill = await day.payOrder(
        'oldindan buyurtma',
        order,
        (PosMoney t) => <PosTenderInput>[
          const PosTenderInput.prepayment(deposit),
          PilotDay.cash(t - deposit),
        ],
        expectTotal: som(270000),
      );
      expect(bill.bill.total, som(270000));
      await till.pos.billing.closeOrder(order.uuid);
    });

    test('the evening: two pieces dropped, the leftovers written off by the cashier with the manager\'s PIN; a refund', () async {
      const int meatLeft = 40 - 6 - 30;
      final int pumpkinLeft = 20 - sold[pumpkin]!;
      final PosBatchWriteOff dropped = await day.withManager<PosBatchWriteOff>(
        (String? token) => till.pos.batches.writeOff(
          bakes[pumpkin]!,
          quantity: const PosQuantity.whole(2),
          reason: PosWriteOffReason.dropped,
          approvalToken: token,
        ),
      );
      expect(dropped.approvedBy, day.staff('manager').id);
      for (final MapEntry<String, int> left in <String, int>{
        meat: meatLeft,
        pumpkin: pumpkinLeft - 2,
      }.entries) {
        final PosBatchWriteOff off = await day.withManager<PosBatchWriteOff>(
          (String? token) => till.pos.batches.writeOff(
            bakes[left.key]!,
            quantity: PosQuantity.whole(left.value),
            reason: PosWriteOffReason.unsold,
            close: true,
            approvalToken: token,
          ),
        );
        expect(off.batch!.quantityLeft, PosQuantity.zero);
      }
      writtenOff = meatLeft + pumpkinLeft;
      await day.refund(day.paid.first, som(18000), 'Ikki dona kuygan');
    });

    test('X is the day to the so\'m; Z; the yield report: what came out of the tandir', () async {
      expect(day.paid, hasLength(8));
      final PosShift z = await day.closeDay(bankTerminal: day.bankSlip());
      expect(z.summary!.batchWriteoffs.count, 3);

      final String date =
          (await day.owner.object(
                'GET',
                '/v1/owner/reports/day',
              ))['business_date']!
              as String;
      final Map<String, Object?> yields = await day.owner.object(
        'GET',
        '/v1/owner/batch-yield',
        query: <String, Object?>{
          'branch_id': day.seed.branchId,
          'from': date,
          'to': date,
        },
      );
      num n(Object? v) => v! as num;
      num sum(String key) =>
          asList(yields['days'])
              .fold<num>(0, (num s, Map<String, Object?> d) => s + n(d[key]));
      expect(sum('produced'), produced);
      expect(sum('sold'), sold[meat]! + sold[pumpkin]!);
      expect(sum('written_off'), writtenOff);
      expect(sum('left'), 0);
      expect(sum('variance'), -3, reason: 'three pieces past the 40 written');
      expect(sum('sold') + sum('written_off'), produced + 3);
      final Map<String, Object?> first = asList(yields['batches'])
          .singleWhere((Map<String, Object?> b) => n(b['id']) == firstBake);
      expect(
        <num>[n(first['sold']), n(first['written_off']), n(first['left'])],
        <num>[43, 0, 0],
      );
    });
  });
}
