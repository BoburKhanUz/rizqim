/// Review L (LH): what a till puts right after the fact, on the real stack, in the seed's `kafe` store (its working day
/// is in kafe_qahvaxona_day_test.dart, which closes its shift).
///
/// A refund of a bill whose shift is closed (POS_SPEC 2.3, 2.10): yesterday's shift is closed with its Z; the guest
/// comes back; the receipt is found on the server by its number; the money goes out of the open shift, a card payment
/// in cash; a drawer that holds too little warns once; the closed Z is as it was, today's X names the bill.
///
/// The type of a payment: "cash" was pressed, the guest paid by card. It is moved to the card with the manager's
/// approval; the X and the drawer follow, the order does not change, a repeat changes nothing twice.
///
/// One dish to another table (the seed's `kabobxona`): a part of the skewers goes to a new bill at a free table, the
/// tea follows; the grill sees the same four skewers under two tables; after the guest's bill is printed only with the
/// manager; both bills are paid and nothing is lost between them.
@Timeout(Duration(minutes: 4))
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
  group('Yopilgan smenaning schyoti', () {
    late PilotDay day;
    late Terminal till;
    late PaidBill cashSale;
    late String cashOrder;
    late PaidBill cardSale;
    late PosShift closed;

    setUpAll(() async {
      day = await PilotDay.start('kafe', profile: 'kafe');
      till = await day.device('till', staffKey: 'cashier');
      final Menu menu = await day.menu(till);
      await day.openShift(till, som(100000));
      final CounterSale sold = await day.counterSale(
        'naqd',
        menu.inputs(<Dish>[Dish.of('Pasta', 1)]),
        (PosMoney t) => <PosTenderInput>[PilotDay.cash(t)],
      );
      cashSale = sold.paid;
      cashOrder = sold.uuid;
      cardSale = (await day.counterSale(
        'karta',
        menu.inputs(<Dish>[Dish.of('Sendvich', 1)]),
        (PosMoney t) => <PosTenderInput>[PilotDay.card(t, '402100000777')],
      )).paid;
      closed = await day.closeDay(bankTerminal: day.bankSlip());
    });

    tearDownAll(() => day.dispose());

    test(
      'found by its number, refunded from the open shift; the closed Z stays',
      () async {
        await day.openShift(till, som(10000));

        final PosOrder sold = await till.pos.orders.get(cashOrder);
        final ({List<PosOpenOrder> orders, String note}) found = await till
            .pos
            .orders
            .paidByNumber('#${sold.shortCode}-1');
        expect(found.orders.single.uuid, cashOrder);
        final PosBill bill = (await till.pos.billing.bills(
          found.orders.single.uuid,
        )).bills.single;
        expect(bill.uuid, cashSale.bill.uuid);

        Future<PosRefund> back(
          PaidBill from,
          PosMoney amount, {
          bool inCash = false,
          bool shortOk = false,
        }) => day.withManager<PosRefund>(
          (String? token) => till.pos.billing.refund(
            paymentUuid: from.bill.payments.first.uuid,
            amount: amount,
            reason: 'Mijoz qaytib keldi',
            shiftUuid: day.shift.uuid,
            inCash: inCash,
            cashShortOk: shortOk,
            approvalToken: token,
          ),
        );

        // The drawer holds 10 000: a warning with the sum, then the cashier's "Baribir qaytarish"
        await expectLater(
          back(cashSale, som(46000)),
          throwsA(
            isA<PosConflict>()
                .having(
                  (PosConflict e) => e.reason,
                  'reason',
                  'not_enough_cash',
                )
                .having(
                  (PosConflict e) => money(e.data['expected_cash']),
                  'expected_cash',
                  som(10000),
                ),
          ),
        );
        final PosRefund cash = await back(cashSale, som(46000), shortOk: true);
        expect(cash.method, 'cash');
        expect(cash.fiscal.receipt!.originalReceiptUuid, cashSale.receipt.uuid);
        final PosRefund card = await back(
          cardSale,
          som(12000),
          inCash: true,
          shortOk: true,
        );
        expect(card.method, 'cash');

        final PosShiftReport x = (await till.pos.shifts.xReport(day.shift.uuid))
            .report!;
        expect(x.lateRefunds.count, 2);
        expect(x.lateRefunds.amount, som(58000));
        expect(
          x.lateRefundItems.map((PosLateRefund r) => r.amount),
          unorderedEquals(<PosMoney>[som(46000), som(12000)]),
        );
        expect(
          x.lateRefundItems.every((PosLateRefund r) => r.number != null),
          isTrue,
        );
        expect(x.expectedCash, som(10000 - 58000));

        final PosShift z = await till.pos.shifts.get(closed.uuid);
        expect(z.summary!.raw['sales'], closed.summary!.raw['sales']);
        expect(z.summary!.raw['refunds'], closed.summary!.raw['refunds']);

        // "Kirim": the owner put the money in; the shift closes even
        await till.pos.shifts.cashMovement(
          day.shift.uuid,
          type: PosCashMovementType.cashIn,
          amount: som(148000),
          category: 'owner',
        );
        final PosShift today = await till.pos.shifts.close(
          day.shift.uuid,
          countedBreakdown: <int, int>{100000: 1},
        );
        expect(today.status, 'closed');
        expect(today.difference, PosMoney.zero);
      },
    );

    test(
      'a payment entered as cash becomes a card on the open shift',
      () async {
        await day.openShift(till, som(50000));
        final Menu menu = await day.menu(till);
        final CounterSale sold = await day.counterSale(
          'xato tur',
          menu.inputs(<Dish>[Dish.of('Pasta', 1)]),
          (PosMoney t) => <PosTenderInput>[PilotDay.cash(t)],
        );
        final PosPayment payment = sold.paid.bill.payments.single;
        final PosOrder before = await till.pos.orders.get(sold.uuid);

        Future<PosBill> change({String from = 'cash'}) =>
            day.withManager<PosBill>(
              (String? token) => till.pos.billing.changeTender(
                payment.uuid,
                from: from,
                to: PosTender.card,
                reason: 'Xato tur bosilgan',
                cardType: 'uzcard',
                transactionId: '402100000888',
                shiftUuid: day.shift.uuid,
                approvalToken: token,
              ),
            );
        final PosBill bill = await change();
        expect(bill.payments.single.tender, 'card');
        expect(bill.payments.single.registeredTender, 'cash');
        await expectLater(
          change(),
          throwsA(
            isA<PosConflict>().having(
              (PosConflict e) => e.reason,
              'reason',
              'tender_already_changed',
            ),
          ),
        );

        final PosOrder after = await till.pos.orders.get(sold.uuid);
        expect(after.version, before.version);
        expect(after.items.length, before.items.length);
        final PosShiftReport x = (await till.pos.shifts.xReport(day.shift.uuid))
            .report!;
        expect(x.expectedCash, som(50000));
        expect(x.byTender['card'], payment.amount);
        final PosShift z = await till.pos.shifts.close(
          day.shift.uuid,
          countedBreakdown: <int, int>{50000: 1},
        );
        expect(z.difference, PosMoney.zero);
      },
    );
  });

  group("Bitta taomni boshqa stolga ko'chirish", () {
    late PilotDay day;
    late Terminal till;
    late Terminal waiter;
    late Terminal kds;
    late Menu menu;
    late PosFloor floor;

    int table(String name) =>
        floor.tables.firstWhere((FloorTable t) => t.name == name).id;

    /// The skewers the grill has on [uuid]'s ticket.
    Future<List<KitchenLine>> grill(String uuid) async => <KitchenLine>[
      for (final KitchenTicket t
          in (await kds.client.kitchen.tickets()).tickets)
        if (t.uuid == uuid)
          for (final KitchenLine l in t.lines)
            if (l.productName == "Qo'y kabob" && !l.isVoid) l,
    ];

    setUpAll(() async {
      day = await PilotDay.start('kabobxona', profile: 'kabobxona');
      till = await day.device('till', staffKey: 'cashier');
      waiter = await day.device('waiter1', staffKey: 'waiter1');
      kds = await day.device('kds', staffKey: 'cook');
      menu = await day.menu(till);
      floor = await till.pos.floor.load();
      await day.openShift(till, som(100000));
    });

    tearDownAll(() => day.dispose());

    test('the dish goes with its cooking, once; both bills are paid', () async {
      final PosOrder five = await waiter.pos.orders.open(
        channel: PosChannel.hall,
        tableId: table('Stol 5'),
        guestsCount: 3,
        waiterId: waiter.staff!.id,
        items: menu.inputs(<Dish>[
          Dish.of("Qo'y kabob", 4),
          Dish.of('Choy', 1),
          Dish.of('Non', 2),
        ]),
        send: true,
      );
      PosOrderItem line(PosOrder o, String name) =>
          o.items.firstWhere((PosOrderItem i) => i.productName == name);
      final PosMoney lines = PosMoney.sum(
        five.items.map((PosOrderItem i) => i.totalPrice),
      );

      // Two of the four skewers: a new bill at Stol 6
      final PosItemMove skewers = await waiter.pos.orders.moveItem(
        five.uuid,
        line(five, "Qo'y kabob").id,
        version: five.version,
        quantity: const PosQuantity.whole(2),
        toTableId: table('Stol 6'),
      );
      final String six = skewers.target.uuid;
      expect(six, isNot(five.uuid));
      expect(skewers.target.items.single.movedFrom, 'Stol 5');
      expect(skewers.target.items.single.kitchenStatus, PosKitchenStatus.sent);
      expect((await grill(five.uuid)).single.quantity, 2);
      final KitchenLine there = (await grill(six)).single;
      expect(there.quantity, 2);
      expect(there.movedFrom, 'Stol 5');
      expect(there.splitFromId, line(five, "Qo'y kabob").id);

      // The other phone still has the old version: nothing moves twice
      await expectLater(
        waiter.pos.orders.moveItem(
          five.uuid,
          line(five, 'Choy').id,
          version: five.version,
          toOrderUuid: six,
        ),
        throwsA(isA<PosVersionConflict>()),
      );

      // The guest's bill of Stol 5 is printed: the tea goes only with the manager
      final PosBilling bills = await till.pos.billing.createBills(
        five.uuid,
        version: skewers.source.version,
      );
      await till.pos.billing.printBill(bills.bills.single.uuid);
      final PosOrder printed = await waiter.pos.orders.get(five.uuid);
      var asked = 0;
      final PosItemMove tea = await day.withManager<PosItemMove>((
        String? token,
      ) {
        asked++;
        return waiter.pos.orders.moveItem(
          five.uuid,
          line(five, 'Choy').id,
          version: printed.version,
          toOrderUuid: six,
          approvalToken: token,
        );
      }, at: waiter);
      expect(asked, 2, reason: 'refused once, then approved');
      expect(
        PosMoney.sum(
          <PosOrder>[tea.source, tea.target]
              .expand((PosOrder o) => o.items)
              .where((PosOrderItem i) => !i.isVoid)
              .map((PosOrderItem i) => i.totalPrice),
        ),
        lines,
      );

      day.cook = CookWorker(kds)..start();
      for (final String uuid in <String>[five.uuid, six]) {
        final PosOrder served = await cookAndServe(waiter, uuid);
        await day.payOrder(
          uuid,
          served,
          (PosMoney t) => <PosTenderInput>[PilotDay.cash(t)],
        );
        await till.pos.billing.closeOrder(uuid);
      }
      floor = await till.pos.floor.load();
      expect(floor.table(table('Stol 5'))!.isFree, isTrue);
      expect(floor.table(table('Stol 6'))!.isFree, isTrue);
      final PosShift z = await day.closeDay();
      expect(z.difference, PosMoney.zero);
    });
  });
}
