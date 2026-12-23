/// Wave R "bir ish kuni": a baliqxona on the real stack (the seed's `baliqxona` store), from the owner choosing the
/// format to Z.
///
/// Baliqxona (`baliqxona`: table service with 12 % service, the kitchen display, "og'irlikni keyin kiritish", waiter
/// transfer): the guests choose a fish; the kitchen weighs it raw on the scale and the waiter types the kg — until
/// then the table has no bill; the price follows the real weight to the so'm; a second table takes two fish, one
/// weighed again with the manager's PIN after a slip of the finger; a soup sent by mistake is voided; card, cash
/// and QR; a cash refund; X and Z.
@Timeout(Duration(minutes: 6))
library;

import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:rizqim_api/rizqim_api.dart';
import 'package:test/test.dart';

import 'support/menu.dart';
import 'support/pilot.dart';
import 'support/stack.dart';

void main() {
  late PilotDay day;
  late Terminal till;
  late Terminal waiter1;
  late Terminal waiter2;
  late Terminal kds;
  late Menu menu;
  late PosFloor floor;
  late PaidBill cashBill;

  int table(String name) =>
      floor.tables.firstWhere((FloorTable t) => t.name == name).id;

  PosOrderItem line(PosOrder order, String dish) => order.items.firstWhere(
    (PosOrderItem i) => i.productName == dish && !i.isVoid,
  );

  /// The scale's reading typed on the waiter's phone.
  Future<PosOrder> weigh(
    Terminal waiter,
    PosOrder order,
    String dish,
    String kg,
  ) => waiter.pos.orders.setWeight(
    order.uuid,
    line(order, dish).id,
    version: order.version,
    quantity: PosQuantity.parse(kg),
  );

  setUpAll(() async {
    day = await PilotDay.start('baliqxona', profile: 'baliqxona');
    till = await day.device('till', staffKey: 'cashier');
    waiter1 = await day.device('waiter1', staffKey: 'waiter1');
    waiter2 = await day.device('waiter2', staffKey: 'waiter2');
    kds = await day.kitchen();
    menu = await day.menu(till);
    floor = await till.pos.floor.load();
  });

  tearDownAll(() => day.dispose());

  group('Baliqxona: bir ish kuni', () {
    test('the owner chose "baliqxona": the hall map first, the fish weighed after it is chosen', () async {
      final PosFormat f = till.bootstrap.format;
      expect(f.profile, 'baliqxona');
      expect(f.firstScreen, PosFirstScreen.hallMap);
      expect(
        f.modules.hasAll(<PosModule>[
          PosModule.serviceCharge,
          PosModule.kds,
          PosModule.weightLater,
          PosModule.waiterTransfer,
        ]),
        isTrue,
        reason: '${f.modules.enabled}',
      );
      expect(menu.product('Sazan').weighedLater, isTrue);
      expect(menu.product('Sudak').weighedLater, isTrue);
      expect(menu.product("Baliq sho'rva").weighedLater, isFalse);
      await day.openShift(till, som(300000));
    });

    test('a fish is chosen, weighed raw on the scale, typed by the waiter: no bill until then, the price is the real kg', () async {
      PosOrder order = await waiter1.pos.orders.open(
        channel: PosChannel.hall,
        tableId: table('Stol 1'),
        guestsCount: 3,
        waiterId: waiter1.staff!.id,
        items: menu.inputs(<Dish>[
          Dish.of('Sazan', 1),
          Dish.of('Achichuk', 2),
          Dish.of('Non', 3),
          Dish.of('Limonad', 1),
        ]),
        send: true,
      );
      expect(order.weightPending, 1);
      expect(line(order, 'Sazan').awaitingWeight, isTrue);
      // The kitchen sees the fish at once, marked "to be weighed"
      final KitchenLine atKitchen = (await kds.client.kitchen.tickets()).tickets
          .firstWhere((KitchenTicket t) => t.uuid == order.uuid)
          .lines
          .firstWhere((KitchenLine l) => l.productName == 'Sazan');
      expect(atKitchen.awaitingWeight, isTrue);
      // The cashier cannot make the bill yet
      await expectLater(
        till.pos.billing.createBills(order.uuid, version: order.version),
        throwsA(
          isA<PosConflict>().having(
            (PosConflict e) => e.reason,
            'reason',
            'weight_pending',
          ),
        ),
      );
      order = await waiter1.pos.orders.get(order.uuid);
      order = await weigh(waiter1, order, 'Sazan', '1.85');
      expect(order.weightPending, 0);
      final PosOrderItem fish = line(order, 'Sazan');
      expect(fish.weightStatus, PosWeightStatus.weighed);
      expect(fish.quantity, PosQuantity.parse('1.85'));
      expect(fish.totalPrice, som(333000), reason: '1.85 kg × 180 000');
      expect(fish.weighedBy!.id, waiter1.staff!.id);

      order = await cookAndServe(waiter1, order.uuid);
      order = await waiter1.pos.orders.requestBill(
        order.uuid,
        version: order.version,
      );
      // 333 000 + 30 000 + 15 000 + 25 000 = 403 000 and 12 %
      final PaidBill bill = await day.payOrder(
        'Stol 1',
        order,
        (PosMoney t) => <PosTenderInput>[PilotDay.card(t, '402700000001')],
        expectTotal: som(451360),
      );
      expect(bill.bill.serviceChargeAmount, som(48360));
      // The receipt carries the real weight
      final fiscalFish = bill.receipt.lines.firstWhere(
        (l) => l.name.contains('Sazan'),
      );
      expect(fiscalFish.quantity, PosQuantity.parse('1.85'));
      expect(fiscalFish.amount, som(333000));
      await till.pos.billing.closeOrder(order.uuid);
    });

    test('two fish on one table: one weighed again with the manager\'s PIN; a soup sent by mistake is voided; cash', () async {
      PosOrder order = await waiter2.pos.orders.open(
        channel: PosChannel.hall,
        tableId: table('Stol 4'),
        guestsCount: 4,
        waiterId: waiter2.staff!.id,
        items: menu.inputs(<Dish>[
          Dish.of('Sazan', 1),
          Dish.of('Sudak', 1),
          Dish.of("Baliq sho'rva", 3),
          Dish.of('Non', 4),
        ]),
        send: true,
      );
      expect(order.weightPending, 2);
      order = await weigh(waiter2, order, 'Sazan', '2.2');
      expect(order.weightPending, 1, reason: 'the sudak is still on the scale');
      // A slip of the finger: 12 kg instead of 1.2
      order = await weigh(waiter2, order, 'Sudak', '12');
      expect(order.weightPending, 0);
      // Weighing a weighed line again is the manager's
      await expectLater(
        weigh(waiter2, order, 'Sudak', '1.2'),
        throwsA(isA<PosApprovalRequired>()),
      );
      order = await day.withManager<PosOrder>(
        (String? token) => waiter2.pos.orders.setWeight(
          order.uuid,
          line(order, 'Sudak').id,
          version: order.version,
          quantity: PosQuantity.parse('1.2'),
          approvalToken: token,
        ),
        at: waiter2,
      );
      expect(line(order, 'Sudak').totalPrice, som(264000));

      // Three soups were typed, two were ordered: one more line was sent by mistake and is voided
      order = await waiter2.pos.orders.addRound(
        order.uuid,
        version: order.version,
        items: menu.inputs(<Dish>[Dish.of("Baliq sho'rva", 1)]),
        send: true,
      );
      final PosOrderItem extra = order.items.last;
      order = await day.withManager<PosOrder>(
        (String? token) => waiter2.pos.orders.voidItem(
          order.uuid,
          extra.id,
          version: order.version,
          reason: 'Ortiqcha urilgan',
          approvalToken: token,
        ),
        at: waiter2,
      );
      order = await cookAndServe(waiter2, order.uuid);
      order = await waiter2.pos.orders.requestBill(
        order.uuid,
        version: order.version,
      );
      // 396 000 (2.2 kg) + 264 000 (1.2 kg) + 105 000 + 20 000 = 785 000 and 12 %
      cashBill = await day.payOrder(
        'Stol 4',
        order,
        (PosMoney t) => <PosTenderInput>[PilotDay.cash(t)],
        expectTotal: som(879200),
      );
      await till.pos.billing.closeOrder(order.uuid);
    });

    test('a small table pays by QR', () async {
      PosOrder order = await waiter1.pos.orders.open(
        channel: PosChannel.hall,
        tableId: table('Stol 2'),
        guestsCount: 2,
        waiterId: waiter1.staff!.id,
        items: menu.inputs(<Dish>[
          Dish.of("Baliq sho'rva", 2),
          Dish.of('Non', 2),
        ]),
        send: true,
      );
      order = await cookAndServe(waiter1, order.uuid);
      await day.payOrder(
        'Stol 2',
        order,
        (PosMoney t) => <PosTenderInput>[
          PosTenderInput.qr(t, reference: 'QR-BALIQ-1'),
        ],
        // 80 000 and 12 %
        expectTotal: som(89600),
      );
      await till.pos.billing.closeOrder(order.uuid);
    });

    test('one cash refund with the manager\'s PIN', () async {
      await day.refund(cashBill, som(35000), "Sho'rva sho'r edi");
    });

    test('X is the day to the so\'m; Z closes without a difference', () async {
      expect(day.paid, hasLength(3));
      await day.closeDay(bankTerminal: day.bankSlip());
    });
  });
}
