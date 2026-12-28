import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:dio/dio.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_data/testing.dart';
import 'package:test/test.dart';

import 'support/harness.dart';

/// K2-P: the couriers' cash. The shapes come from the contract's fixtures (`packages/api-spec/fixtures/courier/pos.*`);
/// the fake backend is held to the same ones.
Map<String, Object?> courierFixture(String name) {
  Directory dir = Directory.current.absolute;
  while (!Directory('${dir.path}/packages/api-spec').existsSync()) {
    if (dir.parent.path == dir.path) throw StateError('no api-spec');
    dir = dir.parent;
  }
  return (jsonDecode(
    File('${dir.path}/packages/api-spec/fixtures/courier/$name.json')
        .readAsStringSync(),
  ) as Map<String, Object?>);
}

FakeResponse answerOf(String name) {
  final Map<String, Object?> f = courierFixture(name);
  return FakeResponse(f['status']! as int, f['response']);
}

Object? dataOf(String name) =>
    (courierFixture(name)['response']! as Map<String, Object?>)['data'];

Map<String, Object?> requestOf(String name) =>
    courierFixture(name)['request']! as Map<String, Object?>;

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
      expect(list.map((PosCourierAccount a) => a.courierId), <int>[41, 42, 43]);
      final PosCourierAccount sardor = list[0];
      expect(sardor.name, 'Sardor Aliyev');
      expect(sardor.active, isTrue);
      expect(sardor.maxReceivable, const PosMoney.som(85000));
      expect(sardor.dueOrders.single.orderCode, 'K7M2QX');
      expect(sardor.dueOrders.single.due, const PosMoney.som(85000));
      expect(list[1].balance, const PosMoney.som(-15000));
      expect(list[1].maxPayout, const PosMoney.som(15000));
      expect(list[1].limit, const PosMoney.som(200000));
      expect(list[1].limitOwn, isTrue);
      expect(list[2].active, isFalse);
      expect(list[2].balance, const PosMoney.som(60000));
    });

    test('a receive: the request and the answer', () async {
      h.adapter.respond = (_) => answerOf('pos.courier_cash_receive');
      final PosCourierHandover done = await h.pos.courierCash.receive(
        41,
        amount: const PosMoney.som(85000),
        shiftUuid: shiftOfFixture,
        idempotencyKey: keyOfFixture,
      );
      final Map<String, Object?> want = requestOf('pos.courier_cash_receive');
      expect(h.last.method, want['method']);
      expect(h.last.uri.path, want['path']);
      expect(h.last.headers['Idempotency-Key'], keyOfFixture);
      expect(Harness.bodyOf(h.last), want['body']);
      expect(done.uuid, '0198c0de-6666-7000-8000-000000000001');
      expect(done.cashMovementUuid, '0198c0de-7777-7000-8000-000000000001');
      expect(done.balance, const PosMoney.som(-85000));
      expect(done.held, PosMoney.zero);
    });

    test('a payout: the request and the answer (no `held`)', () async {
      h.adapter.respond = (_) => answerOf('pos.courier_cash_payout');
      final PosCourierHandover done = await h.pos.courierCash.payout(
        42,
        amount: const PosMoney.som(15000),
        shiftUuid: shiftOfFixture,
        idempotencyKey: keyOfFixture,
        note: 'Yetkazish haqi',
      );
      final Map<String, Object?> want = requestOf('pos.courier_cash_payout');
      expect(h.last.uri.path, want['path']);
      expect(Harness.bodyOf(h.last), want['body']);
      expect(done.balance, PosMoney.zero);
      expect(done.held, isNull);
    });

    test('the block beside a shift', () async {
      h.adapter.respond = (_) => answerOf('pos.shift_courier_cash');
      final PosShiftCourierCash block = await h.pos.courierCash.ofShift(
        shiftOfFixture,
      );
      expect(h.last.uri.path, requestOf('pos.shift_courier_cash')['path']);
      expect(block.received, const PosMoney.som(85000));
      expect(block.paidOut, const PosMoney.som(15000));
      expect(block.prepaidUndelivered, const PosMoney.som(85000));
      expect(block.outstanding.single.name, 'Bekzod Rahimov');
      expect(block.outstanding.single.balance, const PosMoney.som(60000));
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
      expect(due.data['max'], '85000.00');
      expect(due.message, contains("85 000 so'm"));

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
      expect(cash.data['expected_cash'], '10000.00');
      final PosException credit = await refused(
        'pos.courier_cash_payout.422.exceeds_credit',
      );
      expect(credit.reason, PosReasons.exceedsCredit);
      expect(credit.data['max'], '15000.00');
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
        dataOf('pos.courier_cash'),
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
        if (got['data'] case <String, Object?>{'reason': final Object reason}) {
          expect(
            reason,
            (want['data']! as Map<String, Object?>)['reason'],
            reason: name,
          );
        }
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

      same(
        call('POST', 'courier-cash/41/receive', receive('100000.00')),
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
        call('POST', 'courier-cash/41/receive', receive('85000.00')),
        'pos.courier_cash_receive.409.busy',
      );
      same(
        call('POST', 'courier-cash/42/payout', payout('20000.00')),
        'pos.courier_cash_payout.422.exceeds_credit',
      );
      h.state.shift!['opening_cash'] = '10000.00';
      same(
        call('POST', 'courier-cash/42/payout', payout('15000.00')),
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
        call('POST', 'courier-cash/41/receive', receive('85000.00')),
        'pos.courier_cash_receive',
      );
      same(
        call('POST', 'courier-cash/42/payout', payout('15000.00')),
        'pos.courier_cash_payout',
      );
      final FakeResponse block = call('GET', 'shifts/${shift()}/courier-cash');
      same(block, 'pos.shift_courier_cash');
      expect(
        (block.body! as Map<String, Object?>)['data'],
        dataOf('pos.shift_courier_cash'),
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
