import 'package:courier_data/courier_data.dart';
import 'package:test/test.dart';

import 'support/stack.dart';

/// One courier's day through the whole stack: the customer orders in the Mini App, the store cooks and assigns in its
/// panel, the courier app's own data layer carries it, Reverb brings the news. Run by `scripts/courier-e2e.sh`. What
/// goes wrong on the courier's side alone (lost answers, codes, waits, two phones) is `courier/tool/server-check.sh`.
void main() {
  late RealCheckServer server;
  late CheckRun run;
  late Office office;
  late CheckCourier sardor;
  late CheckCourier botir;
  late MiniApp malika;

  setUpAll(() async => server = await RealCheckServer.start());
  tearDownAll(() => server.stop());

  setUp(() async {
    run = CheckRun(server);
    addTearDown(run.close);
    final int store = await server.store(const <String, Object?>{
      'confirmation': 'code',
    });
    office = Office(server, store);
    sardor = await server.courier(store, 'Sardor');
    botir = await server.courier(store, 'Botir');
    malika = await MiniApp.customer(server, 'Malika');
  });

  test('order, assign, see it at once, carry it, hand it over by the '
      'customer\'s code', () async {
    final CheckPhone phone = await run.onShift(sardor, live: reverb);
    final CourierStore app = phone.store;
    await until('the live channel is up', () => app.isLive);

    final String order = await malika.order(office.store);
    await office.cookAndAssign(order, sardor);
    // Nothing on this phone reads by itself: only the socket can bring it
    await until('the offer comes over the socket', () => app.offers.isNotEmpty);
    final Delivery offer = app.offers.single;
    expect(offer.orderUuid, order);

    await app.accept(offer.uuid);
    await phone.idle();
    expect((await malika.sees(order))!['delivery_code'], isNull);
    await run.applied(phone, app.pickedUp(offer.uuid));

    final Json onTheWay = (await malika.sees(order))!;
    expect(onTheWay['status'], 'on_the_way');
    final String code = onTheWay['delivery_code']! as String;
    expect(code, matches(RegExp(r'^\d{4}$')));
    expect((await office.delivery(order))['state'], 'picked_up');

    await run.applied(phone, app.arrived(offer.uuid));
    await run.rejected(
      phone,
      app.delivered(offer.uuid, cashCollected: true),
      SyncRejectReason.confirmationRequired,
    );
    await run.applied(
      phone,
      app.delivered(offer.uuid, cashCollected: true, code: code),
    );
    expect(app.delivery(offer.uuid), isNull);
    final Json over = (await malika.sees(order))!;
    expect(over['status'], 'delivered');
    expect(over['delivery_code'], isNull);

    await app.endShift();
    await phone.idle();
    final List<Json> couriers =
        ((await office.call('GET', '/v1/dispatch/couriers/live'))!
                as List<Object?>)
            .cast<Json>();
    expect(
      couriers.singleWhere(
        (Json c) => (c['courier']! as Json)['id'] == sardor.id,
      )['on_shift'],
      isFalse,
    );
  });

  test('without the socket the next read brings it', () async {
    final CheckPhone phone = await run.onShift(sardor, plan: polling);
    expect(phone.store.isLive, isFalse);
    final String order = await malika.order(office.store);
    await office.cookAndAssign(order, sardor);
    await until(
      'the offer comes with a read',
      () => phone.store.offers.isNotEmpty,
    );
    expect(phone.store.offers.single.orderUuid, order);
  });

  test('a day without a connection goes out as it was; one given away '
      'meanwhile is not his', () async {
    final CheckPhone phone = await run.onShift(sardor, live: reverb);
    final CheckPhone other = await run.onShift(botir, live: reverb);
    final CourierStore app = phone.store;
    await until('both are live', () => app.isLive && other.store.isLive);
    final String mine = await malika.order(office.store);
    await office.cookAndAssign(mine, sardor);
    final MiniApp aziz = await MiniApp.customer(server, 'Aziz');
    final String given = await aziz.order(office.store);
    await office.cookAndAssign(given, sardor);
    await until('both offers', () => app.offers.length == 2);
    String uuidOf(String order) =>
        app.offers.singleWhere((Delivery d) => d.orderUuid == order).uuid;
    final String a = uuidOf(mine);
    final String b = uuidOf(given);
    await app.accept(a);
    await app.accept(b);
    await run.applied(phone, app.pickedUp(a));
    final String code = (await malika.sees(mine))!['delivery_code']! as String;

    phone.line.cut = true;
    await app.arrived(a);
    await app.delivered(a, cashCollected: true, code: code);
    await app.pickedUp(b);
    await phone.idle();
    expect(app.pendingActions, hasLength(3));

    await office.decide(given, 'reassign', <String, Object?>{
      'courier_id': botir.id,
    });
    await until(
      'the other courier hears of it',
      () => other.store.offers.isNotEmpty,
    );
    // Not his any more, and he learns it: his own went through
    phone.line.cut = false;
    await phone.refresh();
    await app.syncNow();
    await phone.refresh();
    expect(app.pendingActions, isEmpty);
    expect(app.issues.single.outcome!.reason, SyncRejectReason.notAssigned);
    expect(app.delivery(a), isNull);
    expect(app.delivery(b), isNull);
    expect((await malika.sees(mine))!['status'], 'delivered');

    await other.store.accept(b);
    await run.applied(other, other.store.pickedUp(b));
    expect((await office.delivery(given))['state'], 'picked_up');
  });

  test(
    'cancelled on the way: the food comes back and the store takes it',
    () async {
      final CheckPhone phone = await run.onShift(sardor, live: reverb);
      final CourierStore app = phone.store;
      await until('live', () => app.isLive);
      final String order = await malika.order(office.store);
      await office.cookAndAssign(order, sardor);
      await until('the offer', () => app.offers.isNotEmpty);
      final String d = app.offers.single.uuid;
      await app.accept(d);
      await run.applied(phone, app.pickedUp(d));

      await office.call('POST', '/v1/orders/$order/status', <String, Object?>{
        'status': 'canceled',
        'reason': 'other',
      });
      await until(
        'the phone says: bring it back',
        () => app.delivery(d)?.mustReturnFood ?? false,
      );
      expect(app.delivery(d)!.customer, isNull);
      await office.decide(order, 'returned', <String, Object?>{
        'result': 'received',
        'note': null,
      });
      await until('it leaves the phone', () => app.delivery(d) == null);
    },
  );

  test('the phone is revoked: 401, and what it had not sent stays', () async {
    final CheckPhone phone = await run.onShift(sardor);
    final CourierStore app = phone.store;
    final String order = await malika.order(office.store);
    await office.cookAndAssign(order, sardor);
    await phone.refresh();
    final String d = app.offers.single.uuid;
    await app.accept(d);
    await run.applied(phone, app.pickedUp(d));
    final String code = (await malika.sees(order))!['delivery_code']! as String;
    phone.line.cut = true;
    await app.arrived(d);
    await app.delivered(d, cashCollected: true, code: code);
    await phone.idle();
    await office.call(
      'POST',
      '/v1/owner/devices/${phone.device}/revoke',
      const <String, Object?>{'confirm_pending': true},
    );
    phone.line.cut = false;
    await phone.refresh();
    expect(phone.line.answers.last.status, 401);
    expect(app.session, CourierSession.expired);
    expect(app.othersWaiting, 2);
    expect((await office.delivery(order))['state'], 'picked_up');
    // The same courier signs in again: for the store it is a new phone, the shift with the food is the old one's
    await phone.signIn(sardor);
    expect(app.shiftOnOtherDevice, isTrue);
    expect(app.pendingActions, hasLength(2));
    await app.startShift(takeover: true, notificationsEnabled: true);
    await phone.refresh();
    expect(app.pendingActions, isEmpty);
    expect(app.issues, isEmpty);
    expect((await office.delivery(order))['state'], 'delivered');
  });

  test('another courier sees nothing of it and can do nothing to it', () async {
    final CheckPhone phone = await run.onShift(sardor);
    final CheckPhone other = await run.onShift(botir);
    final String order = await malika.order(office.store);
    await office.cookAndAssign(order, sardor);
    await phone.refresh();
    await other.refresh();
    final String d = phone.store.offers.single.uuid;
    expect(other.store.offers, isEmpty);
    expect((await other.raw('GET', 'deliveries/$d')).status, 404);
    expect(
      (await other.raw('POST', 'deliveries/$d/accept', key: _key)).status,
      isIn(<int>[404, 409]),
    );
    expect(
      (await other.ops(<Json>[other.op(1, 'picked_up', d)])).single['status'],
      'rejected',
    );
    final MiniApp his = await MiniApp.open(server, botir.telegram, 'Botir');
    expect(await his.sees(order), isNull);
    expect((await his.call('POST', '/v1/orders/$order/complete')).status, 404);
    expect(phone.store.delivery(d)!.state, DeliveryState.offered);
  });

  test('the same courier in the Mini App: the same order, the same code, and '
      'the app follows', () async {
    final CheckPhone phone = await run.onShift(sardor, live: reverb);
    final CourierStore app = phone.store;
    await until('live', () => app.isLive);
    final String order = await malika.order(office.store);
    await office.cookAndAssign(order, sardor);
    await until('the offer', () => app.offers.isNotEmpty);
    final String d = app.offers.single.uuid;

    final MiniApp mini = await MiniApp.open(server, sardor.telegram, 'Sardor');
    expect(await mini.sees(order), isNotNull);
    final ({int status, Json body}) away = await mini.call(
      'POST',
      '/v1/orders/$order/status',
      const <String, Object?>{'status': 'on_the_way'},
    );
    expect(away.status, 200, reason: '${away.body}');
    await until(
      'the app follows',
      () => app.delivery(d)?.state == DeliveryState.pickedUp,
    );

    final ({int status, Json body}) bare = await mini.call(
      'POST',
      '/v1/orders/$order/complete',
      const <String, Object?>{},
    );
    expect(bare.status, 422);
    expect((bare.body['data']! as Json)['reason'], 'confirmation_required');
    final ({int status, Json body}) done = await mini.call(
      'POST',
      '/v1/orders/$order/complete',
      <String, Object?>{'code': (await malika.sees(order))!['delivery_code']},
    );
    expect(done.status, 200, reason: '${done.body}');
    await until('it leaves the app', () => app.delivery(d) == null);
    expect((await malika.sees(order))!['status'], 'delivered');
  });
}

const String _key = '0198c0de-0000-4000-8000-00000000e2e1';
