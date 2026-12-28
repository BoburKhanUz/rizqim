import 'dart:async';

import 'package:dio/dio.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_data/testing.dart';
import 'package:test/test.dart';

import 'support/harness.dart';

/// K2-P: the couriers' cash. The shapes come from the contract's fixtures (`packages/api-spec/fixtures/courier/pos.*`);
/// the fake backend is held to the same ones.
FakeResponse answerOf(String name) {
  final Map<String, Object?> f = courierFixture(name);
  return FakeResponse(f['status']! as int, f['response']);
}

/// A fixture's `data`, an object.
Map<String, Object?> objectOf(String name) =>
    courierFixtureData(name)! as Map<String, Object?>;

/// A fixture's sum, read apart from the code under test. The till counts whole so'm.
PosMoney moneyOf(Object? v) {
  final RegExpMatch m = RegExp(r'^(-?\d+)\.00$').firstMatch(v! as String)!;
  return PosMoney.som(int.parse(m.group(1)!));
}

Map<String, Object?> requestOf(String name) =>
    courierFixture(name)['request']! as Map<String, Object?>;

Map<String, Object?> bodyOf(String name) =>
    requestOf(name)['body']! as Map<String, Object?>;

/// The answer's keys and value types, without the values.
Object? shapeOf(Object? v) => switch (v) {
  final Map<Object?, Object?> m => <String, Object?>{
    for (final MapEntry<Object?, Object?> e in m.entries)
      '${e.key}': shapeOf(e.value),
  },
  final List<Object?> l => l.map(shapeOf).toList(),
  _ => v.runtimeType.toString(),
};

void main() {
  late Harness h;
  late FakeCashierBackend backend;
  const String shiftOfFixture = '0198c0de-8888-7000-8000-000000000001';
  const String keyOfFixture = '0198c0de-0000-7000-8000-00000000a001';

  setUp(() async {
    h = Harness();
    backend = FakeCashierBackend(h.state)..seedCouriers();
    h.state.openShift();
    await h.signIn();
  });

  String shift() => h.state.shift!['uuid']! as String;

  group('against the fixtures', () {
    test('the list', () async {
      h.adapter.respond = (_) => answerOf('pos.courier_cash');
      final List<PosCourierAccount> list = await h.pos.courierCash.accounts();
      expect(h.last.method, 'GET');
      expect(h.last.uri.path, requestOf('pos.courier_cash')['path']);
      final List<Map<String, Object?>> want =
          (courierFixtureData('pos.courier_cash')! as List<Object?>)
              .cast<Map<String, Object?>>();
      expect(list, hasLength(want.length));
      for (final (int i, PosCourierAccount a) in list.indexed) {
        final Map<String, Object?> w = want[i];
        final Map<String, Object?> who = w['courier']! as Map<String, Object?>;
        expect(a.courierId, who['id']);
        expect(a.name, who['name']);
        expect(a.active, who['active']);
        expect(a.balance, moneyOf(w['balance']));
        expect(a.held, moneyOf(w['held']));
        expect(a.limit, moneyOf(w['limit']));
        expect(a.limitOwn, w['limit_own']);
        expect(a.maxReceivable, moneyOf(w['max_receivable']));
        expect(a.maxPayout, moneyOf(w['max_payout']));
        expect(
          a.dueOrders.map(
            (PosCourierDueOrder d) => (d.orderCode, d.deliveryUuid, d.due),
          ),
          (w['due_orders']! as List<Object?>).cast<Map<String, Object?>>().map(
            (Map<String, Object?> d) =>
                (d['order_code'], d['delivery_uuid'], moneyOf(d['due'])),
          ),
        );
      }
      // The fixture still holds every case: to pay before the pickup, owed by the store under an own limit, left with
      // a debt
      expect(list[0].active, isTrue);
      expect(list[0].dueOrders.single.due, greaterThan(PosMoney.zero));
      expect(list[1].balance, lessThan(PosMoney.zero));
      expect(list[1].maxPayout, greaterThan(PosMoney.zero));
      expect(list[1].limitOwn, isTrue);
      expect(list[2].active, isFalse);
      expect(list[2].balance, greaterThan(PosMoney.zero));
    });

    test('a receive: the request and the answer', () async {
      h.adapter.respond = (_) => answerOf('pos.courier_cash_receive');
      final Map<String, Object?> data = objectOf('pos.courier_cash_receive');
      final PosCourierHandover done = await h.pos.courierCash.receive(
        41,
        amount: moneyOf(bodyOf('pos.courier_cash_receive')['counted_amount']),
        shiftUuid: shiftOfFixture,
        idempotencyKey: keyOfFixture,
      );
      final Map<String, Object?> want = requestOf('pos.courier_cash_receive');
      expect(h.last.method, want['method']);
      expect(h.last.uri.path, want['path']);
      expect(h.last.headers['Idempotency-Key'], keyOfFixture);
      expect(Harness.bodyOf(h.last), want['body']);
      expect(done.uuid, data['handover_uuid']);
      expect(done.cashMovementUuid, data['cash_movement_uuid']);
      expect(done.balance, moneyOf(data['balance']));
      expect(done.balance, lessThan(PosMoney.zero), reason: 'paid in advance');
      expect(done.held, moneyOf(data['held']));
    });

    test('a payout: the request and the answer (no `held`)', () async {
      h.adapter.respond = (_) => answerOf('pos.courier_cash_payout');
      final PosCourierHandover done = await h.pos.courierCash.payout(
        42,
        amount: moneyOf(bodyOf('pos.courier_cash_payout')['amount']),
        shiftUuid: shiftOfFixture,
        idempotencyKey: keyOfFixture,
        note: bodyOf('pos.courier_cash_payout')['note']! as String,
      );
      final Map<String, Object?> want = requestOf('pos.courier_cash_payout');
      expect(h.last.uri.path, want['path']);
      expect(Harness.bodyOf(h.last), want['body']);
      final Map<String, Object?> data = objectOf('pos.courier_cash_payout');
      expect(done.balance, moneyOf(data['balance']));
      expect(data, isNot(contains('held')));
      expect(done.held, isNull);
    });

    test('the block beside a shift', () async {
      h.adapter.respond = (_) => answerOf('pos.shift_courier_cash');
      final PosShiftCourierCash block = await h.pos.courierCash.ofShift(
        shiftOfFixture,
      );
      expect(h.last.uri.path, requestOf('pos.shift_courier_cash')['path']);
      final Map<String, Object?> want = objectOf('pos.shift_courier_cash');
      expect(block.received, moneyOf(want['received']));
      expect(block.received, greaterThan(PosMoney.zero));
      expect(block.paidOut, moneyOf(want['paid_out']));
      expect(block.prepaidUndelivered, moneyOf(want['prepaid_undelivered']));
      final Map<String, Object?> debtor =
          (want['outstanding']! as List<Object?>).single!
              as Map<String, Object?>;
      expect(
        block.outstanding.single.name,
        (debtor['courier']! as Map<String, Object?>)['name'],
      );
      expect(block.outstanding.single.balance, moneyOf(debtor['balance']));
      expect(block.isEmpty, isFalse);
      expect(const PosShiftCourierCash().isEmpty, isTrue);
    });

    Future<PosException> refused(String name) async {
      h.adapter.respond = (_) => answerOf(name);
      final bool payout = name.contains('payout');
      try {
        await (payout ? h.pos.courierCash.payout : h.pos.courierCash.receive)(
          41,
          amount: const PosMoney.som(1000),
          shiftUuid: shiftOfFixture,
          idempotencyKey: keyOfFixture,
        );
      } on PosException catch (e) {
        return e;
      }
      fail('$name was not refused');
    }

    test('every refusal keeps its reason, numbers, key and words', () async {
      final PosException approval = await refused(
        'pos.courier_cash_receive.403.approval_required',
      );
      expect(approval, isA<PosApprovalRequired>());
      expect(
        (approval as PosApprovalRequired).permission,
        PosPermissions.cashInOut,
      );

      final PosException busy = await refused(
        'pos.courier_cash_receive.409.busy',
      );
      expect(busy, isA<PosConflict>());
      expect(busy.reason, PosReasons.busy);
      expect(busy.idempotencyKey, keyOfFixture);

      final PosException closed = await refused(
        'pos.courier_cash_receive.409.shift_closed',
      );
      expect(closed.reason, PosReasons.shiftClosed);
      expect(closed.message, contains('Yangi smena oching'));

      final PosException due = await refused(
        'pos.courier_cash_receive.422.exceeds_due',
      );
      expect(due.reason, PosReasons.exceedsDue);
      final Map<String, Object?> frozen =
          courierFixture(
                'pos.courier_cash_receive.422.exceeds_due',
              )['response']!
              as Map<String, Object?>;
      final Object? max = (frozen['data']! as Map<String, Object?>)['max'];
      expect(moneyOf(max), greaterThan(PosMoney.zero));
      expect(due.data['max'], max);
      expect(due.message, frozen['message']);
      expect(due.message, contains("so'm"));

      expect(
        (await refused('pos.courier_cash_receive.422.nothing_to_hand_over'))
            .reason,
        PosReasons.nothingToHandOver,
      );
      expect(
        (await refused('pos.courier_cash_receive.422.self_receive')).reason,
        PosReasons.selfReceive,
      );
      final PosException cash = await refused(
        'pos.courier_cash_payout.409.not_enough_cash',
      );
      expect(cash.reason, 'not_enough_cash');
      expect(
        cash.data['expected_cash'],
        objectOf(
          'pos.courier_cash_payout.409.not_enough_cash',
        )['expected_cash'],
      );
      expect(cash.data['expected_cash'], isNotNull);
      final PosException credit = await refused(
        'pos.courier_cash_payout.422.exceeds_credit',
      );
      expect(credit.reason, PosReasons.exceedsCredit);
      expect(
        credit.data['max'],
        objectOf('pos.courier_cash_payout.422.exceeds_credit')['max'],
      );
      expect(credit.data['max'], isNotNull);
    });
  });

  group('the fake backend answers as the fixtures', () {
    test('the list, whole', () async {
      await h.pos.courierCash.accounts();
      final FakeResponse r = h.state.handle(
        'GET',
        '/api/v1/pos/courier-cash',
        const <String, String>{},
        null,
        (h.last.headers['Authorization']! as String).substring(7),
      );
      expect(
        (r.body! as Map<String, Object?>)['data'],
        courierFixtureData('pos.courier_cash'),
      );
    });

    test('writes, the block and the refusals', () async {
      final String token = () {
        return h.adapter.requests
                .lastWhere(
                  (RequestOptions r) => r.headers['Authorization'] != null,
                )
                .headers['Authorization']!
            as String;
      }();
      await h.pos.courierCash.accounts();
      FakeResponse call(String method, String path, [Object? body]) =>
          h.state.handle(
            method,
            '/api/v1/pos/$path',
            const <String, String>{},
            body,
            (h.last.headers['Authorization'] as String? ?? token).substring(7),
          );
      void same(FakeResponse r, String name) {
        final Map<String, Object?> f = courierFixture(name);
        expect(r.status, f['status'], reason: name);
        final Map<String, Object?> want =
            f['response']! as Map<String, Object?>;
        final Map<String, Object?> got = r.body! as Map<String, Object?>;
        expect(shapeOf(got), shapeOf(want), reason: name);
        expect(got['message'], want['message'], reason: name);
        // Everything but the ids the server draws; of a refusal nothing is left out
        Map<String, Object?> told(Map<String, Object?> body) =>
            <String, Object?>{...?body['data'] as Map<String, Object?>?}
              ..removeWhere((String k, _) => k.endsWith('_uuid'));
        expect(told(got), told(want), reason: name);
      }

      Map<String, Object?> receive(String amount, {String? shiftUuid}) =>
          <String, Object?>{
            'counted_amount': amount,
            'note': null,
            'shift_uuid': shiftUuid ?? shift(),
            'approval_token': null,
          };
      Map<String, Object?> payout(String amount) => <String, Object?>{
        'amount': amount,
        'note': null,
        'shift_uuid': shift(),
        'approval_token': null,
      };

      // The sums of the frozen requests themselves
      String counted(String name) => bodyOf(name)['counted_amount']! as String;
      String paid(String name) => bodyOf(name)['amount']! as String;

      same(
        call(
          'POST',
          'courier-cash/41/receive',
          receive(counted('pos.courier_cash_receive.422.exceeds_due')),
        ),
        'pos.courier_cash_receive.422.exceeds_due',
      );
      same(
        call('POST', 'courier-cash/42/receive', receive('1000.00')),
        'pos.courier_cash_receive.422.nothing_to_hand_over',
      );
      same(
        call(
          'POST',
          'courier-cash/41/receive',
          receive('1.00', shiftUuid: 'x'),
        ),
        'pos.courier_cash_receive.409.shift_closed',
      );
      backend.courierBusy = 1;
      same(
        call(
          'POST',
          'courier-cash/41/receive',
          receive(counted('pos.courier_cash_receive')),
        ),
        'pos.courier_cash_receive.409.busy',
      );
      same(
        call(
          'POST',
          'courier-cash/42/payout',
          payout(paid('pos.courier_cash_payout.422.exceeds_credit')),
        ),
        'pos.courier_cash_payout.422.exceeds_credit',
      );
      h.state.shift!['opening_cash'] = objectOf(
        'pos.courier_cash_payout.409.not_enough_cash',
      )['expected_cash'];
      same(
        call(
          'POST',
          'courier-cash/42/payout',
          payout(paid('pos.courier_cash_payout')),
        ),
        'pos.courier_cash_payout.409.not_enough_cash',
      );
      backend.couriers.add(FakeCourier(3, 'Kamola Karimova')..balance = 100);
      same(
        call('POST', 'courier-cash/3/receive', receive('1.00')),
        'pos.courier_cash_receive.422.self_receive',
      );
      backend.couriers.removeLast();
      expect(backend.movements, isEmpty);
      same(
        call(
          'POST',
          'courier-cash/41/receive',
          receive(counted('pos.courier_cash_receive')),
        ),
        'pos.courier_cash_receive',
      );
      same(
        call(
          'POST',
          'courier-cash/42/payout',
          payout(paid('pos.courier_cash_payout')),
        ),
        'pos.courier_cash_payout',
      );
      final FakeResponse block = call('GET', 'shifts/${shift()}/courier-cash');
      same(block, 'pos.shift_courier_cash');
      expect(
        (block.body! as Map<String, Object?>)['data'],
        courierFixtureData('pos.shift_courier_cash'),
      );
      h.state.rolePermissions['cashier']!.remove('pos.cash_in_out');
      same(
        call('POST', 'courier-cash/43/receive', receive('60000.00')),
        'pos.courier_cash_receive.403.approval_required',
      );
    });
  });

  test(
    'the features: on, off, missing, unreadable; kept over a new shift',
    () async {
      final PosBootstrap on = await h.pos.session.loadBootstrap();
      expect(on.features.courierApp, isTrue);
      expect(on.withShift(null).features.courierApp, isTrue);
      for (final Object? v in <Object?>[
        <String, Object?>{'courier_app': false},
        <String, Object?>{},
        <Object?>[],
        'yes',
        null,
      ]) {
        h.state.bootstrapExtras['features'] = v;
        expect(
          (await h.pos.session.loadBootstrap()).features.courierApp,
          isFalse,
          reason: '$v',
        );
      }
      h.state.bootstrapExtras.remove('features');
      expect(
        (await h.pos.session.loadBootstrap()).features.courierApp,
        isFalse,
      );
    },
  );

  test(
    'a receive and a payout move the drawer; the same key only once',
    () async {
      Future<PosMoney> drawer() async =>
          (await h.pos.shifts.current()).report!.expectedCash;
      final PosMoney before = await drawer();
      Future<PosCourierHandover> take() => h.pos.courierCash.receive(
        43,
        amount: const PosMoney.som(60000),
        shiftUuid: shift(),
        idempotencyKey: keyOfFixture,
      );
      final PosCourierHandover first = await take();
      final PosCourierHandover again = await take();
      expect(again.uuid, first.uuid);
      expect(await drawer(), before + const PosMoney.som(60000));
      await h.pos.courierCash.payout(
        42,
        amount: const PosMoney.som(15000),
        shiftUuid: shift(),
        idempotencyKey: h.pos.http.newKey(),
      );
      expect(await drawer(), before + const PosMoney.som(45000));
      final PosShiftReport report = (await h.pos.shifts.current()).report!;
      expect(
        report.movements.map((PosCashMovement m) => (m.type, m.category)),
        containsAll(<(String, String)>[
          ('cash_in', 'courier'),
          ('cash_out', 'courier'),
        ]),
      );
    },
  );

  test('a manual movement cannot be a courier\'s', () async {
    await expectLater(
      h.pos.shifts.cashMovement(
        shift(),
        type: PosCashMovementType.cashIn,
        category: 'courier',
        amount: const PosMoney.som(1000),
      ),
      throwsA(
        isA<PosRejected>().having(
          (PosRejected e) => e.reason,
          'reason',
          'movement_category_invalid',
        ),
      ),
    );
  });

  test('the event: known by name, not relevant for the floor, a bad body does not fail', () {
    final PosEvent e = PosEvent.fromWire(
      'courier.cash_changed',
      <String, Object?>{'courier_id': 41, 'rev': 'x'},
    );
    expect(e, isA<PosCourierCashChanged>());
    expect((e as PosCourierCashChanged).courierId, 41);
    expect(PosRelevance.floor(e), isFalse);
    expect(PosRelevance.pickup(e), isFalse);
    // What this build does not know is still read by the floor
    expect(
      PosRelevance.floor(
        PosEvent.fromWire('something.new', const <String, Object?>{}),
      ),
      isTrue,
    );
    expect(
      PosEvent.fromWire('courier.cash_changed', <String, Object?>{
        'courier_id': <String>[],
      }),
      isA<PosUnknownEvent>(),
    );
  });

  group('the block never says that the till is offline', () {
    test('no connection', () async {
      h.adapter.offline = true;
      await expectLater(
        h.pos.courierCash.ofShift('s'),
        throwsA(isA<PosNetworkException>()),
      );
      expect(h.pos.connectivity.state.online, isTrue);
      // Any other read still does
      await expectLater(
        h.pos.courierCash.accounts(),
        throwsA(isA<PosNetworkException>()),
      );
      expect(h.pos.connectivity.state.online, isFalse);
    });

    test('a hanging answer is given up on', () async {
      final Completer<void> hang = Completer<void>();
      h.adapter.holdPaths['/courier-cash'] = hang;
      await expectLater(
        h.pos.courierCash.ofShift(
          shift(),
          timeout: const Duration(milliseconds: 20),
        ),
        throwsA(isA<PosNetworkException>()),
      );
      expect(h.pos.connectivity.state.online, isTrue);
      hang.complete();
    });

    test('a server error and an unreadable body', () async {
      h.state.failPaths['/courier-cash'] = 500;
      await expectLater(
        h.pos.courierCash.ofShift(shift()),
        throwsA(isA<PosException>()),
      );
      h.state.failPaths.clear();
      h.adapter.respond = (_) => const FakeResponse(200, <String, Object?>{
        'success': true,
        'message': '',
        'data': 'x',
      });
      await expectLater(
        h.pos.courierCash.ofShift(shift()),
        throwsA(isA<PosException>()),
      );
      expect(h.pos.connectivity.state.online, isTrue);
    });
  });

  group('what a courier has to hand over', () {
    PosMoney som(int v) => PosMoney.som(v);
    PosCourierAccount account({
      int balance = 0,
      int limit = 0,
      int most = 0,
      List<int> due = const <int>[],
    }) => PosCourierAccount(
      courierId: 1,
      name: 'x',
      balance: som(balance),
      limit: som(limit),
      maxReceivable: som(most),
      dueOrders: <PosCourierDueOrder>[
        for (final int d in due)
          PosCourierDueOrder(orderCode: '$d', due: som(d)),
      ],
    );

    test('food in hand or within the limit is nobody\'s debt', () {
      expect(account(limit: 500000, most: 300000).toHandOver, PosMoney.zero);
      expect(account(balance: -20000, most: 80000).toHandOver, PosMoney.zero);
      expect(account(balance: 60000, most: 160000).toHandOver, som(60000));
    });

    test('nobody owes: the sum of the orders to be paid for', () {
      expect(
        account(most: 90000, due: <int>[50000, 40000]).toHandOver,
        som(90000),
      );
    });

    test('a debt is in the `due` of every order and is counted once', () {
      // Owes 50 000, an order of 75 000, no limit: the server asks 125 000
      final PosCourierAccount a = account(
        balance: 50000,
        most: 125000,
        due: <int>[125000],
      );
      expect(a.debt, som(50000));
      expect(a.dueBeyondDebt(a.dueOrders.single), som(75000));
      expect(a.toHandOver, som(125000));
    });

    test('food over the limit is in the `due` of every order too', () {
      // Carries 400 000 over a limit of 300 000, two orders of 10 000
      expect(
        account(
          limit: 300000,
          most: 420000,
          due: <int>[110000, 110000],
        ).toHandOver,
        som(120000),
      );
    });

    test(
      'what was paid ahead and the limit count once, not once per order',
      () {
        expect(
          account(
            balance: -20000,
            most: 80000,
            due: <int>[30000, 30000],
          ).toHandOver,
          som(80000),
        );
        expect(
          account(
            limit: 50000,
            most: 200000,
            due: <int>[50000, 50000],
          ).toHandOver,
          som(150000),
        );
      },
    );
  });

  group('the fake counts as the server', () {
    test(
      'food in hand and orders within the limit: may be paid, not due',
      () async {
        backend.couriers.add(
          FakeCourier(90, 'Yangi')
            ..ownLimit = 50000000
            ..held = 10000000
            ..orders.add((code: 'A-1', uuid: 'u-1', goods: 20000000)),
        );
        final PosCourierAccount a = (await h.pos.courierCash.accounts())
            .singleWhere((PosCourierAccount a) => a.courierId == 90);
        expect(a.balance, PosMoney.zero);
        expect(a.dueOrders, isEmpty);
        expect(a.maxReceivable, const PosMoney.som(300000));
        expect(a.toHandOver, PosMoney.zero);
      },
    );

    test('a key is the store\'s: another person gets the same movement, another sum `key_used`', () async {
      Future<PosCourierHandover> take(int som) => h.pos.courierCash.receive(
        43,
        amount: PosMoney.som(som),
        shiftUuid: shift(),
        idempotencyKey: keyOfFixture,
      );
      final PosCourierHandover first = await take(20000);
      // A day later the short memory of requests is gone, the movement is not
      h.state.replayIdempotent = false;
      final PosCourierHandover again = await take(20000);
      expect(again.uuid, first.uuid);
      expect(
        backend.movements.where((m) => m['category'] == 'courier'),
        hasLength(1),
      );
      await expectLater(
        take(30000),
        throwsA(
          isA<PosException>().having((e) => e.reason, 'reason', 'key_used'),
        ),
      );
    });
  });

  test('offline: nothing is sent and nothing is queued', () async {
    final SyncStore store = await SyncStore.open(MemorySyncStorage());
    final PosData till = PosData(
      h.client,
      clock: () => h.now,
      offlineStore: store,
    );
    h.adapter.offline = true;
    await expectLater(
      till.courierCash.accounts(),
      throwsA(isA<PosNetworkException>()),
    );
    final int sent = h.adapter.requests.length;
    await expectLater(
      till.courierCash.receive(
        43,
        amount: const PosMoney.som(1000),
        shiftUuid: 's',
        idempotencyKey: keyOfFixture,
      ),
      throwsA(isA<PosOfflineUnavailable>()),
    );
    expect(h.adapter.requests.length, sent);
    expect(store.pendingCount, 0);
    h.adapter.offline = false;
    await till.dispose();
  });
}
