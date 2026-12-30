/// Wave R "bir ish kuni": a lagmonxona and a tamaddixona on the real stack, each its own store of the seed
/// (`lagmonxona`, `tamaddixona`), each day from the owner choosing the format to Z.
///
/// Lagmonxona (`lagmonxona`: hybrid — the quick counter with numbers, a hall with a waiter and 10 % service, the
/// kitchen display): counter bowls paid first (a bowl with extra meat; tea goes to a station without a display, so
/// the cashier presses "Raqam N tayyor"), a table served in two rounds with an unsent line removed by the waiter and
/// its bill paid in two parts (cash and card), a refund, X and Z.
///
/// Tamaddixona (`tamaddixona`: counter, phone mode — the owner sells from a phone with a PIN —, the kazan with its
/// write-off; no kitchen display, no numbers): the owner fills the kazan (12 written), sells bowl after bowl; at 12 the
/// Mini App stops, the phone sells the two bowls more the kazan gave; after "Tugadi" the next bowl is refused, the second
/// kazan brings it back, the bazaar is paid from the drawer, an order rung up by mistake is cancelled, the leftover of the
/// second kazan is written off, a refund, the yield report says what came out, X and Z.
@Timeout(Duration(minutes: 6))
library;

import 'package:dio/dio.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:test/test.dart';

import 'support/menu.dart';
import 'support/mini_app.dart';
import 'support/pilot.dart';
import 'support/stack.dart';

void main() {
  group('Lag\'monxona: bir ish kuni', () {
    late PilotDay day;
    late Terminal till;
    late Terminal waiter;
    late Menu menu;
    late PosFloor floor;
    late PaidBill cashSale;

    setUpAll(() async {
      day = await PilotDay.start('lagmonxona', profile: 'lagmonxona');
      till = await day.device('till', staffKey: 'cashier');
      waiter = await day.device('waiter1', staffKey: 'waiter1');
      await day.kitchen();
      menu = await day.menu(till);
      floor = await till.pos.floor.load();
    });

    tearDownAll(() => day.dispose());

    test('the owner chose "lagmonxona": quick counter first, numbers, a hall with service, the kitchen display', () async {
      final PosFormat f = till.bootstrap.format;
      expect(f.profile, 'lagmonxona');
      expect(f.firstScreen, PosFirstScreen.quickCounter);
      expect(
        f.modules.hasAll(<PosModule>[
          PosModule.quickCounter,
          PosModule.queueNumbers,
          PosModule.queueCalling,
          PosModule.serviceCharge,
          PosModule.kds,
        ]),
        isTrue,
        reason: '${f.modules.enabled}',
      );
      expect(f.modules.has(PosModule.customerDisplay), isFalse);
      expect(floor.tables, hasLength(6));
      await day.openShift(till, som(250000));
    });

    test('counter bowls: paid first, numbered, cooked; no service charge at the counter', () async {
      // 38 000 + 12 000 extra meat, twice
      final CounterSale first = await day.counterSale(
        'kosa 1',
        menu.inputs(<Dish>[
          Dish.of('Lag\'mon', 2, modifiers: <String>["Qo'shimcha go'sht"]),
        ]),
        (PosMoney t) => <PosTenderInput>[PilotDay.cash(t)],
        expectTotal: som(100000),
        numbered: true,
      );
      cashSale = first.paid;
      // Manti with bread and tea: the tea and bread are poured at a station without a display
      final CounterSale second = await day.counterSale(
        'kosa 2',
        menu.inputs(<Dish>[
          Dish.of('Manti', 1),
          Dish.of('Non', 1),
          Dish.of('Choy', 1),
        ]),
        (PosMoney t) => <PosTenderInput>[PilotDay.card(t, '402300000001')],
        expectTotal: som(47000),
        numbered: true,
      );
      expect(second.number, isNot(first.number));
      await day.handOver(first);
      await day.handOver(second, pressReady: true);
    });

    test('a table with a waiter: two rounds, an unsent line removed, the bill with 10 % service paid in two parts', () async {
      PosOrder order = await waiter.pos.orders.open(
        channel: PosChannel.hall,
        tableId: floor.tables
            .firstWhere((FloorTable t) => t.name == 'Stol 2')
            .id,
        guestsCount: 4,
        waiterId: waiter.staff!.id,
        items: menu.inputs(<Dish>[
          Dish.of('Lag\'mon', 2),
          Dish.of("Qovurma lag'mon", 2),
          Dish.of('Achichuk', 2),
          Dish.of('Non', 2),
          Dish.of('Choy', 1),
        ]),
        send: true,
      );
      order = await cookAndServe(waiter, order.uuid);
      // The second round: chuchvara is typed by mistake and removed before it is sent (no PIN for an unsent line)
      order = await waiter.pos.orders.addRound(
        order.uuid,
        version: order.version,
        items: menu.inputs(<Dish>[
          Dish.of('Manti', 1),
          Dish.of('Chuchvara', 1),
        ]),
      );
      final PosOrderItem slip = order.items.firstWhere(
        (PosOrderItem i) => i.productName == 'Chuchvara',
      );
      expect(slip.kitchenStatus, PosKitchenStatus.pending);
      order = await waiter.pos.orders.voidItem(
        order.uuid,
        slip.id,
        version: order.version,
        reason: 'Xato bosildi',
      );
      order = await waiter.pos.orders.send(order.uuid, version: order.version);
      order = await cookAndServe(waiter, order.uuid);
      order = await waiter.pos.orders.requestBill(
        order.uuid,
        version: order.version,
      );

      // 76 000 + 84 000 + 20 000 + 10 000 + 6 000 + 36 000 = 232 000 and 10 %
      final PaidBill bill = await day.payOrder(
        'Stol 2',
        order,
        (PosMoney t) => <PosTenderInput>[
          PosTenderInput.cash(som(155200)),
          PilotDay.card(t - som(155200), '402300000002'),
        ],
        expectTotal: som(255200),
      );
      expect(bill.bill.serviceChargeAmount, som(23200));
      expect(
        (await till.pos.billing.closeOrder(order.uuid)).order.status,
        'delivered',
      );
    });

    test('one cash refund with the manager\'s PIN', () async {
      await day.refund(cashSale, som(50000), 'Lag\'mon sovuq edi');
    });

    test('X is the day to the so\'m; Z closes without a difference', () async {
      expect(day.paid, hasLength(3));
      await day.closeDay(bankTerminal: day.bankSlip());
    });
  });

  group('Tamaddixona: bir ish kuni', () {
    late PilotDay day;
    late Terminal phone;
    late Menu menu;
    late int soup;
    late int kazan1;
    late int kazan2;
    late MiniApp app;
    var bowls = 0;
    const PosMoney bazaar = PosMoney.som(60000);

    /// The owner at the phone (a PIN session) fills, closes and reads kazans.
    Future<Map<String, Object?>> kazan(
      String method,
      String path, [
      Map<String, Object?>? body,
    ]) async {
      final Response<Object?> r = await phone.client.dio.request<Object?>(
        path,
        data: body,
        options: Options(method: method),
      );
      return asMap(asMap(r.data)['data']);
    }

    Future<CounterSale> sell(
      String what,
      List<Dish> dishes, {
      bool card = false,
    }) {
      for (final Dish d in dishes) {
        if (d.name == "Sho'rva") bowls += d.quantity.milli ~/ 1000;
      }
      return day.counterSale(
        what,
        menu.inputs(dishes),
        (PosMoney t) => <PosTenderInput>[
          card
              ? PilotDay.card(t, '4024${what.hashCode.abs() % 100000000}')
              : PilotDay.cash(t),
        ],
        expectTotal: menu.total(dishes),
      );
    }

    setUpAll(() async {
      day = await PilotDay.start('tamaddixona', profile: 'tamaddixona');
      phone = await day.device('phone', staffKey: 'owner', listen: true);
      menu = await day.menu(phone, PosChannel.takeaway);
      soup = day.seed.product("Sho'rva").productId;
      app = MiniApp(day.config, day.seed);
    });

    tearDownAll(() async {
      app.close();
      await day.dispose();
    });

    /// Whether the phone's menu sells the soup now.
    Future<bool> onSale() async {
      await phone.pos.catalog.refreshAvailability(
        storeId: day.seed.storeId,
        branchId: day.seed.branchId,
      );
      return phone.pos.catalog
          .cached(PosChannel.takeaway)!
          .isProductAvailable(menu.product("Sho'rva"));
    }

    test('the owner chose "tamaddixona": the phone layout, the owner sells with a PIN, the kazan; no numbers, no display', () async {
      final PosFormat f = phone.bootstrap.format;
      expect(f.profile, 'tamaddixona');
      expect(f.firstScreen, PosFirstScreen.quickCounter);
      expect(
        f.modules.hasAll(<PosModule>[
          PosModule.quickCounter,
          PosModule.phoneMode,
          PosModule.batches,
          PosModule.batchWriteoff,
        ]),
        isTrue,
        reason: '${f.modules.enabled}',
      );
      for (final PosModule off in <PosModule>[
        PosModule.queueNumbers,
        PosModule.kds,
        PosModule.serviceCharge,
        PosModule.rooms,
      ]) {
        expect(f.modules.has(off), isFalse, reason: off.wire);
      }
      expect(phone.bootstrap.queue.numbers, isFalse);
      expect(phone.staff!.id, day.staff('owner').id);
    });

    test(
      'the owner fills the first kazan (12 bowls) and opens the shift',
      () async {
        final Map<String, Object?> first = await kazan(
          'POST',
          '/v1/owner/batches',
          <String, Object?>{
            'product_id': soup,
            'quantity': '12',
            'label': '1-qozon',
          },
        );
        kazan1 = (first['id']! as num).toInt();
        expect(first['quantity_left'], 12);
        await day.openShift(phone, som(150000));
      },
    );

    test(
      'bowl after bowl: no number, no kitchen display — paid and gone',
      () async {
        final CounterSale a = await sell('1', <Dish>[
          Dish.of("Sho'rva", 2),
          Dish.of('Non', 2),
          Dish.of('Choy', 1),
        ]);
        expect(
          a.paid.bill.ticket,
          isNull,
          reason:
              'a tamaddixona prints no talon: the bowl is handed over at once',
        );
        await sell('2', <Dish>[
          Dish.of('Norin', 1),
          Dish.of('Choy', 1),
        ], card: true);
        await sell('3', <Dish>[Dish.of("Sho'rva", 4), Dish.of('Non', 4)]);
        await sell('4', <Dish>[
          Dish.of('Manti', 2),
          Dish.of("Sho'rva", 3),
        ], card: true);
        await sell('5', <Dish>[Dish.of("Sho'rva", 3), Dish.of('Non', 1)]);
        expect(bowls, 12);
      },
    );

    test('the kazan is at its number: the Mini App stops, the owner sells the two bowls it still gives', () async {
      expect(await app.soldOut("Sho'rva"), isTrue);
      await app.refused(menu.variant("Sho'rva").uuid, 1, message: 'tugadi');
      expect(await onSale(), isTrue);
      await sell('6', <Dish>[Dish.of("Sho'rva", 2), Dish.of('Non', 2)]);
      expect(bowls, 14);
    });

    test('"Tugadi": the next bowl is refused at the phone too; the second kazan brings it back', () async {
      final Map<String, Object?> ended = await kazan(
        'POST',
        '/v1/owner/batches/$kazan1/close',
        <String, Object?>{'empty': true},
      );
      expect(ended['is_open'], isFalse);
      expect(ended['quantity_left'], 0);
      await expectLater(
        phone.pos.orders.open(
          channel: PosChannel.takeaway,
          items: menu.inputs(<Dish>[Dish.of("Sho'rva", 1)]),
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
      expect(await onSale(), isFalse);
      // The window of the new kazan starts with what the last one gave; the owner cooked less this time
      expect(
        lastYield(
          await kazan(
            'GET',
            '/v1/owner/batches?branch_id=${day.seed.branchId}',
          ),
          soup,
        ),
        (written: 12, gave: 14),
      );
      final Map<String, Object?> second = await kazan(
        'POST',
        '/v1/owner/batches',
        <String, Object?>{
          'product_id': soup,
          'quantity': '8',
          'label': '2-qozon',
        },
      );
      kazan2 = (second['id']! as num).toInt();
      expect(await onSale(), isTrue);
      expect(await app.soldOut("Sho'rva"), isFalse);
      await sell('7', <Dish>[Dish.of("Sho'rva", 2), Dish.of('Non', 2)]);
      await sell('8', <Dish>[Dish.of("Sho'rva", 3)], card: true);
      expect(bowls, 19);
    });

    test('the bazaar is paid from the drawer; an order rung up by mistake is cancelled', () async {
      final PosCashMovement out = await phone.pos.shifts.cashMovement(
        day.shift.uuid,
        type: PosCashMovementType.purchase,
        category: 'bazaar',
        amount: bazaar,
        note: 'Piyoz, sabzi',
      );
      expect(out.amount, bazaar);

      PosOrder wrong = await phone.pos.orders.open(
        channel: PosChannel.takeaway,
        items: menu.inputs(<Dish>[Dish.of('Norin', 3)]),
        send: true,
      );
      wrong = await phone.pos.orders.cancel(
        wrong.uuid,
        version: wrong.version,
        reason: 'Xato urildi',
      );
      expect(wrong.status, 'canceled');
    });

    test('a cash refund; the leftover of the second kazan is written off (the owner needs no PIN)', () async {
      await day.refund(
        day.paid.first,
        som(28000),
        "Sho'rva sovuq edi",
        byManager: false,
      );
      final PosBatchWriteOff off = await phone.pos.batches.writeOff(
        kazan2,
        quantity: const PosQuantity.whole(3),
        reason: PosWriteOffReason.unsold,
        close: true,
      );
      expect(off.quantity, const PosQuantity.whole(3));
      expect(off.batch!.quantityLeft, PosQuantity.zero);
    });

    test('X is the day to the so\'m (the bazaar out of the drawer); Z; what came out of the kazans', () async {
      expect(day.paid, hasLength(8));
      final PosShift z = await day.closeDay(
        cashOut: bazaar,
        bankTerminal: day.bankSlip(),
      );
      expect(z.summary!.batchWriteoffs.count, 1);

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
      final Map<String, Object?> total = asList(yields['days']).single;
      expect(n(total['produced']), 20);
      expect(n(total['sold']), bowls);
      expect(n(total['written_off']), 3);
      expect(n(total['left']), 0);
      expect(n(total['variance']), -2, reason: 'two bowls past the 12 written');
      final Map<int, Map<String, Object?>> pots = <int, Map<String, Object?>>{
        for (final Map<String, Object?> b in asList(yields['batches']))
          n(b['id']).toInt(): b,
      };
      expect(pots.keys, <int>[kazan1, kazan2]);
      expect(
        <num>[n(pots[kazan1]!['sold']), n(pots[kazan1]!['written_off'])],
        <num>[14, 0],
      );
      expect(
        <num>[n(pots[kazan2]!['sold']), n(pots[kazan2]!['written_off'])],
        <num>[5, 3],
      );
    });
  });
}
