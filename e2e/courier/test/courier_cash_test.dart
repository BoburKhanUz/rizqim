import 'package:courier_data/courier_data.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:test/test.dart';

import 'support/stack.dart';

/// The couriers' cash (docs/PHASE7_K2_PLAN.md) from the customer's door to the drawer: the courier app's data layer, a
/// till with its own (`pos_data`), the panel's routes and the server's books. What the courier's phone alone meets (the
/// limit offline, a lost answer to it, an order given on) is in `courier/tool/server-check.sh`.
void main() {
  late RealCheckServer server;
  late CheckRun run;
  late Office office;
  late CheckCourier sardor;
  late String owner;

  setUpAll(() async => server = await RealCheckServer.start());
  tearDownAll(() => server.stop());

  setUp(() {
    run = CheckRun(server);
    addTearDown(run.close);
  });

  /// A new store with these settings, its owner, and Sardor in it.
  Future<void> storeWith(Json settings) async {
    final int store = await server.store(settings);
    office = Office(server, store);
    sardor = await server.courier(store, 'Sardor');
    owner =
        (await server.staff('person', <String, Object?>{
              'store': store,
              'role': 'owner',
              'name': 'Egasi',
            }))['token']!
            as String;
  }

  Future<Till> till() async {
    final Till t = await Till.open(server, office.store);
    addTearDown(t.close);
    return t;
  }

  /// An order of 50 000 so'm that Sardor has accepted.
  Future<String> accepted(
    CheckPhone phone, {
    bool cash = true,
    String fee = '0.00',
  }) async {
    final String d = await server.give(sardor, cash: cash, fee: fee);
    await phone.refresh();
    await phone.store.accept(d);
    await phone.idle();
    return d;
  }

  Future<void> deliver(CheckPhone phone, String d, {bool cash = true}) async {
    await run.applied(phone, phone.store.arrived(d));
    await run.applied(phone, phone.store.delivered(d, cashCollected: cash));
  }

  /// `balance held`, as the panel shows them.
  Future<String> account() async {
    final Json a = (await office.cashOf(sardor))!;
    return '${a['balance']} ${a['held']}';
  }

  Matcher refused<T extends PosException>(String reason, [String? max]) =>
      throwsA(
        isA<T>()
            .having((T e) => e.reason, 'reason', reason)
            .having((T e) => e.data['max'], 'max', max),
      );

  test('limit 0: he pays at the till, leaves, delivers; the drawer is exact, '
      'and the Z', () async {
    await storeWith(const <String, Object?>{
      'cash_limit': '0.00',
      'pay_mode': 'per_delivery',
      'pay_amount': '12000.00',
      'end_shift_with_cash': 'block',
    });
    final Till kassa = await till();
    expect(kassa.takesCouriersCash, isTrue);
    await kassa.openShift(100000);
    final CheckPhone phone = await run.onShift(sardor, live: reverb);
    final CourierStore app = phone.store;
    await until('live', () => app.isLive);
    final String d = await accepted(phone);

    final ActionOutcome no = await run.rejected(
      phone,
      app.pickedUp(d),
      SyncRejectReason.cashLimit,
    );
    expect(no.data!['due'], orderTotal);
    final PosCourierAccount asked = await kassa.accountOf(sardor);
    expect(asked.dueOrders.single.due, const PosMoney.som(50000));
    expect(asked.maxReceivable, const PosMoney.som(50000));
    await expectLater(
      kassa.receive(sardor, 50001),
      refused<PosRejected>('exceeds_due', orderTotal),
    );
    final PosCourierHandover paid = await kassa.receive(sardor, 50000);
    expect(paid.balance, const PosMoney.som(-50000));
    // The phone hears of it by itself
    await until('nothing is due', () => app.cashDue(d) == null);
    expect(app.cash!.balance, '-50000.00');
    await run.applied(phone, app.pickedUp(d));
    expect(
      (await kassa.pos.courierCash.ofShift(kassa.shift)).prepaidUndelivered,
      const PosMoney.som(50000),
    );
    await deliver(phone, d);
    await phone.refresh();
    expect((app.cash!.balance, app.cash!.held), ('0.00', '0.00'));
    final Earnings earned = (await app.loadEarnings())!;
    expect((earned.total, earned.cashCollected), ('12000.00', orderTotal));
    expect((await app.endShift()).isOpen, isFalse);

    // The till's own money beside it: the couriers' is told apart, the drawer holds both
    await kassa.pos.shifts.cashMovement(
      kassa.shift,
      type: PosCashMovementType.cashOut,
      category: 'supplies',
      amount: const PosMoney.som(20000),
    );
    void exact(PosShiftReport r) {
      expect(r.expectedCash, const PosMoney.som(130000));
      expect(r.cash.cashIn, const PosMoney.som(50000));
      expect(r.cash.cashOut, const PosMoney.som(20000));
      expect(r.received, PosMoney.zero, reason: 'it is no sale');
      final PosCashMovement m = r.movements.singleWhere(
        (PosCashMovement m) => m.category == 'courier',
      );
      expect((m.uuid, m.type), (paid.cashMovementUuid, 'cash_in'));
      expect(m.amount, const PosMoney.som(50000));
      expect(m.employee!.id, sardor.id);
    }

    exact(await kassa.x());
    Future<void> apart() async {
      final PosShiftCourierCash c = await kassa.pos.courierCash.ofShift(
        kassa.shift,
      );
      expect(
        (c.received, c.paidOut),
        (const PosMoney.som(50000), PosMoney.zero),
      );
      expect(c.prepaidUndelivered, PosMoney.zero);
      expect(c.outstanding, isEmpty);
    }

    await apart();
    final PosShift z = await kassa.z(130);
    expect(z.difference, PosMoney.zero);
    exact(z.summary!);
    await apart();

    // The next order is paid for in the next shift: the closed one takes nothing more
    await app.startShift(notificationsEnabled: true);
    await accepted(phone);
    await expectLater(
      kassa.receive(sardor, 50000),
      refused<PosConflict>('shift_closed'),
    );
    final String closed = kassa.shift;
    await kassa.openShift(0);
    await kassa.receive(sardor, 50000);
    expect((await kassa.x()).expectedCash, const PosMoney.som(50000));
    exact((await kassa.pos.shifts.get(closed)).summary!);

    final Books books = await office.books();
    expect(books.linesOf(sardor), <String>[
      'handover -50000.00',
      'collected 50000.00',
      'handover -50000.00',
    ]);
    expect(books.handovers, <String>['in till 50000.00', 'in till 50000.00']);
    expect((books.movements, books.unpaired), (2, 0));
  });

  test('without a till (I-16): he collects within the limit and hands over to '
      'the manager in two parts; food nobody took is paid back', () async {
    await storeWith(const <String, Object?>{'cash_limit': '100000.00'});
    final CheckPhone phone = await run.onShift(sardor, live: reverb);
    final CourierStore app = phone.store;
    await until('live', () => app.isLive);
    for (var i = 0; i < 2; i++) {
      final String d = await accepted(phone);
      await run.applied(phone, app.pickedUp(d));
      await deliver(phone, d);
    }
    expect(await account(), '100000.00 0.00');
    final String third = await accepted(phone);
    await run.rejected(phone, app.pickedUp(third), SyncRejectReason.cashLimit);

    await server.receiveCash(sardor, '30000.00');
    await until('the phone hears', () => app.cash!.balance == '70000.00');
    expect(app.cashDue(third), '20000.00');
    await server.receiveCash(sardor, '70000.00');
    await until('nothing is due', () => app.cashDue(third) == null);
    expect(app.cash!.balance, '0.00');

    // The next one is paid for in advance, and the customer does not open
    await server.receiveCash(sardor, orderTotal);
    await run.applied(phone, app.pickedUp(third));
    await run.applied(phone, app.arrived(third));
    await server.pass(third, const Duration(minutes: 10));
    await run.applied(
      phone,
      app.failed(third, reason: 'absent', callAttempts: 2),
    );
    await server.pass(third, const Duration(minutes: 30));
    await run.applied(phone, app.returned(third));
    expect(await account(), '-50000.00 50000.00');
    await server.foodBack(third);
    await server.payOutCash(sardor, orderTotal);
    expect(await account(), '0.00 0.00');

    final Books books = await office.books();
    expect(books.handovers, <String>[
      'in staff 30000.00',
      'in staff 70000.00',
      'in staff 50000.00',
      'out staff 50000.00',
    ]);
    expect((books.shifts, books.movements), (0, 0));
  });

  test('without a till: the manager takes the money with the button in '
      'Telegram, once, and he leaves with the food', () async {
    await storeWith(const <String, Object?>{'cash_limit': '0.00'});
    final Telegram telegram = Telegram(server);
    final int manager = server.stores[office.store]!['telegram_id']! as int;
    final CheckPhone phone = await run.onShift(sardor, live: reverb);
    final CourierStore app = phone.store;
    await until('live', () => app.isLive);
    final String d = await accepted(phone);
    final String code = 'Buyurtma: #${app.delivery(d)!.orderCode}.';
    expect(telegram.message(manager, code), isNull, reason: 'not asked yet');
    await run.rejected(phone, app.pickedUp(d), SyncRejectReason.cashLimit);

    // The refusal is told to who may take the money, with the sum on the button
    await until('the notice', () => telegram.message(manager, code) != null);
    final MapEntry<String, String> button = telegram
        .message(manager, code)!
        .buttons
        .entries
        .single;
    expect(button.key, "✅ Pulni oldim: 50 000 so'm");
    expect(
      (await telegram.press(sardor.telegram, button.value)).$1,
      'forbidden',
      reason: 'not by the courier',
    );
    expect(await telegram.press(manager, button.value), (
      'success',
      "50 000 so'm qabul qilindi.",
    ));
    expect(await telegram.press(manager, button.value), (
      'no_change',
      "Bu pul allaqachon qabul qilingan: 50 000 so'm.",
    ));
    final ({String text, Map<String, String> buttons}) after = telegram.message(
      manager,
      code,
    )!;
    expect(after.text, contains("Olingan pul: 50 000 so'm."));
    expect(after.buttons, isEmpty);

    // The phone hears of it by itself
    await until('nothing is due', () => app.cashDue(d) == null);
    expect(await account(), '-50000.00 0.00');
    await run.applied(phone, app.pickedUp(d));
    await deliver(phone, d);
    expect(await account(), '0.00 0.00');
    final Books books = await office.books();
    expect(books.linesOf(sardor), <String>[
      'handover -50000.00',
      'collected 50000.00',
    ]);
    expect(books.handovers, <String>['in staff 50000.00']);
    expect((books.shifts, books.movements), (0, 0));
  });

  test('food comes back: paid out at the till; food lost is a debt; an online '
      'order lost is only written down', () async {
    await storeWith(const <String, Object?>{'cash_limit': '0.00'});
    final Till kassa = await till();
    await kassa.openShift(0);
    final CheckPhone phone = await run.onShift(sardor);
    final CourierStore app = phone.store;

    Future<String> cancelledOnTheWay({bool cash = true}) async {
      final String d = await accepted(phone, cash: cash);
      if (cash) await kassa.receive(sardor, 50000);
      await run.applied(phone, app.pickedUp(d));
      await server.cancel(d);
      await phone.refresh();
      return d;
    }

    final String back = await cancelledOnTheWay();
    // Not before the store has the food
    await expectLater(
      kassa.payOut(sardor, 50000),
      refused<PosRejected>('exceeds_credit', '0.00'),
    );
    await server.foodBack(back);
    expect(
      (await kassa.accountOf(sardor)).maxPayout,
      const PosMoney.som(50000),
    );
    // More than the drawer holds: the cashier took 20 000 out meanwhile
    await kassa.pos.shifts.cashMovement(
      kassa.shift,
      type: PosCashMovementType.cashOut,
      category: 'collection',
      amount: const PosMoney.som(20000),
    );
    await expectLater(
      kassa.payOut(sardor, 50000),
      refused<PosConflict>('not_enough_cash'),
    );
    await kassa.payOut(sardor, 30000);
    expect((await kassa.x()).expectedCash, PosMoney.zero);
    await server.payOutCash(sardor, '20000.00');
    expect(await account(), '0.00 0.00');

    final String lost = await cancelledOnTheWay();
    await server.foodBack(lost, lost: true);
    // What he paid in for it is what he owes for it
    expect(await account(), '0.00 0.00');
    final ({int status, Json body}) more = await office.send(
      'PUT',
      '/v1/dispatch/cash/${sardor.id}/limit',
      body: const <String, Object?>{'cash_limit': '50000.00'},
      token: owner,
    );
    expect(more.status, 200, reason: '${more.body}');
    final String owed = await accepted(phone);
    await run.applied(phone, app.pickedUp(owed));
    await server.cancel(owed);
    await server.foodBack(owed, lost: true);
    expect(await account(), '50000.00 0.00');
    await kassa.receive(sardor, 50000);
    expect(await account(), '0.00 0.00');

    final Books before = await office.books();
    final String online = await cancelledOnTheWay(cash: false);
    await server.foodBack(online, lost: true);
    final Books books = await office.books();
    expect(books.linesOf(sardor), before.linesOf(sardor));
    expect(books.lost, before.lost + 1);
    expect(books.linesOf(sardor), <String>[
      'handover -50000.00',
      'payout 30000.00',
      'payout 20000.00',
      'handover -50000.00',
      'goods_lost 50000.00',
      'goods_lost 50000.00',
      'handover -50000.00',
    ]);
    expect(books.unpaired, 0);
    expect((await kassa.x()).expectedCash, const PosMoney.som(100000));
  });

  test('delivered after the cancel: the manager says he kept the cash; and a '
      'transfer that was no cash', () async {
    await storeWith(const <String, Object?>{'cash_limit': '100000.00'});
    final CheckPhone phone = await run.onShift(sardor);
    final CourierStore app = phone.store;
    final String d = await accepted(phone);
    await run.applied(phone, app.pickedUp(d));
    phone.line.cut = true;
    await app.arrived(d);
    await app.delivered(d, cashCollected: true);
    await phone.idle();
    await server.cancel(d);
    phone.line.cut = false;
    await phone.refresh();
    await app.syncNow();
    await phone.refresh();
    expect(app.pendingActions, isEmpty);
    // Nothing is booked by itself, and the food is still on his account
    expect(await account(), '0.00 50000.00');
    final Json issue = (await office.issues()).singleWhere(
      (Json i) => i['type'] == 'delivered',
    );
    expect(issue['reason'], 'order_canceled');
    expect(issue['decisions'], contains('cash_kept'));
    await office.call(
      'POST',
      '/v1/dispatch/issues/${issue['uuid']}/resolve',
      const <String, Object?>{'decision': 'cash_kept', 'note': null},
    );
    expect(await account(), '50000.00 0.00');

    final String other = await accepted(phone);
    await run.applied(phone, app.pickedUp(other));
    await deliver(phone, other);
    expect(await account(), '100000.00 0.00');
    Future<({int status, Json body})> transfer() => office.send(
      'POST',
      '/v1/dispatch/cash/${sardor.id}/non-cash',
      body: <String, Object?>{
        'order_uuid': server.orderOf(other),
        'note': "O'tkazma",
      },
    );
    expect((await transfer()).status, 200);
    final ({int status, Json body}) again = await transfer();
    expect(again.status, 409);
    expect((again.body['data']! as Json)['reason'], 'already_reversed');
    await phone.refresh();
    expect(app.cash!.balance, orderTotal);
    await app.loadCash();
    expect(app.cashEntries.first.type, CashEntryType.nonCash);
    await server.receiveCash(sardor, orderTotal);
    expect((await office.books()).linesOf(sardor), <String>[
      'collected 50000.00',
      'collected 50000.00',
      'non_cash -50000.00',
      'handover -50000.00',
    ]);
  });

  test('once: the till\'s answer is lost and the key comes again; two '
      'managers at once', () async {
    await storeWith(const <String, Object?>{'cash_limit': '0.00'});
    final Till kassa = await till();
    await kassa.openShift(0);
    final CheckPhone phone = await run.onShift(sardor);
    await accepted(phone);
    final String key = server.newKey();
    kassa.line.loses = '/receive';
    await expectLater(
      kassa.receive(sardor, 20000, key: key),
      throwsA(isA<PosNetworkException>()),
    );
    final PosCourierHandover paid = await kassa.receive(
      sardor,
      20000,
      key: key,
    );
    expect(paid.balance, const PosMoney.som(-20000));
    // The same key with other money is a mistake, from wherever it comes
    await expectLater(
      kassa.receive(sardor, 10000, key: key),
      throwsA(isA<PosConflict>()),
    );
    expect(
      (await office.send(
        'POST',
        '/v1/dispatch/cash/${sardor.id}/receive',
        body: const <String, Object?>{'counted_amount': '10000.00'},
        key: key,
      )).status,
      409,
    );
    expect(await account(), '-20000.00 0.00');

    final Json second = await server.staff('person', <String, Object?>{
      'store': office.store,
      'role': 'manager',
      'name': 'Ikkinchi',
    });
    final List<({int status, Json body})> both = await Future.wait(
      <Future<({int status, Json body})>>[
        for (final String? token in <String?>[null, second['token']! as String])
          office.send(
            'POST',
            '/v1/dispatch/cash/${sardor.id}/receive',
            body: const <String, Object?>{'counted_amount': '30000.00'},
            token: token,
          ),
      ],
    );
    expect(
      both.map((({int status, Json body}) r) => r.status).toList()..sort(),
      <int>[200, 422],
    );
    expect(
      (both
              .singleWhere((({int status, Json body}) r) => r.status == 422)
              .body['data']!
          as Json)['reason'],
      isIn(<String>['exceeds_due', 'nothing_to_hand_over']),
    );
    expect(await account(), '-50000.00 0.00');
    final Books books = await office.books();
    expect(books.handovers, <String>['in till 20000.00', 'in staff 30000.00']);
    expect((books.movements, books.unpaired), (1, 0));
    expect((await kassa.x()).expectedCash, const PosMoney.som(20000));
  });

  test('nobody leaves and the app is not switched off while money is open; '
      'settled, both go', () async {
    await storeWith(const <String, Object?>{'cash_limit': '100000.00'});
    final Json operator = await server.staff('operator');
    Future<({int status, Json body})> leave() =>
        office.send('DELETE', '/v1/owner/employees/${sardor.id}', token: owner);
    Future<({int status, Json body})> switchOff() => office.send(
      'PUT',
      '/v1/admin/system/feature-flags/courier_app/stores/${office.store}',
      body: const <String, Object?>{
        'active': false,
        'reason': "Restoran so'radi, kuryer yo'q",
      },
      token: operator['token']! as String,
    );
    Json data(({int status, Json body}) r) => r.body['data']! as Json;

    final CheckPhone phone = await run.onShift(sardor);
    final String d = await accepted(phone);
    await run.applied(phone, phone.store.pickedUp(d));
    // The food in his hands holds him (not the switch: its order goes on without the app)
    final ({int status, Json body}) carrying = await leave();
    expect(carrying.status, 409, reason: '${carrying.body}');
    expect(data(carrying)['reason'], 'courier_has_deliveries');
    await deliver(phone, d);

    final ({int status, Json body}) owing = await leave();
    expect(owing.status, 409);
    expect(data(owing)['reason'], 'courier_has_cash');
    expect(data(owing)['balance'], orderTotal);
    final ({int status, Json body}) on = await switchOff();
    expect(on.status, 409);
    expect(data(on)['reason'], 'courier_cash_outstanding');
    final Json one = (data(on)['couriers']! as List<Object?>).single! as Json;
    expect((one['courier_id'], one['balance']), (sardor.id, orderTotal));

    await server.receiveCash(sardor, '49999.00');
    expect((await leave()).status, 409);
    expect((await switchOff()).status, 409);
    await server.receiveCash(sardor, '1.00');
    final ({int status, Json body}) off = await switchOff();
    expect(off.status, 200, reason: '${off.body}');
    final ({int status, Json body}) left = await leave();
    expect(left.status, 200, reason: '${left.body}');
  });

  test('a store without the app works its day as before, and RIZQIM\'s ledgers '
      'are the same with it (I-18)', () async {
    /// The same day: one delivered, one cancelled on the way, one online.
    Future<List<Object?>> day(Future<void> Function(String order) carry) async {
      for (final bool cash in <bool>[true, false]) {
        await carry(await server.giveOrder(sardor, cash: cash));
      }
      final String cancelled = await server.giveOrder(sardor);
      await office.call(
        'POST',
        '/v1/orders/$cancelled/status',
        const <String, Object?>{'status': 'canceled', 'reason': 'other'},
      );
      final Books b = await office.books();
      return <Object?>[b.debt, b.wallet];
    }

    // Without the app: the courier's Mini App, and nobody asks for cash although the limit is 0
    await storeWith(const <String, Object?>{'cash_limit': '0.00'});
    await server.appOn(office.store, on: false);
    final Till kassa = await till();
    expect(kassa.takesCouriersCash, isFalse);
    await kassa.openShift(100000);
    final MiniApp mini = await MiniApp.open(server, sardor.telegram, 'Sardor');
    final List<Object?> before = await day((String order) async {
      for (final (String path, Json body) in <(String, Json)>[
        ('status', const <String, Object?>{'status': 'on_the_way'}),
        ('complete', const <String, Object?>{}),
      ]) {
        final ({int status, Json body}) r = await mini.call(
          'POST',
          '/v1/orders/$order/$path',
          body,
        );
        expect(r.status, 200, reason: '${r.body}');
      }
    });
    for (final (String method, String path) in const <(String, String)>[
      ('GET', '/v1/dispatch/cash'),
      ('POST', '/v1/dispatch/cash/1/receive'),
    ]) {
      final ({int status, Json body}) r = await office.send(method, path);
      expect(r.status, 403);
      expect((r.body['data']! as Json)['reason'], 'courier_app_off');
    }
    await expectLater(
      kassa.pos.courierCash.accounts(),
      throwsA(
        isA<PosException>().having(
          (PosException e) => e.reason,
          'reason',
          'courier_app_off',
        ),
      ),
    );
    await kassa.pos.shifts.cashMovement(
      kassa.shift,
      type: PosCashMovementType.cashIn,
      category: 'change_fund',
      amount: const PosMoney.som(10000),
    );
    expect((await kassa.x()).expectedCash, const PosMoney.som(110000));
    final PosShift z = await kassa.z(110);
    expect(z.difference, PosMoney.zero);
    final Books books = await office.books();
    expect(books.accounts, 0);
    expect(books.linesOf(sardor), isEmpty);
    expect(books.handovers, isEmpty);
    expect(books.movements, 0);

    // The same with it, its cash paid in and settled
    await storeWith(const <String, Object?>{'cash_limit': '100000.00'});
    final CheckPhone phone = await run.onShift(sardor);
    final List<Object?> after = await day((String order) async {
      await phone.refresh();
      final Delivery d = phone.store.offers.single;
      await phone.store.accept(d.uuid);
      await run.applied(phone, phone.store.pickedUp(d.uuid));
      await deliver(phone, d.uuid, cash: d.payment.isCash);
    });
    await server.receiveCash(sardor, orderTotal);
    expect((await office.books()).linesOf(sardor), hasLength(2));
    expect(before.first, isNotEmpty);
    expect(after, before);
    expect(<Object?>[
      (await office.books()).debt,
      (await office.books()).wallet,
    ], before);
  });
}
