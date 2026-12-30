import 'package:courier_data/courier_data.dart';
import 'package:courier_data/testing.dart';
import 'package:test/test.dart';

import 'support/stack.dart';

/// One day of RIZQIM's own courier, a person without a store (docs/FLEET_API.md, docs/PHASE8_COURIERS_PLAN.md stage 2),
/// through the app's own data layer: two stores, an offer they refuse, an order nobody opens the door for, and what the
/// day has brought. No socket here: the phone hears of an offer by asking.
void main() {
  late RealCheckServer server;
  late CheckRun run;

  setUpAll(() async => server = await RealCheckServer.start());
  tearDownAll(() => server.stop());

  setUp(() {
    run = CheckRun(server);
    addTearDown(run.close);
  });

  Future<int> store(String name) async {
    final Json s = await server.staff('store', <String, Object?>{'name': name});
    server.stores[s['id']! as int] = s;
    return s['id']! as int;
  }

  /// An order of [store] paid online, cooked, offered to [courier]: its uuid.
  Future<String> offer(int store, CheckCourier courier) async {
    final Json order = await server.staff('order', <String, Object?>{
      'store': store,
      'cash': false,
      'fee': '16000.00',
    });
    final Json said = await server.staff('fleet_offer', <String, Object?>{
      'order': order['uuid'],
      'courier': courier.id,
    });
    expect(said['said'], 'OFFERED');
    return order['uuid']! as String;
  }

  /// The answer has the fields and the kinds of values the app's fake gives.
  void like(Object? answer, String fixture) => expect(
    shapeOf(answer),
    shapeOf(CourierFixtures().data(fixture)),
    reason: fixture,
  );

  Future<Object?> read(CheckPhone phone, String path) async =>
      (await phone.client.dio.get<Json>('/v1/fleet/courier/$path'))
          .data!['data'];

  test('one day: two stores, an offer refused, a door that stayed shut, the '
      'earnings', () async {
    final int burger = await store('Rizqim Burger');
    final int somsa = await store('Somsa uyi');
    // The same person works for the first store too: one number, two accounts
    final CheckCourier own = await server.courier(burger, 'Sardor');
    final Json made = await server.staff('fleet_courier', <String, Object?>{
      'name': 'Sardor',
      'phone': own.phone,
    });
    final CheckCourier sardor = CheckCourier(
      made['id']! as int,
      0,
      phone: own.phone,
    );

    // Not approved: told so, and nothing opens
    final CheckPhone phone = await run.phone(plan: polling);
    await phone.signIn(sardor);
    final CourierStore app = phone.store;
    expect(app.isFleet, isTrue);
    expect(app.awaitsApproval, isTrue);
    expect(app.refreshError!.reason, RefusalReason.fleetNotApproved);
    like(await read(phone, 'me'), 'fleet.me.new');
    await server.staff('fleet_approve', <String, Object?>{
      'courier': sardor.id,
    });
    await phone.refresh();
    expect(app.awaitsApproval, isFalse);
    expect(app.refreshError, isNull);

    // The shift at the store is still open on the other phone
    final CheckPhone other = await run.onShift(own);
    await expectLater(
      app.startShift(notificationsEnabled: true),
      throwsA(
        isA<CourierApiException>().having(
          (CourierApiException e) => e.reason,
          'reason',
          RefusalReason.storeShiftOpen,
        ),
      ),
    );
    await other.store.endShift();
    await app.startShift(notificationsEnabled: true);
    like(await read(phone, 'me'), 'fleet.me');
    await expectLater(
      other.store.startShift(notificationsEnabled: true),
      throwsA(
        isA<CourierApiException>().having(
          (CourierApiException e) => e.reason,
          'reason',
          RefusalReason.fleetShiftOpen,
        ),
      ),
    );

    // The first store: the phone finds the offer by asking
    final String first = await offer(burger, sardor);
    await until('the offer is read', () => app.offers.isNotEmpty);
    final Delivery a = app.offers.single;
    expect((a.orderUuid, a.storeName), (first, 'Rizqim Burger'));
    expect(a.pickup.address, 'Chilonzor 9');
    expect(a.pickup.phone, '+998712000001');
    expect(
      a.offerExpiresAt!.difference(app.now()),
      lessThanOrEqualTo(const Duration(seconds: 45)),
    );
    expect(a.customer, isNull);
    expect(a.earning, '13600.00');
    expect(
      ((await read(phone, 'deliveries/${a.uuid}'))! as Json).keys,
      unorderedEquals(CourierFixtures().data('fleet.delivery').keys),
    );
    await app.accept(a.uuid);
    await run.applied(phone, app.pickedUp(a.uuid));
    await run.applied(phone, app.arrived(a.uuid));
    await run.applied(phone, app.delivered(a.uuid, cashCollected: false));
    expect(app.delivery(a.uuid), isNull);

    // The second store: refused, and not offered to them again
    await offer(somsa, sardor);
    await until('the second offer is read', () => app.offers.isNotEmpty);
    final Delivery b = app.offers.single;
    expect(b.storeName, 'Somsa uyi');
    await app.decline(b.uuid, reason: 'too_far');
    await phone.refresh();
    expect(app.deliveries, isEmpty);

    // The second store again: nobody opens. The way there is without a connection
    final String third = await offer(somsa, sardor);
    await until('the third offer is read', () => app.offers.isNotEmpty);
    final Delivery c = app.offers.single;
    await app.accept(c.uuid);
    phone.line.cut = true;
    final QueuedAction taken = await app.pickedUp(c.uuid);
    final QueuedAction there = await app.arrived(c.uuid);
    phone.line.cut = false;
    await app.syncNow();
    await run.applied(phone, Future<QueuedAction>.value(taken));
    await run.applied(phone, Future<QueuedAction>.value(there));
    await run.rejected(
      phone,
      app.failed(c.uuid, reason: 'absent'),
      SyncRejectReason.waitRequired,
    );
    await server.pass(c.uuid, const Duration(seconds: 601));
    await phone.refresh();
    await run.applied(phone, app.failed(c.uuid, reason: 'absent'));
    await server.pass(c.uuid, const Duration(seconds: 1201));
    await phone.refresh();
    await run.applied(phone, app.returned(c.uuid));
    await server.manager(
      somsa,
      'POST',
      '/v1/orders/$third/status',
      const <String, Object?>{'status': 'canceled', 'reason': 'other'},
    );
    await phone.refresh();
    expect(app.deliveries, isEmpty);

    // No cash anywhere; the past of both stores in one list
    expect(app.cash, isNull);
    await app.loadHistory();
    expect(
      app.history.map((Delivery d) => '${d.storeName} ${d.state.code}'),
      unorderedEquals(<String>[
        'Rizqim Burger delivered',
        'Somsa uyi canceled',
      ]),
    );

    // Two ways are paid for, one order was handed over
    final Earnings day = (await app.loadEarnings())!;
    expect(
      (day.total, day.deliveries, day.cashCollected),
      ('27200.00', 1, '0.00'),
    );
    final ShiftEarnings shift = (await app.loadShiftEarnings())!;
    expect((shift.total, shift.deliveries), ('27200.00', 1));

    expect((await app.endShift()).isOpen, isFalse);
    await other.store.startShift(notificationsEnabled: true);
    expect(other.store.onShift, isTrue);
  });
}
