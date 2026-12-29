/// Wave R "bir ish kuni": a kafe and a qahvaxona on the real stack, each its own store of the seed (`kafe`,
/// `qahvaxona`), each day from the owner choosing the format to Z.
///
/// Kafe (`kafe`: hybrid — quick counter with numbers and the board, a hall with a waiter, "stolga olib kelish"): the
/// owner chooses the format; the shift opens; counter orders are paid first (cash, card with the bank terminal's RRN,
/// QR), numbered, cooked from the kitchen display, called and handed over; a guest pays at the till and takes a table
/// plate ("stolga olib kelish", 5 % service by the rules); a waiter serves a table (10 % service), adds a round, a
/// sent line is voided with the manager's PIN, the table is handed to another waiter, the bill is asked for and paid
/// at the till; one cash refund (a REFUND receipt); X is the day to the so'm and Z closes without a difference.
///
/// Qahvaxona (`qahvaxona`: counter, numbers, the barista's display): cups with a size and a syrup, pastry from the
/// display case that no barista makes (the cashier presses "Raqam N tayyor" for those); an order rung up twice is
/// cancelled before it is paid; card, cash and QR; a refund; Z with the bank terminal's day total.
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
  group('Kafe: bir ish kuni', () {
    late PilotDay day;
    late Terminal till;
    late Terminal waiter1;
    late Terminal waiter2;
    late Terminal kds;
    late Terminal display;
    late Menu menu;
    late PosFloor floor;
    late PaidBill cashSale;

    int table(String name) =>
        floor.tables.firstWhere((FloorTable t) => t.name == name).id;

    setUpAll(() async {
      day = await PilotDay.start('kafe', profile: 'kafe');
      till = await day.device('till', staffKey: 'cashier');
      waiter1 = await day.device('waiter1', staffKey: 'waiter1');
      waiter2 = await day.device('waiter2', staffKey: 'waiter2');
      kds = await day.kitchen();
      display = await day.device('display');
      menu = await day.menu(till);
      floor = await till.pos.floor.load();
    });

    tearDownAll(() => day.dispose());

    test('the owner chose "kafe": quick counter first, numbers and the board, a hall, table service', () async {
      final PosFormat f = till.bootstrap.format;
      expect(f.profile, 'kafe');
      expect(f.firstScreen, PosFirstScreen.quickCounter);
      expect(
        f.modules.hasAll(<PosModule>[
          PosModule.quickCounter,
          PosModule.queueNumbers,
          PosModule.queueCalling,
          PosModule.customerDisplay,
          PosModule.serviceCharge,
          PosModule.kds,
          PosModule.tableService,
          PosModule.serviceChargeRules,
          PosModule.waiterTransfer,
          PosModule.terminalCardFlow,
        ]),
        isTrue,
        reason: '${f.modules.enabled}',
      );
      expect(f.modules.has(PosModule.rooms), isFalse);
      expect(till.bootstrap.queue.numbers, isTrue);
      expect(floor.tables, hasLength(6));
      await day.openShift(till, som(300000));
    });

    test('counter orders: paid first (cash, card, QR), numbered, cooked, called and handed over', () async {
      final List<CounterSale> sales = <CounterSale>[
        await day.counterSale(
          'peshtaxta 1',
          menu.inputs(<Dish>[Dish.of('Kapuchino', 2), Dish.of('Chizkeyk', 1)]),
          (PosMoney t) => <PosTenderInput>[PilotDay.cash(t)],
          expectTotal: som(72000),
          numbered: true,
        ),
        await day.counterSale(
          'peshtaxta 2',
          menu.inputs(<Dish>[Dish.of('Sendvich', 1), Dish.of('Limonad', 1)]),
          (PosMoney t) => <PosTenderInput>[PilotDay.card(t, '402100000001')],
          expectTotal: som(50000),
          numbered: true,
        ),
        await day.counterSale(
          'peshtaxta 3',
          menu.inputs(<Dish>[Dish.of('Pasta', 1)]),
          (PosMoney t) => <PosTenderInput>[
            PosTenderInput.qr(t, reference: 'QR-KAFE-1'),
          ],
          expectTotal: som(46000),
          numbered: true,
        ),
      ];
      cashSale = sales.first.paid;
      expect(
        sales.map((CounterSale s) => s.number).toSet(),
        hasLength(3),
        reason: 'no number twice',
      );
      // The kitchen display shows each as a ticket with its number; the customer display has the same board
      for (final CounterSale s in sales) {
        final KitchenTicket ticket = (await ticketsIncludingReady(kds))
            .firstWhere((KitchenTicket t) => t.uuid == s.uuid);
        expect(ticket.queueNumber, s.number);
      }
      for (final CounterSale s in sales) {
        await day.handOver(s);
      }
      final PosQueueBoard board = await display.pos.display.queue();
      // Another file sells in this café too: its numbers may still stand there
      final Iterable<int> standing = <PosQueueEntry>[
        ...board.preparing,
        ...board.ready,
      ].map((PosQueueEntry e) => e.number);
      expect(
        standing.toSet().intersection(
          sales.map((CounterSale s) => s.number).toSet(),
        ),
        isEmpty,
      );
    });

    test('"stolga olib kelish": paid at the till with a table plate, 5 % service by the rules', () async {
      final CounterSale s = await day.counterSale(
        'tablichka 7',
        menu.inputs(<Dish>[Dish.of('Sezar salati', 1), Dish.of('Choy', 1)]),
        (PosMoney t) => <PosTenderInput>[PilotDay.card(t, '402100000002')],
        tableLabel: '7',
        // 46 000 and 5 % of it
        expectTotal: som(48300),
        numbered: true,
      );
      final PosOrder order = await till.pos.orders.get(s.uuid);
      expect(order.tableLabel, '7');
      expect(order.serviceChargeAmount, som(2300));
      await day.handOver(s);
    });

    test('a table with a waiter: two rounds, a sent line voided with the manager\'s PIN, handed to another waiter, 10 % service', () async {
      PosOrder order = await waiter1.pos.orders.open(
        channel: PosChannel.hall,
        tableId: table('Stol 3'),
        guestsCount: 2,
        waiterId: waiter1.staff!.id,
        items: menu.inputs(<Dish>[
          Dish.of('Pasta', 2),
          Dish.of('Limonad', 2),
          Dish.of('Sezar salati', 1),
        ]),
        send: true,
      );
      expect(order.waiter!.id, waiter1.staff!.id);
      // The guests change their mind about the salad after it went to the kitchen
      final PosOrderItem salad = order.items.firstWhere(
        (PosOrderItem i) => i.productName == 'Sezar salati',
      );
      order = await day.withManager<PosOrder>(
        (String? token) => waiter1.pos.orders.voidItem(
          order.uuid,
          salad.id,
          version: order.version,
          reason: 'Mijoz rad etdi',
          approvalToken: token,
        ),
        at: waiter1,
      );
      order = await cookAndServe(waiter1, order.uuid);

      // The first waiter's shift ends: the manager hands the table over
      order = await day.withManager<PosOrder>(
        (String? token) => waiter1.pos.hostess.transferOrder(
          order.uuid,
          version: order.version,
          waiterId: waiter2.staff!.id,
          reason: 'Smenasi tugadi',
          approvalToken: token,
        ),
        at: waiter1,
      );
      expect(order.waiter!.id, waiter2.staff!.id);
      order = await waiter2.pos.orders.addRound(
        order.uuid,
        version: order.version,
        items: menu.inputs(<Dish>[Dish.of('Chizkeyk', 2), Dish.of('Choy', 1)]),
        send: true,
      );
      order = await cookAndServe(waiter2, order.uuid);
      order = await waiter2.pos.orders.requestBill(
        order.uuid,
        version: order.version,
      );

      // 2 pasta, 2 limonad, 2 chizkeyk, choy = 192 000 and 10 % service; the voided salad is not on the bill
      final PaidBill bill = await day.payOrder(
        'Stol 3',
        order,
        (PosMoney t) => <PosTenderInput>[PilotDay.cash(t)],
        expectTotal: som(211200),
      );
      expect(bill.bill.serviceChargeAmount, som(19200));
      expect(
        bill.receipt.lines.map((l) => l.name),
        isNot(contains('Sezar salati')),
      );
      final PosBilling closed = await till.pos.billing.closeOrder(order.uuid);
      expect(closed.order.status, 'delivered');
      expect(
        (await till.pos.floor.load()).tables
            .firstWhere((FloorTable t) => t.name == 'Stol 3')
            .isFree,
        isTrue,
      );
    });

    test('one cash refund with the manager\'s PIN: a REFUND receipt', () async {
      final PosRefund refund = await day.refund(
        cashSale,
        som(28000),
        'Chizkeyk eskirgan',
      );
      expect(refund.method, 'cash');
    });

    test('X is the day to the so\'m; Z closes without a difference', () async {
      expect(day.paid, hasLength(5));
      final PosShift z = await day.closeDay(bankTerminal: day.bankSlip());
      expect(z.bankTerminal!.difference, PosMoney.zero);
    });
  });

  group('Qahvaxona: bir ish kuni', () {
    late PilotDay day;
    late Terminal till;
    late Terminal kds;
    late Menu menu;
    late PaidBill cardSale;

    setUpAll(() async {
      day = await PilotDay.start('qahvaxona', profile: 'qahvaxona');
      till = await day.device('till', staffKey: 'cashier');
      kds = await day.kitchen();
      await day.device('display');
      menu = await day.menu(till, PosChannel.takeaway);
    });

    tearDownAll(() => day.dispose());

    test('the owner chose "qahvaxona": the counter, numbers, the barista\'s display; no hall, no service charge', () async {
      final PosFormat f = till.bootstrap.format;
      expect(f.profile, 'qahvaxona');
      expect(f.firstScreen, PosFirstScreen.quickCounter);
      expect(
        f.modules.hasAll(<PosModule>[
          PosModule.quickCounter,
          PosModule.queueNumbers,
          PosModule.queueCalling,
          PosModule.customerDisplay,
          PosModule.kds,
        ]),
        isTrue,
        reason: '${f.modules.enabled}',
      );
      expect(f.modules.has(PosModule.serviceCharge), isFalse);
      // The cup size is a one-tap selector with its default; the syrup is optional
      final PosProduct cappuccino = menu.product('Kapuchino');
      expect(
        cappuccino.modifierGroups.map((PosModifierGroup g) => g.name),
        containsAll(<String>['Hajm', 'Sirop']),
      );
      await day.openShift(till, som(200000));
    });

    test('cups with a size and a syrup, pastry from the display case: paid first, numbered, made, handed over', () async {
      final List<CounterSale> sales = <CounterSale>[
        // 24 000 + 4 000 (0,35 l) + 5 000 (karamel), and a croissant
        await day.counterSale(
          'stakan 1',
          menu.inputs(<Dish>[
            Dish.of('Kapuchino', 1, modifiers: <String>['0,35 l', 'Karamel']),
            Dish.of('Kruassan', 1),
          ]),
          (PosMoney t) => <PosTenderInput>[PilotDay.card(t, '402200000001')],
          expectTotal: som(49000),
          numbered: true,
        ),
        // Two lattes of the largest size and an espresso
        await day.counterSale(
          'stakan 2',
          menu.inputs(<Dish>[
            Dish.of('Latte', 2, modifiers: <String>['0,45 l']),
            Dish.of('Espresso', 1),
          ]),
          (PosMoney t) => <PosTenderInput>[PilotDay.cash(t)],
          expectTotal: som(81000),
          numbered: true,
        ),
        await day.counterSale(
          'stakan 3',
          menu.inputs(<Dish>[Dish.of('Amerikano', 1), Dish.of('Chizkeyk', 1)]),
          (PosMoney t) => <PosTenderInput>[
            PosTenderInput.qr(t, reference: 'QR-QAHVA-1'),
          ],
          expectTotal: som(48000),
          numbered: true,
        ),
      ];
      cardSale = sales.first.paid;
      // The barista's ticket: the cup with its size and syrup; the pastry is not the barista's
      final KitchenTicket ticket = (await ticketsIncludingReady(kds))
          .firstWhere((KitchenTicket t) => t.uuid == sales.first.uuid);
      expect(ticket.queueNumber, sales.first.number);
      final KitchenLine cup = ticket.lines.firstWhere(
        (KitchenLine l) => l.productName == 'Kapuchino',
      );
      expect(
        cup.modifiers.map((KitchenModifier m) => m.name),
        containsAll(<String>['0,35 l', 'Karamel']),
      );
      // A cup alone is ready when the barista says so; an order with pastry (no display at the case) when the cashier
      // presses "Raqam N tayyor"
      await day.handOver(sales[0], pressReady: true);
      await day.handOver(sales[1]);
      await day.handOver(sales[2], pressReady: true);
    });

    test('an order rung up twice by mistake is cancelled before it is paid, with the manager\'s PIN', () async {
      PosOrder order = await till.pos.orders.open(
        channel: PosChannel.takeaway,
        items: menu.inputs(<Dish>[
          Dish.of('Latte', 2, modifiers: <String>['0,45 l']),
        ]),
        send: true,
      );
      final int number = order.queue!.number;
      order = await till.pos.orders.get(order.uuid);
      order = await day.withManager<PosOrder>(
        (String? token) => till.pos.orders.cancel(
          order.uuid,
          version: order.version,
          reason: 'Ikki marta urilgan',
          approvalToken: token,
        ),
      );
      expect(order.status, 'canceled');
      // Its number leaves the board and its cups leave the barista's display
      final PosQueueBoard board = await PosQueueRepository(till.pos.http)
          .board();
      expect(<int>[
        ...board.preparing.map((PosQueueEntry e) => e.number),
        ...board.ready.map((PosQueueEntry e) => e.number),
      ], isNot(contains(number)));
      expect(
        (await kds.client.kitchen.tickets()).tickets
            .where((KitchenTicket t) => t.uuid == order.uuid)
            .expand((KitchenTicket t) => t.lines)
            .where((KitchenLine l) => l.status == KitchenLineStatus.sent),
        isEmpty,
      );
    });

    test('a card refund with the manager\'s PIN', () async {
      final PosRefund refund = await day.refund(
        cardSale,
        som(16000),
        'Kruassan qotgan',
      );
      expect(refund.method, 'card');
    });

    test('X is the day to the so\'m; Z with the bank terminal\'s total closes without a difference', () async {
      expect(day.paid, hasLength(3));
      await day.closeDay(bankTerminal: day.bankSlip());
    });
  });
}
