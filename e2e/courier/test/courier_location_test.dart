import 'dart:convert';

import 'package:courier_data/courier_data.dart';
import 'package:test/test.dart';

import 'support/location.dart';
import 'support/stack.dart';

/// Where the couriers are (wave K3; docs/PHASE7_PLAN.md, "K3-S0 da aniqlangan") on the whole stack: the token through the
/// app's own data layer, the batches of the phone's service, `redis-geo`, the store's list and the customers' order page.
void main() {
  late RealCheckServer server;
  late Geo geo;
  late OrderPage page;
  late CheckRun run;
  late Office office;
  late CheckCourier sardor;
  late CheckCourier botir;

  setUpAll(() async {
    server = await RealCheckServer.start();
    geo = Geo(server);
    page = await OrderPage.open(server);
  });
  tearDownAll(() async {
    await page.close();
    await server.stop();
  });

  setUp(() {
    run = CheckRun(server);
    addTearDown(run.close);
  });

  /// A store that follows its couriers, and two of them.
  Future<void> storeWith([Json settings = const <String, Object?>{}]) async {
    office = Office(server, await server.store(settings));
    await office.flag('courier_gps', on: true);
    sardor = await server.courier(office.store, 'Sardor Aliyev');
    botir = await server.courier(office.store, 'Botir Karimov');
  }

  /// On shift with the location allowed; the app has given the service what the server gave it.
  Future<(CheckPhone, LocationService)> onShift(CheckCourier courier) async {
    final CheckPhone phone = await run.phone();
    await phone.signIn(courier);
    await phone.store.startShift(
      notificationsEnabled: true,
      locationEnabled: true,
    );
    await phone.idle();
    return (phone, LocationService(server)..ingest = phone.store.ingest);
  }

  Future<String> accepted(CheckPhone phone, String order) async {
    await phone.refresh();
    final String d = phone.store.offers
        .singleWhere((Delivery d) => d.orderUuid == order)
        .uuid;
    await phone.store.accept(d);
    await phone.idle();
    return d;
  }

  Future<String> taken(CheckPhone phone, String order) async {
    final String d = await accepted(phone, order);
    await run.applied(phone, phone.store.pickedUp(d));
    return d;
  }

  /// [d] goes by for this courier and their deliveries.
  Future<void> pass(
    CheckCourier courier,
    Duration d, [
    List<String> deliveries = const <String>[],
  ]) async {
    await geo.pass(courier, d);
    for (final String delivery in deliveries) {
      await server.pass(delivery, d);
    }
  }

  test('the shift gives the token, the batches move the courier in the '
      'store\'s list and on the page of the customer they go to, and of nobody '
      'else', () async {
    await storeWith(const <String, Object?>{'confirmation': 'code'});
    final MiniApp malika = await MiniApp.customer(server, 'Malika');
    final MiniApp aziz = await MiniApp.customer(server, 'Aziz');
    final (CheckPhone phone, LocationService service) = await onShift(sardor);
    final CourierStore app = phone.store;
    expect(app.ingest!.url, '${server.baseUrl}/v1/courier/locations');
    expect(
      app.ingest!.expiresAt!.difference(server.now()).inHours,
      inInclusiveRange(23, 24),
    );
    expect((app.gps!.active.uploadS, app.gps!.maxBatch), (30, 50));
    expect(app.gps!.idle, isNull, reason: 'track_idle is off');

    // On shift without an order: a sign of life and no place
    final Reply alive = await service.send(const <Fix>[]);
    expect((alive.status, alive.data['accepted']), (200, 0));
    expect((alive.data['upload_s'], alive.data['sample_s']), (30, 10));
    Json seen = await office.live(sardor);
    expect(
      <Object?>[seen['online'], seen['position']],
      <Object?>[true, isNull],
    );
    expect(seen['last_seen_s'], lessThan(5));

    final String first = await malika.order(office.store);
    // Aziz lives 900 metres further: near his door Malika would see nothing
    final String second = await aziz.order(office.store, latitude: 41.32);
    expect((await page.look(malika, first)).state, 'waiting');
    await office.cookAndAssign(first, sardor);
    await office.cookAndAssign(second, sardor);
    // The batch says that there is news, in the words of the app's own `rev`
    final Object? news = (await service.send(const <Fix>[])).data['rev'];
    expect(news, isNot(app.me!.rev));
    final String a = await accepted(phone, first);
    final String b = await accepted(phone, second);
    await phone.refresh();
    expect((await service.send(const <Fix>[])).data['rev'], app.me!.rev);

    // At the store: the store sees them, the customers do not
    await service.at(41.311, 69.2405);
    seen = await office.live(sardor);
    expect(
      <Object?>[seen['active_deliveries'], seen['position']],
      <Object?>[2, isNotNull],
    );
    expect((await page.look(malika, first)).state, 'waiting');
    // The time of the pickup is kept to the second
    await Future<void>.delayed(const Duration(milliseconds: 1100));
    await run.applied(phone, app.pickedUp(a));
    await run.applied(phone, app.pickedUp(b));
    final PageView gone = await page.look(malika, first);
    expect(
      <Object?>[gone.state, gone.position],
      <Object?>['no_signal', isNull],
    );

    // Two minutes on the road, sent at once and packed
    await pass(sardor, const Duration(seconds: 150), <String>[a, b]);
    final List<Fix> way = <Fix>[
      for (var i = 0; i < 12; i++)
        Fix(
          41.311 + i * 0.0009,
          69.2405 + i * 0.0004,
          ago: 111.0 - i * 10,
          spd: 9.7,
          hdg: 359.6,
        ),
    ];
    expect(
      LocationService.encode(way, server.now()).length,
      greaterThan(1024),
      reason: 'it goes gzipped',
    );
    final Reply moved = await service.send(way);
    expect((moved.status, moved.data['accepted']), (200, 12));
    seen = await office.live(sardor);
    expect(seen['online'], isTrue);
    expect(seen['position'], <String, Object?>{
      'lat': 41.3209,
      'lng': 69.2449,
      'age_s': inInclusiveRange(1, 4),
    });

    PageView hers = await page.look(malika, first);
    expect(
      (hers.status, hers.state, hers.courier),
      (200, 'delivering', 'Sardor'),
    );
    expect(hers.position, <String, Object?>{'lat': 41.3209, 'lng': 69.2449});
    expect(hers.pickup, <String, Object?>{'lat': 41.311081, 'lng': 69.240562});
    expect((hers.eta, hers.nextPollMs), (5, 15000));
    final PageView same = await page.look(malika, first, again: true);
    expect(same.status, 304);
    expect(same.askedWith, startsWith('W/"'));
    expect(same.position, hers.position);
    expect(same.tracking['measuredAt'], hers.tracking['measuredAt']);

    // The second customer: another door comes first, and not a digit of where it is
    final PageView his = await page.look(aziz, second);
    expect(
      <Object?>[his.state, his.courier, his.position, his.pickup],
      <Object?>['delivering_other', 'Sardor', isNull, isNull],
    );
    final ({int status, Json body}) raw = await aziz.call(
      'GET',
      '/v1/orders/$second/tracking',
    );
    expect(jsonEncode(raw.body), isNot(contains('41.')));
    // Nobody's but the customer's own: a neighbour, the courier, the store's manager
    final PageView foreign = await page.look(aziz, first);
    expect((foreign.status, foreign.state), (404, 'unavailable'));
    for (final String token in <String>[
      (await MiniApp.open(server, sardor.telegram, 'Sardor')).token,
      server.stores[office.store]!['token']! as String,
    ]) {
      final ({int status, Json body}) r = await server.call(
        token,
        'GET',
        '/v1/orders/$first/tracking',
      );
      expect(r.status, 404);
      expect(jsonEncode(r.body), isNot(contains('41.')));
    }

    // They stand at a light: the same place, true anew, and the page hears of it
    await pass(sardor, const Duration(seconds: 60), <String>[a, b]);
    expect((await office.live(sardor))['position'], isNotNull);
    final Reply still = await service.send(const <Fix>[], still: true);
    expect((still.status, still.data['accepted']), (200, 0));
    hers = await page.look(malika, first, again: true);
    expect(
      <Object?>[hers.status, hers.position],
      <Object?>[200, same.position],
    );
    expect(
      hers.tracking['measuredAt']! as int,
      greaterThan(same.tracking['measuredAt']! as int),
    );

    // Two minutes without a word: no old place, the shift and the orders are as they were
    await pass(sardor, const Duration(seconds: 125), <String>[a, b]);
    hers = await page.look(malika, first, again: true);
    expect(
      <Object?>[hers.state, hers.position, hers.courier],
      <Object?>['no_signal', isNull, 'Sardor'],
    );

    await run.applied(phone, app.arrived(a));
    await service.at(41.312, 69.241);
    hers = await page.look(malika, first, again: true);
    expect(<Object?>[hers.state, hers.eta], <Object?>['arrived', isNull]);
    expect(hers.position, isNotNull);
    await run.applied(
      phone,
      app.delivered(a, cashCollected: true, code: await server.code(a)),
    );
    // Over: not a second longer, though the phone goes on sending
    await service.at(41.3121, 69.2411);
    hers = await page.look(malika, first, again: true);
    expect(
      <Object?>[hers.status, hers.state, hers.courier, hers.position],
      <Object?>[200, 'finished', isNull, isNull],
    );
    // Aziz is next, and the courier is still at Malika's door: Aziz hears the words and gets no point
    PageView next = await page.look(aziz, second);
    expect(
      <Object?>[next.state, next.position],
      <Object?>['delivering', isNull],
    );

    // Given to Botir on the road: Sardor is gone from the page at once, Botir comes with the food in their hands
    final (CheckPhone other, LocationService hisService) = await onShift(botir);
    await hisService.at(41.3115, 69.2407);
    await office.decide(second, 'reassign', <String, Object?>{
      'courier_id': botir.id,
    });
    next = await page.look(aziz, second, again: true);
    expect(
      <Object?>[next.state, next.courier, next.position],
      <Object?>['waiting', isNull, isNull],
    );
    await other.refresh();
    await Future<void>.delayed(const Duration(milliseconds: 1100));
    await run.applied(other, other.store.pickedUp(b));
    next = await page.look(aziz, second, again: true);
    expect(
      <Object?>[next.state, next.courier, next.position],
      <Object?>['no_signal', 'Botir', isNull],
      reason: 'where Botir was before is no part of this way',
    );
    await hisService.at(41.3116, 69.2408);
    next = await page.look(aziz, second, again: true);
    expect(next.position, <String, Object?>{'lat': 41.3116, 'lng': 69.2408});

    // The end of the shift: the token is dead, and nothing is kept
    await phone.refresh();
    expect(await geo.keysOf(sardor), hasLength(2));
    await app.endShift();
    await phone.idle();
    expect(app.ingest, isNull);
    final Reply late = await service.send(const <Fix>[Fix(41.3122, 69.2412)]);
    expect((late.status, late.reason), (401, 'ingest_invalid'));
    expect(await geo.keysOf(sardor), isEmpty);
    seen = await office.live(sardor);
    expect(
      <Object?>[seen['on_shift'], seen['position']],
      <Object?>[false, isNull],
    );
    expect((await office.live(botir))['position'], isNotNull);
  });

  test('a phone with a wrong clock, a mocked place, a place far off, '
      'old points: what is of no use is left out without a refusal', () async {
    await storeWith();
    final (CheckPhone phone, LocationService right) = await onShift(sardor);
    final LocationService service = LocationService(
      server,
      clockAhead: const Duration(hours: -7),
    )..ingest = right.ingest;
    final MiniApp malika = await MiniApp.customer(server, 'Malika');
    final String order = await malika.order(office.store);
    await office.cookAndAssign(order, sardor);
    await taken(phone, order);
    await Future<void>.delayed(const Duration(milliseconds: 1100));
    final Reply r = await service.send(const <Fix>[
      Fix(41.3111, 69.2406, ago: 400),
      Fix(41.3111, 69.2406, ago: 0.5),
      Fix(41.4, 69.3, ago: 0.2),
      Fix(41.3112, 69.2406, ago: 0.1, acc: 300),
    ]);
    expect((r.status, r.data['accepted']), (200, 1));
    PageView hers = await page.look(malika, order);
    expect(hers.position, <String, Object?>{'lat': 41.3111, 'lng': 69.2406});

    final Reply mocked = await service.send(const <Fix>[
      Fix(41.3112, 69.2407, mock: true),
    ]);
    expect((mocked.status, mocked.data['accepted']), (200, 0));
    expect((await office.live(sardor))['mock_location'], isTrue);
    hers = await page.look(malika, order, again: true);
    expect(
      <Object?>[hers.state, hers.position],
      <Object?>['no_signal', isNull],
    );

    // Broken bodies are refused for good, a foreign token before its body is read
    final Reply broken = await service.post(service.ingest!.token, '{');
    expect((broken.status, broken.reason), (422, 'validation'));
    final Reply huge = await service.post(
      service.ingest!.token,
      '{"points":[],"x":"${'0' * 20000}"}',
    );
    expect((huge.status, huge.reason), (413, 'payload_too_large'));
    final Reply session = await service.post('v1.not.a.token', '{');
    expect((session.status, session.reason), (401, 'ingest_invalid'));
  });

  test('the shift on another phone: the old one\'s token is dead at '
      'once', () async {
    await storeWith();
    final (_, LocationService old) = await onShift(sardor);
    await old.at(41.3111, 69.2406);
    final CheckPhone phone = await run.phone();
    await phone.signIn(sardor);
    expect(phone.store.ingest, isNull, reason: 'the shift is the other one\'s');
    await phone.store.startShift(
      takeover: true,
      notificationsEnabled: true,
      locationEnabled: true,
    );
    await phone.idle();
    expect((await old.send(const <Fix>[])).status, 401);
    expect((await office.live(sardor))['position'], isNull);
    final LocationService service = LocationService(server)
      ..ingest = phone.store.ingest;
    await service.at(41.3112, 69.2407);
    expect((await office.live(sardor))['position'], isNotNull);
  });

  test('a phone that does not give its place works, but for a store that wants '
      'it; an app that says nothing starts as before', () async {
    // As a store begins: nobody is shut out
    await storeWith();
    final CheckPhone free = await run.phone();
    await free.signIn(sardor);
    expect(free.store.settings!.trackingRequired, isFalse);
    await free.store.startShift(
      notificationsEnabled: true,
      locationEnabled: false,
    );
    expect(free.store.onShift, isTrue);

    await storeWith(const <String, Object?>{'tracking_required': true});
    final CheckPhone phone = await run.phone();
    await phone.signIn(sardor);
    await expectLater(
      phone.store.startShift(
        notificationsEnabled: true,
        locationEnabled: false,
      ),
      throwsA(
        isA<Object>().having(
          (Object e) => '$e',
          'reason',
          contains('tracking_required'),
        ),
      ),
    );
    expect(phone.store.onShift, isFalse);
    await phone.store.startShift(notificationsEnabled: true);
    expect(phone.store.onShift, isTrue);
    await phone.idle();
    // Nothing is known of that phone, and that is no silence
    await geo.pass(sardor, const Duration(hours: 1));
    await geo.sweep();
    final Json seen = await office.live(sardor);
    expect(
      <Object?>[seen['on_shift'], seen['online'], seen['last_seen_s']],
      <Object?>[true, true, isNull],
    );
  });

  for (final bool frozen in <bool>[false, true]) {
    test('redis-geo ${frozen ? 'does not answer' : 'is gone'}: 503 for the '
        'service, and the day goes on', () async {
      await storeWith(const <String, Object?>{'cash_limit': '1000000.00'});
      final MiniApp malika = await MiniApp.customer(server, 'Malika');
      final (CheckPhone phone, LocationService service) = await onShift(sardor);
      final CourierStore app = phone.store;
      final String order = await malika.order(office.store);
      await office.cookAndAssign(order, sardor);
      final String d = await taken(phone, order);
      await service.at(41.3111, 69.2406);
      expect((await page.look(malika, order)).state, 'delivering');

      addTearDown(geo.restore);
      frozen ? await geo.freeze() : await geo.down();
      final Stopwatch watch = Stopwatch()..start();
      for (var i = 0; i < 3; i++) {
        final Reply r = await service.send(const <Fix>[Fix(41.3112, 69.2407)]);
        expect((r.status, r.reason), (503, 'geo_unavailable'));
      }
      expect((await page.look(malika, order)).state, 'no_signal');
      final Json seen = await office.live(sardor);
      expect(
        <Object?>[seen['on_shift'], seen['online'], seen['position']],
        <Object?>[true, true, isNull],
      );
      expect(await geo.sweep(), contains('does not answer'));
      // The food, the money, the shift; and the next one begins with a token of its own
      await run.applied(phone, app.arrived(d));
      await run.applied(phone, app.delivered(d, cashCollected: true));
      expect((await malika.sees(order))!['status'], 'delivered');
      expect((await page.look(malika, order)).state, 'finished');
      expect((await office.cashOf(sardor))!['balance'], '100000.00');
      await server.receiveCash(sardor, '100000.00');
      await app.endShift();
      expect((await service.send(const <Fix>[])).status, 401);
      await app.startShift(notificationsEnabled: true, locationEnabled: true);
      await phone.idle();
      service.ingest = app.ingest;
      expect((await service.send(const <Fix>[])).status, 503);
      // A whole minute of the store's day waited for nothing: a quarter of a second once in ten
      expect(watch.elapsed, lessThan(const Duration(seconds: 20)));

      geo.thaw();
      await geo.up();
      await until(
        'the positions are taken again',
        () async =>
            (await service.send(const <Fix>[Fix(41.3113, 69.2408)])).status ==
            200,
        within: const Duration(seconds: 15),
      );
      expect((await office.live(sardor))['position'], isNotNull);
    });
  }

  test('the store\'s flag goes off in the middle of the shift: 401, nothing '
      'kept, and the work goes on; on again, on its own', () async {
    await storeWith();
    final MiniApp malika = await MiniApp.customer(server, 'Malika');
    final (CheckPhone phone, LocationService service) = await onShift(sardor);
    final CourierStore app = phone.store;
    final String order = await malika.order(office.store);
    await office.cookAndAssign(order, sardor);
    final String d = await taken(phone, order);
    await service.at(41.3111, 69.2406);

    await office.flag('courier_gps', on: false);
    expect(await geo.keysOf(sardor), isEmpty);
    expect((await service.send(const <Fix>[])).status, 401);
    final PageView hers = await page.look(malika, order);
    expect((hers.status, hers.state), (200, 'unavailable'));
    final Json seen = await office.live(sardor);
    expect(
      <Object?>[seen['online'], seen['position']],
      <Object?>[true, isNull],
    );
    // The service stopped at the 401, and the app asks who it is (`LocationShift`)
    await app.refresh(unconditional: true);
    await phone.idle();
    expect(
      <Object?>[app.onShift, app.ingest, app.gps],
      <Object?>[true, isNull, isNull],
    );
    await run.applied(phone, app.arrived(d));

    // At once: the shift was never over
    await office.flag('courier_gps', on: true);
    // The phone learns it with the next news of the courier's: an order
    final String next = await server.give(sardor);
    await phone.refresh();
    expect(app.delivery(next)!.state, DeliveryState.offered);
    expect(app.ingest, isNotNull);
    service.ingest = app.ingest;
    final Reply r = await service.send(const <Fix>[Fix(41.3112, 69.2407)]);
    expect((r.status, r.data['shift'], r.data['accepted']), (200, 'open', 1));
    await run.applied(phone, app.delivered(d, cashCollected: true));
  });

  test('under pressure the phones and the pages are asked for less', () async {
    await storeWith();
    final MiniApp malika = await MiniApp.customer(server, 'Malika');
    final (CheckPhone phone, LocationService service) = await onShift(sardor);
    final String order = await malika.order(office.store);
    await office.cookAndAssign(order, sardor);
    final String d = await taken(phone, order);
    addTearDown(() => geo.artisan('courier:geo-pressure off'));
    final String cooking = await malika.order(office.store);
    expect((await page.look(malika, cooking)).nextPollMs, 15000);
    await geo.artisan('courier:geo-pressure 60 --minutes=5');
    // A page that waits hears of it with its next question, and then nothing new
    PageView waiting = await page.look(malika, cooking, again: true);
    expect(
      <Object?>[waiting.status, waiting.state, waiting.nextPollMs],
      <Object?>[200, 'waiting', 60000],
    );
    waiting = await page.look(malika, cooking, again: true);
    expect((waiting.status, waiting.nextPollMs), (304, 60000));
    final Reply r = await service.send(const <Fix>[Fix(41.3111, 69.2406)]);
    expect((r.data['accepted'], r.data['upload_s']), (1, 60));
    final PageView hers = await page.look(malika, order);
    expect((hers.state, hers.nextPollMs), ('delivering', 60000));
    // Shown for as long as a phone that sends once a minute needs, and no longer
    expect(hers.tracking['visibleMs'], 180000);
    await pass(sardor, const Duration(seconds: 170), <String>[d]);
    PageView later = await page.look(malika, order);
    expect(
      <Object?>[later.state, later.position],
      <Object?>['delivering', isNotNull],
    );
    await pass(sardor, const Duration(seconds: 15), <String>[d]);
    later = await page.look(malika, order);
    expect((later.state, later.position), ('no_signal', null));
    await geo.artisan('courier:geo-pressure off');
    expect((await service.send(const <Fix>[])).data['upload_s'], 30);
  });

  group('a phone that went silent', () {
    late CheckPhone phone;
    late CourierStore app;
    late LocationService service;
    late String pushToken;
    late Telegram telegram;
    late int manager;

    Future<List<Json>> pushes() async =>
        ((await server.staff('pushes', <String, Object?>{
                  'token': pushToken,
                }))['pushes']!
                as List<Object?>)
            .cast<Json>()
            .where(
              (Json m) => (m['data'] as Json?)?['event'] == 'location_lost',
            )
            .toList();
    int told() => telegram.count(manager, 'telefonidan signal');
    Future<Json> shift() =>
        server.staff('shift_of', <String, Object?>{'courier': sardor.id});

    Future<void> begin(Json settings) async {
      await storeWith(settings);
      telegram = Telegram(server);
      manager = server.stores[office.store]!['telegram_id']! as int;
      (phone, service) = await onShift(sardor);
      app = phone.store;
      pushToken = 'fcm-${server.newKey()}';
      await phone.client.dio.put<Object?>(
        '/v1/devices/${phone.device}/push-token',
        data: <String, Object?>{'push_token': pushToken},
      );
    }

    test('with food on the road: the courier is told once, the staff once, and '
        'the shift stays whatever the silence', () async {
      await begin(const <String, Object?>{'end_shift_with_cash': 'block'});
      final MiniApp malika = await MiniApp.customer(server, 'Malika');
      final String order = await malika.order(office.store);
      await office.cookAndAssign(order, sardor);
      final String d = await taken(phone, order);
      await service.at(41.3111, 69.2406);

      Future<void> silent(int seconds) async {
        await pass(sardor, Duration(seconds: seconds), <String>[d]);
        await geo.sweep();
        await geo.sweep();
      }

      await silent(280);
      expect(<Object?>[await pushes(), told()], <Object?>[isEmpty, 0]);
      expect((await office.live(sardor))['online'], isFalse);
      await silent(40);
      final Json push = (await pushes()).single;
      expect(push['data'], <String, Object?>{
        'type': 'courier_tasks',
        'event': 'location_lost',
      });
      expect(told(), 0);
      await silent(300);
      expect(((await pushes()).length, told()), (1, 1));
      final String said = telegram.message(manager, 'telefonidan signal')!.text;
      expect(said, contains('Sardor Aliyev'));
      expect(said, isNot(contains('41.')));
      // Half an hour and more: nobody hears it twice, and a shift with food on the road is never ended
      await silent(1600);
      expect(((await pushes()).length, told()), (1, 1));
      expect((await shift())['open'], isTrue);
      expect((await office.delivery(order))['state'], 'picked_up');
      expect((await page.look(malika, order)).state, 'no_signal');

      // Back: the same token, the same shift; the next silence is a new one
      await service.at(41.3114, 69.2409);
      expect((await office.live(sardor))['online'], isTrue);
      expect((await page.look(malika, order)).state, 'delivering');
      await silent(640);
      expect(((await pushes()).length, told()), (2, 2));
      await run.applied(phone, app.arrived(d));
      await run.applied(phone, app.delivered(d, cashCollected: true));
      expect((await malika.sees(order))!['status'], 'delivered');
    });

    test('with nothing but an accepted order the shift waits for the store; '
        'given to somebody else, it ends; the money stays where it was, and '
        'the staff hear that there is some', () async {
      await begin(const <String, Object?>{
        'cash_limit': '1000000.00',
        'end_shift_with_cash': 'block',
      });
      final String paid = await server.give(sardor);
      await phone.refresh();
      await app.accept(paid);
      await run.applied(phone, app.pickedUp(paid));
      await run.applied(phone, app.arrived(paid));
      await run.applied(phone, app.delivered(paid, cashCollected: true));
      // Accepted and never fetched
      final String waiting = await server.give(sardor);
      await phone.refresh();
      await app.accept(waiting);
      await phone.idle();
      await service.at(41.3111, 69.2406);
      final Json before = (await office.cashOf(sardor))!;
      final List<String> lines = (await office.books()).linesOf(sardor);

      await pass(sardor, const Duration(minutes: 29), <String>[waiting]);
      await geo.sweep();
      expect(((await pushes()).length, told()), (1, 1));
      expect(
        telegram.message(manager, 'telefonidan signal')!.text,
        contains('Hali olib ketilmagan buyurtmalari'),
      );
      await pass(sardor, const Duration(minutes: 2), <String>[waiting]);
      await geo.sweep();
      await geo.sweep();
      expect((await shift())['open'], isTrue, reason: 'it may be picked up');
      expect(told(), 1);
      await onShift(botir);
      await server.reassign(waiting, botir);
      await geo.sweep();
      expect(await shift(), <String, Object?>{
        'open': false,
        'end_reason': 'stale',
        'needs_reassign': false,
      });
      expect(((await pushes()).length, told()), (1, 2));
      final String said = telegram.message(manager, 'signal kelmadi')!.text;
      expect(said, contains("restoran puli bor"));
      expect(said, isNot(contains('50')), reason: 'never how much');
      expect(await geo.keysOf(sardor), isEmpty);
      expect((await service.send(const <Fix>[])).status, 401);

      // Not a som has moved: the panel, the server's books; it is handed in as ever
      expect(before['balance'], orderTotal);
      expect((await office.cashOf(sardor))!['balance'], before['balance']);
      expect((await office.books()).linesOf(sardor), lines);
      await phone.refresh();
      expect(app.onShift, isFalse);
      expect(app.delivery(waiting), isNull, reason: 'it goes to somebody else');
      await server.receiveCash(sardor, orderTotal);
      expect((await office.cashOf(sardor))?['balance'] ?? '0.00', '0.00');
    });

    test('an outage of ours is nobody\'s silence', () async {
      await begin(const <String, Object?>{});
      await service.at(41.3111, 69.2406);
      addTearDown(geo.restore);
      await geo.down();
      await geo.up();
      await until(
        'the sweep hears again',
        () async => !(await geo.sweep()).contains('does not answer'),
        within: const Duration(seconds: 15),
      );
      final Json seen = await office.live(sardor);
      expect(
        <Object?>[seen['online'], seen['last_seen_s']],
        <Object?>[true, isNull],
      );
      expect(<Object?>[await pushes(), told()], <Object?>[isEmpty, 0]);
      expect((await shift())['open'], isTrue);
    });
  });
}
