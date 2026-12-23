/// Wave R "bir ish kuni": a kabobxona on the real stack (the seed's `kabobxona` store), from the owner choosing the
/// format to Z.
///
/// Kabobxona (`kabobxona`: table service with 10 % service, the grill's display, skewer buttons, the assorti as a
/// kompleks, waiter transfer): a table orders skewers with the ×10 and ×5 buttons (one line each, the grill's waiting
/// time on the display); another takes tandir kabob by the kg and an assorti platter (one line at its fixed price,
/// its skewers on the grill's ticket); a third changes five skewers to three after they were sent (a void with the
/// manager's PIN) and is handed to another waiter; card, cash and QR; a cash refund; X and Z.
@Timeout(Duration(minutes: 6))
library;

import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:rizqim_api/rizqim_api.dart';
import 'package:test/test.dart';

import 'support/kitchen.dart';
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

  Future<PosOrder> seat(
    Terminal waiter,
    String name,
    int guests,
    List<Dish> dishes,
  ) => waiter.pos.orders.open(
    channel: PosChannel.hall,
    tableId: table(name),
    guestsCount: guests,
    waiterId: waiter.staff!.id,
    items: menu.inputs(dishes),
    send: true,
  );

  setUpAll(() async {
    day = await PilotDay.start('kabobxona', profile: 'kabobxona');
    till = await day.device('till', staffKey: 'cashier');
    waiter1 = await day.device('waiter1', staffKey: 'waiter1');
    waiter2 = await day.device('waiter2', staffKey: 'waiter2');
    kds = await day.device('kds', staffKey: 'cook');
    menu = await day.menu(till);
    floor = await till.pos.floor.load();
  });

  tearDownAll(() => day.dispose());

  group('Kabobxona: bir ish kuni', () {
    test('the owner chose "kabobxona": the hall map first, skewer buttons, the grill\'s display, the assorti', () async {
      final PosFormat f = till.bootstrap.format;
      expect(f.profile, 'kabobxona');
      expect(f.firstScreen, PosFirstScreen.hallMap);
      expect(
        f.modules.hasAll(<PosModule>[
          PosModule.serviceCharge,
          PosModule.kds,
          PosModule.bookings,
          PosModule.skewerButtons,
          PosModule.comboMeal,
          PosModule.waiterTransfer,
        ]),
        isTrue,
        reason: '${f.modules.enabled}',
      );
      expect(f.modules.has(PosModule.quickCounter), isFalse);
      final PosProduct skewer = menu.product("Qo'y kabob");
      expect(skewer.quickMultipliers, <int>[2, 3, 5, 10]);
      expect(skewer.waitMinutes, 15);
      expect(menu.variant('Tandir kabob').price, som(260000));
      expect(floor.tables, hasLength(8));
      await day.openShift(till, som(300000));
    });

    test('skewers with ×10 and ×5: one line each, the grill sees its waiting time; 10 % service; paid by card', () async {
      PosOrder order = await seat(waiter1, 'Stol 1', 4, <Dish>[
        Dish.of("Qo'y kabob", 10),
        Dish.of('Jaz', 5),
        Dish.of('Achichuk', 2),
        Dish.of('Non', 4),
        Dish.of('Choy', 2),
      ]);
      expect(
        order.items.firstWhere((i) => i.productName == "Qo'y kabob").quantity,
        const PosQuantity.whole(10),
      );
      final KitchenTicket ticket = (await kds.client.kitchen.tickets()).tickets
          .firstWhere((KitchenTicket t) => t.uuid == order.uuid);
      final KitchenLine grill = ticket.lines.firstWhere(
        (KitchenLine l) => l.productName == "Qo'y kabob",
      );
      expect(grill.quantity, 10);
      expect(grill.waitMinutes, 15);
      expect(grill.stationId, asMap(day.seed.json['stations'])['grill']);
      // From here the cook at the grill marks every line ready
      day.cook = CookWorker(kds)..start();
      order = await cookAndServe(waiter1, order.uuid);
      order = await waiter1.pos.orders.requestBill(
        order.uuid,
        version: order.version,
      );
      // 240 000 + 140 000 + 24 000 + 20 000 + 16 000 = 440 000 and 10 %
      final PaidBill bill = await day.payOrder(
        'Stol 1',
        order,
        (PosMoney t) => <PosTenderInput>[PilotDay.card(t, '402600000001')],
        expectTotal: som(484000),
      );
      expect(bill.bill.serviceChargeAmount, som(44000));
      await till.pos.billing.closeOrder(order.uuid);
    });

    test('tandir kabob by the kg and an assorti platter: one line at its price, its skewers at the grill; paid in cash', () async {
      PosOrder order = await seat(waiter2, 'Stol 2', 3, <Dish>[
        Dish.of('Tandir kabob', '1.5'),
        Dish.of('Kabob assorti', 1),
        Dish.of('Choy', 1),
      ]);
      final PosOrderItem byKg = order.items.firstWhere(
        (PosOrderItem i) => i.productName == 'Tandir kabob',
      );
      expect(byKg.quantity, PosQuantity.parse('1.5'));
      expect(byKg.totalPrice, som(390000), reason: '1.5 kg × 260 000');
      final PosOrderItem platter = order.items.firstWhere(
        (PosOrderItem i) => i.productName == 'Kabob assorti',
      );
      expect(platter.totalPrice, som(130000));
      expect(
        <String>[for (final PosSetPart p in platter.setParts!) p.name],
        <String>["Qo'y kabob", 'Jaz', 'Qiyma kabob'],
      );
      order = await cookAndServe(waiter2, order.uuid);
      order = await waiter2.pos.orders.requestBill(
        order.uuid,
        version: order.version,
      );
      // 390 000 + 130 000 + 8 000 = 528 000 and 10 %
      cashBill = await day.payOrder(
        'Stol 2',
        order,
        (PosMoney t) => <PosTenderInput>[PilotDay.cash(t)],
        expectTotal: som(580800),
      );
      await till.pos.billing.closeOrder(order.uuid);
    });

    test('five skewers become three after they were sent (the manager\'s PIN); the table goes to another waiter; QR', () async {
      PosOrder order = await seat(waiter1, 'Stol 3', 2, <Dish>[
        Dish.of('Qiyma kabob', 5),
        Dish.of('Non', 2),
      ]);
      final PosOrderItem five = order.items.firstWhere(
        (PosOrderItem i) => i.productName == 'Qiyma kabob',
      );
      // Without the PIN the waiter is asked for it
      await expectLater(
        waiter1.pos.orders.voidItem(
          order.uuid,
          five.id,
          version: order.version,
          reason: 'Mijoz 3 ta dedi',
        ),
        throwsA(isA<PosApprovalRequired>()),
      );
      order = await day.withManager<PosOrder>(
        (String? token) => waiter1.pos.orders.voidItem(
          order.uuid,
          five.id,
          version: order.version,
          reason: 'Mijoz 3 ta dedi',
          approvalToken: token,
        ),
        at: waiter1,
      );
      order = await waiter1.pos.orders.addRound(
        order.uuid,
        version: order.version,
        items: menu.inputs(<Dish>[Dish.of('Qiyma kabob', 3)]),
        send: true,
      );
      order = await day.withManager<PosOrder>(
        (String? token) => waiter1.pos.hostess.transferOrder(
          order.uuid,
          version: order.version,
          waiterId: waiter2.staff!.id,
          reason: 'Tushlikka chiqdi',
          approvalToken: token,
        ),
        at: waiter1,
      );
      expect(order.waiter!.id, waiter2.staff!.id);
      order = await cookAndServe(waiter2, order.uuid);
      order = await waiter2.pos.orders.requestBill(
        order.uuid,
        version: order.version,
      );
      // 3 × 20 000 + 10 000 = 70 000 and 10 %; the five voided skewers are not on the bill
      await day.payOrder(
        'Stol 3',
        order,
        (PosMoney t) => <PosTenderInput>[
          PosTenderInput.qr(t, reference: 'QR-KABOB-1'),
        ],
        expectTotal: som(77000),
      );
      await till.pos.billing.closeOrder(order.uuid);
      expect(
        (await till.pos.floor.load()).tables.every((FloorTable t) => t.isFree),
        isTrue,
        reason: 'every table is free again',
      );
    });

    test('one cash refund with the manager\'s PIN', () async {
      await day.refund(cashBill, som(52000), 'Tandir kabob qattiq edi');
    });

    test('X is the day to the so\'m, the voided skewers on it; Z closes without a difference', () async {
      expect(day.paid, hasLength(3));
      final PosShiftWithReport x = await till.pos.shifts.xReport(
        day.shift.uuid,
      );
      final Map<String, Object?> voids = asMap(x.report!.raw['voids']);
      expect(voids['count'], 1);
      expect(money(voids['amount']), som(100000));
      await day.closeDay(bankTerminal: day.bankSlip());
    });
  });
}
