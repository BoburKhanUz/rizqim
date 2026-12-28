import 'dart:async';
import 'dart:convert';

import 'package:courier_data/courier_data.dart';
import 'package:courier_data/testing.dart';
import 'package:dio/dio.dart' show RequestOptions;
import 'package:test/test.dart';

import 'support/world.dart';

/// The courier's cash account and earnings: the new fixtures, what the store keeps, and the fake server's rules.
void main() {
  final CourierFixtures fixtures = CourierFixtures();

  CashSummary cashOf(String balance, String held, String limit) =>
      CashSummary(balance: balance, held: held, limit: limit);

  /// A phone at work whose store keeps the cash.
  World cashWorld({
    String limit = '0.00',
    Json settings = const <String, Object?>{},
  }) {
    final World w = World();
    w.server.keepCash(sardor, limit: limit);
    w.server.couriers[sardor]!.settings.addAll(settings);
    addTearDown(w.close);
    return w;
  }

  /// An order of 85 000 so'm with 10 000 so'm for the delivery, whatever the fixtures hold.
  FakeDelivery add(
    World w, {
    int courierId = sardor,
    String state = 'accepted',
    bool cash = true,
  }) => w.server.addDelivery(
    courierId: courierId,
    state: state,
    cash: cash,
    cashToCollect: '85000.00',
    deliveryFee: '10000.00',
  );

  FakeCash account(World w) => w.server.couriers[sardor]!.cash!;

  Future<ActionOutcome?> word(World w, Future<QueuedAction> action) async {
    final ActionOutcome? o = await w.store.settled(await action);
    await w.idle();
    return o;
  }

  group('the fixtures', () {
    // Read against the file itself: which sums it holds is the contract's business
    test('the account', () {
      final Json j = fixtures.data('courier.cash');
      final List<Json> lines = (j['entries']! as List<Object?>).cast<Json>();
      final CashAccountPage p = CashAccountPage.fromJson(j);
      expect(p.summary.balance, j['balance']);
      expect(p.summary.held, j['held']);
      expect(p.summary.limit, j['limit']);
      expect(p.maxPayout, j['max_payout']);
      expect(p.nextCursor, j['next_cursor']);
      expect(p.entries, hasLength(lines.length));
      for (final (int i, CashEntry e) in p.entries.indexed) {
        expect(e.uuid, lines[i]['uuid']);
        expect(e.typeCode, lines[i]['type']);
        expect(e.type, isNot(CashEntryType.unknown), reason: e.typeCode);
        expect(e.amount, lines[i]['amount']);
        expect(e.balanceAfter, lines[i]['balance_after']);
        expect(e.orderCode, lines[i]['order_code']);
        expect(e.note, lines[i]['note']);
        expect(e.createdAt, DateTime.parse('${lines[i]['created_at']}'));
        expect(e.createdAt, isNotNull);
        // Rule 16: every line starts from the one before it
        if (i + 1 < p.entries.length) {
          expect(
            tiyinOf(e.balanceAfter),
            tiyinOf(p.entries[i + 1].balanceAfter) + tiyinOf(e.amount),
          );
        }
      }
    });

    test('a type of a newer server is kept with its sum and time', () {
      final Json line =
          (fixtures.data('courier.cash')['entries']! as List<Object?>).first!
              as Json;
      final CashEntry e = CashEntry.fromJson(<String, Object?>{
        ...line,
        'type': 'bonus',
      });
      expect(e.type, CashEntryType.unknown);
      expect(e.typeCode, 'bonus');
      expect(e.amount, line['amount']);
      expect(e.createdAt, isNotNull);
    });

    test('the earnings', () {
      final Json j = fixtures.data('courier.earnings');
      final List<Json> days = (j['days']! as List<Object?>).cast<Json>();
      final Earnings e = Earnings.fromJson(j);
      expect(e.total, j['total']);
      expect(e.deliveries, j['deliveries']);
      expect(e.cashCollected, j['cash_collected']);
      expect(
        e.days.map((EarningsDay d) => (d.date, d.deliveries, d.amount)),
        days.map((Json d) => (d['date'], d['deliveries'], d['amount'])),
      );
      expect(
        e.days.fold<int>(0, (int n, EarningsDay d) => n + tiyinOf(d.amount)),
        tiyinOf(e.total),
      );
    });

    test('a due order, the refusal and the event', () {
      final Delivery d = Delivery.fromJson(
        fixtures.data('courier.delivery.cash_due'),
      );
      expect(tiyinOf(d.payment.dueAtPickup), greaterThan(0));
      expect(
        dueAtPickup(
          d,
          cash: cashOf('0.00', '0.00', '0.00'),
          payMode: PayMode.none,
        ),
        tiyinOf(d.payment.dueAtPickup),
      );
      final SyncResult r = SyncResponse.fromJson(
        fixtures.data('courier.sync.result.rejected.cash_limit'),
      ).results.single;
      expect(r.reason, SyncRejectReason.cashLimit);
      expect(tiyinOf('${r.data!['due']}'), greaterThan(0));
      expect(r.delivery!.state, DeliveryState.accepted);
      expect(r.delivery!.payment.dueAtPickup, r.data!['due']);
      expect(
        CourierLiveEvent.parse(
          'courier.cash_changed',
          fixtures.fixture('event.courier_cash_changed')['data']! as Json,
        ),
        isA<CashChangedEvent>(),
      );
    });

    test('no value of any answer can break the reading', () {
      const List<Object?> odd = <Object?>[
        null, 'zzz', -1, 1.5, true, <Object?>[1], <String, Object?>{'x': 1}, //
      ];
      for (final (String name, void Function(Json) parse)
          in <(String, void Function(Json))>[
            ('courier.cash', CashAccountPage.fromJson),
            ('courier.earnings', Earnings.fromJson),
          ]) {
        void walk(Json root, Object? node) {
          final Iterable<Object> keys = switch (node) {
            final Map<String, Object?> m => m.keys.toList(),
            final List<Object?> l => List<int>.generate(l.length, (int i) => i),
            _ => const <Object>[],
          };
          for (final Object k in keys) {
            final dynamic at = node;
            final Object? was = at[k] as Object?;
            for (final Object? o in odd) {
              at[k] = o;
              parse(jsonDecode(jsonEncode(root)) as Json);
            }
            at[k] = was;
            walk(root, was);
          }
        }

        final Json j = fixtures.data(name);
        walk(j, j);
        parse(<String, Object?>{});
      }
    });
  });

  test('sums are whole tiyin', () {
    for (final (String text, int tiyin) in <(String, int)>[
      ('85000.00', 8500000),
      ('-15000.00', -1500000),
      ('0.05', 5),
      ('-0.05', -5),
      ('12', 1200),
      ('12.5', 1250),
      ('9999999999.99', 999999999999),
    ]) {
      expect(tiyinOf(text), tiyin, reason: text);
      expect(tiyinOf(amountOf(tiyin)), tiyin, reason: text);
    }
    expect(amountOf(-5), '-0.05');
    expect(amountOf(8500000), '85000.00');
    for (final String? bad in <String?>[null, '', 'abc', '1,5', '--1']) {
      expect(tiyinOf(bad), 0, reason: '$bad');
    }
  });

  group('what is due at the pick-up', () {
    Delivery order({
      String state = 'accepted',
      String due = '0.00',
      String collect = '85000.00',
    }) {
      final Json j = fixtures.data('courier.delivery.accepted');
      j['state'] = state;
      (j['payment']! as Json)
        ..['due_at_pickup'] = due
        ..['delivery_fee'] = '10000.00'
        ..['cash_to_collect'] = collect;
      return Delivery.fromJson(j);
    }

    int due(
      Delivery d, {
      String balance = '0.00',
      String held = '0.00',
      String limit = '0.00',
      PayMode mode = PayMode.none,
      int waiting = 0,
    }) => dueAtPickup(
      d,
      cash: cashOf(balance, held, limit),
      payMode: mode,
      waiting: waiting,
    );

    test('the server\'s figure stands when nothing waits', () {
      expect(due(order(due: '85000.00')), 8500000);
      expect(due(order()), 0);
      // The server asks nothing although the numbers say so: the owner delivers, or the food is theirs already
      expect(due(order(), waiting: 100), 0);
    });

    test('food picked up offline uses up the limit first', () {
      final Delivery d = order();
      expect(due(d, limit: '200000.00', waiting: 8500000), 0);
      expect(due(d, limit: '100000.00', waiting: 8500000), 7000000);
      expect(due(order(due: '10000.00'), waiting: 8500000), 9500000);
    });

    test('nothing once the food is theirs, or without cash to collect', () {
      for (final String s in <String>['picked_up', 'at_customer', 'failed']) {
        expect(
          due(order(state: s, due: '85000.00')),
          0,
          reason: s,
        );
      }
      expect(due(order(collect: '0.00', due: '1.00')), 0);
    });

    test('the pay taken out of the cash is not asked for', () {
      expect(cashWorth(order(), PayMode.none), 8500000);
      expect(cashWorth(order(), PayMode.deliveryFee), 7500000);
      expect(cashWorth(order(collect: '5000.00'), PayMode.deliveryFee), 0);
    });
  });

  group('the store', () {
    test(
      'no cash is kept: nothing is shown, the pages are not missed',
      () async {
        final World w = World();
        addTearDown(w.close);
        final FakeDelivery d = add(w);
        await w.start();
        expect(w.store.cash, isNull);
        expect(w.store.cashAsOf, isNull);
        expect(w.store.cashDue(d.uuid), isNull);
        // 501 today
        expect(await w.store.loadCash(), isFalse);
        expect(await w.store.loadEarnings(), isNull);
        expect(w.store.unanswered, isNull);
        expect(w.store.refreshError, isNull);
        expect(
          (await word(w, w.store.pickedUp(d.uuid)))!.statusCode,
          'applied',
        );
      },
    );

    test('any other failure of the pages is told', () async {
      final World w = cashWorld();
      await w.start();
      w.server.fault('/courier/cash', kind: FaultKind.status);
      await expectLater(w.store.loadCash(), failure(ApiFailure.server));
      w.server.fault('/courier/earnings');
      await expectLater(w.store.loadEarnings(), failure(ApiFailure.network));
    });

    test(
      'pay first: refused with the sum, paid, picked up, delivered',
      () async {
        final World w = cashWorld();
        final FakeDelivery d = add(w);
        await w.start();
        expect(w.store.cash!.balance, '0.00');
        expect(w.store.cashDue(d.uuid), '85000.00');

        final ActionOutcome refused = (await word(
          w,
          w.store.pickedUp(d.uuid),
        ))!;
        expect(refused.reason, SyncRejectReason.cashLimit);
        expect(refused.data!['due'], '85000.00');
        expect(w.store.delivery(d.uuid)!.state, DeliveryState.accepted);
        expect(w.store.issues, hasLength(1));
        // Read again and still not paid: the word stays
        await w.store.refresh();
        expect(w.store.issues, hasLength(1));
        expect(w.store.cashDue(d.uuid), '85000.00');

        w.server.receiveCash(sardor, '85000.00');
        w.store.onPush('cash_received');
        await w.idle();
        expect(w.store.cash!.balance, '-85000.00');
        expect(w.store.cashDue(d.uuid), isNull);
        expect(w.store.issues, isEmpty, reason: 'answered by the payment');

        expect(
          (await word(w, w.store.pickedUp(d.uuid)))!.statusCode,
          'applied',
        );
        await w.store.refresh();
        expect(w.store.cash!.held, '85000.00');
        await word(w, w.store.arrived(d.uuid));
        expect(
          (await word(
            w,
            w.store.delivered(d.uuid, cashCollected: true),
          ))!.statusCode,
          'applied',
        );
        await w.store.refresh();
        expect(w.store.cash!.balance, '0.00');
        expect(w.store.cash!.held, '0.00');
        expect(w.server.violations, isEmpty);
      },
    );

    test('a part was paid: the rest is asked for', () async {
      final World w = cashWorld();
      final FakeDelivery d = add(w);
      await w.start();
      await word(w, w.store.pickedUp(d.uuid));
      w.server.receiveCash(sardor, '50000.00');
      await w.store.refresh();
      expect(w.store.cashDue(d.uuid), '35000.00');
      expect(w.store.issues, hasLength(1));
    });

    test('`courier.cash_changed` reads the list and `me` again', () async {
      final World w = cashWorld()..withLive = true;
      final FakeDelivery d = add(w);
      await w.start();
      final int me = w.requests('/courier/me').length;
      final int lists = w.requests('/courier/deliveries').length;
      w.server.receiveCash(sardor, '85000.00');
      await w.idle();
      expect(w.live.delivered.last, isA<CashChangedEvent>());
      expect(w.requests('/courier/me').length, me + 1);
      expect(w.requests('/courier/deliveries').length, lists + 1);
      expect(w.store.cash!.balance, '-85000.00');
      expect(w.store.cashDue(d.uuid), isNull);
    });

    for (final String event in <String>['cash_received', 'cash_paid_out']) {
      test('a push $event reads `me`, in the background too', () async {
        final World w = cashWorld();
        await w.start();
        w.server.bookCash(sardor, 'adjustment', '-20000.00');
        w.store.setForeground(false);
        w.store.onPush(event);
        await w.idle();
        expect(w.store.cash!.balance, '-20000.00');
      });
    }

    test('offline: the last known numbers with their time, after a restart '
        'too', () async {
      final World w = cashWorld(limit: '100000.00');
      final FakeDelivery d = add(w);
      final FakeDelivery e = add(w);
      w.server.bookCash(sardor, 'collected', '40000.00');
      await w.start();
      final DateTime read = w.server.now;
      expect(w.store.cashAsOf, read);
      expect(w.store.cashDue(d.uuid), '25000.00');
      expect(w.store.cashDue(e.uuid), '25000.00');

      w.server.offline = true;
      w.pass(const Duration(hours: 3));
      await w.store.refresh();
      expect(w.store.cash!.balance, '40000.00');
      expect(w.store.cashAsOf, read, reason: 'not newer than the last answer');

      await w.restart();
      expect(w.store.cash!.balance, '40000.00');
      expect(w.store.cashAsOf, read);
      expect(w.store.cashDue(d.uuid), '25000.00');

      // Taken without a connection: nobody refuses, and the next one costs more
      await w.store.pickedUp(d.uuid);
      expect(w.store.cashDue(d.uuid), isNull);
      expect(w.store.cashDue(e.uuid), '110000.00');

      w.server.offline = false;
      await w.store.refresh();
      await w.idle();
      await w.store.refresh();
      expect(w.store.delivery(d.uuid)!.state, DeliveryState.pickedUp);
      expect(w.store.issues, isEmpty);
      expect(account(w).overLimit, <String>[d.uuid]);
      // The server says the same
      expect(w.store.cashDue(e.uuid), '110000.00');
      expect(w.store.confirmed(e.uuid)!.payment.dueAtPickup, '110000.00');
    });

    test('numbers that were found unchanged are as new as the check', () async {
      final World w = cashWorld();
      await w.start();
      w.pass(const Duration(minutes: 20));
      await w.store.refresh();
      expect(w.store.cashAsOf, w.server.now);
    });

    test('the lines come by pages, twice pressed is once', () async {
      final World w = cashWorld();
      w.server.cashPageSize = 3;
      for (var i = 1; i <= 7; i++) {
        w.server.bookCash(sardor, 'collected', '$i.00');
      }
      await w.start();
      expect(await w.store.loadCash(), isTrue);
      expect(w.store.cashEntries.map((CashEntry e) => e.amount), <String>[
        '7.00', '6.00', '5.00', //
      ]);
      expect(w.store.cashHasMore, isTrue);
      await Future.wait(<Future<void>>[
        w.store.loadMoreCash(),
        w.store.loadMoreCash(),
      ]);
      expect(w.store.cashEntries, hasLength(6));
      await w.store.loadMoreCash();
      expect(w.store.cashEntries, hasLength(7));
      expect(w.store.cashHasMore, isFalse);
      await w.store.loadMoreCash();
      expect(w.store.cashEntries, hasLength(7));
      // From the top again
      await w.store.loadCash();
      expect(w.store.cashEntries, hasLength(3));
    });

    test('the page brings newer numbers: the orders are read again', () async {
      final World w = cashWorld();
      final FakeDelivery d = add(w);
      await w.start();
      w.server.receiveCash(sardor, '85000.00');
      expect(w.store.cashDue(d.uuid), '85000.00');
      await w.store.loadCash();
      await w.idle();
      expect(w.store.cash!.balance, '-85000.00');
      expect(w.store.cashDue(d.uuid), isNull);
    });

    test('an old answer of the page does not undo a newer `me`', () async {
      final World w = cashWorld();
      await w.start();
      final Completer<void> gate = Completer<void>();
      w.server.fault('/courier/cash', kind: FaultKind.stale, gate: gate);
      final Future<bool> old = w.store.loadCash();
      await w.until(() => w.requests('/courier/cash').isNotEmpty);
      w.server.bookCash(sardor, 'collected', '10000.00');
      await w.store.refresh();
      expect(w.store.cash!.balance, '10000.00');
      gate.complete();
      await old;
      expect(w.store.cash!.balance, '10000.00');
    });

    test('it goes with the session, and from the disk', () async {
      final World w = cashWorld();
      w.server.bookCash(sardor, 'collected', '77777.00');
      await w.start();
      await w.store.loadCash();
      await w.idle();
      expect(w.disk.everything, contains('77777.00'));
      await w.signOut();
      await w.idle();
      expect(w.store.cash, isNull);
      expect(w.store.cashEntries, isEmpty);
      expect(w.disk.everything, isNot(contains('77777.00')));
      // The next one sees their own
      w.server.keepCash(botir);
      await w.signIn(botir);
      expect(w.store.cash!.balance, '0.00');
    });

    test('the server stops keeping cash: nothing is left of it', () async {
      final World w = cashWorld();
      w.server.bookCash(sardor, 'collected', '10000.00');
      final FakeDelivery d = add(w);
      await w.start();
      await w.store.loadCash();
      w.server.couriers[sardor]!.cash = null;
      w.server.markChanged();
      await w.store.refresh();
      expect(w.store.cash, isNull);
      expect(w.store.cashEntries, isEmpty);
      expect(w.store.cashDue(d.uuid), isNull);
    });

    test('the end of the shift: `block` stops it, `warn` does not', () async {
      final World w = cashWorld(
        settings: <String, Object?>{'end_shift_with_cash': 'block'},
      );
      w.server.bookCash(sardor, 'collected', '85000.00');
      await w.start();
      await expectLater(
        w.store.endShift(),
        throwsA(
          isA<CourierApiException>()
              .having(
                (CourierApiException e) => e.reason,
                'reason',
                RefusalReason.cashInHand,
              )
              .having(
                (CourierApiException e) => e.balance,
                'balance',
                '85000.00',
              ),
        ),
      );
      expect(w.store.onShift, isTrue);
      w.server.receiveCash(sardor, '85000.00');
      await w.store.endShift();
      expect(w.store.onShift, isFalse);
    });

    test('earnings: by day, the days asked for, the shift', () async {
      final World w = cashWorld(
        limit: '1000000.00',
        settings: <String, Object?>{'pay_mode': 'per_delivery'},
      );
      await w.start();
      Future<void> deliver() async {
        final FakeDelivery d = add(w);
        await w.store.refresh();
        await word(w, w.store.pickedUp(d.uuid));
        await word(w, w.store.arrived(d.uuid));
        await word(w, w.store.delivered(d.uuid, cashCollected: true));
        expect(w.store.earnedWith(d.uuid), '15000.00');
      }

      await deliver();
      w.server.endShift(sardor);
      w.pass(const Duration(days: 1));
      w.openShift(sardor);
      w.server.markChanged();
      await w.store.refresh();
      expect((await w.store.loadShiftEarnings())!.deliveries, 0);
      await deliver();
      await deliver();

      final Earnings all = (await w.store.loadEarnings())!;
      expect(all.total, '45000.00');
      expect(all.deliveries, 3);
      expect(all.cashCollected, '255000.00');
      expect(
        all.days.map((EarningsDay d) => '${d.date} ${d.deliveries}'),
        <String>['2027-01-15 1', '2027-01-16 2'],
      );
      final Earnings one = (await w.store.loadEarnings(
        from: '2027-01-15',
        to: '2027-01-15',
      ))!;
      expect(one.total, '15000.00');
      final ShiftEarnings shift = (await w.store.loadShiftEarnings())!;
      expect(shift.total, '30000.00');
      expect(shift.deliveries, 2);
      await expectLater(
        w.store.loadEarnings(from: '2026-10-01', to: '2027-01-15'),
        failure(ApiFailure.refused),
      );
      w.server.endShift(sardor);
      await w.store.refresh(unconditional: true);
      expect(await w.store.loadShiftEarnings(), isNull);
    });

    test('the pay is kept out of the cash', () async {
      final World w = cashWorld(
        settings: <String, Object?>{'pay_mode': 'delivery_fee'},
      );
      final FakeDelivery d = add(w);
      final FakeDelivery online = add(w, cash: false);
      await w.start();
      expect(w.store.cashDue(d.uuid), '75000.00');
      expect(w.store.cashDue(online.uuid), isNull);
      w.server.receiveCash(sardor, '75000.00');
      for (final FakeDelivery x in <FakeDelivery>[d, online]) {
        await word(w, w.store.pickedUp(x.uuid));
        await word(w, w.store.arrived(x.uuid));
        await word(w, w.store.delivered(x.uuid, cashCollected: x == d));
        expect(w.store.earnedWith(x.uuid), '10000.00');
      }
      await w.store.refresh();
      // Paid online: the store owes the courier for it
      expect(w.store.cash!.balance, '-10000.00');
      w.server.payOutCash(sardor, '10000.00');
      await w.store.loadCash();
      expect(w.store.cashEntries.map((CashEntry e) => e.type), <CashEntryType>[
        CashEntryType.payout,
        CashEntryType.feeKept,
        CashEntryType.feeKept,
        CashEntryType.collected,
        CashEntryType.handover,
      ]);
      expect(w.store.cash!.balance, '0.00');
    });

    test(
      'a hand-over on the way: the next courier pays before taking it',
      () async {
        final World w = cashWorld();
        w.server.keepCash(botir, limit: '85000.00');
        w.openShift(botir, onDevice: 'other');
        final FakeDelivery d = add(w, courierId: botir, state: 'picked_up');
        w.server.reassign(d.uuid, sardor);
        await w.start();
        expect(w.store.cashDue(d.uuid), '85000.00');
        expect(
          (await word(w, w.store.pickedUp(d.uuid)))!.reason,
          SyncRejectReason.cashLimit,
        );
        expect(w.store.delivery(d.uuid)!.flags.handoverPending, isTrue);
        expect(d.heldBy, botir);
        w.server.receiveCash(sardor, '85000.00');
        expect(
          (await word(w, w.store.pickedUp(d.uuid)))!.statusCode,
          'applied',
        );
        expect(d.heldBy, sardor);
      },
    );

    test('food that never came back is paid for', () async {
      final World w = cashWorld(limit: '100000.00');
      final FakeDelivery d = add(w, state: 'picked_up');
      w.server.cancel(d.uuid);
      await w.start();
      expect(w.store.cash!.held, '85000.00');
      w.server.foodBack(d.uuid, lost: true);
      await w.store.refresh();
      expect(w.store.cash!.held, '0.00');
      expect(w.store.cash!.balance, '85000.00');
    });
  });

  test('the fake answers in the shape of the fixtures', () async {
    final World w = cashWorld(
      limit: '500000.00',
      settings: <String, Object?>{'pay_mode': 'per_delivery'},
    );
    final FakeDelivery d = add(w, state: 'at_customer');
    await w.start();
    await word(w, w.store.delivered(d.uuid, cashCollected: true));
    Set<String> keys(Object? v) => (v! as Json).keys.toSet();
    Object? first(Object? v) => (v! as List<Object?>).first;
    Future<Json> body(String path) async =>
        ((await w.client.dio.get<Object?>('/v1/courier/$path')).data!
                as Json)['data']!
            as Json;
    final Json cash = await body('cash');
    final Json frozenCash = fixtures.data('courier.cash');
    expect(keys(cash), keys(frozenCash));
    expect(keys(first(cash['entries'])), keys(first(frozenCash['entries'])));
    // A line names its order by code and `uuid` together, or neither, as every line of the fixture does
    for (final Object? line in <Object?>[
      ...cash['entries']! as List<Object?>,
      ...frozenCash['entries']! as List<Object?>,
    ]) {
      final Json l = line! as Json;
      expect(l['order_uuid'] == null, l['order_code'] == null);
    }
    final Json collected = first(cash['entries'])! as Json;
    expect(collected['type'], 'collected');
    expect(collected['order_uuid'], d.json['order_uuid']);
    expect(collected['order_uuid'], isNotNull);
    final Json earned = await body('earnings');
    final Json frozenEarned = fixtures.data('courier.earnings');
    expect(keys(earned), keys(frozenEarned));
    expect(keys(first(earned['days'])), keys(first(frozenEarned['days'])));
    final Json me = await body('me');
    expect(
      keys(me['cash']),
      keys(fixtures.data('courier.me.tracking')['cash']),
    );
  });

  test('the staff\'s own limits: nobody pays more than there is', () async {
    final World w = cashWorld(limit: '100000.00');
    await w.start();
    add(w, state: 'picked_up');
    add(w);
    expect(
      () => w.server.receiveCash(sardor, '170001.00'),
      throwsA(isA<StateError>()),
    );
    w.server.receiveCash(sardor, '170000.00');
    // Of what was paid in, the food in hand is not given back
    expect(account(w).maxPayout(8500000), 17000000);
    expect(
      () => w.server.payOutCash(sardor, '170001.00'),
      throwsA(isA<StateError>()),
    );
  });

  test('the requests are the frozen ones', () async {
    final World w = cashWorld();
    await w.start();
    await w.store.loadCash();
    await w.store.loadEarnings(from: '2027-01-01', to: '2027-01-15');
    for (final String name in <String>['courier.cash', 'courier.earnings']) {
      final Json frozen = fixtures.fixture(name)['request']! as Json;
      final RequestOptions sent = w
          .requests((frozen['path']! as String).replaceFirst('/api', ''))
          .single;
      expect(sent.method, frozen['method']);
      expect(sent.queryParameters, <String, Object?>{
        for (final MapEntry<String, Object?> q
            in (frozen['query']! as Json).entries)
          if (q.value != null) q.key: q.value,
      });
    }
  });
}
